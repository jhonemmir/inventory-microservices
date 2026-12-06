<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class HealthService
{
    public function check(): array
    {
        return [
            'database' => $this->checkDatabase(),
            'redis' => $this->checkRedis(),
            'rabbitmq' => $this->checkRabbitMQ(),
        ];
    }

    private function checkDatabase(): bool
    {
        try {
            DB::select('SELECT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function checkRedis(): bool
    {
        try {
            Redis::connection()->ping();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function checkRabbitMQ(): bool
    {
        $connection = @fsockopen(
            config('rabbitmq.host'),
            (int) config('rabbitmq.port'),
            $errno,
            $errstr,
            1.0,
        );

        if ($connection === false) {
            return false;
        }

        fclose($connection);

        return true;
    }
}
