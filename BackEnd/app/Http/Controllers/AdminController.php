<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\AppSetting;
use App\Models\CompactorBatch;
use App\Models\ComposterDeposit;
use App\Models\Location;
use App\Models\RvmMachine;
use App\Models\RecyclingSession;
use App\Models\SessionItem;
use App\Models\Transaction;
use App\Models\AdminLog;
use App\Models\PointsHistory;
use App\Models\DetectionLog;
use App\Models\RewardItem;
use App\Models\RewardRedemption;
use App\Models\QrSession;
use App\Models\MaintenanceRecord;
use App\Mail\BinCollectionRequested;
use App\Mail\FormalReportGenerated;
use App\Services\FormalReportService;
use App\Services\CashOut\CashOutSettings;
use App\Services\CashOut\CashOutService;
use App\Services\CashOut\CashOutException;
use App\Services\CashOut\PayoutDestination;
use App\Services\CarbonFactorService;
use App\Services\CarbonService;
use App\Services\CompactorSettingsService;
use App\Services\DetectionCaptureStorage;
use App\Services\PlatformSettingsService;
use App\Services\RewardConfigService;
use App\Services\AdminTableExport;
use App\Support\RecordClass;
use App\Support\ReportingScope;
use App\Support\VoucherPolicy;
use App\Support\AdminAudit;
use App\Support\OpsPause;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

class AdminController extends Controller
{
    private const ALLOWED_PER_PAGE = [15, 20, 25, 50, 100, 200];
    private const DETECTION_REVIEW_LABELS = [
        'aluminum', 'plastic', 'glass', 'paper', 'wood', 'metal', 'brick', 'other',
    ];
    private const CACHE_TTL_SECONDS = 15;

    private function resolvePerPage(Request $request): int
    {
        $value = (int) $request->query('per_page', 20);
        return in_array($value, self::ALLOWED_PER_PAGE, true) ? $value : 20;
    }

    // Dashboard stats
    public function dashboard(Request $request): JsonResponse
    {
        $scope = $this->dataScope($request);
        $stats = Cache::remember("admin:dashboard:stats:{$scope}:v2", self::CACHE_TTL_SECONDS, fn () => $this->computeDashboardStats($scope));

        return response()->json(['success' => true, 'stats' => $stats]);
    }

    // Immutable origin scope; the legacy data parameter remains an alias.
    private function dataScopeLabel(Request $request): string
    {
        return __('messages.reporting_scope_' . $this->dataScope($request));
    }

    private function dataScope(Request $request): string
    {
        return ReportingScope::requested($request);
    }

    private function computeDashboardStats(string $scope = 'real'): array
    {
        $totalUsers        = ReportingScope::accounts(User::query(), $scope)->where('email', '!=', User::GUEST_EMAIL)->count();
        $totalMachines     = ReportingScope::machines(RvmMachine::rvmOnly(), $scope)->count();
        $activeSessions    = ReportingScope::sessions(RecyclingSession::query(), $scope)->where('status', 'active')->count();
        $totalTransactions = ReportingScope::transactions(Transaction::query(), $scope)->count();
        $totalPointsGiven  = ReportingScope::transactions(Transaction::query(), $scope)->where('is_valid', 1)->sum($scope === 'demo' ? 'demo_points_earned' : 'points_earned');
        $activeUsers       = ReportingScope::accounts(User::query(), $scope)->where('email', '!=', User::GUEST_EMAIL)
            ->whereHas('recyclingSessions', fn ($q) => ReportingScope::sessions($q, $scope))->count();
        $redemptionsToday  = ReportingScope::transactions(Transaction::query(), $scope)->where('is_valid', 1)->whereDate('created_at', today())->count();

        $materialCounts = ReportingScope::transactions(Transaction::query(), $scope)->where('is_valid', 1)
            ->selectRaw('material_selected, COUNT(*) as count')
            ->groupBy('material_selected')
            ->pluck('count', 'material_selected');

        $totalCarbonSaved = \App\Services\CarbonService::forCounts($materialCounts);

        $materialStats = ReportingScope::transactions(Transaction::query(), $scope)->where('is_valid', 1)
            ->where('created_at', '>=', now()->subDays(6)->startOfDay())
            ->selectRaw('material_selected, COUNT(*) as count, SUM(' . ($scope === 'demo' ? 'demo_points_earned' : 'points_earned') . ') as total_points')
            ->groupBy('material_selected')
            ->get()
            ->map(function ($row) {
                $row->total_carbon_kg = round($row->count * \App\Services\CarbonService::forMaterial($row->material_selected), 3);
                return $row;
            });

        $recentSessions = ReportingScope::sessions(RecyclingSession::query(), $scope)->with(['user', 'machine'])
            ->latest()
            ->take(10)
            ->get()
            ->map(fn($s) => [
                'session_code'  => $s->session_code,
                'user_name'     => $s->user?->name ?? 'Guest',
                'machine_name'  => $s->machine?->name ?? '—',
                'status'        => $s->status,
                'points_earned' => $scope === 'demo' ? $s->demo_points_earned : $s->points_earned,
                'started_at'    => $s->started_at,
            ]);

        $fullBins = ReportingScope::machines(RvmMachine::rvmOnly(), $scope)->where(fn ($query) => $query->where('aluminum_level', '>=', 80)
            ->orWhere('plastic_level', '>=', 80)
            ->orWhere('paper_level', '>=', 80))
            ->get(['id','name','aluminum_level','plastic_level','glass_level','paper_level']);

        return [
                'total_users'          => $totalUsers,
                'total_machines'       => $totalMachines,
                'active_sessions'      => $activeSessions,
                'total_transactions'   => $totalTransactions,
                'total_points_given'   => $totalPointsGiven,
                'total_carbon_saved_kg'=> round($totalCarbonSaved, 2),
                'active_users'         => $activeUsers,
                'redemptions_today'    => $redemptionsToday,
                'material_stats'       => $materialStats,
                'recent_sessions'      => $recentSessions,
                'full_bins'            => $fullBins,
                // Review counts are separate diagnostics, never added to scoped KPIs.
                'unresolved_redemptions' => ReportingScope::applyClass(RewardRedemption::query(), 'reward_redemptions', 'unresolved')->count(),
                'quarantined_redemptions' => ReportingScope::redemptions(RewardRedemption::query(), 'quarantine')->count(),
        ];
    }

    // Users management
    private const USER_SORTABLE_COLUMNS = [
        'id', 'display_no', 'name', 'email', 'total_points', 'role', 'is_verified', 'created_at', 'last_login_at',
    ];

    public function users(Request $request): JsonResponse
    {
        $users = $this->usersQuery($request)->paginate($this->resolvePerPage($request))->withQueryString();

        return response()->json(['success' => true, 'users' => $users, 'demo_role' => [
            'enabled' => \App\Support\DemoRoleFlag::enabled(),
            'account_count' => User::query()->effectiveRole('demo')->count(),
        ]]);
    }

    public function exportUsers(Request $request, AdminTableExport $export)
    {
        $users = $this->usersQuery($request)->get();
        $this->log($request->user(), 'export_csv', 'users', 0, "Exported {$users->count()} users (Excel)", [], ['exportUsers', ['n' => $users->count()]]);

        return $export->download('Users', 'rvm_users', [
            'Data' => $this->dataScopeLabel($request),
            'Search' => trim((string) $request->query('search', '')),
            'Sorted by' => $request->query('sort') ? $request->query('sort') . ' ' . ($request->query('direction') === 'asc' ? 'ascending' : 'descending') : null,
        ], ['User ID', 'Name', 'Email', 'Phone', 'Points', 'Role', 'Account status', 'Verified', 'Registered', 'Last login'],
        $users->map(fn ($u) => [
            $this->displayUserId($u),
            $u->name, $u->email, $u->phone, (int) ($u->isDemo() ? $u->demo_total_points : $u->total_points), $u->effectiveRole(),
            $u->account_status ?? 'active', $u->is_verified ? 'Yes' : 'No',
            $u->created_at?->format('Y-m-d H:i'),
            $u->last_login_at?->format('Y-m-d H:i'),
        ]));
    }

    // Same IDs as the admin tables (AdminView formatUserId).
    private function displayUserId(?User $user): string
    {
        if (!$user) return 'GUEST';
        $no = (string) ($user->display_no ?? $user->id);
        if ($user->role === 'admin') return 'ADMIN-' . str_pad($no, 3, '0', STR_PAD_LEFT);
        return 'USR-' . str_pad($no, 4, '0', STR_PAD_LEFT);
    }

    // "USR-0042", "ADMIN-003" or "42" as shown in the admin tables -> 42.
    private function searchedDisplayNo(string $search): ?int
    {
        return preg_match('/^(?:usr-|admin-)?0*(\d+)$/i', $search, $m) ? (int) $m[1] : null;
    }

    private function usersQuery(Request $request): Builder
    {
        $search = trim((string) $request->query('search', ''));

        // Never interpolate the raw query param as a column name — resolve
        // it through this allowlist first, so an unrecognized or malicious
        // value can only ever fall back to the default sort.
        $sortColumn = in_array($request->query('sort'), self::USER_SORTABLE_COLUMNS, true)
            ? $request->query('sort')
            : 'id';
        $sortDirection = $request->query('direction') === 'asc' ? 'asc' : 'desc';

        $scope = $this->dataScope($request);
        if ($scope === 'demo' && $sortColumn === 'total_points') $sortColumn = 'demo_total_points';

        // The shared guest placeholder account (see User::guest()) isn't a
        // real person — hide it from user management, same as it's excluded
        // from anywhere users are browsed/managed individually.
        $query = ReportingScope::accounts(User::query(), $scope)->where('email', '!=', User::GUEST_EMAIL)->orderBy($sortColumn, $sortDirection);
        if ($search !== '') {
            $displayNo = $this->searchedDisplayNo($search);
            $query->where(function ($q) use ($search, $displayNo) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
                if ($displayNo !== null) $q->orWhere('display_no', $displayNo);
            });
        }

