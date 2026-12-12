<?php

namespace App\Http\Controllers;

use App\Models\PointsHistory;
use App\Models\RecyclingSession;
use App\Models\RewardRedemption;
use App\Models\Transaction;
use App\Models\CompactorBatch;
use App\Models\ComposterDeposit;
use App\Services\CarbonService;
use App\Services\UserImpactService;
use App\Services\CashOut\CashOutService;
use App\Services\CashOut\CashOutException;
use App\Support\AvatarIcon;
use App\Support\{MachineAudience, PointHistoryPresenter, ReportingScope};
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

class UserController extends Controller
{
    public function profile(Request $request): JsonResponse
    {
        $user = $request->user();
        return response()->json([
            'success' => true,
            'user'    => [
                'id'           => $user->id,
                'name'         => $user->name,
                'email'        => $user->email,
                'phone'        => $user->phone,
                'avatar_url'   => $user->avatar_url,
                'avatar_icon'  => $user->avatar_icon,
                'total_points' => $user->total_points,
                'role'         => $user->effectiveRole(),
                'demo_total_points' => $user->demo_total_points,
                'must_change_password' => (bool) $user->must_change_password,
                'is_verified'  => $user->is_verified,
                'preferred_language' => $user->preferred_language,
                'created_at'   => $user->created_at,
                'has_password' => !empty($user->password_hash),
            ],
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        if ($request->attributes->get('via_kiosk_token')) {
            return response()->json(['success' => false, 'message' => __('messages.profile_own_account_only')], 403);
        }
        $user = $request->user();
        $request->validate([
            'name'     => 'sometimes|string|max:100',
            'preferred_language' => 'sometimes|in:en,my,id,zh-Hans,ta',
            'theme_preference'   => 'sometimes|in:dark,light',
            // null = back to the initial-letter avatar
            'avatar_icon'        => ['sometimes', 'nullable', 'string', 'regex:' . AvatarIcon::pattern()],
        ]);

        $data = $request->only(['name', 'preferred_language', 'theme_preference']);
        if ($request->exists('avatar_icon')) {
            $data['avatar_icon'] = $request->input('avatar_icon');
        }
        // #6: a password never changes here (no current-password check); only updatePassword() does.

        $user->update($data);
        return response()->json(['success' => true, 'user' => $user]);
    }

    // Separate from updateProfile()'s own password support: this one requires
    // the current password (updateProfile changes it on trust alone, fine for
    // "edit my profile" but not what a dedicated "Change Password" form should
    // do) and matches the field names FrontEnd/src/views/UserSettingsView.vue
    // already sends (current_password/new_password/new_password_confirmation).
    public function supportContact(\App\Services\SettingsStore $settings): JsonResponse
    {
        $stored = $settings->get('support_contact', []);
        $contact = [];
        foreach (['email', 'phone'] as $key) {
            $value = $stored[$key] ?? null;
            if (is_string($value) && trim($value) !== '') $contact[$key] = trim($value);
        }
        return response()->json(['success' => true, 'contact' => $contact ?: null]);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        // #6: a kiosk grant proves "near the machine after a scan", not the account holder; it is
        // refused even when a bearer token is sent too (KioskAuthMiddleware resolves the kiosk user).
        if ($request->attributes->get('via_kiosk_token')) {
            return response()->json(['success' => false, 'message' => __('messages.password_change_own_device_only')], 403);
        }
        $request->validate([
            'current_password' => 'required|string',
            'new_password'      => 'required|string|min:8|confirmed',
        ]);

        $user = $request->user();
        // A Google-only account (no password_hash yet) can never satisfy a
        // "current password" check — Hash::check() against null would throw.
        if (!$user->password_hash || !Hash::check($request->current_password, $user->password_hash)) {
            return response()->json(['success' => false, 'message' => __('messages.current_password_incorrect')], 422);
        }

        if (Hash::check($request->new_password, $user->password_hash)) {
            return response()->json(['success' => false, 'code' => 'password_same_as_current',
                'message' => __('messages.password_same_as_current')], 422);
        }
        $user->forceFill(['password_hash' => Hash::make($request->new_password), 'must_change_password' => false])->save();
        // A new password ends every other device's session (OWASP: invalidate sessions on
        // credential change); the device that changed it stays signed in.
        // Only a stored token row can be kept; any other credential (e.g. TransientToken) keeps none.
        $current = $user->currentAccessToken();
        $keepId = $current instanceof PersonalAccessToken ? $current->getKey() : null;
        $user->tokens()->when($keepId, fn ($q, $id) => $q->whereKeyNot($id))->delete();
        return response()->json(['success' => true, 'message' => __('messages.password_updated')]);
    }

    // The frontend's "Danger Zone" delete-account confirmation already calls
    // this with no body (just the bearer token) — no extra password re-entry
    // step exists in that UI, so none is required here either. Active cash-outs
    // prevent deletion; settled payout rows survive with their recipient snapshots.
    public function deleteAccount(Request $request): JsonResponse
    {
        if ($request->attributes->get('via_kiosk_token')) {
            return response()->json(['success' => false, 'message' => __('messages.account_delete_own_account_only')], 403);
        }
        try {
            app(CashOutService::class)->deleteUser($request->user());
        } catch (CashOutException $e) {
            return response()->json(array_merge(['success' => false, 'code' => $e->errorCode, 'message' => $e->getMessage()], $e->payload), $e->httpStatus);
        }
        return response()->json(['success' => true, 'message' => __('messages.account_deleted')]);
    }

    public function pointsHistory(Request $request): JsonResponse
    {
        $platform = \App\Support\PlatformRequest::wants($request);
        $userId = $request->user()->id;
        if ($request->user()->isDemo()) {
            $history = \App\Models\DemoPointsHistory::where('user_id', $userId)
                ->when(!$platform, fn ($q) => $q->whereNotIn('source_kind', ['compactor', 'composter']))
                ->orderByDesc('created_at')->orderByDesc('id')->paginate(20)->withQueryString();
            $reasons = PointHistoryPresenter::reasons($request->user(), 'demo', 'demo_points_history', $history->getCollection()->pluck('id'));
            $history->getCollection()->transform(function ($entry) use ($reasons) {
                $entry->setAttribute('is_demo', true);
                $entry->setAttribute('description', __('messages.history_demo_points'));
                if (in_array($entry->source_kind, ['compactor', 'composter'], true)) {
                    $entry->setAttribute('source', $entry->source_kind);
                    $source = $entry->source_kind === 'compactor'
                        ? CompactorBatch::find($entry->source_id) : ComposterDeposit::find($entry->source_id);
                    $entry->setAttribute('description', $entry->source_kind === 'compactor'
                        ? __('messages.history_compactor', ['n' => ($source?->plastic_count ?? 0) + ($source?->aluminum_count ?? 0)])
                        : __('messages.history_composter', ['kg' => (float) ($source?->weight_kg ?? 0)]));
                }
                return array_replace($entry->toArray(), PointHistoryPresenter::numbers($entry), ['public_reason' => $reasons[$entry->id] ?? null]);
            });
            return response()->json(['success' => true, 'history' => $history]);
        }
        $history = ReportingScope::realPoints(PointsHistory::with('transaction')->where('user_id', $userId), $platform)
            ->orderByDesc('created_at')
            ->orderByDesc('id') // same-second rows: newest first (BUG-001)
            ->paginate(20);

        // Built fresh in the current request's locale rather than read from
        // the stored `description` column — that column is written once, in
        // whatever language was active at transaction time, and would stay
        // frozen in that language forever otherwise (e.g. a user who
        // recycles today and switches language tomorrow would see old
        // entries stuck in the old language).
        $batchCounts = collect();
        $depositWeights = collect();
        if ($platform) {
            $history->appends(['platform' => 1]);
            $entries = $history->getCollection();
            $batchCounts = CompactorBatch::where('user_id', $userId)
                ->whereIn('id', $entries->where('source', 'compactor')->pluck('source_id'))
                ->selectRaw('id, plastic_count + aluminum_count AS total')->pluck('total', 'id');
            $depositWeights = ComposterDeposit::where('user_id', $userId)
                ->whereIn('id', $entries->where('source', 'composter')->pluck('source_id'))
                ->pluck('weight_kg', 'id');
        }

        $reasons = PointHistoryPresenter::reasons($request->user(), 'real', 'points_history', $history->getCollection()->pluck('id'));
        $history->getCollection()->transform(function (PointsHistory $entry) use ($batchCounts, $depositWeights, $reasons) {
            $entry->description = match ($entry->source) {
                'compactor' => __('messages.history_compactor', ['n' => $batchCounts[$entry->source_id] ?? 0]),
                'composter' => __('messages.history_composter', ['kg' => (float) ($depositWeights[$entry->source_id] ?? 0)]),
                default => $this->describeHistoryEntry($entry),
            };
            if ($entry->source !== null) {
                $entry->makeVisible('source');
            }
            $entry->setAttribute('is_demo', false);

            return array_replace($entry->toArray(), PointHistoryPresenter::numbers($entry), ['public_reason' => $reasons[$entry->id] ?? null]);
        });

        return response()->json(['success' => true, 'history' => $history]);
    }

    public function describeHistoryEntry(PointsHistory $entry): string
    {
        $t = $entry->transaction;
        if ($entry->type === 'earned' && $entry->source === null) {
            $material = $t?->material_selected;
            if (!$t && preg_match('/^(?:Recycled\s+[\d.]+\s*g\s+of|Mengitar semula\s+[\d.]+\s*g|Mendaur ulang\s+[\d.]+\s*g)\s+(.+)$/iu', $entry->description ?? '', $match)) {
                $legacy = mb_strtolower(trim($match[1]));
                $material = match ($legacy) {
                    'plastic', 'plastik' => 'plastic', 'aluminum', 'aluminium' => 'aluminum',
                    'paper', 'kertas' => 'paper', 'glass', 'kaca' => 'glass', default => 'unknown',
                };
            }
            if ($t || $material !== null) {
                if (!in_array($material, ['plastic', 'aluminum', 'paper', 'glass'], true)) $material = 'unknown';
                return __('messages.recycled_item', ['material' => __('messages.materials.'.$material)]);
            }
        }
        if (!$t) return $entry->description ?? '';

        return __('messages.invalid_item', [
            'selected' => __('messages.materials.' . $t->material_selected),
            'detected' => __('messages.materials.' . ($t->ai_detected_type ?? 'unknown')),
        ]);
    }

    /**
     * The numbers on the Account page summary card: lifetime items and CO2,
     * this month's points in and out, and vouchers not used yet.
     */
    public function accountSummary(Request $request, UserImpactService $impact): JsonResponse
    {
        $user = $request->user();
        $monthStart = now()->startOfMonth();
        $platform = \App\Support\PlatformRequest::wants($request);
        $totals = $impact->summaryFor($user, $platform);

        $scope = $user->isDemo() ? 'demo' : 'real';
        $ledger = $user->isDemo() ? \App\Models\DemoPointsHistory::query()
                ->when(!$platform, fn ($q) => $q->whereNotIn('source_kind', ['compactor', 'composter']))
            : ReportingScope::realPoints(PointsHistory::query(), $platform);
        $month = $ledger->where('user_id', $user->id)->where('created_at', '>=', $monthStart)
            ->selectRaw('COALESCE(SUM(CASE WHEN points_change > 0 THEN points_change ELSE 0 END), 0) AS earned,
                         COALESCE(SUM(CASE WHEN points_change < 0 THEN -points_change ELSE 0 END), 0) AS redeemed')
            ->first();

        return response()->json([
            'success' => true,
            'summary' => [
                'total_points'        => $user->isDemo() ? null : (int) $user->total_points,
                'currency' => $scope,
                'display_points' => \App\Support\PointNumbers::json($user->isDemo() ? $user->demo_total_points : $user->total_points),
                'rm_label' => $user->isDemo() ? __('messages.reporting_simulated_rm') : 'RM',
                'impact_label' => $user->isDemo() ? 'estimated' : 'actual',
                'items_recycled'      => $totals['items'],
                'carbon_saved_kg'     => $platform ? $totals['carbon'] : round($totals['carbon'], 2),
                'earned_this_month'   => (int) $month->earned,
                'redeemed_this_month' => (int) $month->redeemed,
                'active_vouchers'     => \App\Support\VoucherPolicy::applyActive(ReportingScope::redemptions(RewardRedemption::query(), $scope)
                    ->where('user_id', $user->id), \App\Support\VoucherPolicy::now())->count(),
            ],
        ]);
    }

    public function sessions(Request $request): JsonResponse
    {
        $sessions = ReportingScope::sessions(RecyclingSession::with('machine'), $request->user()->isDemo() ? 'demo' : 'real')
            ->where('user_id', $request->user()->id)
            ->orderByDesc('started_at')
            ->paginate(10);

        return response()->json(['success' => true, 'sessions' => $sessions]);
    }

    /**
     * The user's newest in-progress session with its items, for the phone's
     * "Session in progress" card (polled). Items are oldest first.
     */
    public function activeSession(Request $request): JsonResponse
    {
        $session = MachineAudience::sessions(RecyclingSession::with('machine'), $request)
            ->where('user_id', $request->user()->id)
            ->where('status', 'active')
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->first();

        if (!$session) {
            return response()->json(['success' => true, 'session' => null]);
        }

        $items = Transaction::where('session_id', $session->id)
            ->orderBy('created_at')->orderBy('id')->get()
            ->map(fn (Transaction $t) => [
                'id'                => $t->id,
                'material_selected' => $t->material_selected,
                'ai_detected_type'  => $t->ai_detected_type,
                'ai_confidence'     => $t->ai_confidence,
                'is_valid'          => (bool) $t->is_valid,
                'points_earned'     => (int) $t->points_earned,
                'carbon_saved'      => $t->is_valid ? CarbonService::forMaterial($t->material_selected) : 0.0,
                'created_at'        => $t->created_at?->toIso8601String(),
            ])->values();

        $machine = $session->machine;

        return response()->json([
            'success' => true,
            'session' => [
                'session_code'   => $session->session_code,
                'status'         => $session->status,
                'started_at'     => $session->started_at,
                'points_earned'  => $session->points_earned,
                'total_items'    => $session->total_items,
                'carbon_saved'   => $items->sum('carbon_saved'),
                'current_points' => $request->user()->total_points,
                'is_demo'        => (bool) $session->is_demo,
                'machine'        => [
                    'id'       => $machine?->id,
                    'name'     => $machine?->name,
                    'location' => $machine?->location_name,
                    'is_demo'  => (bool) $machine?->is_demo,
                ],
                'items'          => $items,
            ],
        ]);
    }
}
