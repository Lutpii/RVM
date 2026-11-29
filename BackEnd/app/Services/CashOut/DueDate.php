<?php

namespace App\Services\CashOut;

use Carbon\Carbon;

class DueDate
{
    public static function for(Carbon $createdAt): Carbon
    {
        $due = $createdAt->copy()->setTimezone('Asia/Kuala_Lumpur');
        $remaining = 24 * 60 * 60;
        while ($remaining > 0) {
            if ($due->isWeekend()) {
                $due->addDay()->startOfDay();
                continue;
            }
            $midnight = $due->copy()->addDay()->startOfDay();
            $available = $due->diffInSeconds($midnight);
            if ($remaining <= $available) {
                return $due->addSeconds($remaining);
            }
            $remaining -= $available;
            $due = $midnight;
        }

        return $due;
    }
}
