<?php

namespace App\Services;

use App\Models\RecyclingSession;
use App\Models\SessionItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DepositVerifier
{
    // Machine HTTP times out after 5s; allow time for the response to bind.
    public const BINDING_SECONDS = 30;
    public const STALE_SECONDS = 120;
    public function __construct(private AiService $ai)
    {
    }

    public function verify(SessionItem $item): string
    {
        // Do not trust the caller's potentially stale model on TiDB.
        $current = $this->withLockedItem($item, fn ($locked) => $locked);
        if ($current->status !== SessionItem::DEPOSIT_PENDING) return $current->status;

        $jobId = $current->deposit_job_id;
        if (!$jobId && $current->deposit_reserved_at?->gt(now()->subSeconds(self::BINDING_SECONDS))) {
            return 'pending';
        }
        $result = $jobId ? $this->ai->state($jobId) : null;
        return $this->recordState($current, $jobId, $result);
    }

    // Also used by the state proxy: persist its existing server HTTP response,
    // rather than making another request that could lose memory-only evidence.
    public function recordState(SessionItem $current, ?string $jobId, ?array $result): string
    {
        $job = $result['body']['job'] ?? null;
        $verifiedStatus = ($result['status'] ?? null) === 200 && is_array($job)
            && ($job['id'] ?? null) === $jobId ? ($job['status'] ?? null) : null;
        $outcome = match ($verifiedStatus) {
            'dropped' => SessionItem::DROPPED,
            'queued', 'running' => 'pending',
            default => SessionItem::NEEDS_CHECK,
        };

        // HTTP stays outside retried closures. A delayed unknown/running reply
        // cannot undo a drop or credit already persisted by another request.
        return $this->withLockedItem($current, admission: true, action: function ($locked) use ($jobId, $outcome) {
            if ($locked->deposit_job_id !== $jobId) return 'pending';
            // Keep late proof for the operator even after an uncertain attempt
            // entered review, without automatically reopening/crediting it.
            if ($locked->status === SessionItem::NEEDS_CHECK && $outcome === SessionItem::DROPPED) {
                if (!$locked->dropped_at) $locked->update(['dropped_at' => now()]);
                return $locked->status;
            }
            if ($locked->status !== SessionItem::DEPOSIT_PENDING) return $locked->status;
            if ($outcome === 'pending') return 'pending';
            $locked->update(['status' => $outcome]
                + ($outcome === SessionItem::DROPPED ? ['dropped_at' => now()] : []));
            return $locked->status;
        });
    }

    public function reconcileStale(): void
    {
        SessionItem::where('status', SessionItem::DEPOSIT_PENDING)
            ->where('deposit_reserved_at', '<=', now()->subSeconds(self::STALE_SECONDS))
            ->chunkById(100, function ($items) {
                foreach ($items as $item) {
                    // Operator review must remain available when hardware is
                    // offline. Polling/complete persist any verified drop.
                    $this->withLockedItem($item, function ($locked) {
                        if ($locked->status === SessionItem::DEPOSIT_PENDING
                            && $locked->deposit_reserved_at?->lte(now()->subSeconds(self::STALE_SECONDS))) {
                            $locked->update(['status' => SessionItem::NEEDS_CHECK]);
                        }
                    });
                }
            });

        // A verified drop nobody completed: once the session's completion grace is over
        // the kiosk can no longer credit it, so an operator must decide (R2/N1).
        // Proof (dropped_at, job id) is kept; nothing is credited automatically.
        SessionItem::where('status', SessionItem::DROPPED)
            ->whereHas('session', fn ($q) => $this->graceOver($q))
            ->chunkById(100, function ($items) {
                foreach ($items as $item) {
                    $this->withLockedItem($item, function ($locked) {
                        if ($locked->status !== SessionItem::DROPPED) return;
                        // Current (locking) read: TiDB plain reads use the transaction snapshot.
                        $grace = RecyclingSession::whereKey($locked->session_id)->lockForUpdate();
                        if ($this->graceOver($grace)->first()) {
                            $locked->update(['status' => SessionItem::NEEDS_CHECK]);
                        }
                    });
                }
            });
    }

    private function graceOver($query)
    {
        return $query->whereIn('status', ['completed', 'expired'])
            ->where('ended_at', '<', now()->subSeconds(RecyclingSession::IN_FLIGHT_GRACE_SECONDS));
    }

    private function withLockedItem(SessionItem $item, callable $action, bool $admission = false): mixed
    {
        return DB::transaction(function () use ($item, $action, $admission) {
            // Admissions take the ops barrier first; stale-item cleanup stays open while paused.
            if ($admission) \App\Support\OpsPause::assertOpen();
            User::whereKey($item->user_id)->lockForUpdate()->firstOrFail();
            RecyclingSession::whereKey($item->session_id)->where('user_id', $item->user_id)
                ->lockForUpdate()->firstOrFail();
            $locked = SessionItem::whereKey($item->id)->where('session_id', $item->session_id)
                ->where('user_id', $item->user_id)->lockForUpdate()->firstOrFail();
            return $action($locked);
        }, 3);
    }
}
