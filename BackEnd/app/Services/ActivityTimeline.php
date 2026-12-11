<?php

namespace App\Services;

use App\Http\Controllers\UserController;
use App\Models\{CompactorBatch, ComposterDeposit, DemoPointsHistory, PointsHistory, RecyclingSession, RewardRedemption, Transaction, User};
use App\Support\{CashOutPresenter, HistoryDateBounds, PlatformRequest, PointHistoryPresenter, ReportingScope, VoucherPolicy};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{Crypt, DB};
use Illuminate\Validation\ValidationException;

/** Select canonical identities in SQL; filter/order/cursor before hydrating one page. */
final class ActivityTimeline
{
    private const PAGE_SIZE = 20;

    public function page(User $user, array $filters, bool $kiosk): array
    {
        $class = $user->isDemo() ? 'demo' : 'real';
        $filters = array_merge(['from' => null, 'to' => null, 'kind' => 'all', 'material' => 'all'], $filters);
        foreach (['from', 'to'] as $key) if ($filters[$key] === '') $filters[$key] = null;
        foreach (['kind', 'material'] as $key) $filters[$key] ??= 'all';
        abort_if($kiosk && $filters['kind'] === 'cashout', 403);
        [$start, $end] = HistoryDateBounds::forMytDates($filters['from'], $filters['to'], 'utc');
        $platform = PlatformRequest::wants();
        $binding = [$user->id, $class, $kiosk, $platform, $filters['from'], $filters['to'], $filters['kind'], $filters['material']];
        $after = empty($filters['cursor']) ? null : $this->decodeCursor($filters['cursor'], $binding);

        $sessions = ReportingScope::sessions(RecyclingSession::query(), $class)->where('user_id', $user->id)->whereNotNull('started_at');
        $transactions = ReportingScope::transactions(Transaction::query(), $class)->where('user_id', $user->id);
        if ($filters['material'] !== 'all') $sessions->whereIn('id', (clone $transactions)->where('material_selected', $filters['material'])->select('session_id'));
        $feed = $sessions->selectRaw("id AS source_id, 'session' AS kind, DATE_SUB(started_at, INTERVAL 8 HOUR) AS occurred_at")->toBase();

        $redemptions = ReportingScope::redemptions(RewardRedemption::query(), $class)->where('user_id', $user->id);
        if ($kiosk) $redemptions->whereNull('ewallet_provider');
        if ($filters['material'] !== 'all') $redemptions->whereRaw('1 = 0');
        $feed->unionAll($redemptions->selectRaw("id AS source_id, CASE WHEN ewallet_provider IS NULL THEN 'redemption' ELSE 'cashout' END AS kind, DATE_SUB(created_at, INTERVAL 8 HOUR) AS occurred_at")->toBase());

        if ($class === 'real') {
            $points = ReportingScope::realPoints(PointsHistory::query(), $platform)->where('user_id', $user->id)->where('type', '<>', 'redeemed')
                // Source-wide, never just IDs on the current session page or date range.
                ->whereNull('session_id')->where(fn ($q) => $q->whereNull('transaction_id')->orWhereIn('transaction_id',
                    (clone $transactions)->whereNull('session_id')->select('id')));
            foreach (['compactor' => CompactorBatch::class, 'composter' => ComposterDeposit::class] as $source => $model) {
                $points->where(fn ($q) => $q->whereNull('source')->orWhere('source', '<>', $source)->orWhereIn('source_id',
                    $model::query()->where('user_id', $user->id)->select('id')));
            }
            // Refunds belong to their redemption's immutable class, even after a role switch.
            $refunds = RewardRedemption::query()->whereNotNull('refund_points_history_id');
            $currentRefunds = ReportingScope::redemptions(RewardRedemption::query(), $class)->where('user_id', $user->id);
            $points->where(fn ($q) => $q->where('type', '<>', 'refund')->orWhere(fn ($q) => $q
                ->whereNotIn('id', (clone $refunds)->select('refund_points_history_id'))
                ->orWhereIn('id', $currentRefunds->select('refund_points_history_id')->whereNotNull('refund_points_history_id'))));
            if ($kiosk) $points->where('type', '<>', 'refund');
            if ($filters['material'] !== 'all') {
                $material = $filters['material'];
                $points->where(fn ($q) => $q->whereIn('transaction_id', (clone $transactions)->where('material_selected', $material)->select('id'))
                    ->orWhere(fn ($q) => $q->where('source', 'compactor')->whereIn('source_id', CompactorBatch::query()->where('user_id', $user->id)
                        ->when(in_array($material, ['plastic', 'aluminum'], true), fn ($q) => $q->where($material.'_count', '>', 0), fn ($q) => $q->whereRaw('1 = 0'))->select('id'))));
            }
            $kindSql = "CASE WHEN source IN ('compactor','composter') THEN source WHEN type = 'refund' THEN 'refund' WHEN transaction_id IS NOT NULL THEN 'item' ELSE 'adjustment' END";
        } else {
            $points = DemoPointsHistory::query()->where('user_id', $user->id)->where('type', '<>', 'redeemed')
                ->whereIn('source_kind', ['admin_adjustment', 'admin_reset', 'cashout', 'compactor', 'composter']);
            // session_item credits are absorbed by canonical sessions, voucher/cash-out debits by redemptions.
            $points->where(fn ($q) => $q->where('source_kind', '<>', 'cashout')->orWhereIn('source_id',
                ReportingScope::redemptions(RewardRedemption::query(), $class)->where('user_id', $user->id)->select('id')));
            if ($kiosk) $points->where('source_kind', '<>', 'cashout');
            if (!$platform) $points->whereNotIn('source_kind', ['compactor', 'composter']);
            foreach (['compactor' => CompactorBatch::class, 'composter' => ComposterDeposit::class] as $source => $model) {
                $points->where(fn ($q) => $q->where('source_kind', '<>', $source)->orWhereIn('source_id',
                    ReportingScope::applyClass($model::query(), (new $model)->getTable(), $class)->where('user_id', $user->id)->select('id')));
            }
            if ($filters['material'] !== 'all') {
                $material = $filters['material'];
                $points->where('source_kind', 'compactor')->whereIn('source_id', CompactorBatch::query()->where('user_id', $user->id)
                    ->when(in_array($material, ['plastic', 'aluminum'], true), fn ($q) => $q->where($material.'_count', '>', 0), fn ($q) => $q->whereRaw('1 = 0'))->select('id'));
            }
            $kindSql = "CASE WHEN source_kind IN ('compactor','composter') THEN source_kind WHEN type = 'refund' THEN 'refund' ELSE 'adjustment' END";
        }
        $feed->unionAll($points->selectRaw("id AS source_id, $kindSql AS kind, DATE_SUB(created_at, INTERVAL 8 HOUR) AS occurred_at")->toBase());
        $query = DB::query()->fromSub($feed, 'activity');
        if ($start !== null) $query->where('occurred_at', '>=', $start);
        if ($end !== null) $query->where('occurred_at', '<', $end);
        $kinds = match ($filters['kind']) {
            'recycling' => ['session', 'item', 'compactor', 'composter'], 'rewards' => ['redemption', 'cashout', 'refund'],
            'all' => null, default => [$filters['kind']],
        };
        if ($kinds !== null) $query->whereIn('kind', $kinds);
        if ($after !== null) $query->where(fn ($q) => $q->where('occurred_at', '<', $after[0])
            ->orWhere(fn ($q) => $q->where('occurred_at', $after[0])->where('kind', '>', $after[1]))
            ->orWhere(fn ($q) => $q->where('occurred_at', $after[0])->where('kind', $after[1])->where('source_id', '<', $after[2])));
        $keys = $query->orderByDesc('occurred_at')->orderBy('kind')->orderByDesc('source_id')->limit(self::PAGE_SIZE + 1)->get();
        $hasMore = $keys->count() > self::PAGE_SIZE;
        $keys = $keys->take(self::PAGE_SIZE);
        $events = $this->present($keys, $user, $class);
        $last = $keys->last();
        return ['success' => true, 'events' => $events, 'next_cursor' => $hasMore ? Crypt::encryptString(json_encode([
            'scope' => $binding, 'after' => [$last->occurred_at, $last->kind, (int) $last->source_id],
        ], JSON_THROW_ON_ERROR)) : null];
    }

