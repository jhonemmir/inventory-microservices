<?php

namespace Tests\Feature;

use App\Models\OutboxMessage;
use App\Models\Product;
use App\Models\Sale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class ResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_is_forbidden_when_demo_mode_is_disabled(): void
    {
        $this->postJson('/api/reset', [], $this->apiHeaders())->assertForbidden();
    }

    public function test_reset_works_when_demo_mode_is_enabled(): void
    {
        config(['app.demo_mode' => true]);

        $product = Product::create([
            'name' => 'Camisa Laravel',
            'price' => 25.00,
            'stock' => 10,
            'sales_prediction' => 'Se agota en 1.0 días',
            'sales_prediction_data' => [
                'text' => 'Se agota en 1.0 días',
                'days_left' => 1.0,
            ],
            'prediction_updated_at' => now(),
        ]);

        Sale::create([
            'product_id' => $product->id,
            'quantity' => 5,
        ]);

        OutboxMessage::create([
            'event_type' => 'sale_created',
            'payload' => ['event' => 'sale_created', 'product_id' => $product->id],
            'status' => 'pending',
            'available_at' => now(),
        ]);

        Redis::shouldReceive('del')->once()->with('product_1_prediction');

        $this->postJson('/api/reset', ['product_id' => 1], $this->apiHeaders())
            ->assertOk()
            ->assertJsonPath('message', 'Simulación reiniciada');

        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('outbox_messages', 0);

        $product->refresh();
        $this->assertSame(50, $product->stock);
        $this->assertNull($product->sales_prediction);
        $this->assertNull($product->sales_prediction_data);
        $this->assertNull($product->prediction_updated_at);
    }
}
