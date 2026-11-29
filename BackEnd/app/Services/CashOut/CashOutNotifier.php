<?php

namespace App\Services\CashOut;

use App\Models\RewardRedemption;

class CashOutNotifier
{
    public function queueFor(RewardRedemption $redemption, string $event): void
    {
        // Task 6 implements durable notification steps here, inside the caller's transaction.
    }
}
