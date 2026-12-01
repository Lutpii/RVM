<?php

namespace Tests\Feature\Concerns;

use App\Models\QrSession;
use App\Models\RecyclingSession;
use Illuminate\Support\Str;

/**
 * A normal user's demo-booth session is driven by the kiosk (X-Kiosk-Token), never
 * by the phone's bearer token (Phase A review finding 2: neutral 404 for phones).
 */
trait DrivesDemoKiosk
{
    protected function onDemoKiosk(RecyclingSession $session): static
    {
        $token = Str::random(64);
        QrSession::create(['machine_id' => $session->machine_id, 'qr_token' => Str::upper(Str::random(6)),
            'kiosk_token' => $token, 'scanned_by' => $session->user_id, 'status' => 'scanned',
            'expires_at' => now()->addHour()]);
        // The demo booth has no machine key; an empty key header would not match it.
        unset($this->defaultHeaders['X-Machine-Key']);
        return $this->withHeader('X-Kiosk-Token', $token);
    }
}
