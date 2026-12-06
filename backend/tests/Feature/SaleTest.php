<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Services\RabbitMQService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class SaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_sale_creates_record_and_decrements_stock(): void
    {
        $product = $this->createProduct();

        $this->mock(RabbitMQService::class, function (MockInterface $mock) use ($product) {
            $mock->shouldReceive('publish')
                ->once()
                ->withArgs(function (array $message) use ($product) {
                    return $message['event'] === 'sale_created'
                        && $message['product_id'] === $product->id
                        && $message['quantity'] === 5;
                });
        });

        $response = $this->postJson('/api/sales', [
            'product_id' => $product->id,
            'quantity' => 5,
        ], $this->apiHeaders());

        $response->assertCreated()
            ->assertJsonPath('event_published', true)
            ->assertJsonPath('data.quantity', 5);

        $this->assertDatabaseHas('sales', [
            'product_id' => $product->id,
            'quantity' => 5,
        ]);
        $this->assertDatabaseHas('outbox_messages', [
            'event_type' => 'sale_created',
            'status' => 'published',
        ]);
        $this->assertSame(45, $product->fresh()->stock);
    }

    public function test_sale_rejects_insufficient_stock_without_creating_a_record(): void
    {
        $product = $this->createProduct(['stock' => 3]);

        $this->mock(RabbitMQService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('publish');
        });

        $response = $this->postJson('/api/sales', [
            'product_id' => $product->id,
            'quantity' => 5,
        ], $this->apiHeaders());

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['quantity']);

        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('outbox_messages', 0);
        $this->assertSame(3, $product->fresh()->stock);
    }

    public function test_sale_keeps_working_when_rabbitmq_is_down(): void
    {
        $product = $this->createProduct();

        $this->mock(RabbitMQService::class, function (MockInterface $mock) {
            $mock->shouldReceive('publish')->once()->andThrow(new RuntimeException('RabbitMQ down'));
        });

        $response = $this->postJson('/api/sales', [
            'product_id' => $product->id,
            'quantity' => 5,
        ], $this->apiHeaders());

        $response->assertCreated()
            ->assertJsonPath('event_published', false);

        $this->assertDatabaseHas('sales', [
            'product_id' => $product->id,
            'quantity' => 5,
        ]);
        $this->assertDatabaseHas('outbox_messages', [
            'event_type' => 'sale_created',
            'status' => 'pending',
            'attempts' => 1,
        ]);
        $this->assertSame(45, $product->fresh()->stock);
    }

    public function test_sale_validates_that_the_product_exists(): void
    {
        $this->mock(RabbitMQService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('publish');
        });

        $response = $this->postJson('/api/sales', [
            'product_id' => 999,
            'quantity' => 1,
        ], $this->apiHeaders());

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['product_id']);
    }

    public function test_write_endpoints_require_api_key(): void
    {
        $product = $this->createProduct();

        $this->postJson('/api/sales', [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertUnauthorized();

        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('outbox_messages', 0);
    }

    private function createProduct(array $attributes = []): Product
    {
        return Product::create(array_merge([
            'name' => 'Camisa Laravel',
            'price' => 25.00,
            'stock' => 50,
        ], $attributes));
    }
}
