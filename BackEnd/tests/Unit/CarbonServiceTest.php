<?php

namespace Tests\Unit;

use App\Services\CarbonService;
use App\Services\CarbonFactorService;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;

class CarbonServiceTest extends TestCase
{
    public function test_returns_the_configured_value_for_each_known_material(): void
    {
        $previous = Container::getInstance();
        $container = new Container;
        Container::setInstance($container);
        $factors = $this->createMock(CarbonFactorService::class);
        $factors->expects($this->exactly(4))->method('load')->willReturn([
            'aluminum' => 0.25, 'plastic' => 0.012, 'glass' => 0.15, 'paper' => 0.01, 'food_waste' => 0.44,
        ]);
        $container->instance(CarbonFactorService::class, $factors);
        try {
            $this->assertSame(0.25, CarbonService::forMaterial('aluminum'));
            $this->assertSame(0.012, CarbonService::forMaterial('plastic'));
            $this->assertSame(0.15, CarbonService::forMaterial('glass'));
            $this->assertSame(0.01, CarbonService::forMaterial('paper'));
        } finally {
            Container::setInstance($previous);
        }
    }

    public function test_returns_zero_for_unknown_or_missing_material(): void
    {
        $this->assertSame(0.0, CarbonService::forMaterial('unknown'));
        $this->assertSame(0.0, CarbonService::forMaterial(null));
        $this->assertSame(0.0, CarbonService::forMaterial('banana'));
    }
}
