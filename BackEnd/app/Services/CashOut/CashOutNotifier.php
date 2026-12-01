<?php

namespace App\Services\CashOut;

use App\Mail\CashOutPaidMail;
use App\Mail\CashOutRejectedMail;
use App\Models\CashOutAction;
use App\Models\CashOutNotification;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Support\RecordClass;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class CashOutNotifier
{
    public function queueFor(RewardRedemption $redemption, string $event): void
    {
        if (!RecordClass::payable($redemption)) return;
        $steps = $event === 'created' ? [['telegram', 'send']]
            : (in_array($event, ['paid', 'rejected', 'failed'], true)
                ? [['telegram', 'edit'], ['telegram', 'reply'], ['email', 'mail']] : []);
        foreach ($steps as [$channel, $step]) {
            if ($channel === 'email' && config('mail.default') === 'log') continue;
            CashOutNotification::firstOrCreate(['redemption_id' => $redemption->id,
                'event' => $event, 'channel' => $channel, 'step' => $step]);
        }
    }

    public function dispatch(int $redemptionId): void
    {
        try {
            DB::transaction(function () use ($redemptionId) {
                // Same lock order as money transactions: redemption before its outbox rows.
                // This separate, post-commit transaction serialises concurrent dispatch/resend calls.
                $r = RewardRedemption::whereKey($redemptionId)->lockForUpdate()->first();
                if (!$r || !RecordClass::payable($r)) return;
                $rows = $r->notifications()->whereNull('suppressed_at')->where('status', 'pending')->orderBy('id')->lockForUpdate()->get();
                $telegram = app(TelegramClient::class);
                foreach ($rows as $row) {
                    $row->attempts++;
                    try {
                        $this->reloadCurrent($r);
                        if ($row->channel === 'email') {
                            $this->mail($r, $row->event);
                        } else {
                            $this->telegram($telegram, $r, $row->step);
                        }
                        $row->fill(['status' => 'sent', 'last_error' => null, 'sent_at' => now()]);
                    } catch (\Throwable $e) {
                        $row->fill(['status' => 'failed', 'sent_at' => null,
                            'last_error' => $row->channel === 'email' ? 'Email delivery failed.' : $telegram->lastError()]);
                    }
                    $row->save();
                }
            });
        } catch (\Throwable $e) {
            // The monetary transaction is already committed. Leave durable rows retryable even
            // when the database itself cannot record this delivery attempt.
        }
    }

    public function resend(RewardRedemption $r): void
    {
        try {
            DB::transaction(function () use ($r) {
                $locked = RewardRedemption::whereKey($r->id)->lockForUpdate()->first();
                if (!$locked || !RecordClass::payable($locked)) return;
                $rows = $locked->notifications()->whereNull('suppressed_at')->whereIn('status', ['pending', 'failed'])->lockForUpdate()->get();
                foreach ($rows as $row) {
                    $row->update(['status' => 'pending']);
                }
                DB::afterCommit(fn () => $this->dispatch($locked->id));
            });
        } catch (\Throwable $e) {
            // Resending is best effort; notification status remains the source of delivery truth.
        }
    }

    private function telegram(TelegramClient $client, RewardRedemption $r, string $step): void
    {
        $button = ['text' => 'Open in admin',
            'url' => rtrim(config('services.frontend_url'), '/') . '/#/admin?tab=cashout&id=' . $r->id];
        if ($step === 'reply') {
            if (!$r->telegram_message_id) $this->root($client, $r, $button);
            $action = $r->payout_status === 'paid' ? 'paid' : 'reject';
            $actorId = $action === 'paid' ? $r->paid_by
                : CashOutAction::where('redemption_id', $r->id)->where('action', 'reject')->orderByDesc('id')->value('actor_id');
            $actor = $actorId ? User::find($actorId)?->name : null;
            $text = match ($r->payout_status) {
                'paid' => '✅ Paid by ' . e($actor ?? 'admin'),
                'rejected' => '❌ Rejected by ' . e($actor ?? 'admin'),
                default => '❌ Cash-out failed',
            };
            if ($client->send($text, null, (int) $r->telegram_message_id) === null) {
                throw new \RuntimeException('Telegram reply failed.');
            }
        } elseif ($r->telegram_message_id) {
            // A failed created send may be retried after a terminal edit created the root.
            if (!$client->edit((int) $r->telegram_message_id, $this->html($r), $button)) {
                throw new \RuntimeException('Telegram edit failed.');
            }
        } else {
            $this->root($client, $r, $button);
        }
    }

    private function root(TelegramClient $client, RewardRedemption $r, array $button): void
    {
        $html = $this->html($r);
        $id = $client->send($html, $button);
        if ($id === null) throw new \RuntimeException('Telegram send failed.');
        // Only a root send sets this field; replies never replace it.
        RewardRedemption::whereKey($r->id)->whereNull('telegram_message_id')->update(['telegram_message_id' => $id]);
        $this->reloadCurrent($r);
        if ($this->html($r) !== $html && !$client->edit((int) $r->telegram_message_id, $this->html($r), $button)) {
            throw new \RuntimeException('Telegram correction failed.');
        }
    }

    /**
     * X39: refresh() is a plain read; on TiDB it returns the snapshot from transaction start, which can
     * predate a Paid/Reject committed while this dispatcher waited for the lock. Re-read current state.
     */
    private function reloadCurrent(RewardRedemption $r): void
    {
        $current = RewardRedemption::whereKey($r->id)->lockForUpdate()->firstOrFail();
        $r->setRawAttributes($current->getAttributes(), true);
        $r->setRelations([]);
    }

    private function html(RewardRedemption $r): string
    {
        $headline = match ($r->payout_status) {
            'paid' => '✅ PAID · #' . $r->id . ' · ref ' . e($r->payout_reference),
            'rejected' => '❌ REJECTED · #' . $r->id . ' · ' . e($this->reason($r, 'en'))
                . ($r->refunded_at ? ' · ' . (int) $r->points_spent . ' pts returned' : ''),
            'failed' => '❌ FAILED · #' . $r->id . ($r->refunded_at ? ' · ' . (int) $r->points_spent . ' pts returned' : ''),
            'processing' => '⏳ IN TRANSFER · #' . $r->id,
            default => '🔔 <b>New cash-out #' . $r->id . '</b>',
        };
        $key = $r->destination_type === 'ewallet' ? 'ewallet' : ($r->bank_code === 'maybank' ? 'maybank' : 'other_bank');
        $how = __('cash_out.how_to_pay_' . $key, ['provider' => $r->ewallet_provider, 'account' => $r->ewallet_account], 'en');

        return $headline . "\nUser: " . e($r->user_name_snapshot ?? $r->user?->name ?? 'Deleted user')
            . "\nRM <code>" . intdiv($r->amount_sen, 100) . '.' . str_pad((string) ($r->amount_sen % 100), 2, '0', STR_PAD_LEFT)
            . '</code> (' . (int) $r->points_spent . " pts)\n" . e($r->ewallet_provider)
            . ' <code>' . e($r->ewallet_account) . "</code>\n" . e($how)
            . "\nDue: " . DueDate::for($r->created_at)->format('Y-m-d H:i') . ' (Malaysia time)';
    }

    private function reason(RewardRedemption $r, string $locale): string
    {
        return in_array($r->reject_reason, ['not_registered', 'name_mismatch'], true)
            ? __('cash_out.reason_' . $r->reject_reason, [], $locale) : (string) $r->reject_reason;
    }

    private function mail(RewardRedemption $r, string $event): void
    {
        $locale = $r->user?->preferred_language ?? 'en';
        if (!in_array($locale, ['en', 'my', 'id'], true)) $locale = 'en';
        $email = $r->user?->email ?? $r->user_email_snapshot;
        if (!$email) throw new \RuntimeException('No recipient.');
        $mail = $event === 'paid' ? new CashOutPaidMail($r) : new CashOutRejectedMail($r);
        Mail::to($email)->send($mail->locale($locale));
    }
}
