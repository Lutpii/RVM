<?php

namespace Tests\Feature\Security;

use App\Models\QrSession;
use App\Models\RecyclingSession;
use App\Models\RvmMachine;
use App\Models\SessionItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ItemCaptureTest extends TestCase
{
    use \Tests\Feature\Concerns\DrivesDemoKiosk;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['rvm.machine_auth_enforce' => false, 'services.ai.url' => 'http://machine.test']);
        Http::preventStrayRequests();
        Http::fake(['http://machine.test/capture' => Http::response('camera-image', 200)]);
        Storage::fake('public');
    }

    public function test_capture_creates_captured_item_for_real_session_with_key(): void
    {
        [$user, $session] = $this->makeSession();
        $response = $this->withHeaders($this->bearer($user) + ['X-Machine-Key' => 'capture-key'])
            ->postJson('/api/transactions/capture-image', [
                'session_code' => $session->session_code,
                'image_path' => 'captures/forged.jpg', 'machine_id' => 999, 'user_id' => 999,
            ])->assertOk()->assertJsonPath('success', true)->assertJsonPath('step', 'image_captured');

        $this->assertIsInt($response->json('item_id'));
        $item = SessionItem::findOrFail($response->json('item_id'));
        $this->assertSame($session->id, $item->session_id);
        $this->assertSame($session->machine_id, $item->machine_id);
        $this->assertSame($user->id, $item->user_id);
        $this->assertSame('captured', $item->status);
        $this->assertSame($response->json('image_path'), $item->image_path);
        $this->assertNotSame('captures/forged.jpg', $item->image_path);
        $this->assertSame('camera-image', Storage::disk('public')->get($item->image_path));
        $this->assertDatabaseCount('session_items', 1);
        $this->assertDatabaseCount('transactions', 0);
    }

    /** @dataProvider refusedItemSteps */
    public function test_item_steps_without_matching_machine_key_are_refused(string $step, string $auth): void
    {
        [$user, $session] = $this->makeSession();
        $headers = $this->bearer($user);
        if ($auth === 'kiosk') {
            QrSession::create([
                'machine_id' => $session->machine_id, 'qr_token' => 'CAPTURE-QR',
                'kiosk_token' => 'capture-kiosk-token', 'scanned_by' => $user->id,
                'status' => 'scanned', 'expires_at' => now()->addHour(),
            ]);
            $headers = ['X-Kiosk-Token' => 'capture-kiosk-token'];
        } elseif ($auth === 'other-machine') {
            $this->machine('OTHER', 'other-key');
            $headers['X-Machine-Key'] = 'other-key';
        }

        $this->withHeaders($headers)->postJson('/api/transactions/' . $step, [
            'session_code' => $session->session_code,
            'material_selected' => 'plastic', 'ai_detected_type' => 'plastic',
        ])->assertStatus(403)->assertJsonPath('code', 'machine_key_required');

        $this->assertDatabaseCount('session_items', 0);
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('detection_logs', 0);
        Http::assertNothingSent();
    }

    public static function refusedItemSteps(): array
    {
        $cases = [];
        foreach (['capture-image', 'classify', 'weigh', 'complete', 'reject'] as $step) {
            foreach (['bearer', 'kiosk', 'other-machine'] as $auth) {
                $cases[$step . '-' . $auth] = [$step, $auth];
            }
        }
        return $cases;
    }

    public function test_real_session_refuses_browser_image_upload(): void
    {
        [$user, $session] = $this->makeSession();
        $this->withHeaders($this->bearer($user) + ['X-Machine-Key' => 'capture-key'])
            ->postJson('/api/transactions/capture-image', [
                'session_code' => $session->session_code,
                'image' => UploadedFile::fake()->image('browser.jpg'),
            ])->assertStatus(422)->assertJsonPath('code', 'image_upload_not_allowed');
        $this->assertDatabaseCount('session_items', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
        Http::assertNothingSent();
    }

    public function test_demo_session_capture_needs_no_key(): void
    {
        [$user, $session] = $this->makeSession(true);
        $response = $this->onDemoKiosk($session)
            ->postJson('/api/transactions/capture-image', ['session_code' => $session->session_code])
            ->assertOk()->assertJsonPath('image_path', null);
        $this->assertDatabaseHas('session_items', [
            'id' => $response->json('item_id'), 'session_id' => $session->id,
            'machine_id' => $session->machine_id, 'user_id' => $user->id, 'status' => 'captured',
        ]);
        Http::assertNothingSent();
    }

    /** @dataProvider endedStates */
    public function test_no_new_item_after_session_ended(string $status): void
    {
        [$user, $session] = $this->makeSession();
        $session->update(['status' => $status, 'ended_at' => now()]);
        $this->withHeaders($this->bearer($user) + ['X-Machine-Key' => 'capture-key'])
            ->postJson('/api/transactions/capture-image', ['session_code' => $session->session_code])
            ->assertStatus(400);
        $this->assertDatabaseCount('session_items', 0);
        Http::assertNothingSent();
    }

    public static function endedStates(): array
    {
        return [['completed'], ['expired']];
    }

    /** @dataProvider refusalLocales */
    public function test_capture_refusals_have_localized_recovery_copy(string $locale, string $keyMessage, string $uploadMessage, string $endedMessage): void
    {
        [$user, $session] = $this->makeSession();
        $this->withHeaders($this->bearer($user) + ['X-App-Locale' => $locale])
            ->postJson('/api/transactions/capture-image', ['session_code' => $session->session_code])
            ->assertForbidden()->assertJsonPath('message', $keyMessage);
        $this->withHeader('X-Machine-Key', 'capture-key')
            ->postJson('/api/transactions/capture-image', [
                'session_code' => $session->session_code, 'image' => UploadedFile::fake()->image('upload.jpg'),
            ])->assertStatus(422)->assertJsonPath('message', $uploadMessage);
        $session->update(['status' => 'completed', 'ended_at' => now()]);
        $this->postJson('/api/transactions/capture-image', ['session_code' => $session->session_code])
            ->assertStatus(400)->assertJsonPath('message', $endedMessage);
        $this->assertDatabaseCount('session_items', 0);
        Http::assertNothingSent();
    }

    public static function refusalLocales(): array
    {
        return [
            ['en', 'This kiosk is not authorised for this machine. Please use the machine kiosk or ask staff for help.',
                'Image uploads are not allowed for this session. Please use the machine camera.',
                'This session has ended. Start a new session to capture another item.'],
            ['my', 'Kiosk ini tidak dibenarkan untuk mesin ini. Sila gunakan kiosk mesin atau minta bantuan petugas.',
                'Muat naik imej tidak dibenarkan untuk sesi ini. Sila gunakan kamera mesin.',
                'Sesi ini telah tamat. Mulakan sesi baharu untuk mengambil gambar item lain.'],
            ['id', 'Kios ini tidak diizinkan untuk mesin ini. Silakan gunakan kios mesin atau minta bantuan petugas.',
                'Unggah gambar tidak diizinkan untuk sesi ini. Silakan gunakan kamera mesin.',
                'Sesi ini telah berakhir. Mulai sesi baru untuk mengambil gambar barang lain.'],
        ];
    }

    public function test_capture_allocates_identity_before_camera_call_even_if_session_ends_during_capture(): void
    {
        [$user, $session] = $this->makeSession();
        $transactionLevel = DB::transactionLevel();
        $allocatedId = null;
        Http::fake(['http://machine.test/capture' => function () use ($session, $transactionLevel, &$allocatedId) {
            $this->assertSame($transactionLevel, DB::transactionLevel(), 'Camera HTTP must be outside the allocation transaction.');
            $item = $session->items()->sole();
            $allocatedId = $item->id;
            $session->update(['status' => 'completed', 'ended_at' => now()]);
            return Http::response('in-flight-image', 200);
        }]);
        $response = $this->withHeaders($this->bearer($user) + ['X-Machine-Key' => 'capture-key'])
            ->postJson('/api/transactions/capture-image', ['session_code' => $session->session_code])
            ->assertOk();
        $this->assertSame($allocatedId, $response->json('item_id'));
        $this->assertNotNull($allocatedId);
        $this->assertSame($response->json('image_path'), SessionItem::findOrFail($allocatedId)->image_path);
    }

    public function test_capture_does_not_allocate_for_another_users_session(): void
    {
        [, $session] = $this->makeSession();
        $other = User::create(['name' => 'Other', 'email' => 'other@capture.test', 'is_verified' => true]);
        $this->withHeaders($this->bearer($other) + ['X-Machine-Key' => 'capture-key'])
            ->postJson('/api/transactions/capture-image', ['session_code' => $session->session_code])
            ->assertNotFound();
        $this->assertDatabaseCount('session_items', 0);
        Http::assertNothingSent();
    }

    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer ' . $user->createToken('capture-test')->plainTextToken];
    }

    private function makeSession(bool $demo = false): array
    {
        $user = User::create(['name' => 'Capture user', 'email' => 'capture@test.local', 'is_verified' => true]);
        $machine = $this->machine('CAPTURE', 'capture-key', $demo);
        $session = RecyclingSession::create([
            'session_code' => 'CAPTURE-SESSION', 'user_id' => $user->id,
            'machine_id' => $machine->id, 'status' => 'active', 'started_at' => now(),
        ]);
        return [$user, $session];
    }

    private function machine(string $code, string $key, bool $demo = false): RvmMachine
    {
        $machine = RvmMachine::create([
            'machine_code' => $code, 'name' => $code, 'location_name' => 'Test lobby',
            'machine_type' => 'rvm', 'status' => 'active', 'is_demo' => $demo,
        ]);
        $machine->forceFill(['api_key_hash' => hash('sha256', $key)])->save();
        return $machine;
    }
}
