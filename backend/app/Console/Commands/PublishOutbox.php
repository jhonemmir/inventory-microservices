<?php

namespace App\Console\Commands;

use App\Services\OutboxService;
use App\Services\RabbitMQService;
use Illuminate\Console\Command;

class PublishOutbox extends Command
{
    protected $signature = 'outbox:publish
                            {--loop : Ejecutar continuamente}
                            {--sleep=5 : Segundos entre cada ciclo}';

    protected $description = 'Publica en RabbitMQ los eventos pendientes del outbox';

    public function handle(OutboxService $outbox, RabbitMQService $mq): int
    {
        while (true) {
            $result = $outbox->flush($mq);

            if ($result['processed'] > 0) {
                $this->info(sprintf(
                    'Outbox: %d publicados, %d fallidos.',
                    $result['published'],
                    $result['failed'],
                ));
            }

            if (! $this->option('loop')) {
                break;
            }

            sleep(max(1, (int) $this->option('sleep')));
        }

        return self::SUCCESS;
    }
}
