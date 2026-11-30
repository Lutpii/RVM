<?php

namespace Tests\Unit;

use App\Services\AiService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiServiceMockFlagTest extends TestCase
{
    private string $imagePath;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.ai.url' => 'http://machine.test']);
        Http::preventStrayRequests();
        $this->imagePath = 'captures/mock_flag_' . bin2hex(random_bytes(8)) . '.jpg';
        if (!is_dir(storage_path('app/public/captures'))) {
            mkdir(storage_path('app/public/captures'), 0777, true);
        }
        file_put_contents(storage_path('app/public/' . $this->imagePath), 'test-image');
    }

    protected function tearDown(): void
    {
        unlink(storage_path('app/public/' . $this->imagePath));
        parent::tearDown();
    }

    public function test_ai_service_keeps_mock_flag_from_http_200(): void
    {
        Http::fake(['http://machine.test/classify' => Http::response([
            'material' => 'plastic', 'confidence' => 0.95, 'mock' => true,
            'predictions' => [['material' => 'plastic', 'confidence' => 0.95]],
        ], 200)]);
        $result = (new AiService)->classify($this->imagePath);
        $this->assertSame(true, $result['mock'] ?? null);
        $this->assertSame('plastic', $result['material']);
        $this->assertSame(0.95, $result['confidence']);
        $this->assertSame([['material' => 'plastic', 'confidence' => 0.95]], $result['all_predictions']);
        Http::assertSentCount(1);
    }

    public function test_ai_service_defaults_missing_mock_flag_to_false(): void
    {
        Http::fake(['http://machine.test/classify' => Http::response(['material' => 'plastic', 'confidence' => 0.9], 200)]);
        $result = (new AiService)->classify($this->imagePath);
        $this->assertSame(false, $result['mock'] ?? null);
    }
}
