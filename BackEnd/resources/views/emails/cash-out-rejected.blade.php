<!doctype html>
<html lang="{{ app()->getLocale() }}">
<body>
    <p>{{ __('cash_out.' . ($redemption->payout_status === 'failed' ? 'mail_failed_body' : 'mail_rejected_body')) }}</p>
    <p>{{ __('cash_out.mail_request') }} #{{ $redemption->id }}</p>
    <p>RM {{ intdiv($redemption->amount_sen, 100) }}.{{ str_pad((string) ($redemption->amount_sen % 100), 2, '0', STR_PAD_LEFT) }} · {{ $redemption->ewallet_provider }}</p>
    @if ($redemption->reject_reason)
        <p>{{ __('cash_out.mail_reason') }}: {{ in_array($redemption->reject_reason, ['not_registered', 'name_mismatch'], true) ? __('cash_out.reason_' . $redemption->reject_reason) : $redemption->reject_reason }}</p>
    @endif
    @if ($redemption->refunded_at)
        <p>{{ __('cash_out.mail_refunded', ['points' => $redemption->points_spent]) }}</p>
    @endif
</body>
</html>