    private function decodeCursor(string $cursor, array $binding): array
    {
        try {
            $value = json_decode(Crypt::decryptString($cursor), true, 32, JSON_THROW_ON_ERROR);
            if (($value['scope'] ?? null) !== $binding || !is_array($value['after'] ?? null) || count($value['after']) !== 3) throw new \RuntimeException();
            return $value['after'];
        } catch (\Throwable $e) {
            throw ValidationException::withMessages(['cursor' => __('validation.in', ['attribute' => 'cursor'])]);
        }
    }

    private function present($keys, User $user, string $class): array
    {
        $ids = fn (array $kinds) => $keys->whereIn('kind', $kinds)->pluck('source_id');
        $transactions = ReportingScope::transactions(Transaction::query(), $class)->where('user_id', $user->id);
        $sessions = RecyclingSession::with(['machine:id,name', 'transactions' => fn ($q) => $q->whereIn('id', (clone $transactions)->select('id'))])
            ->whereIn('id', $ids(['session']))->get()->keyBy('id');
        $rewards = RewardRedemption::with('rewardItem:id,name_en,name_id')->whereIn('id', $ids(['redemption', 'cashout']))->get()->keyBy('id');
        $model = $class === 'demo' ? DemoPointsHistory::class : PointsHistory::class;
        $histories = $model::query()->when($class === 'real', fn ($q) => $q->with('transaction'))->whereIn('id', $ids(['adjustment', 'item', 'refund', 'compactor', 'composter']))->get()->keyBy('id');
        $reasons = PointHistoryPresenter::reasons($user, $class, $class === 'demo' ? 'demo_points_history' : 'points_history', $histories->keys());
        $events = [];
        foreach ($keys as $key) {
            $materials = [];
            $publicReason = null;
            if ($key->kind === 'session') {
                $s = $sessions[$key->source_id];
                $materials = $s->transactions->pluck('material_selected')->unique()->sort()->values()->all();
                $points = (int) ($class === 'demo' ? $s->demo_points_earned : $s->points_earned);
                $item = ['session_code' => $s->session_code, 'machine_name' => $s->machine?->name, 'total_items' => (int) $s->total_items];
            } elseif (in_array($key->kind, ['cashout', 'redemption'], true)) {
                $r = $rewards[$key->source_id];
                $points = -(int) $r->points_spent;
                $item = $key->kind === 'cashout' ? CashOutPresenter::format($r) : [
                    'id' => $r->id, 'reward_name' => $r->reward_name, ...$r->rewardNameTranslations(),
                    'voucher_code' => $r->voucher_code, 'points_spent' => (int) $r->points_spent,
                    'created_at' => $r->created_at, 'used_at' => $r->used_at, 'expires_at' => $r->expires_at,
                    ...VoucherPolicy::status($r),
                ];
            } else {
                $h = $histories[$key->source_id];
                $points = PointHistoryPresenter::numbers($h)['points_change'];
                $publicReason = $reasons[$h->id] ?? null;
                $description = $class === 'real' ? app(UserController::class)->describeHistoryEntry($h) : __('messages.history_demo_points');
                if ($key->kind === 'refund') $description = __('messages.cash_out_refund', ['points' => $points]);
                if ($key->kind === 'item' && $h->transaction?->material_selected) $materials = [$h->transaction->material_selected];
                if (in_array($key->kind, ['compactor', 'composter'], true)) {
                    $source = $key->kind === 'compactor' ? CompactorBatch::find($h->source_id) : ComposterDeposit::find($h->source_id);
                    $description = $key->kind === 'compactor' ? __('messages.history_compactor', ['n' => ($source?->plastic_count ?? 0) + ($source?->aluminum_count ?? 0)])
                        : __('messages.history_composter', ['kg' => (float) ($source?->weight_kg ?? 0)]);
                    if ($key->kind === 'compactor') foreach (['aluminum', 'plastic'] as $m) if ($source?->{$m.'_count'} > 0) $materials[] = $m;
                }
                $item = ['description' => $description];
            }
            $events[] = ['id' => $key->kind.'-'.$key->source_id, 'kind' => $key->kind,
                'occurred_at' => CarbonImmutable::parse($key->occurred_at, 'UTC')->format('Y-m-d\TH:i:s\Z'),
                'currency' => $class, 'simulated' => $class === 'demo' || in_array($key->kind, ['compactor', 'composter'], true),
                'materials' => $materials, 'points' => $points, 'public_reason' => $publicReason, 'item' => $item];
        }
        return $events;
    }
}
