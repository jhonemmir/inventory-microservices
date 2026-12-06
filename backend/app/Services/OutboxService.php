<?php

namespace App\Services;

use App\Models\OutboxMessage;
use Illuminate\Support\Facades\Log;
use Throwable;

class OutboxService
{
    public function enqueue(string $eventType, array $payload): OutboxMessage
    {
        return OutboxMessage::create([
            'event_type' => $eventType,
            'payload' => $payload,
            'status' => 'pending',
            'attempts' => 0,
            'available_at' => now(),
        ]);
    }

    /**
     * Intenta publicar un mensaje inmediatamente.
     *
     * Devuelve true si se publicó, false si falló y null si otro proceso
     * (por ejemplo, el worker de outbox) ya lo había reclamado.
     */
    public function publishNow(OutboxMessage $message, RabbitMQService $mq): ?bool
    {
        $claimed = OutboxMessage::query()
            ->whereKey($message->getKey())
            ->where('status', 'pending')
            ->where(function ($query) {
                $query->whereNull('available_at')
                    ->orWhere('available_at', '<=', now());
            })
            ->update([
                'status' => 'publishing',
                'publishing_at' => now(),
            ]);

        if ($claimed === 0) {
            return null;
        }

        // La reclamación se hizo con un UPDATE directo; refrescamos el modelo
        // para que los campos status/publishing_at se actualicen correctamente
        // al marcarlo como publicado o fallido.
        $message->refresh();

        try {
            $mq->publish($message->payload);
            $message->markAsPublished();

            return true;
        } catch (Throwable $e) {
            $message->markAsFailed($e->getMessage());

            Log::error('No se pudo publicar un evento del outbox.', [
                'outbox_id' => $message->id,
                'event' => $message->event_type,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function flush(RabbitMQService $mq, int $limit = 50): array
    {
        $this->reclaimStale();

        $messages = OutboxMessage::pending()
            ->due()
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $published = 0;
        $failed = 0;

        foreach ($messages as $message) {
            $result = $this->publishNow($message, $mq);

            if ($result === true) {
                $published++;
            } elseif ($result === false) {
                $failed++;
            }
        }

        return [
            'published' => $published,
            'failed' => $failed,
            'processed' => $published + $failed,
        ];
    }

    private function reclaimStale(): void
    {
        OutboxMessage::where('status', 'publishing')
            ->where('publishing_at', '<', now()->subMinutes(5))
            ->update([
                'status' => 'pending',
                'publishing_at' => null,
            ]);
    }
}
