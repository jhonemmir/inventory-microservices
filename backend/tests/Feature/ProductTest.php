<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Services\RabbitMQService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_returns_prediction_from_mysql_when_redis_has_no_key(): void
    {
        $product = Product::create([
            'name' => 'Camisa Laravel',
            'price' => 25.00,
            'stock' => 45,
            'sales_prediction' => 'Se agota en 9.0 días',
            'sales_prediction_data' => [
                'text' => 'Se agota en 9.0 días',
                'days_left' => 9.0,
                'daily_velocity' => 5.0,
                'confidence' => 'baja',
                'method' => 'moving_average_14d',
                'sample_days' => 1,
                'active_days' => 1,
                'calculated_at' => '2026-01-10T12:00:00',
            ],
            'prediction_updated_at' => now(),
        ]);

        $redisKey = "product_{$product->id}_prediction";

        Redis::shouldReceive('get')->once()->with($redisKey)->andReturn(null);
        Redis::shouldReceive('exists')->once()->with($redisKey)->andReturn(false);

        $response = $this->getJson("/api/products/{$product->id}");

        $response->assertOk()
            ->assertJsonPath('product', 'Camisa Laravel')
            ->assertJsonPath('stock', 45)
            ->assertJsonPath('ai_prediction', 'Se agota en 9.0 días')
            ->assertJsonPath('prediction.days_left', 9)
            ->assertJsonPath('prediction.method', 'moving_average_14d')
            ->assertJsonPath('prediction.confidence', 'baja')
            ->assertJsonPath('source', 'MySQL (Disk)');
    }

    public function test_product_returns_prediction_from_redis_when_key_exists(): void
    {
        $product = Product::create([
            'name' => 'Camisa Laravel',
            'price' => 25.00,
            'stock' => 45,
            'sales_prediction' => 'Se agota en 9.0 días',
        ]);

        $redisKey = "product_{$product->id}_prediction";
        $payload = json_encode([
            'text' => 'Se agota en 5.0 días',
            'days_left' => 5.0,
            'daily_velocity' => 9.0,
            'confidence' => 'media',
            'method' => 'moving_average_14d',
            'sample_days' => 4,
            'active_days' => 3,
            'calculated_at' => '2026-01-10T12:00:00',
        ]);

        Redis::shouldReceive('get')->once()->with($redisKey)->andReturn($payload);
        Redis::shouldReceive('exists')->once()->with($redisKey)->andReturn(true);

        $response = $this->getJson("/api/products/{$product->id}");

        $response->assertOk()
            ->assertJsonPath('ai_prediction', 'Se agota en 5.0 días')
            ->assertJsonPath('prediction.days_left', 5)
            ->assertJsonPath('prediction.confidence', 'media')
            ->assertJsonPath('source', 'Redis (RAM)');
    }

    public function test_product_falls_back_to_mysql_when_redis_is_down(): void
    {
        $product = Product::create([
            'name' => 'Camisa Laravel',
            'price' => 25.00,
            'stock' => 45,
            'sales_prediction' => 'Se agota en 9.0 días',
            'sales_prediction_data' => [
                'text' => 'Se agota en 9.0 días',
                'days_left' => 9.0,
                'daily_velocity' => 5.0,
                'confidence' => 'baja',
                'method' => 'moving_average_14d',
                'sample_days' => 1,
                'active_days' => 1,
                'calculated_at' => '2026-01-10T12:00:00',
            ],
        ]);

        Redis::shouldReceive('get')
            ->once()
            ->with("product_{$product->id}_prediction")
            ->andThrow(new RuntimeException('Redis down'));

        $response = $this->getJson("/api/products/{$product->id}");

        $response->assertOk()
            ->assertJsonPath('ai_prediction', 'Se agota en 9.0 días')
            ->assertJsonPath('prediction.days_left', 9)
            ->assertJsonPath('source', 'MySQL (Disk)');
    }

    public function test_restock_increments_stock_and_publishes_event(): void
    {
        $product = Product::create([
            'name' => 'Camisa Laravel',
            'price' => 25.00,
            'stock' => 50,
        ]);

        $this->mock(RabbitMQService::class, function (MockInterface $mock) use ($product) {
            $mock->shouldReceive('publish')
                ->once()
                ->withArgs(function (array $message) use ($product) {
                    return $message['event'] === 'stock_added'
                        && $message['product_id'] === $product->id
                        && $message['quantity'] === 20;
                });
        });

        $response = $this->postJson("/api/products/{$product->id}/restock", [
            'quantity' => 20,
        ], $this->apiHeaders());

        $response->assertOk()
            ->assertJsonPath('new_stock', 70)
            ->assertJsonPath('event_published', true);

        $this->assertSame(70, $product->fresh()->stock);
        $this->assertDatabaseHas('outbox_messages', [
            'event_type' => 'stock_added',
            'status' => 'published',
        ]);
    }
}
