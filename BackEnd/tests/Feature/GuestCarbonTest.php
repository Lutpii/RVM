<?php

namespace Tests\Feature;

use App\Services\AiService;
use App\Models\RecyclingSession;
use App\Models\RvmMachine;
use App\Models\SessionItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuestCarbonTest extends TestCase
{
    use RefreshDatabase;

    private function guestItem(): array
    {
        config(['rvm.machine_auth_enforce' => false]);
        $machine = RvmMachine::create(['machine_code' => uniqid('CARBON-'), 'name' => 'Guest carbon', 'is_demo' => true]);
        $session = RecyclingSession::create(['session_code' => uniqid('CARBON-'), 'machine_id' => $machine->id,
            'user_id' => User::guest()->id, 'status' => 'active', 'started_at' => now()]);
        $item = $session->items()->create(['machine_id' => $machine->id, 'user_id' => $session->user_id,
            'status' => SessionItem::CAPTURED]);
        return ['session_code' => $session->session_code, 'item_id' => $item->id];
    }

    public function test_hardware_classify_includes_carbon_saved_for_the_detected_material(): void
    {
        $this->mock(AiService::class, function ($mock) {
            $mock->shouldReceive('classify')->once()->andReturn([
                'material' => 'aluminum',
                'confidence' => 0.9,
                'all_predictions' => [],
            ]);
        });

        $response = $this->postJson('/api/hardware/classify', $this->guestItem())->assertOk();

        $response->assertJson([
            'success' => true,
            'ai_detected' => 'aluminum',
            'carbon_saved' => 0.226,
        ]);
    }

    public function test_hardware_classify_reports_zero_carbon_for_unknown_material(): void
    {
        $this->mock(AiService::class, function ($mock) {
            $mock->shouldReceive('classify')->once()->andReturn([
                'material' => 'unknown',
                'confidence' => 0,
                'all_predictions' => [],
            ]);
        });

        $response = $this->postJson('/api/hardware/classify', $this->guestItem())->assertOk();

        $response->assertJson([
            'success' => true,
            'ai_detected' => 'unknown',
            'carbon_saved' => 0.0,
        ]);
    }
}
