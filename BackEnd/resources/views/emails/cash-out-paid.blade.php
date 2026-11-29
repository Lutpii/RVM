<!doctype html>
<html lang="{{ app()->getLocale() }}">
<body>
    <p>{{ __('cash_out.mail_paid_body') }}</p>
    <p>{{ __('cash_out.mail_request') }} #{{ $redemption->id }}</p>
    <p>RM {{ intdiv($redemption->amount_sen, 100) }}.{{ str_pad((string) ($redemption->amount_sen % 100), 2, '0', STR_PAD_LEFT) }} · {{ $redemption->ewallet_provider }}</p>
    <p>{{ __('cash_out.mail_reference') }}: {{ $redemption->payout_reference }}</p>
</body>
</html>
