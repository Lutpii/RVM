<?php
// BackEnd/app/Services/CashRedeemSettingsService.php
namespace App\Services;

class CashRedeemSettingsService
{
    private const DEFAULTS = [
        'points_per_unit' => 100,
        'rm_per_unit'     => 0.10,
        'min_points'      => 500,
    ];

    public function path(): string
    {
        return storage_path('app/' . (config('rewards.cash_redeem_settings_filename') ?: 'cash_redeem_settings.json'));
    }

    public function __construct(private SettingsStore $store)
    {
    }

    public function load(): array
    {
        $stored = $this->store->get('cash_redeem_settings');
        if ($stored !== null) {
            return $stored;
        }

        $legacy = self::DEFAULTS;
        $path = $this->path();
        if (file_exists($path)) {
            $decoded = json_decode(file_get_contents($path), true);
            if ($decoded && is_array($decoded)) {
                $legacy = $decoded;
            }
        }

        return $this->store->initialize('cash_redeem_settings', $legacy);
    }

    public function save(array $settings): void
    {
        $this->store->put('cash_redeem_settings', $settings);
    }
}
