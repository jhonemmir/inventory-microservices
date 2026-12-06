<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class ProductCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_lists_products(): void
    {
        Product::create([
            'name' => 'Camisa Laravel',
            'price' => 25.00,
            'stock' => 50,
        ]);

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.name', 'Camisa Laravel')
            ->assertJsonPath('0.stock', 50);
    }

    public function test_store_creates_a_product(): void
    {
        $this->postJson('/api/products', [
            'name' => 'Pantalón Django',
            'price' => 45.00,
            'stock' => 20,
        ], $this->apiHeaders())
            ->assertCreated()
            ->assertJsonPath('data.name', 'Pantalón Django')
            ->assertJsonPath('data.stock', 20);

        $this->assertDatabaseHas('products', [
            'name' => 'Pantalón Django',
            'stock' => 20,
        ]);
    }

    public function test_store_validates_input(): void
    {
        $this->postJson('/api/products', [
            'name' => '',
            'price' => -1,
            'stock' => -5,
        ], $this->apiHeaders())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'price', 'stock']);
    }

    public function test_update_changes_fields_and_invalidates_prediction_when_stock_changes(): void
    {
        $product = Product::create([
            'name' => 'Camisa Laravel',
            'price' => 25.00,
            'stock' => 50,
            'sales_prediction' => 'Se agota en 9.0 días',
            'sales_prediction_data' => [
                'text' => 'Se agota en 9.0 días',
                'days_left' => 9.0,
            ],
        ]);

        Redis::shouldReceive('del')
            ->once()
            ->with("product_{$product->id}_prediction");

        $this->putJson("/api/products/{$product->id}", [
            'name' => 'Camisa Laravel Pro',
            'stock' => 30,
        ], $this->apiHeaders())
            ->assertOk()
            ->assertJsonPath('data.name', 'Camisa Laravel Pro')
            ->assertJsonPath('data.stock', 30)
            ->assertJsonPath('data.sales_prediction', null)
            ->assertJsonPath('data.sales_prediction_data', null);
    }

    public function test_demo_product_cannot_be_deleted(): void
    {
        $product = Product::create([
            'name' => 'Camisa Laravel',
            'price' => 25.00,
            'stock' => 50,
        ]);

        $this->assertSame(1, $product->id);

        $this->deleteJson("/api/products/{$product->id}", [], $this->apiHeaders())
            ->assertStatus(422);

        $this->assertDatabaseHas('products', ['id' => 1]);
    }

    public function test_product_can_be_deleted(): void
    {
        Product::create([
            'name' => 'Camisa Laravel',
            'price' => 25.00,
            'stock' => 50,
        ]);

        $product = Product::create([
            'name' => 'Pantalón Django',
            'price' => 45.00,
            'stock' => 20,
        ]);

        Redis::shouldReceive('del')
            ->once()
            ->with("product_{$product->id}_prediction");

        $this->deleteJson("/api/products/{$product->id}", [], $this->apiHeaders())
            ->assertNoContent();

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }
}
