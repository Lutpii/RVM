<?php

namespace Tests\Unit\CashOut;

use App\Services\CashOut\PayoutDestination;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PayoutDestinationTest extends TestCase
{
    public static function mobileFormats(): array
    {
        return [
            ['0123456789', '60123456789'],
            ['012-345 6789', '60123456789'],
            ['+60 12 345 6789', '60123456789'],
            ['60123456789', '60123456789'],
            [' 0123456789 ', '60123456789'],
            ['01112345678', '601112345678'],
            ['12-345 6789', '60123456789'],
        ];
    }

    #[DataProvider('mobileFormats')]
    public function test_mobile_formats_normalise(string $input, string $expected): void
    {
        $destination = PayoutDestination::fromInput('ewallet', 'GrabPay', $input);
        $this->assertSame('ewallet', $destination->type);
        $this->assertSame('GrabPay', $destination->provider);
        $this->assertNull($destination->bankCode);
        $this->assertSame($expected, $destination->account);
    }

    public static function invalidMobiles(): array
    {
        return [['12345'], ['0312345678'], ['6512345678'], ['012a3456789'], ['+6012+3456789']];
    }

    #[DataProvider('invalidMobiles')]
    public function test_invalid_mobile_rejected(string $input): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('messages.cash_out_invalid_mobile');
        PayoutDestination::fromInput('ewallet', 'GrabPay', $input);
    }

    public static function unknownWallets(): array
    {
        return [['MAE'], ['DuitNow ID']];
    }

    #[DataProvider('unknownWallets')]
    public function test_unknown_ewallet_rejected(string $provider): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('messages.cash_out_unknown_provider');
        PayoutDestination::fromInput('ewallet', $provider, '0123456789');
    }

    public function test_supported_ewallets_keep_their_display_names(): void
    {
        foreach (["Touch 'n Go eWallet", 'ShopeePay', 'GrabPay', 'Boost'] as $provider) {
            $this->assertSame($provider, PayoutDestination::fromInput('ewallet', $provider, '0123456789')->provider);
        }
    }

    public static function bankAccounts(): array
    {
        return [
            ['7012-3456 4821', '701234564821'],
            [' 0012-3456 ', '00123456'],
            ['123456', '123456'],
            ['12345678901234567890', '12345678901234567890'],
            ['12345', null],
            ['123456789012345678901', null],
            ['7012x34564821', null],
            ['+701234564821', null],
        ];
    }

    #[DataProvider('bankAccounts')]
    public function test_bank_account_digits_only(string $input, ?string $expected): void
    {
        if ($expected === null) {
            $this->expectException(InvalidArgumentException::class);
            $this->expectExceptionMessage('messages.cash_out_invalid_bank_account');
            PayoutDestination::fromInput('bank', 'maybank', $input);

            return;
        }

        $destination = PayoutDestination::fromInput('bank', 'maybank', $input);
        $this->assertSame($expected, $destination->account);
        $this->assertSame('bank', $destination->type);
        $this->assertSame('maybank', $destination->bankCode);
        $this->assertSame('Maybank', $destination->provider);
    }

    public function test_unknown_bank_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('messages.cash_out_unknown_provider');
        PayoutDestination::fromInput('bank', 'unknown_bank', '701234564821');
    }

    public function test_supported_bank_keys_resolve_to_display_names(): void
    {
        $banks = [
            'maybank' => 'Maybank', 'cimb' => 'CIMB', 'public_bank' => 'Public Bank', 'rhb' => 'RHB',
            'hong_leong' => 'Hong Leong Bank', 'ambank' => 'AmBank', 'bank_islam' => 'Bank Islam',
            'bsn' => 'BSN', 'bank_rakyat' => 'Bank Rakyat', 'affin' => 'Affin Bank',
            'alliance' => 'Alliance Bank', 'ocbc' => 'OCBC', 'uob' => 'UOB', 'hsbc' => 'HSBC',
            'standard_chartered' => 'Standard Chartered', 'agrobank' => 'Agrobank',
            'muamalat' => 'Bank Muamalat', 'mbsb' => 'MBSB Bank', 'gxbank' => 'GXBank',
            'aeon_bank' => 'AEON Bank', 'boost_bank' => 'Boost Bank', 'kaf_digital' => 'KAF Digital Bank',
            'ryt_bank' => 'Ryt Bank', 'bank_of_china' => 'Bank of China (Malaysia)', 'icbc' => 'ICBC',
            'coopbank_pertama' => 'Co-opbank Pertama',
        ];
        foreach ($banks as $key => $name) {
            $destination = PayoutDestination::fromInput('bank', $key, '701234564821');
            $this->assertSame($name, $destination->provider);
            $this->assertSame($key, $destination->bankCode);
        }
    }

    public function test_unknown_destination_type_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('messages.cash_out_unknown_provider');
        PayoutDestination::fromInput('duitnow', 'GrabPay', '0123456789');
    }

    public function test_masking(): void
    {
        $this->assertSame('•••• 4821', PayoutDestination::fromInput('bank', 'maybank', '701234564821')->masked());
        $this->assertSame('+60 12-••• 6789', PayoutDestination::fromInput('ewallet', 'Boost', '0123456789')->masked());
        $this->assertSame('+60 11-•••• 5678', PayoutDestination::fromInput('ewallet', 'Boost', '01112345678')->masked());
    }

    public function test_how_to_pay_maybank_vs_other_bank(): void
    {
        $this->app->setLocale('en');
        $this->assertSame(
            'Maybank → Transfer → Maybank account (same bank) → account number 701234564821.',
            PayoutDestination::fromInput('bank', 'maybank', '701234564821')->howToPay(),
        );
        $this->assertSame(
            'Maybank → Transfer → other bank (DuitNow / instant) → CIMB → account number 701234564821.',
            PayoutDestination::fromInput('bank', 'cimb', '701234564821')->howToPay(),
        );
        $this->assertSame(
            'Maybank → Transfer → e-wallet → Boost → mobile number 60123456789.',
            PayoutDestination::fromInput('ewallet', 'Boost', '0123456789')->howToPay(),
        );
    }

    public static function instructionLocales(): array
    {
        return [
            ['my', 'e-dompet', 'akaun Maybank (bank yang sama)', 'bank lain (DuitNow / segera)'],
            ['id', 'dompet digital', 'rekening Maybank (bank yang sama)', 'bank lain (DuitNow / instan)'],
        ];
    }

    #[DataProvider('instructionLocales')]
    public function test_how_to_pay_is_localised_with_destination_parameters(string $locale, string $wallet, string $sameBank, string $otherBank): void
    {
        $this->app->setLocale($locale);
        $ewallet = PayoutDestination::fromInput('ewallet', 'Boost', '0123456789')->howToPay();
        $this->assertStringContainsString($wallet, $ewallet);
        $this->assertStringContainsString('Boost', $ewallet);
        $this->assertStringContainsString('60123456789', $ewallet);
        $maybank = PayoutDestination::fromInput('bank', 'maybank', '701234564821')->howToPay();
        $this->assertStringContainsString($sameBank, $maybank);
        $this->assertStringContainsString('701234564821', $maybank);
        $cimb = PayoutDestination::fromInput('bank', 'cimb', '701234564821')->howToPay();
        $this->assertStringContainsString($otherBank, $cimb);
        $this->assertStringContainsString('CIMB', $cimb);
        $this->assertStringContainsString('701234564821', $cimb);
    }

    public function test_hash_identifies_the_normalised_destination(): void
    {
        $hash = PayoutDestination::fromInput('ewallet', 'Boost', '0123456789')->hash();
        $this->assertSame($hash, PayoutDestination::fromInput('ewallet', 'Boost', '+60 12 345 6789')->hash());
        $this->assertNotSame($hash, PayoutDestination::fromInput('ewallet', 'GrabPay', '0123456789')->hash());
        $this->assertNotSame($hash, PayoutDestination::fromInput('ewallet', 'Boost', '0123456788')->hash());
        $this->assertNotSame($hash, PayoutDestination::fromInput('bank', 'maybank', '60123456789')->hash());
        $bank = PayoutDestination::fromInput('bank', 'maybank', '701234564821')->hash();
        $this->assertSame($bank, PayoutDestination::fromInput('bank', 'maybank', '7012-3456 4821')->hash());
        $this->assertNotSame($bank, PayoutDestination::fromInput('bank', 'cimb', '701234564821')->hash());
    }
}
