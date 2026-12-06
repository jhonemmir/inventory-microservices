<?php

namespace Tests\Feature;

use App\Services\HealthService;
use Mockery\MockInterface;
use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_reports_ok_when_all_services_are_healthy(): void
    {
        $this->mock(HealthService::class, function (MockInterface $mock) {
            $mock->shouldReceive('check')->once()->andReturn([
                'database' => true,
                'redis' => true,
                'rabbitmq' => true,
            ]);
        });

        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database', true)
            ->assertJsonPath('checks.redis', true)
            ->assertJsonPath('checks.rabbitmq', true);
    }

    public function test_reports_degraded_when_a_service_is_down(): void
    {
        $this->mock(HealthService::class, function (MockInterface $mock) {
            $mock->shouldReceive('check')->once()->andReturn([
                'database' => true,
                'redis' => false,
                'rabbitmq' => true,
            ]);
        });

        $this->getJson('/api/health')
            ->assertStatus(503)
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.redis', false);
    }
}
