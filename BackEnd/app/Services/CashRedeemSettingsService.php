<?php
// BackEnd/app/Services/CashRedeemSettingsService.php
namespace App\Services;

use App\Services\CashOut\CashOutSettings;

class CashRedeemSettingsService
{
    public function path(): string
    {
        return storage_path('app/' . (config('rewards.cash_redeem_settings_filename') ?: 'cash_redeem_settings.json'));
    }

    public function load(): array
    {
        return app(CashOutSettings::class)->get();
    }

    public function save(array $settings): void
    {
        app(CashOutSettings::class)->saveLegacy($settings);
    }
}
