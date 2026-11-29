<?php

namespace App\Services\CashOut;

use InvalidArgumentException;

class PayoutDestination
{
    private function __construct(
        public readonly string $type,
        public readonly string $provider,
        public readonly ?string $bankCode,
        public readonly string $account,
    ) {}

    public static function fromInput(string $type, string $provider, string $account): self
    {
        if ($type === 'ewallet') {
            if (!in_array($provider, config('payout.ewallets'), true)) {
                throw new InvalidArgumentException('messages.cash_out_unknown_provider');
            }

            $account = preg_replace('/[\s-]+/u', '', $account) ?? '';
            if (str_starts_with($account, '+60')) {
                $account = substr($account, 1);
            } elseif (str_starts_with($account, '0')) {
                $account = '60' . substr($account, 1);
            } elseif (str_starts_with($account, '1')) {
                $account = '60' . $account;
            }
            if (!preg_match('/\A601[0-9]{8,9}\z/', $account)) {
                throw new InvalidArgumentException('messages.cash_out_invalid_mobile');
            }

            return new self('ewallet', $provider, null, $account);
        }

        if ($type === 'bank') {
            $bank = collect(config('payout.banks'))->firstWhere('key', $provider);
            if (!$bank) {
                throw new InvalidArgumentException('messages.cash_out_unknown_provider');
            }
            $account = preg_replace('/[\s-]+/u', '', $account) ?? '';
            if (!preg_match('/\A[0-9]{6,20}\z/', $account)) {
                throw new InvalidArgumentException('messages.cash_out_invalid_bank_account');
            }

            return new self('bank', $bank['name'], $bank['key'], $account);
        }

        throw new InvalidArgumentException('messages.cash_out_unknown_provider');
    }

    public function masked(): string
    {
        if ($this->type === 'bank') {
            return '•••• ' . substr($this->account, -4);
        }

        return '+60 ' . substr($this->account, 2, 2) . '-'
            . str_repeat('•', strlen($this->account) - 8) . ' ' . substr($this->account, -4);
    }

    public function howToPay(): string
    {
        $route = $this->type === 'ewallet' ? 'ewallet' : ($this->bankCode === 'maybank' ? 'maybank' : 'other_bank');

        return __('cash_out.how_to_pay_' . $route, ['provider' => $this->provider, 'account' => $this->account]);
    }

    public function hash(): string
    {
        return hash('sha256', json_encode([
            $this->type, $this->provider, $this->bankCode, $this->account,
        ], JSON_THROW_ON_ERROR));
    }
}
