<?php
// BackEnd/app/Http/Controllers/RewardController.php
namespace App\Http\Controllers;

use App\Models\PointsHistory;
use App\Models\RewardItem;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Services\CashRedeemSettingsService;
use App\Services\DemoWallet;
use App\Support\DemoRoleFlag;
use App\Support\RecordClass;
use App\Support\ReportingScope;
use App\Support\VoucherPolicy;
use App\Support\HistoryDateBounds;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

class RewardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $items = RewardItem::with('rewardCategory')->where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('valid_until')->orWhere('valid_until', '>=', now());
            })
            ->orderBy('points_cost')
            ->get();

        $simulated = $request->user()->isDemo();
        return response()->json(['success' => true, 'simulated' => $simulated, 'reward_items' => $items->map(fn (RewardItem $item) => [
            'simulated'    => $simulated,
            'id'           => $item->id,
            'name'         => $item->name,
            'description'  => $item->description,
            'category'     => $item->category,
            'name_en'        => $item->name_en,
            'name_id'        => $item->name_id,
            'description_en' => $item->description_en,
            'description_id' => $item->description_id,
            'category_en'    => $item->category_en,
            'category_id'    => $item->category_id,
            'reward_category_id' => $item->reward_category_id,
            'reward_category' => $item->rewardCategory?->labels(),
            'image_url'    => $item->image_url,
            'points_cost'  => $item->points_cost,
            'stock'        => $item->stock,
            'valid_from'   => $item->valid_from,
            'valid_until'  => $item->valid_until,
            'is_available' => $item->isAvailableFor($request->user()),
        ])]);
    }

    public function rate(CashRedeemSettingsService $settings): JsonResponse
    {
        $s = $settings->load();
        return response()->json([
            'success'    => true,
            'rate'       => ['points' => $s['points_per_unit'], 'rm' => $s['rm_per_unit']],
            'min_points' => $s['min_points'],
        ]);
    }

    public function redeem(Request $request, int $id): JsonResponse
    {
        // A kiosk_token proves "this device is near a scanned session," not "this is
        // the account holder acting with full intent" (see KioskAuthMiddleware) — never
        // let it spend the scanned user's points, even though it's fine for reading the
        // catalog/history on this same route group.
        if ($request->attributes->get('via_kiosk_token')) {
            return response()->json(['success' => false, 'message' => __('messages.redeem_own_account_only')], 403);
        }

        return DB::transaction(function () use ($request, $id) {
            \App\Support\OpsPause::assertOpen();
            // All spending locks the owner before any reward/stock row.
            $user = \App\Models\User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            if (!$user->canEarnOrSpend()) {
                return response()->json(['success' => false, 'code' => 'invalid_request',
                    'message' => __('messages.invalid_request')], 403);
            }
            if ($user->account_status === 'suspended') {
                return response()->json(['success' => false, 'code' => 'account_suspended',
                    'message' => __('messages.account_suspended')], 403);
            }
            $simulated = $user->isDemo();
            if ($simulated && !DemoRoleFlag::allows($user)) {
                return response()->json(['success' => false, 'code' => 'demo_role_disabled',
                    'message' => __('messages.demo_role_disabled')], 403);
            }
            $item = RewardItem::where('id', $id)->lockForUpdate()->first();
            if (!$item) {
                return response()->json(['success' => false, 'message' => __('messages.reward_not_found')], 404);
            }

            if (!$item->isAvailableFor($user)) {
                $reason = match (true) {
                    !$item->is_active => 'This reward is no longer active.',
                    $item->valid_until && now()->gt($item->valid_until) => 'This reward has expired.',
                    $item->valid_from && now()->lt($item->valid_from) => 'This reward is not available yet.',
                    $item->stock !== null && $item->stock <= 0 => 'This reward is sold out.',
                    default => 'This reward is not available.',
                };
                return response()->json(['success' => false, 'message' => $reason], 422);
            }

            if (($simulated ? $user->demo_total_points : $user->total_points) < $item->points_cost) {
                return response()->json(['success' => false, 'code' => $simulated ? 'insufficient_demo_points' : 'insufficient_points',
                    'message' => __($simulated ? 'messages.insufficient_demo_points' : 'messages.insufficient_points')], 422);
            }

            if (!$simulated && $item->stock !== null) {
                $item->decrement('stock');
            }
            if (!$simulated) $user->decrement('total_points', $item->points_cost);

            $redemption = new RewardRedemption([
                'user_id'        => $user->id,
                'reward_item_id' => $item->id,
                'reward_name'    => $item->name,
                'points_spent'   => $item->points_cost,
                'voucher_code'   => $this->newVoucherCode($simulated),
            ]);
            // 14-day deadline from the redemption time (generator: its synthetic time).
            $redemption->forceFill(['is_demo' => $simulated,
                'expires_at' => VoucherPolicy::issueTimes(VoucherPolicy::now())['expires_at']])->save();

            if ($simulated) {
                $entry = app(DemoWallet::class)->debit($user, $item->points_cost, 'voucher:' . $redemption->id,
                    'voucher', $redemption->id);
                $user->forceFill(['demo_total_points' => $entry->balance_after]);
            } else {
                PointsHistory::create([
                    'user_id'       => $user->id,
                    'points_change' => -$item->points_cost,
                    // decrement() updates the in-memory balance too.
                    'balance_after' => $user->total_points,
                    'type'          => 'redeemed',
                    'description'   => "Redeemed: {$item->name}",
                ]);
            }

            return response()->json([
                'success'      => true,
                'message'      => __($simulated ? 'messages.voucher_demo_notice' : 'messages.reward_redeemed'),
                'total_points' => $simulated ? 0 : $user->total_points,
                'demo_total_points' => $user->demo_total_points,
                'redemption'   => self::formatRedemption($redemption),
            ]);
        });
    }

    public function history(Request $request): JsonResponse
    {
        $filters = $request->validate(['from' => 'nullable|string', 'to' => 'nullable|string',
            'status' => ['nullable', \Illuminate\Validation\Rule::in(VoucherPolicy::STATUSES)]]);
        [$start, $end] = HistoryDateBounds::forMytDates($filters['from'] ?? null, $filters['to'] ?? null, 'legacy_myt');
        $at = VoucherPolicy::now();
        $query = RewardRedemption::where('user_id', $request->user()->id)
            ->whereNull('ewallet_provider')
            ->with('rewardItem:id,name_en,name_id');
        ReportingScope::applyClass($query, 'reward_redemptions', $request->user()->isDemo() ? 'demo' : 'real');
        if ($start !== null) $query->where('reward_redemptions.created_at', '>=', $start);
        if ($end !== null) $query->where('reward_redemptions.created_at', '<', $end);
        VoucherPolicy::applyStatus($query, $filters['status'] ?? 'all', $at);
        $active = VoucherPolicy::applyActive(RewardRedemption::query()->select('reward_redemptions.id'), $at);
        $redemptions = $query
            ->orderByRaw('CASE WHEN reward_redemptions.id IN ('.$active->toSql().') THEN 0 ELSE 1 END', $active->getBindings())
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(20)
            ->through(fn (RewardRedemption $r) => self::formatRedemption($r));

        return response()->json(['success' => true, 'redemptions' => $redemptions]);
    }

    // Public, like the catalog itself — <img> tags can't send a bearer token.
    public function image(int $id)
    {
        $image = \App\Models\RewardItemImage::where('reward_item_id', $id)->first();
        if (!$image) {
            abort(404);
        }

        return response($image->data, 200, [
            'Content-Type'  => $image->mime,
            // image_url carries ?v=<upload time>, so a URL's bytes never change.
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    // Public — the voucher QR links here, so whoever scans it (a shop, the
    // admin) can see whether it is still valid without logging in. Only the
    // holder's masked name is exposed, never their email or account.
    public function showVoucher(Request $request, string $code): JsonResponse
    {
        // This route is public: resolve a presented bearer explicitly, without
        // treating a missing/invalid bearer as an authenticated merchant.
        $viewer = null;
        if ($request->hasHeader('Authorization')) {
            $bearer = $request->bearerToken();
            $token = $bearer ? Sanctum::$personalAccessTokenModel::findToken($bearer) : null;
            $expiration = config('sanctum.expiration');
            if (!$token || !($token->tokenable instanceof User)
                || ($token->expires_at && $token->expires_at->isPast())
                || ($expiration && !$token->created_at->gt(now()->subMinutes($expiration)))) {
                return response()->json(['success' => false, 'message' => __('messages.unauthenticated')], 401);
            }
            $viewer = $token->tokenable;
        }
        $redemption = RewardRedemption::with('user:id,name')
            ->whereNull('ewallet_provider')
            ->where('voucher_code', strtoupper($code))
            ->first();

        if (!$redemption || (RecordClass::simulatable($redemption) && $viewer
            && !$viewer->isDemo() && !$viewer->isAdminRole())) {
            return response()->json(['success' => false, 'message' => __('messages.voucher_not_found')], 404);
        }

        return response()->json(['success' => true, 'voucher' => $this->formatVoucher($redemption)]);
    }

    public static function formatVoucher(RewardRedemption $redemption): array
    {
        return [
            'code'         => $redemption->voucher_code,
            'reward_name'  => $redemption->reward_name,
            ...$redemption->rewardNameTranslations(),
            'points_spent' => $redemption->points_spent,
            'redeemed_at'  => $redemption->created_at,
            'holder'       => self::maskName($redemption->user?->name),
            ...self::voucherState($redemption),
            'used_at'      => $redemption->used_at,
            'expires_at'   => $redemption->expires_at?->format('Y-m-d\TH:i:s\Z'),
        ];
    }

    public static function formatRedemption(RewardRedemption $redemption): array
    {
        return array_merge($redemption->makeHidden('rewardItem')->toArray(),
            $redemption->rewardNameTranslations(), self::voucherState($redemption));
    }

    private static function voucherState(RewardRedemption $redemption): array
    {
        return VoucherPolicy::status($redemption);
    }

    // "Adi Luthfi" -> "Adi L***": enough for a shop to match the person in
    // front of them, without publishing full names to anyone with the link.
    private static function maskName(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY);
        if (!$parts) {
            return '-';
        }
        $first = array_shift($parts);
        return $parts ? $first . ' ' . mb_substr($parts[0], 0, 1) . '***' : $first;
    }

    // RVM-XXXX-XXXX without 0/O/1/I, so a code read out loud or typed from a
    // screenshot can't be misread.
    private function newVoucherCode(bool $simulated = false): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $chars = '';
            for ($i = 0; $i < ($simulated ? 6 : 8); $i++) {
                $chars .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $code = $simulated ? 'DEMO-' . $chars : 'RVM-' . substr($chars, 0, 4) . '-' . substr($chars, 4);
        } while (RewardRedemption::where('voucher_code', $code)->exists());

        return $code;
    }
}
