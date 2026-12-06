<?php

namespace Tests\Feature;

use App\Models\OutboxMessage;
use App\Services\RabbitMQService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class OutboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_publishes_pending_message(): void
    {
        $payload = [
            'event' => 'sale_created',
            'product_id' => 1,
            'quantity' => 2,
            'timestamp' => now()->toIso8601String(),
        ];

        $message = $this->createMessage(['payload' => $payload]);

        $this->mock(RabbitMQService::class, function (MockInterface $mock) use ($payload) {
            $mock->shouldReceive('publish')->once()->with($payload);
        });

        $this->artisan('outbox:publish')->assertSuccessful();

        $this->assertDatabaseHas('outbox_messages', [
            'id' => $message->id,
            'status' => 'published',
        ]);
    }

    public function test_command_keeps_failed_message_for_retry(): void
    {
        $message = $this->createMessage();

        $this->mock(RabbitMQService::class, function (MockInterface $mock) {
            $mock->shouldReceive('publish')->once()->andThrow(new RuntimeException('RabbitMQ down'));
        });

        $this->artisan('outbox:publish')->assertSuccessful();

        $message->refresh();

        $this->assertSame('pending', $message->status);
        $this->assertSame(1, $message->attempts);
        $this->assertNotNull($message->available_at);
        $this->assertNotNull($message->last_error);
    }

    public function test_command_ignores_already_published_messages(): void
    {
        $this->createMessage([
            'status' => 'published',
            'published_at' => now(),
        ]);

        $this->mock(RabbitMQService::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('publish');
        });

        $this->artisan('outbox:publish')->assertSuccessful();
    }

    private function createMessage(array $attributes = []): OutboxMessage
    {
        return OutboxMessage::create(array_merge([
            'event_type' => 'sale_created',
            'payload' => [
                'event' => 'sale_created',
                'product_id' => 1,
                'quantity' => 1,
                'timestamp' => now()->toIso8601String(),
            ],
            'status' => 'pending',
            'attempts' => 0,
            'available_at' => now(),
        ], $attributes));
    }
}
