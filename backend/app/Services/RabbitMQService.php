<?php

namespace App\Services;

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Wire\AMQPTable;
use RuntimeException;

class RabbitMQService
{
    public function publish(array $message, ?string $queue = null): void
    {
        $queue = $queue ?? config('rabbitmq.queue', 'inventory_events');
        $dlx = config('rabbitmq.dead_letter_exchange', 'inventory_dlx');
        $dlq = config('rabbitmq.dead_letter_queue', 'inventory_events_dlq');
        $dlqRoutingKey = config('rabbitmq.dead_letter_routing_key', 'inventory_events_dlq');

        if (! config('rabbitmq.user') || ! config('rabbitmq.password')) {
            throw new RuntimeException('Faltan RABBITMQ_USER y RABBITMQ_PASSWORD en la configuración.');
        }

        $connection = new AMQPStreamConnection(
            config('rabbitmq.host'),
            config('rabbitmq.port'),
            config('rabbitmq.user'),
            config('rabbitmq.password'),
        );

        $channel = null;

        try {
            $channel = $connection->channel();

            $channel->exchange_declare($dlx, 'direct', false, true, false);
            $channel->queue_declare($dlq, false, true, false, false);
            $channel->queue_bind($dlq, $dlx, $dlqRoutingKey);

            $arguments = new AMQPTable([
                'x-dead-letter-exchange' => $dlx,
                'x-dead-letter-routing-key' => $dlqRoutingKey,
            ]);

            $channel->queue_declare($queue, false, true, false, false, false, $arguments);

            $msg = new AMQPMessage(json_encode($message), [
                'delivery_mode' => 2,
            ]);

            $channel->basic_publish($msg, '', $queue);
        } finally {
            if ($channel !== null && $channel->is_open()) {
                $channel->close();
            }

            if ($connection->isConnected()) {
                $connection->close();
            }
        }
    }
}
