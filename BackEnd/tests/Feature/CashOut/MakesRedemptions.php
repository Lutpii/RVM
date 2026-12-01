<?php

namespace Tests\Feature\CashOut;

use App\Models\RewardRedemption;
use App\Models\UserPayoutAccount;

trait MakesRedemptions
{
    protected function realRedemption(array $attributes): RewardRedemption
    {
        $row = new RewardRedemption($attributes);
        $row->forceFill(['is_demo' => false])->save();
        return $row;
    }

    protected function realPayoutAccount(array $attributes): UserPayoutAccount
    {
        $row = new UserPayoutAccount($attributes);
        $row->forceFill(['is_demo' => false])->save();
        return $row;
    }
}