        return $query;
    }

    public function showUser(Request $request, int $id): JsonResponse
    {
        $user = User::with(['recyclingSessions', 'transactions'])->find($id);
        if (!$user) return response()->json(['success' => false, 'message' => __('messages.user_not_found')], 404);
        $user->setAttribute('saved_recipients_count', \App\Models\UserPayoutAccount::where('user_id', $user->id)->count());
        return response()->json(['success' => true, 'user' => $user]);
    }

    public function createUser(Request $request, \App\Services\AccountRoleService $roles): JsonResponse
    {
        $user = $roles->create($request->user(), $request->only(['name', 'email', 'phone',
            'password', 'password_confirmation', 'role']));
        return response()->json(['success' => true, 'message' => __('messages.account_created'), 'user' => $user], 201);
    }

    public function updateUser(Request $request, int $id): JsonResponse
    {
        if (!User::whereKey($id)->exists()) return response()->json(['success' => false, 'message' => __('messages.user_not_found')], 404);

        $data = $request->validate([
            'name'         => 'sometimes|string|max:100',
            'email'        => 'sometimes|email|max:255|unique:users,email,' . $id,
            'phone'        => 'nullable|string|max:20',
            'total_points' => 'sometimes|integer|min:0',
            'demo_total_points' => 'sometimes|integer|min:0|max:9223372036854775807',
            'is_verified'  => 'sometimes|boolean',
            'role'         => 'sometimes|in:user,admin,demo',
            'account_status' => 'sometimes|in:active,suspended',
        ]);

        if (array_key_exists('role', $data) && (array_key_exists('total_points', $data) || array_key_exists('demo_total_points', $data))) {
            throw new \App\Services\AccountRoleException('role_and_balance_together');
        }
        $admin = $request->user();
        // An admin can't lock themselves out (A08).
        if ((int) $id === (int) $admin->id && ($data['account_status'] ?? 'active') !== 'active') {
            return response()->json([
                'success' => false,
                'message' => __('messages.cannot_suspend_self'),
                'errors'  => ['account_status' => ['You cannot suspend your own account.']],
            ], 422);
        }
        $changes = [];
        $user = null;
        try {
            DB::transaction(function () use ($id, $data, $admin, &$changes, &$user) {
                if (array_key_exists('total_points', $data) || array_key_exists('demo_total_points', $data) || array_key_exists('role', $data)) {
                    \App\Support\OpsPause::assertOpen();
                }
                $roleBefore = null;
                if (array_key_exists('role', $data)) {
                    // changeRole takes the FIRST user-lock pass, including the active-admin set.
                    $before = User::findOrFail($id);
                    $roleBefore = $before->effectiveRole();
                    $user = app(\App\Services\AccountRoleService::class)->changeRole($admin, $before, $data['role']);
                }
                $locked = User::whereIn('id', [$admin->id, $id])->orderBy('id')->lockForUpdate()->get();
                $admin = $locked->firstWhere('id', $admin->id);
                if (!$admin || !$admin->isAdminRole() || $admin->account_status !== 'active') {
                    throw new \App\Services\AccountRoleException('admin_required', 403);
                }
                $user = $locked->firstWhere('id', $id);
                abort_unless($user, 404);
                if ($roleBefore !== null && $roleBefore !== $user->effectiveRole()) {
                    $changes['role'] = [$roleBefore, $user->effectiveRole()];
                }
                if (array_key_exists('total_points', $data) && $user->isDemo()) {
                    throw new \App\Services\AccountRoleException('real_points_for_demo');
                }
                if (array_key_exists('demo_total_points', $data)) {
                    if (!$user->isDemo()) throw new \App\Services\AccountRoleException('demo_points_for_real');
                    $old = $user->demo_total_points;
                    $row = app(\App\Services\DemoWallet::class)->adjust($user, $admin, (int) $data['demo_total_points'], __('messages.demo_points_adjustment'));
                    $changes['demo_total_points'] = [$old, $row->balance_after];
                    $user = User::whereKey($id)->lockForUpdate()->firstOrFail();
                }
                if ((array_key_exists('total_points', $data) || array_key_exists('demo_total_points', $data)) && !$user->canEarnOrSpend()) {
                    throw new \App\Services\AccountRoleException('role_change_not_allowed');
                }
                // X41: demoting or suspending an admin who holds an In-transfer claim would strand it.
                if ($user->account_status !== 'suspended' && ($data['account_status'] ?? null) === 'suspended') {
                    app(CashOutService::class)->assertNoHeldClaims($user);
                }
                $user->fill(\Illuminate\Support\Arr::except($data, ['role', 'demo_total_points']));
                foreach ($user->getDirty() as $field => $new) {
                    $changes[$field] = [$user->getOriginal($field), $new];
                }
                $user->save();

                // Suspending ends every session the user has, right away.
                if (($changes['account_status'][1] ?? null) === 'suspended') {
                    $user->tokens()->delete();
                    // #11: kiosk grants die too, so reinstating the account later cannot revive them.
                    \App\Models\QrSession::where('scanned_by', $user->id)->where('status', 'scanned')
                        ->update(['status' => 'expired', 'expires_at' => now()]);
                }

                if (isset($changes['total_points'])) {
                    [$old, $new] = $changes['total_points'];
                    $delta = (int) $new - (int) $old;
                    PointsHistory::create([
                        'user_id'        => $user->id,
                        'transaction_id' => null,
                        'points_change'  => $delta,
                        'balance_after'  => (int) $new,
                        'type'           => $delta > 0 ? 'earned' : 'deducted',
                        'description'    => "Admin adjustment by {$admin->name}",
                    ]);
                }
                $this->log($admin, 'update_user', 'user', $id, "Updated user: {$user->name}", ['changes' => $changes], ['updateUser', ['name' => $user->name]]);
            });
        } catch (CashOutException $e) {
            return response()->json(array_merge(['success' => false, 'code' => $e->errorCode, 'message' => $e->getMessage()], $e->payload), $e->httpStatus);
        }

        return response()->json(['success' => true, 'user' => $user]);
    }

    public function resetDemoPoints(Request $request, \App\Services\DemoWallet $wallet): JsonResponse
    {
        try {
            $count = DB::transaction(function () use ($request, $wallet) {
                \App\Support\OpsPause::assertOpen();
                $count = $wallet->resetAll($request->user());
                DB::table('operational_audit_logs')->insert(['principal' => 'admin:'.$request->user()->id,
                    'actor_id' => $request->user()->id, 'action' => 'demo_points_reset_all', 'created_at' => now(),
                    'details' => json_encode(['reset_accounts' => $count], JSON_THROW_ON_ERROR)]);
                return $count;
            });
        } catch (\App\Services\DemoWalletException $e) {
            if ($e->errorCode === 'simulated_cash_outs_open') {
                return response()->json(['success' => false, 'code' => $e->errorCode,
                    'message' => __('messages.simulated_cash_outs_open'), 'open' => $e->payload['count']], 409);
            }
            return response()->json(['success' => false, 'code' => $e->errorCode,
                'message' => __('messages.'.$e->errorCode)], $e->httpStatus);
        }
        return response()->json(['success' => true, 'reset_accounts' => $count, 'message' => __('messages.demo_points_reset_all')]);
    }

    public function deleteUser(Request $request, int $id): JsonResponse
    {
        $user = User::find($id);
        if (!$user) return response()->json(['success' => false, 'message' => __('messages.user_not_found')], 404);
        try {
            app(CashOutService::class)->deleteUser($user, function (User $locked) use ($request, $id) {
                $this->log($request->user(), 'delete_user', 'user', $id, "Deleted user: {$locked->name}", [], ['deleteUser', ['name' => $locked->name]]);
            }, $request->user());
        } catch (CashOutException $e) {
            return response()->json(array_merge(['success' => false, 'code' => $e->errorCode, 'message' => $e->getMessage()], $e->payload), $e->httpStatus);
        }
        return response()->json(['success' => true, 'message' => __('messages.user_deleted')]);
    }

    // Machine management
    public function machines(Request $request): JsonResponse
    {
        $query = RvmMachine::orderByRaw('display_order IS NULL')->orderBy('display_order')->orderBy('id');
        $allTypes = $this->includesAllMachineTypes($request);
        $query->with(['location' => fn ($q) => $q->withCount('machines')]);
        $machines = ($allTypes ? $query : $query->rvmOnly())->get()->map(function (RvmMachine $machine) use ($allTypes) {
            $machine->makeVisible($allTypes ? ['machine_type', 'location_id'] : ['location_id']);
            return $machine->attributesToArray() + ['station' => $machine->location?->stationAttributes()]
                + ($allTypes ? ['location' => $machine->location?->name] : []);
        });

        return response()->json(['success' => true, 'machines' => $machines]);
    }

    private function includesAllMachineTypes(Request $request): bool
    {
        return config('platform.enabled') && $request->query('types') === 'all';
    }

    public function updateMachineOrder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order' => ['required', 'array', 'min:1'],
            'order.*' => ['required', 'integer', 'distinct'],
        ]);
        $order = array_map('intval', array_values($validated['order']));

        $allTypes = $this->includesAllMachineTypes($request);

        return DB::transaction(function () use ($order, $allTypes) {
            $query = RvmMachine::orderBy('id')->lockForUpdate();
            $current = ($allTypes ? $query : $query->rvmOnly())->pluck('id')->map(fn ($id) => (int) $id)->all();
            $submitted = $order;
            sort($submitted);
            if ($current !== $submitted) {
                return response()->json(['message' => __('messages.machine_list_changed')], 409);
            }

            foreach ($order as $position => $id) {
                RvmMachine::whereKey($id)->update(['display_order' => $position]);
            }

            return response()->json(['order' => $order]);
        }, 3);
    }

    // Code suffix per type when one Add Machine form creates several machines
    // (one station: e.g. GMB-01-RVM + GMB-01-CMP at the same name and location).
    private const TYPE_CODE_SUFFIX = ['rvm' => 'RVM', 'compactor' => 'CMP', 'composter' => 'CPS'];

    public function createMachine(Request $request): JsonResponse
    {
        if ($error = $this->stationSelectionError($request, true)) return $error;
        $types = config('platform.enabled') ? array_values(array_unique((array) $request->input('machine_types', []))) : [];
        $several = count($types) > 1;

        $validated = $request->validate([
            // With several types the typed code is only a prefix; each machine gets "-RVM"/"-CMP"/"-CPS".
            'machine_code'  => $several ? 'required|string|max:46' : 'required|string|max:50|unique:rvm_machines,machine_code',
            'name'          => 'required|string|max:100',
            'location_name' => 'nullable|string|max:255',
            'latitude'      => 'nullable|numeric',
            'longitude'     => 'nullable|numeric',
            'status'        => 'nullable|in:active,inactive,maintenance',
            'is_demo'       => 'sometimes|boolean',
            'location_id'   => 'present|nullable|integer|exists:locations,id',
        ] + $this->platformMachineRules());

        // [code => type]; a single type (or the OFF form) keeps the code as typed.
        $plan = $several
            ? collect($types)->mapWithKeys(fn ($type) => ["{$validated['machine_code']}-" . self::TYPE_CODE_SUFFIX[$type] => $type])->all()
            : [$validated['machine_code'] => $types[0] ?? ($validated['machine_type'] ?? null)];
        $taken = RvmMachine::whereIn('machine_code', array_keys($plan))->pluck('machine_code');
        if ($taken->isNotEmpty()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'machine_code' => __('validation.unique', ['attribute' => $taken->implode(', ')]),
            ]);
        }

        $machines = DB::transaction(function () use ($request, $plan, $validated) {
            $admin = $this->lockMachineAdmin($request);
            $this->lockSelectedStation($validated);
            return collect($plan)->map(function ($type, $code) use ($validated, $admin) {
                $fields = $type ? ['machine_type' => $type] + $validated : $validated;
                $machine = RvmMachine::create($this->platformMachineAttributes($fields) + [
                    'location_id'   => $validated['location_id'],
                    'machine_code'  => $code,
                    'name'          => $validated['name'],
                    'location_name' => $validated['location_name'] ?? null,
                    'latitude'      => isset($validated['latitude']) && $validated['latitude'] !== '' ? $validated['latitude'] : null,
                    'longitude'     => isset($validated['longitude']) && $validated['longitude'] !== '' ? $validated['longitude'] : null,
                    'status'        => $validated['status'] ?? 'active',
                    'is_demo'       => $validated['is_demo'] ?? false,
                    'aluminum_level'=> 0,
                    'plastic_level' => 0,
                    'glass_level'   => 0,
                    'paper_level'   => 0,
                ]);
                AdminAudit::record($admin, 'create_machine', 'machine', $machine->id, "Created machine: {$machine->name}",
                    ['before' => null, 'after' => $this->machineAuditSnapshot($machine)], ['createMachine', ['name' => $machine->name]]);
                return $machine;
            })->values();
        }, 3);
        return response()->json(['success' => true, 'machine' => $machines->first(), 'machines' => $machines], 201);
    }

    // POST /admin/maps/resolve: a pasted Google Maps link -> pin coordinates + place name.
    public function resolveMapsLink(Request $request, \App\Services\GoogleMapsLinkService $maps): JsonResponse
    {
        $url = $request->validate(['url' => 'required|string|max:2048'])['url'];
        $location = $maps->resolve(trim($url));

        return $location
            ? response()->json(['success' => true] + $location)
            : response()->json(['success' => false, 'message' => __('messages.maps_link_invalid')], 422);
    }

    public function updateMachine(Request $request, int $id): JsonResponse
    {
        if ($error = $this->stationSelectionError($request, false)) return $error;
        $validated = $request->validate([
            'name'          => 'sometimes|required|string|max:100',
            'location_name' => 'nullable|string|max:255',
            'latitude'      => 'nullable|numeric',
            'longitude'     => 'nullable|numeric',
            'status'        => 'nullable|in:active,inactive,maintenance',
            'is_demo'       => 'sometimes|boolean',
            'location_id'   => 'sometimes|nullable|integer|exists:locations,id',
        ] + $this->platformMachineRules());

        return DB::transaction(function () use ($request, $id, $validated) {
            $admin = $this->lockMachineAdmin($request);
            $machine = RvmMachine::whereKey($id)->lockForUpdate()->first();
            if (!$machine) return response()->json(['success' => false, 'message' => __('messages.admin_machine_not_found')], 404);
            $this->lockSelectedStation($validated);
            $before = $this->machineAuditSnapshot($machine);
            $attributes = $this->platformMachineAttributes($validated, $machine) + $validated;
            $classChanged = (array_key_exists('is_demo', $validated) && (bool) $validated['is_demo'] !== $machine->is_demo)
                || (array_key_exists('is_demo', $attributes) && (bool) $attributes['is_demo'] !== $machine->is_demo);
            if ($classChanged
                && ((int) $machine->activity_count > 0 || $this->machineHasHistory($machine))) {
                return response()->json(['success' => false, 'code' => 'machine_class_locked',
                    'message' => __('messages.machine_class_locked')], 422);
            }
            if (isset($validated['machine_type']) && $validated['machine_type'] !== $machine->machine_type
                && ($machine->api_key_hash || (int) $machine->activity_count > 0 || $this->machineHasHistory($machine))) {
                return response()->json(['success' => false, 'message' => __('messages.machine_has_history')], 409);
            }

            $machine->update($this->platformMachineAttributes($validated, $machine) + [
                'location_id'   => array_key_exists('location_id', $validated) ? $validated['location_id'] : $machine->location_id,
                'name'          => $validated['name']          ?? $machine->name,
                'location_name' => array_key_exists('location_name', $validated) ? $validated['location_name'] : $machine->location_name,
                'latitude'      => array_key_exists('latitude',  $validated) && $validated['latitude']  !== '' ? $validated['latitude']  : $machine->latitude,
                'longitude'     => array_key_exists('longitude', $validated) && $validated['longitude'] !== '' ? $validated['longitude'] : $machine->longitude,
                'status'        => $validated['status'] ?? $machine->status,
                'is_demo'       => $validated['is_demo'] ?? $machine->is_demo,
            ]);
            AdminAudit::record($admin, 'update_machine', 'machine', $id, "Updated machine: {$machine->name}",
                ['before' => $before, 'after' => $this->machineAuditSnapshot($machine)], ['updateMachine', ['name' => $machine->name]]);
            return response()->json(['success' => true, 'machine' => $machine->fresh()]);
        }, 3);
    }

    private function stationSelectionError(Request $request, bool $creating): ?JsonResponse
    {
        $input = $request->all();
        if (!array_key_exists('location_id', $input)
            && ($creating || array_intersect(['location_name', 'latitude', 'longitude'], array_keys($input)))) {
            $message = __('messages.admin_station_form_outdated');
            return response()->json(['success' => false, 'code' => 'station_selection_required',
                'message' => $message, 'errors' => ['location_id' => [$message]]], 422);
        }
        return null;
    }

    private function lockMachineAdmin(Request $request): User
    {
        OpsPause::assertOpen();
        $admin = User::whereIn('id', [$request->user()->id])->orderBy('id')->lockForUpdate()->firstOrFail();
        abort_unless($admin->isAdminRole() && $admin->account_status !== 'suspended', 403);
        return $admin;
    }

    private function lockSelectedStation(array $validated): void
    {
        if (isset($validated['location_id']) && !Location::whereKey($validated['location_id'])->lockForUpdate()->first()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['location_id' => __('validation.exists', ['attribute' => 'location_id'])]);
        }
    }

    private function machineAuditSnapshot(RvmMachine $machine): array
    {
        return array_diff_key($machine->getAttributes(), ['api_key_hash' => true]);
    }

    public function deleteMachine(Request $request, int $id): JsonResponse
    {
        return DB::transaction(function () use ($request,$id) {
            $admin = $this->lockMachineAdmin($request);
            $machine = RvmMachine::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($this->machineHasHistory($machine)) {
                return response()->json(['success'=>false,'message'=>__('messages.machine_has_history')],409);
            }
            AdminAudit::record($admin,'delete_machine','machine',$id,"Deleted machine: {$machine->name}",
                ['before'=>$this->machineAuditSnapshot($machine)],['deleteMachine',['name'=>$machine->name]]);
            $machine->delete();
            return response()->json(['success'=>true,'message'=>__('messages.machine_deleted')]);
        },3);
    }

    private function machineHasHistory(RvmMachine $machine): bool
    {
        // Locked current reads after the machine barrier, including closed alert proof.
        return $machine->sessions()->lockForUpdate()->first(['id']) !== null
            || $machine->transactions()->lockForUpdate()->first(['id']) !== null
            || CompactorBatch::where('machine_id',$machine->id)->lockForUpdate()->first(['id']) !== null
            || ComposterDeposit::where('machine_id',$machine->id)->lockForUpdate()->first(['id']) !== null
            || DB::table('bin_alert_states')->where('machine_id',$machine->id)->lockForUpdate()->first(['id']) !== null
            || DB::table('bin_alert_episodes')->where('machine_id',$machine->id)->lockForUpdate()->first(['id']) !== null;
    }

    private function platformMachineRules(): array
    {
        if (!config('platform.enabled')) {
            return [];
        }

        return [
            'machine_type' => 'sometimes|required|in:' . implode(',', RvmMachine::TYPES),
            'machine_types' => 'sometimes|array|min:1|max:' . count(RvmMachine::TYPES),
            'machine_types.*' => 'in:' . implode(',', RvmMachine::TYPES),
        ];
    }

    private function platformMachineAttributes(array $validated, ?RvmMachine $existing = null): array
    {
        if (!config('platform.enabled')) {
            return $existing && $existing->machine_type !== 'rvm' ? ['is_demo' => true] : [];
        }

        $type = $validated['machine_type'] ?? $existing?->machine_type ?? 'rvm';
        $attributes = ['machine_type' => $type];
        if ($type !== 'rvm') {
            $attributes['is_demo'] = true;
        }

        return $attributes;
    }

    // Kiosk maintenance shutdown — gated by an admin session (this middleware
    // group) AND physical presence: the qr_token must be the QR currently
    // live on that machine's own display (60s window, same rows QrController
    // generates for the ordinary recycling flow). Never touches that flow's
    // own /qr/scan — this only checks and consumes the token.
    public function maintainMachine(Request $request, int $id): JsonResponse
    {
        $machine = RvmMachine::rvmOnly()->find($id);
        if (!$machine) return response()->json(['success' => false, 'message' => __('messages.admin_machine_not_found')], 404);

        $validated = $request->validate(['qr_token' => 'required|string']);

        $qrSession = QrSession::where('qr_token', $validated['qr_token'])
            ->where('machine_id', $machine->id)
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->first();

        if (!$qrSession) {
            return response()->json([
                'success' => false,
                'message' => __('messages.maint_qr_invalid'),
            ], 400);
        }

        // Consume it immediately so it can't be replayed for a second maintenance
        // trigger (or picked up by the ordinary /qr/scan flow afterward).
        $qrSession->update(['status' => 'expired']);

        $this->log($request->user(), 'kiosk_maintenance', 'machine', $machine->id, "Triggered kiosk maintenance shutdown for machine: {$machine->name}", [], ['kioskMaintenance', ['name' => $machine->name]]);

        try {
            $response = Http::timeout(3)->post(config('services.kiosk_control.url'));
            if (!$response->successful()) {
                return response()->json(['success' => false, 'message' => __('messages.kiosk_service_error')], 502);
            }
        } catch (\Throwable $e) {
            Log::error('[KioskMaintenance] failed to reach control service: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => __('messages.kiosk_service_unreachable')], 502);
        }

        return response()->json(['success' => true, 'message' => __('messages.kiosk_closed')]);
    }

    // ── Maintenance records (A06): service history per machine ──

    public function maintenanceRecords(int $id): JsonResponse
    {
        if (!RvmMachine::rvmOnly()->whereKey($id)->exists()) {
            return response()->json(['success' => false, 'message' => __('messages.admin_machine_not_found')], 404);
        }
        $records = MaintenanceRecord::with(['opener:id,name', 'closer:id,name'])
            ->where('machine_id', $id)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->get()
            ->map->toApi();

        return response()->json(['success' => true, 'records' => $records]);
    }

    public function createMaintenanceRecord(Request $request, int $id): JsonResponse
    {
        $machine = RvmMachine::rvmOnly()->find($id);
        if (!$machine) return response()->json(['success' => false, 'message' => __('messages.admin_machine_not_found')], 404);

        $validated = $request->validate([
            'technician_name' => 'required|string|max:100',
            'issue'           => 'required|string|max:2000',
        ]);

        $record = MaintenanceRecord::create($validated + [
            'machine_id' => $machine->id,
            'status'     => 'open',
            'opened_by'  => $request->user()->id,
        ]);
        $this->log($request->user(), 'maintenance_open', 'machine', $machine->id,
            "Opened maintenance record for {$machine->name} ({$validated['technician_name']})", ['record_id' => $record->id],
            ['maintenanceOpen', ['name' => $machine->name, 'technician' => $validated['technician_name']]]);

        return response()->json(['success' => true, 'record' => $record->load(['opener', 'closer'])->toApi()], 201);
    }

    public function closeMaintenanceRecord(Request $request, int $recordId): JsonResponse
    {
        $validated = $request->validate(['action_taken' => 'required|string|max:2000']);

        $record = MaintenanceRecord::with('machine')->find($recordId);
        if (!$record) return response()->json(['success' => false, 'message' => __('messages.maintenance_not_found')], 404);
        if ($record->status === 'closed') {
            return response()->json(['success' => false, 'message' => __('messages.maintenance_already_closed')], 409);
        }

        $record->update([
            'status'       => 'closed',
            'action_taken' => $validated['action_taken'],
            'closed_by'    => $request->user()->id,
            'closed_at'    => now(),
        ]);
        $this->log($request->user(), 'maintenance_close', 'machine', $record->machine_id,
            "Closed maintenance record for " . ($record->machine?->name ?? "machine #{$record->machine_id}"), ['record_id' => $record->id],
            ['maintenanceClose', ['name' => $record->machine?->name ?? "#{$record->machine_id}"]]);

        return response()->json(['success' => true, 'record' => $record->load(['opener', 'closer'])->toApi()]);
    }

    public function updateBinLevels(Request $request, int $id): JsonResponse
    {
        $machine = RvmMachine::rvmOnly()->find($id);
        if (!$machine) return response()->json(['success' => false, 'message' => __('messages.admin_machine_not_found')], 404);

        app(\App\Services\BinLevels::class)->set($machine, $request->only(\App\Services\BinLevels::FIELDS), $request->user());
        return response()->json(['success' => true, 'machine' => $machine]);
    }

    // Sessions & Transactions
    public function sessionItems(Request $request): JsonResponse
    {
        $input = $request->validate([
            'status' => 'sometimes|in:needs_check',
            'per_page' => 'sometimes|integer|between:1,100',
        ]);
        app(\App\Services\DepositVerifier::class)->reconcileStale();
        $items = SessionItem::where('status', SessionItem::NEEDS_CHECK)
            ->select(['id', 'session_id', 'machine_id', 'user_id', 'status', 'material',
                'deposit_job_id', 'deposit_reserved_at', 'dropped_at', 'credited_at', 'created_at', 'updated_at'])
            ->with(['machine:id,name,machine_code', 'user:id,name'])
            ->orderBy('created_at')->orderBy('id')->paginate((int) ($input['per_page'] ?? 20));

        return response()->json(['success' => true, 'items' => $items]);
    }

    public function allSessions(Request $request): JsonResponse
    {
        $scope = $this->dataScope($request);
        $sessions = $this->sessionsQuery($request)->paginate($this->resolvePerPage($request))->withQueryString()
            ->through(function ($row) use ($scope) {
                if ($scope === 'demo') $row->setAttribute('points_earned', $row->demo_points_earned);
                return $row;
            });
        return response()->json(['success' => true, 'sessions' => $sessions]);
    }

    public function exportSessions(Request $request, AdminTableExport $export)
    {
        $scope = $this->dataScope($request);
        $sessions = $this->sessionsQuery($request)->get();
        $this->log($request->user(), 'export_csv', 'sessions', 0, "Exported {$sessions->count()} sessions (Excel)", [], ['exportSessions', ['n' => $sessions->count()]]);

        return $export->download('Sessions', 'rvm_sessions', [
            'Search' => trim((string) $request->query('search', '')),
            'Data' => $this->dataScopeLabel($request),
        ], ['Session code', 'User', 'User ID', 'Machine', 'Status', 'Items accepted', 'Points earned', 'Started', 'Ended'],
        $sessions->map(fn ($s) => [
            $s->session_code, $s->user?->name ?? 'Guest', $this->displayUserId($s->user),
            $s->machine?->name, $s->status, (int) $s->total_items, (int) ($scope === 'demo' ? $s->demo_points_earned : $s->points_earned),
            $s->started_at ? \Illuminate\Support\Carbon::parse($s->started_at)->format('Y-m-d H:i') : null,
            $s->ended_at ? \Illuminate\Support\Carbon::parse($s->ended_at)->format('Y-m-d H:i') : null,
        ]));
    }

    private function sessionsQuery(Request $request): Builder
    {
        $search = trim((string) $request->query('search', ''));

        $query = ReportingScope::sessions(RecyclingSession::query(), $this->dataScope($request))->with(['user', 'machine'])->latest();
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('status', 'like', "%{$search}%")
                  ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%"))
                  ->orWhereHas('machine', fn ($m) => $m->where('name', 'like', "%{$search}%"));
            });
        }

        return $query;
    }

    public function allTransactions(Request $request): JsonResponse
    {
        $query = $this->transactionsQuery($request);

        // Totals for everything the filters match (not just this page), so the
        // admin sees at a glance how many items were accepted and rejected.
        $totals = (clone $query)->reorder()->toBase()
            ->selectRaw('COUNT(*) AS items, COALESCE(SUM(is_valid = 1), 0) AS accepted, COALESCE(SUM(' . ($this->dataScope($request) === 'demo' ? 'demo_points_earned' : 'points_earned') . '), 0) AS points')
            ->first();
        $summary = [
            'items'    => (int) $totals->items,
            'accepted' => (int) $totals->accepted,
            'rejected' => (int) $totals->items - (int) $totals->accepted,
            'points'   => (int) $totals->points,
        ];

        $scope = $this->dataScope($request);
        $transactions = $query->paginate($this->resolvePerPage($request))->withQueryString()->through(function ($row) use ($scope) {
            if ($scope === 'demo') $row->setAttribute('points_earned', $row->demo_points_earned);
            return $row;
        });
        return response()->json(['success' => true, 'transactions' => $transactions, 'summary' => $summary]);
    }

    public function exportTransactions(Request $request, AdminTableExport $export)
    {
        $scope = $this->dataScope($request);
        $transactions = $this->transactionsQuery($request)->get();
        $this->log($request->user(), 'export_csv', 'transactions', 0, "Exported {$transactions->count()} transactions (Excel)", [], ['exportTransactions', ['n' => $transactions->count()]]);

        $status = $request->query('status');
        $machineName = $request->filled('machine_id') ? RvmMachine::find($request->query('machine_id'))?->name : null;

        return $export->download('Transactions', 'rvm_transactions', [
            'Show' => $status === 'valid' ? 'Accepted' : ($status === 'rejected' ? 'Rejected' : null),
            'Search' => trim((string) $request->query('search', '')),
            'Machine' => $machineName,
            'From' => $request->query('date_from'),
            'To' => $request->query('date_to'),
            'Data' => $this->dataScopeLabel($request),
        ], ['Date', 'Time', 'User', 'User ID', 'Machine', 'Location', 'Item', 'Result', 'Reason', 'AI confidence %', 'Points'],
        $transactions->map(function ($tx) use ($scope) {
            if ($scope === 'demo') $tx->setAttribute('points_earned', $tx->demo_points_earned);
            $selected = strtolower((string) $tx->material_selected);
            $detected = strtolower((string) $tx->ai_detected_type);
            return [
                $tx->created_at?->format('Y-m-d'), $tx->created_at?->format('H:i'),
                $tx->user?->name ?? 'Guest', $this->displayUserId($tx->user),
                $tx->machine?->name, $tx->machine?->location_name,
                $this->transactionItemLabel($selected, $detected),
                $tx->is_valid ? 'Accepted' : 'Rejected',
                $this->transactionReason($tx->is_valid, $selected, $detected),
                $tx->ai_confidence !== null ? (int) round($tx->ai_confidence * 100) : null,
                $tx->is_valid ? (int) $tx->points_earned : ((int) $tx->points_deducted > 0 ? -(int) $tx->points_deducted : 0),
            ];
        }));
    }

    // Same wording as the Transactions tab (FrontEnd utils/admin/transactionDisplay.js).
    private const TX_ITEM_LABELS = [
        'plastic' => 'Plastic', 'aluminum' => 'Aluminium can', 'paper' => 'Paper', 'glass' => 'Glass',
        'unknown' => 'Not recognised', 'reject' => 'Material not accepted',
        'bricks' => 'Bricks', 'metal' => 'Metal', 'wooden' => 'Wooden item',
    ];
    private const TX_BIN_LETTERS = ['plastic' => 'A', 'aluminum' => 'B', 'paper' => 'C', 'glass' => 'D'];

    private function transactionItemLabel(string $selected, string $detected): string
    {
        // 'unknown' (AI below 60 %) stays "Not recognised"; a confident reject is named.
        if ($selected === 'reject' && $detected && !in_array($detected, ['unknown', 'reject'], true)) {
            return self::TX_ITEM_LABELS[$detected] ?? ucfirst($detected);
        }
        return self::TX_ITEM_LABELS[$selected] ?? ucfirst($selected);
    }

    private function transactionReason(bool $valid, string $selected, string $detected): string
    {
        if ($valid) {
            $letter = self::TX_BIN_LETTERS[$selected] ?? null;
            return $letter ? 'Put in the ' . strtolower(self::TX_ITEM_LABELS[$selected]) . " bin ({$letter})" : 'Put in the bin';
        }
        if ($detected === 'unknown' || $selected === 'unknown') return 'AI was not sure what it was (below 60%)';
        if ($selected === 'reject' && $detected && $detected !== 'reject') {
            $noun = $detected === 'wooden' ? 'wooden items' : strtolower(self::TX_ITEM_LABELS[$detected] ?? $detected);
            return 'This machine does not take ' . $noun;
        }
        if ($detected === 'reject' || $selected === 'reject') return 'This machine does not take this material';
        if ($detected && $selected && $detected !== $selected) {
            $label = fn ($m) => strtolower(self::TX_ITEM_LABELS[$m] ?? $m);
            return "AI saw {$label($detected)}, not {$label($selected)}";
        }
        return 'Given back to the user';
    }

    private function transactionsQuery(Request $request): Builder
    {
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');

        $filters = $request->validate([
            'machine_id' => 'nullable|integer',
            'date_from'  => 'nullable|date',
            'date_to'    => 'nullable|date|after_or_equal:date_from',
        ]);

        $query = ReportingScope::transactions(Transaction::query(), $this->dataScope($request))->with(['user', 'machine', 'session'])->latest();

        if (!empty($filters['machine_id'])) $query->where('machine_id', $filters['machine_id']);
        if (!empty($filters['date_from']))  $query->whereDate('created_at', '>=', $filters['date_from']);
        if (!empty($filters['date_to']))    $query->whereDate('created_at', '<=', $filters['date_to']);

        if ($status === 'valid')    $query->where('is_valid', 1);
        if ($status === 'rejected') $query->where('is_valid', 0);

        if ($search !== '') {
            // "USR-0042" / "42" as shown in the table also find that user.
            $displayNo = $this->searchedDisplayNo($search);
            $query->where(function ($q) use ($search, $displayNo) {
                $q->where('material_selected', 'like', "%{$search}%")
                  ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")
                      ->orWhere('email', 'like', "%{$search}%"));
                if ($displayNo !== null) $q->orWhereHas('user', fn ($u) => $u->where('display_no', $displayNo));
            });
        }

        return $query;
    }

    /**
     * Shared by the list and CSV export so both honour the same date window and
     * review queue. An export that ignored the visible filters would quietly
     * mix pending and reviewed rows in the exhibition accuracy figures.
     */
    private function filterDetectionLogs(Builder $query, Request $request, ?string $statusOverride = null): Builder
    {
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->query('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->query('date_to'));
        }

        $status = $statusOverride ?? $request->query('review_status', 'pending');

        if ($status === 'test') {
            return $query->where('is_mock', true);
        }

        // Mock rows are diagnostic data, not camera evidence. Keep them out of
        // the real review queue, accuracy history, and reviewed CSV exports.
        $query->where('is_mock', false);

        switch ($status) {
            case 'reviewed':
                $query->whereNotNull('ground_truth_correct');
                break;
            case 'correct':
                $query->where('ground_truth_correct', true);
                break;
            case 'incorrect':
                $query->where('ground_truth_correct', false);
                break;
            case 'all':
                break;
            default:
                $query->whereNull('ground_truth_correct');
        }

        return $query;
    }

    /**
     * Move a reviewed capture between the pending root and its review result
     * class folder (layout in DetectionCaptureStorage). The database path is
     * updated by the caller only after the file move succeeds, so History
     * never points at the old location.
     */
    private function moveDetectionCapture(DetectionLog $log, ?bool $correct, ?string $label): string
    {
        $source = str_replace('\\', '/', trim((string) $log->image_path));

        if ($source === '' || !str_starts_with($source, 'captures/') || !Storage::disk('public')->exists($source)) {
            throw new \RuntimeException('Detection capture is missing or outside the captures folder.');
        }

        return DetectionCaptureStorage::moveInto(
            $source,
            DetectionCaptureStorage::directoryFor($correct, $label),
            $log->id
        );
    }

    /**
     * Keep the filesystem move and database path in sync. If the database
     * update fails, make a best-effort move back to the original location.
     */
    private function updateDetectionReviewWithCaptureMove(DetectionLog $log, ?bool $correct, array $attributes): void
    {
        $disk = Storage::disk('public');
        $originalPath = $log->image_path;
        $newPath = $this->moveDetectionCapture($log, $correct, $attributes['ground_truth_label'] ?? null);

        try {
            if (!$log->update(array_merge(['image_path' => $newPath], $attributes))) {
                throw new \RuntimeException('Detection review could not be saved.');
            }
        } catch (\Throwable $exception) {
            if ($newPath !== $originalPath && $disk->exists($newPath) && !$disk->exists($originalPath)) {
                $disk->move($newPath, $originalPath);
            }
            throw $exception;
        }
    }

    public function detectionLogs(Request $request): JsonResponse
    {
        $query = $this->filterDetectionLogs(
            DetectionLog::with(['user', 'machine', 'reviewer'])->latest(),
            $request
        );

        $logs = $query->paginate($this->resolvePerPage($request));
        return response()->json(['success' => true, 'detection_logs' => $logs]);
    }

    public function reviewDetectionLog(Request $request, int $id): JsonResponse
    {
        $log = DetectionLog::find($id);
        if (!$log) {
            return response()->json(['success' => false, 'message' => __('messages.detection_not_found')], 404);
        }

        if ($request->boolean('undo')) {
            try {
                $this->updateDetectionReviewWithCaptureMove($log, null, [
                    'ground_truth_correct' => null,
                    'ground_truth_label'   => null,
                    'reviewed_by'          => null,
                    'reviewed_at'          => null,
                ]);
            } catch (\Throwable $exception) {
                Log::error('Failed to undo detection review capture move.', [
                    'detection_log_id' => $log->id,
                    'error' => $exception->getMessage(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => __('messages.capture_return_failed'),
                ], 500);
            }

            return response()->json(['success' => true, 'detection_log' => $log->fresh('reviewer')]);
        }

        if ($log->is_mock || !$log->image_path || !Storage::disk('public')->exists($log->image_path)) {
            return response()->json([
                'success' => false,
                'message' => __('messages.capture_required'),
            ], 422);
        }

        $validated = $request->validate([
            'ground_truth_correct' => ['required', 'boolean'],
            'ground_truth_label'   => ['nullable', 'string', 'in:' . implode(',', self::DETECTION_REVIEW_LABELS)],
        ]);

        $correct = (bool) $validated['ground_truth_correct'];
        $predicted = strtolower(trim((string) $log->ai_detected_type));

        if ($correct) {
            if ($predicted === '' || $predicted === 'unknown' || !in_array($predicted, self::DETECTION_REVIEW_LABELS, true)) {
                return response()->json([
                    'success' => false,
                    'message' => __('messages.unknown_needs_material'),
                ], 422);
            }
            $groundTruthLabel = $predicted;
        } else {
            $groundTruthLabel = $validated['ground_truth_label'] ?? null;
            if (!$groundTruthLabel) {
                return response()->json([
                    'success' => false,
                    'message' => __('messages.select_actual_material'),
                ], 422);
            }
            if ($groundTruthLabel === $predicted) {
                return response()->json([
                    'success' => false,
                    'message' => __('messages.material_must_differ'),
                ], 422);
            }
        }

        // Deliberately no $this->log(...) here, unlike the other mutating admin
        // actions: an exhibition review pass marks hundreds of photos in one
        // sitting, which would bury every other entry in the 50-per-page
        // admin_logs view. reviewed_at on the row is the audit trail instead.
        try {
            $this->updateDetectionReviewWithCaptureMove($log, $correct, [
                'ground_truth_correct' => $correct,
                'ground_truth_label'   => $groundTruthLabel,
                'reviewed_by'          => $request->user()->id,
                'reviewed_at'          => now(),
            ]);
        } catch (\Throwable $exception) {
            Log::error('Failed to move detection review capture.', [
                'detection_log_id' => $log->id,
                'error' => $exception->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => __('messages.review_move_failed'),
            ], 500);
        }

        return response()->json(['success' => true, 'detection_log' => $log->fresh('reviewer')]);
    }

    public function detectionLogImage(int $id)
    {
        $log = DetectionLog::find($id);
        if (!$log || !$log->image_path) {
            abort(404);
        }

        $fullPath = storage_path('app/public/' . $log->image_path);
        if (!file_exists($fullPath)) {
            abort(404);
        }

        $mimeType = mime_content_type($fullPath) ?: 'application/octet-stream';
        return response()->stream(function () use ($fullPath) {
            readfile($fullPath);
        }, 200, ['Content-Type' => $mimeType]);
    }

    // Separate from exportExcel() (transactions) — this is a different unit
    // of analysis: one row per detection event, not per completed transaction.
    public function exportDetectionLogs(Request $request, AdminTableExport $export)
    {
        $requestedStatus = $request->query('review_status', 'reviewed');
        $exportStatus = in_array($requestedStatus, ['reviewed', 'correct', 'incorrect'], true)
            ? $requestedStatus
            : 'reviewed';
        $logs = $this->filterDetectionLogs(
            DetectionLog::with('reviewer')->latest(),
            $request,
            $exportStatus
        )->get();
        $this->log($request->user(), 'export_csv', 'detection_logs', 0, "Exported {$logs->count()} detection logs (Excel)", [], ['exportDetections', ['n' => $logs->count()]]);

        return $export->download('Detection reviews', 'detection_reviews', [
            'Review status' => $exportStatus,
            'From' => $request->query('date_from'),
            'To' => $request->query('date_to'),
        ], ['Image', 'AI detected', 'AI confidence %', 'Guest', 'Mock', 'AI correct', 'Correct label', 'Reviewed by', 'Reviewed at', 'Captured at'],
        $logs->map(fn ($log) => [
            $log->image_path,
            $log->ai_detected_type,
            $log->ai_confidence !== null ? round($log->ai_confidence * 100, 1) : null,
            $log->is_guest ? 'Yes' : 'No',
            $log->is_mock ? 'Yes' : 'No',
            is_null($log->ground_truth_correct) ? null : ($log->ground_truth_correct ? 'Yes' : 'No'),
            $log->ground_truth_label,
            $log->reviewer?->name,
            $log->reviewed_at?->format('Y-m-d H:i'),
            $log->created_at?->format('Y-m-d H:i'),
        ]));
    }

    public function stats(): JsonResponse
    {
        return $this->dashboard(request());
    }

    public function logs(Request $request): JsonResponse
    {
        $logs = $this->logsQuery($request)->paginate($this->resolvePerPage($request));
        $actions = AdminLog::query()->distinct()->orderBy('action')->pluck('action');

        return response()->json(['success' => true, 'logs' => $logs, 'actions' => $actions]);
    }

    public function exportLogs(Request $request, AdminTableExport $export)
    {
        // Read before logging this export, so the file doesn't list itself.
        $logs = $this->logsQuery($request)->get();
        $this->log($request->user(), 'export_csv', 'admin_logs', 0, "Exported {$logs->count()} audit log rows (Excel)", [], ['exportAudit', ['n' => $logs->count()]]);

        return $export->download('Audit log', 'rvm_audit_log', [
            'Search' => trim((string) $request->query('search', '')),
            'Action' => $request->query('action'),
            'From' => $request->query('date_from'),
            'To' => $request->query('date_to'),
        ], ['Time', 'Admin', 'Action', 'Target', 'Details'],
        $logs->map(function ($log) {
            $details = $log->details;
            $decoded = is_string($details) ? json_decode($details, true) : $details;
            if (is_array($decoded)) $details = $decoded['message'] ?? json_encode($decoded);
            return [
                $log->created_at?->format('Y-m-d H:i'),
                $log->admin?->name,
                $log->action,
                trim(($log->target_type ?? '') . ' #' . ($log->target_id ?? ''), ' #'),
                $details,
            ];
        }));
    }

    private function logsQuery(Request $request): Builder
    {
        $query = AdminLog::with('admin:id,name');

        if ($action = $request->query('action')) {
            $query->where('action', $action);
        }
        if ($from = $request->query('date_from')) {
            $query->whereDate('created_at', '>=', $from);
        }
        if ($to = $request->query('date_to')) {
            $query->whereDate('created_at', '<=', $to);
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $like = '%' . addcslashes($search, '\\%_') . '%';
            $query->where(function ($q) use ($like) {
                $q->where('action', 'like', $like)
                    ->orWhere('details', 'like', $like)
                    ->orWhereHas('admin', fn ($a) => $a->where('name', 'like', $like));
            });
        }

        return $query->orderByDesc('created_at')->orderByDesc('id');
    }

    // Reward Points Configuration
    public function getRewardConfig(RewardConfigService $rewardConfig): JsonResponse
    {
        return response()->json(['success' => true, 'config' => $rewardConfig->load()]);
    }

    public function updateRewardConfig(Request $request, RewardConfigService $rewardConfig): JsonResponse
    {
        $request->validate([
            'plastic'  => 'required|integer|min:0|max:9999',
            'aluminum' => 'required|integer|min:0|max:9999',
            'glass'    => 'required|integer|min:0|max:9999',
            'paper'    => 'required|integer|min:0|max:9999',
        ]);

        $config = $request->only(['plastic', 'aluminum', 'glass', 'paper']);
        $config = $this->saveSettings($request, $rewardConfig, ['reward_config'], $config,
            'update_reward_config', 'Updated reward points configuration', 'rewardConfigChanges');

        return response()->json(['success' => true, 'config' => $config]);
    }

    public function getCashOutSettings(CashOutSettings $settings): JsonResponse
    {
        return response()->json(['success' => true, 'settings' => $settings->get()]);
    }

    public function updateCashOutSettings(Request $request, CashOutSettings $settings): JsonResponse
    {
        $saved = $settings->save($request->all(), $request->user());

        return response()->json(['success' => true, 'settings' => $saved]);
    }

    public function getCashRedeemSettings(CashOutSettings $settings): JsonResponse
    {
        return $this->getCashOutSettings($settings);
    }

    public function updateCashRedeemSettings(Request $request, CashOutSettings $settings): JsonResponse
    {
        return DB::transaction(function () use ($request, $settings) {
            $response = $this->updateCashOutSettings($request, $settings);
            // Preserve the legacy audit action for existing consumers of the alias.
            $this->log($request->user(), 'update_cash_redeem_settings', 'system', 0, 'Updated cash redeem settings', [], ['cashSettings', []]);

            return $response;
        });
    }

    public function platformSettings(PlatformSettingsService $settings): JsonResponse
    {
        return response()->json(['success' => true, 'settings' => $settings->load()]);
    }

    public function updatePlatformSettings(Request $request, PlatformSettingsService $settings): JsonResponse
    {
        $validated = $request->validate([
            'composter_points_per_kg' => 'required|integer|between:1,1000',
            'composter_kg_co2_per_kg' => 'sometimes|numeric|between:0.01,5',
        ]);

        $this->saveSettings($request, $settings, ['carbon_factors', 'platform_settings'], $validated,
            'update_platform_settings', 'Updated composter settings', 'platformSettingsChanges');

        return $this->platformSettings($settings);
    }

    public function getCompactorSettings(CompactorSettingsService $settings): JsonResponse
    {
        return response()->json(['success' => true, 'settings' => $settings->load()]);
    }

    public function updateCompactorSettings(Request $request, CompactorSettingsService $settings): JsonResponse
    {
        $rule = 'required|integer|min:' . CompactorSettingsService::MIN . '|max:' . CompactorSettingsService::MAX;
        $pointsRule = 'sometimes|integer|min:' . CompactorSettingsService::POINTS_MIN . '|max:' . CompactorSettingsService::POINTS_MAX;
        $validated = $request->validate([
            'plastic' => $rule, 'aluminum' => $rule,
            'points_plastic' => $pointsRule, 'points_aluminum' => $pointsRule,
        ]);

        $saved = $this->saveSettings($request, $settings, ['compactor_settings'], $validated,
            'update_compactor_settings', 'Updated compactor settings', 'compactorSettingsChanges');

        return response()->json(['success' => true, 'settings' => $saved]);
    }

    public function getCarbonFactors(CarbonFactorService $factors): JsonResponse
    {
        return response()->json(['success' => true, 'factors' => $factors->load(), 'sources' => CarbonService::sources()]);
    }

    public function updateCarbonFactors(Request $request, CarbonFactorService $factors): JsonResponse
    {
        $validated = $request->validate([
            'aluminum' => 'required|numeric|min:0|max:5',
            'plastic' => 'required|numeric|min:0|max:5',
            'paper' => 'required|numeric|min:0|max:5',
            'glass' => 'required|numeric|min:0|max:5',
            'food_waste' => 'required|numeric|min:0.01|max:5',
        ]);
        $this->saveSettings($request, $factors, ['carbon_factors'], $validated,
            'update_carbon_factors', 'Updated carbon factors', 'carbonFactors');

        return $this->getCarbonFactors($factors);
    }

    /** Persist a changed setting and its before/after audit in one transaction. */
    private function saveSettings(Request $request, object $settings, array $keys, array $values,
        string $action, string $message, string $messageKey): array
    {
        $carbon = app(CarbonFactorService::class);
        try {
            return DB::transaction(function () use ($request, $settings, $keys, $values, $action, $message, $messageKey, $carbon) {
                // Initialize missing rows, then lock in a consistent order before
                // reading the values that will appear in the audit.
                $settings->load();
                AppSetting::query()->whereIn('key', $keys)->orderBy('key')->lockForUpdate()->get();
                $carbon->forget();
                $old = $settings->load();
                $candidate = array_replace($old, $values);
                // Laravel accepts numeric strings. Equivalent scalar values are a no-op.
                $changed = array_filter($candidate, fn ($value, $key) => !array_key_exists($key, $old)
                    || !$this->sameSettingValue($old[$key], $value), ARRAY_FILTER_USE_BOTH);
                if ($changed === []) {
                    return $old;
                }
                $settings->save($candidate);
                $saved = $settings->load();
                $changes = [];
                foreach ($saved as $key => $value) {
                    if (!array_key_exists($key, $old) || !$this->sameSettingValue($old[$key], $value)) {
                        $previous = array_key_exists($key, $old) ? $old[$key] : 'unset';
                        if ($previous === null || is_bool($previous)) {
                            $previous = json_encode($previous);
                        }
                        $changes[] = "$key: $previous → $value";
                    }
                }
                $params = array_merge($saved, ['old' => $old, 'new' => $saved, 'changes' => implode('; ', $changes)]);
                $this->log($request->user(), $action, 'system', 0, $message . ': ' . $params['changes'],
                    ['old' => $old, 'new' => $saved], [$messageKey, $params]);
                return $saved;
            }, 3);
        } finally {
            // Also discard values read inside a transaction that was rolled back.
            $carbon->forget();
        }
    }

    private function sameSettingValue(mixed $old, mixed $new): bool
    {
        return is_numeric($old) && is_numeric($new)
            ? (float) $old === (float) $new
            : $old === $new;
    }

    public function rewardItems(Request $request): JsonResponse
    {
        $items = RewardItem::with('rewardCategory')->latest()->paginate($this->resolvePerPage($request));
        return response()->json(['success' => true, 'reward_items' => $items]);
    }

    // Optional English / Indonesian versions of a reward card written in Malay.
    private const REWARD_TRANSLATION_RULES = [
        'name_en'        => 'nullable|string|max:150',
        'name_id'        => 'nullable|string|max:150',
        'description_en' => 'nullable|string',
        'description_id' => 'nullable|string',
        'category_en'    => 'nullable|string|max:50',
        'category_id'    => 'nullable|string|max:50',
    ];

    private function rewardCategoryFields(array $fields): array
    {
        if (!array_key_exists('reward_category_id', $fields)) return $fields;
        if ($fields['reward_category_id'] === null) {
            return array_replace($fields, ['category' => null, 'category_en' => null, 'category_id' => null]);
        }
        // The category cannot disappear between validation and item persistence.
        abort_unless(\App\Models\RewardCategory::whereKey($fields['reward_category_id'])->lockForUpdate()->first(), 422);
        unset($fields['category'], $fields['category_en'], $fields['category_id']);
        return $fields;
    }

    public function createRewardItem(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'         => 'required|string|max:150',
            'description'  => 'nullable|string',
            'category'     => 'nullable|string|max:50',
            'reward_category_id' => 'nullable|integer|exists:reward_categories,id',
            ...self::REWARD_TRANSLATION_RULES,
            'points_cost'  => 'required|integer|min:1',
            'stock'        => 'nullable|integer|min:0',
            'valid_from'   => 'nullable|date',
            'valid_until'  => 'nullable|date|after_or_equal:valid_from',
            'is_active'    => 'nullable|boolean',
            'image'        => 'nullable|file|image|mimes:jpg,jpeg,png|max:5120',
        ]);

        $item = DB::transaction(function () use ($request, $validated) {
            \App\Services\RewardCategories::lockWrites();
            $actor = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->isAdminRole() && $actor->account_status !== 'suspended', 403);
            $validated = $this->rewardCategoryFields($validated);
            return RewardItem::create([
                'name'        => $validated['name'],
                'description' => $validated['description'] ?? null,
                'category'    => $validated['category'] ?? null,
                'reward_category_id' => $validated['reward_category_id'] ?? null,
                ...array_intersect_key($validated, self::REWARD_TRANSLATION_RULES),
                'points_cost' => $validated['points_cost'],
                'stock'       => $validated['stock'] ?? null,
                'valid_from'  => $validated['valid_from'] ?? null,
                'valid_until' => $validated['valid_until'] ?? null,
                'is_active'   => $request->boolean('is_active', true),
            ]);
        }, 3);
        if ($request->hasFile('image')) {
            $item->storeImage($request->file('image'));
        }

        $this->log($request->user(), 'create_reward_item', 'reward_item', $item->id, "Created reward item: {$item->name}", [], ['createReward', ['name' => $item->name]]);
        return response()->json(['success' => true, 'reward_item' => $item], 201);
    }

    public function updateRewardItem(Request $request, int $id): JsonResponse
    {
        $item = RewardItem::find($id);
        if (!$item) return response()->json(['success' => false, 'message' => __('messages.reward_item_not_found')], 404);

        $validated = $request->validate([
            'name'         => 'sometimes|required|string|max:150',
            'description'  => 'nullable|string',
            'category'     => 'nullable|string|max:50',
            'reward_category_id' => 'nullable|integer|exists:reward_categories,id',
            ...self::REWARD_TRANSLATION_RULES,
            'points_cost'  => 'sometimes|required|integer|min:1',
            'stock'        => 'nullable|integer|min:0',
            'valid_from'   => 'nullable|date',
            'valid_until'  => 'nullable|date|after_or_equal:valid_from',
            'is_active'    => 'nullable|boolean',
            'image'        => 'nullable|file|image|mimes:jpg,jpeg,png|max:5120',
        ]);

        unset($validated['image']);

        if ($request->has('is_active')) {
            $validated['is_active'] = $request->boolean('is_active');
        }

        $item = DB::transaction(function () use ($request, $validated, $id) {
            \App\Services\RewardCategories::lockWrites();
            $actor = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->isAdminRole() && $actor->account_status !== 'suspended', 403);
            $validated = $this->rewardCategoryFields($validated);
            $item = RewardItem::whereKey($id)->lockForUpdate()->firstOrFail();
            $item->update($validated);
            return $item;
        }, 3);

        // After the field update, so a failed validate() above never touches
        // the still-in-use image.
        if ($request->hasFile('image')) {
            $item->storeImage($request->file('image'));
        }
        $this->log($request->user(), 'update_reward_item', 'reward_item', $id, "Updated reward item: {$item->name}", [], ['updateReward', ['name' => $item->name]]);
        return response()->json(['success' => true, 'reward_item' => $item->fresh()]);
    }

    public function deleteRewardItem(Request $request, int $id): JsonResponse
    {
        $item = RewardItem::find($id);
        if (!$item) return response()->json(['success' => false, 'message' => __('messages.reward_item_not_found')], 404);

        $this->log($request->user(), 'delete_reward_item', 'reward_item', $id, "Deleted reward item: {$item->name}", [], ['deleteReward', ['name' => $item->name]]);
        if ($item->image_path) {
            Storage::disk('public')->delete($item->image_path);
        }
        $item->delete();
        return response()->json(['success' => true, 'message' => __('messages.reward_item_deleted')]);
    }

    public function exportRedemptions(Request $request, AdminTableExport $export)
    {
        $scope = $this->voucherScope($request);
        $status = $this->voucherStatusFilter($request);
        $at = VoucherPolicy::now();
        $query = RewardRedemption::with('user');
        ReportingScope::applyClass($query, 'reward_redemptions', $scope);
        VoucherPolicy::applyStatus($query, $status, $at);
        $redemptions = $query->orderByDesc('created_at')->get();
        $this->log($request->user(), 'export_csv', 'reward_redemptions', 0, "Exported {$redemptions->count()} redemptions (Excel)", [], ['exportRedemptions', ['n' => $redemptions->count()]]);

        $filters = [__('messages.voucher_scope') => __('messages.reporting_scope_' . $scope)];
        if ($status !== 'all') $filters['Voucher status'] = self::VOUCHER_STATUS_LABELS[$status];
        return $export->download('Redemption history', 'rvm_redemptions', $filters,
            ['Date', 'User', 'User ID', 'Reward', 'Points spent', 'Cash (RM)', 'E-wallet', 'E-wallet account', 'Voucher code', 'Voucher used', __('messages.voucher_fulfilment'), 'Voucher status', 'Valid until (MYT)'],
            $redemptions->map(fn ($r) => [
                $r->created_at?->format('Y-m-d H:i'), $r->user?->name ?? $r->user_name_snapshot, $this->displayUserId($r->user),
                $r->reward_name, (int) $r->points_spent, $r->cash_amount_rm,
                $r->ewallet_provider, $this->maskedCashAccount($r), $r->voucher_code,
                $r->used_at?->format('Y-m-d H:i') ?? 'Not yet',
                $scope === 'demo' ? __($r->isCashOut() ? 'messages.cash_out_demo_notice' : 'messages.voucher_demo_notice') : null,
                ...$this->voucherValidityCells($r, $at),
            ]));
    }

    private const VOUCHER_STATUS_LABELS = ['valid' => 'Valid', 'used' => 'Used', 'expired' => 'Expired',
        'simulated' => 'Simulated', 'simulated_used' => 'Simulated, used', 'simulated_expired' => 'Simulated, expired',
        'unavailable' => 'Unavailable'];

    /** [status, deadline in MYT]; cash-outs have neither. */
    private function voucherValidityCells(RewardRedemption $r, \Carbon\Carbon $at): array
    {
        if ($r->isCashOut() || !$r->voucher_code) return ['N/A', 'N/A'];
        return [self::VOUCHER_STATUS_LABELS[VoucherPolicy::status($r, $at)['status']],
            $r->expires_at?->setTimezone('Asia/Kuala_Lumpur')->format('Y-m-d H:i') ?? 'No expiry date'];
    }

    private function voucherStatusFilter(Request $request): string
    {
        return $request->validate(['status' => ['sometimes', 'string', \Illuminate\Validation\Rule::in(VoucherPolicy::STATUSES)]])['status'] ?? 'all';
    }

    public function redemptions(Request $request): JsonResponse
    {
        $scope = $this->voucherScope($request);
        $status = $this->voucherStatusFilter($request);
        $query = RewardRedemption::with('user', 'rewardItem:id,name_en,name_id')->whereNull('ewallet_provider');
        ReportingScope::applyClass($query, 'reward_redemptions', $scope);
        // Same classification and clock as each row's status, before pagination.
        VoucherPolicy::applyStatus($query, $status, VoucherPolicy::now());
        $redemptions = $query
            ->orderByDesc('created_at')
            ->paginate($this->resolvePerPage($request))->withQueryString()
            ->through(fn (RewardRedemption $row) => RewardController::formatRedemption($row));

        return response()->json(['success' => true, 'redemptions' => $redemptions]);
    }

    private function voucherScope(Request $request): string
    {
        return $this->dataScope($request);
    }

    private function maskedCashAccount(RewardRedemption $r): ?string
    {
        if (!$r->isCashOut()) return $r->ewallet_account;
        try {
            return PayoutDestination::fromInput($r->destination_type ?? 'ewallet', $r->bank_code ?? $r->ewallet_provider, (string) $r->ewallet_account)->masked();
        } catch (\InvalidArgumentException) {
            return '•••• ' . mb_substr((string) $r->ewallet_account, -4);
        }
    }

    // Marks a voucher as handed over, so the same QR can't be used twice.
    public function useVoucher(Request $request, string $code): JsonResponse
    {
        return DB::transaction(function () use ($request, $code) {
            \App\Support\OpsPause::assertOpen();
            $scope = $request->validate(['scope' => 'sometimes|in:real,demo'])['scope'] ?? null;
            // Read identity only, then lock/recheck actor and owner together before
            // the redemption. The operations barrier prevents concurrent admissions.
            $identity = RewardRedemption::whereNull('ewallet_provider')->where('voucher_code', strtoupper($code))->first();
            if (!$identity) {
                return response()->json(['success' => false, 'message' => __('messages.voucher_not_found')], 404);
            }
            $users = User::whereKey(array_filter([$request->user()->id, $identity->user_id]))
                ->orderBy('id')->lockForUpdate()->get();
            $actor = $users->firstWhere('id', $request->user()->id);
            if (!$actor || !$actor->isAdminRole() || $actor->account_status === 'suspended') {
                return response()->json(['success' => false, 'message' => __('messages.admin_required')], 403);
            }
            $redemption = RewardRedemption::with('user:id,name')
                ->whereNull('ewallet_provider')
                ->where('voucher_code', strtoupper($code))
                ->lockForUpdate()
                ->first();

            if (!$redemption) {
                return response()->json(['success' => false, 'message' => __('messages.voucher_not_found')], 404);
            }
            $simulated = RecordClass::simulatable($redemption);
            if ((!$simulated && !RecordClass::payable($redemption))
                || ($scope === 'real' && $simulated) || ($scope === 'demo' && !$simulated)) {
                return response()->json(['success' => false, 'code' => 'not_payable',
                    'message' => __('messages.voucher_not_fulfillable')], 409);
            }
            if ($redemption->used_at) {
                return response()->json([
                    'success' => false,
                    'message' => __('messages.voucher_already_used'),
                    'voucher' => RewardController::formatVoucher($redemption),
                ], 409);
            }

            // Time is sampled AFTER the actor/owner/voucher lock waits.
            $at = VoucherPolicy::now();
            if (VoucherPolicy::isExpired($redemption, $at)) {
                return response()->json(['success' => false, 'code' => 'voucher_expired',
                    'message' => __('messages.voucher_expired'),
                    'voucher' => RewardController::formatVoucher($redemption)], 409);
            }

            $redemption->update(['used_at' => $at, 'used_by' => $actor->id]);
            if ($simulated) {
                $this->log($actor, 'use_simulated_voucher', 'reward_redemption', $redemption->id,
                    __('messages.voucher_demo_used'),
                    ['voucher_code' => $redemption->voucher_code, 'is_demo' => true, 'fulfillable' => false]);
            } else {
                $this->log($actor, 'use_voucher', 'reward_redemption', $redemption->id, "Marked voucher {$redemption->voucher_code} as used", [], ['useVoucher', ['code' => $redemption->voucher_code]]);
            }

            return response()->json(['success' => true, 'voucher' => RewardController::formatVoucher($redemption),
                'message' => $simulated ? __('messages.voucher_demo_used') : __('messages.voucher_used')]);
        });
    }

    // Notify that a physical collection has been requested for full bins —
    // deliberately does NOT touch bin levels. A bin isn't actually empty just
    // because someone was asked to come empty it. The selected reset endpoint
    // confirms emptying; alert acknowledgement changes only the episode.
    public function requestBinCollection(Request $request): JsonResponse
    {
        $machines = RvmMachine::rvmOnly()->where('is_demo', false)->where(fn ($query) => $query->where('aluminum_level', '>=', 90)
            ->orWhere('plastic_level', '>=', 90)
            ->orWhere('glass_level', '>=', 90)
            ->orWhere('paper_level', '>=', 90))
            ->get();

        if ($machines->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => __('messages.no_bins_full'),
                'affected' => 0,
            ], 422);
        }

        $this->log($request->user(), 'request_bin_collection', 'system', 0, "Collection requested for {$machines->count()} machine(s)", [], ['binCollection', ['n' => $machines->count()]]);

        // Best-effort — a flaky mail provider shouldn't block the admin's request
        // from being logged and acknowledged, since that's this endpoint's real
        // job; the audit-log entry above is the source of truth either way.
        $notificationEmail = config('services.pbt.notification_email');
        if ($machines->isNotEmpty() && $notificationEmail) {
            try {
                Mail::to($notificationEmail)->send(new BinCollectionRequested($machines));
            } catch (\Throwable $e) {
                Log::warning('Bin collection notification email failed to send', ['error' => $e->getMessage()]);
            }
        }

        return response()->json(['success' => true, 'message' => __('messages.bin_collection_sent'), 'affected' => $machines->count()]);
    }

    // 7-day daily collection trend + category breakdown + today overview
    public function chartData(Request $request): JsonResponse
    {
        $scope = $this->dataScope($request);
        $data = Cache::remember("admin:dashboard:chart-data:{$scope}:v2", self::CACHE_TTL_SECONDS, fn () => $this->computeChartData($scope));

        return response()->json(array_merge(['success' => true], $data));
    }

    private function computeChartData(string $scope = 'real'): array
    {
        $days   = collect(range(6, 0))->map(fn($i) => now()->subDays($i)->format('Y-m-d'));
        $labels = $days->map(fn($d) => \Carbon\Carbon::parse($d)->format('D'))->values();

        $materials = ['plastic', 'aluminum', 'paper', 'glass'];

        $raw = ReportingScope::transactions(Transaction::query(), $scope)->where('is_valid', 1)
            ->where('created_at', '>=', now()->subDays(6)->startOfDay())
            ->selectRaw('DATE(created_at) as day, material_selected, COUNT(*) as count')
            ->groupBy('day', 'material_selected')
            ->get()
            ->groupBy('day');

        $datasets = [];
        foreach ($materials as $mat) {
            $datasets[$mat] = $days->map(fn($d) =>
                round(($raw->get($d)?->firstWhere('material_selected', $mat)?->count ?? 0) * \App\Services\CarbonService::forMaterial($mat), 3)
            )->values();
        }

        // Category breakdown totals (kg CO2e saved, all-time, per material)
        $breakdownCounts = ReportingScope::transactions(Transaction::query(), $scope)->where('is_valid', 1)
            ->selectRaw('material_selected, COUNT(*) as count')
            ->groupBy('material_selected')
            ->pluck('count', 'material_selected');

        // Today vs yesterday counts
        $today     = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();

        $todayCounts = ReportingScope::transactions(Transaction::query(), $scope)->where('is_valid', 1)
            ->whereDate('created_at', $today)
            ->selectRaw('material_selected, COUNT(*) as cnt')
            ->groupBy('material_selected')
            ->pluck('cnt', 'material_selected');

        $yesterdayCounts = ReportingScope::transactions(Transaction::query(), $scope)->where('is_valid', 1)
            ->whereDate('created_at', $yesterday)
            ->selectRaw('material_selected, COUNT(*) as cnt')
            ->groupBy('material_selected')
            ->pluck('cnt', 'material_selected');

        $overview = [];
        foreach ($materials as $mat) {
            $t = (int) ($todayCounts[$mat]     ?? 0);
            $y = (int) ($yesterdayCounts[$mat] ?? 0);
            $pct = $y > 0 ? round((($t - $y) / $y) * 100, 1) : ($t > 0 ? 100 : 0);
            $overview[$mat] = ['today' => $t, 'yesterday' => $y, 'pct' => $pct];
        }

        return [
            'labels'    => $labels,
            'datasets'  => $datasets,
            'breakdown' => [
                'plastic'  => round(($breakdownCounts['plastic']  ?? 0) * \App\Services\CarbonService::forMaterial('plastic'), 3),
                'aluminum' => round(($breakdownCounts['aluminum'] ?? 0) * \App\Services\CarbonService::forMaterial('aluminum'), 3),
                'paper'    => round(($breakdownCounts['paper']    ?? 0) * \App\Services\CarbonService::forMaterial('paper'), 3),
                'glass'    => round(($breakdownCounts['glass']    ?? 0) * \App\Services\CarbonService::forMaterial('glass'), 3),
            ],
            'overview'  => $overview,
        ];
    }

    // Export a formal report (header, per-machine summary, transaction
    // details — see FormalReportService) as an Excel workbook, optionally
    // filtered to a date range. Shares its report-building logic with
    // emailExcelReport() below so both always produce identical reports.
    public function exportExcel(Request $request)
    {
        $dateFrom = $request->query('date_from');
        $dateTo = $request->query('date_to');

        $spreadsheet = (new FormalReportService())->build($dateFrom, $dateTo, $this->dataScope($request));
        $filename = 'rvm_report_' . now()->format('Y-m-d') . '.xlsx';
        $this->log($request->user(), 'export_csv', 'transactions', 0, "Exported formal report ({$dateFrom} to {$dateTo})", [], ['exportReport', ['from' => $dateFrom, 'to' => $dateTo]]);

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    // Builds the same formal report as exportExcel() but delivers it as an
    // email attachment instead of a browser download — for sending straight
    // to an external recipient (e.g. SWCorp) without a manual download/
    // re-upload step.
    public function emailExcelReport(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
            'data' => 'sometimes|in:real,demo,quarantine',
            'scope' => 'sometimes|in:real,demo,quarantine',
        ]);

        $dateFrom = $validated['date_from'] ?? null;
        $dateTo = $validated['date_to'] ?? null;

        $spreadsheet = (new FormalReportService())->build($dateFrom, $dateTo, $this->dataScope($request));
        $writer = new Xlsx($spreadsheet);

        ob_start();
        $writer->save('php://output');
        $xlsxContents = ob_get_clean();

        $filename = 'rvm_report_' . now()->format('Y-m-d') . '.xlsx';
        $periodLabel = ($dateFrom ?: 'earliest') . ' to ' . ($dateTo ?: 'latest');

        // Unlike requestBinCollection()'s best-effort notification (where the
        // logged request is the real deliverable), sending the report IS this
        // endpoint's entire job — a swallowed failure here would leave an
        // admin believing SWCorp received a report that never sent.
        try {
            Mail::to($validated['email'])->send(new FormalReportGenerated($periodLabel, $xlsxContents, $filename));
        } catch (\Throwable $e) {
            Log::warning('Formal report email failed to send', ['error' => $e->getMessage(), 'to' => $validated['email']]);
            return response()->json(['success' => false, 'message' => __('messages.report_email_failed')], 502);
        }

        $this->log($request->user(), 'email_formal_report', 'transactions', 0, "Emailed formal report ({$periodLabel}) to {$validated['email']}", [], ['emailReport', ['period' => $periodLabel, 'email' => $validated['email']]]);

        return response()->json(['success' => true, 'message' => __('messages.report_emailed', ['email' => $validated['email']])]);
    }

    // $i18n = [key, params]: lets the admin panel show the details in the
    // viewer's language (adminUi.auditMsg_<key>); 'message' keeps the English
    // text for exports and for older viewers.
    private function log(User $admin, string $action, string $targetType, int $targetId, string $details, array $extra = [], ?array $i18n = null): void
    {
        $i18nFields = $i18n ? ['message_key' => $i18n[0], 'params' => (object) $i18n[1]] : [];
        AdminLog::create([
            'admin_id'    => $admin->id,
            'action'      => $action,
            'target_type' => $targetType,
            'target_id'   => $targetId,
            'details'     => json_encode(array_merge(['message' => $details], $extra, $i18nFields)),
        ]);
    }
}
