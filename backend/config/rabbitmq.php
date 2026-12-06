<?php

return [

    /*
    |--------------------------------------------------------------------------
    | RabbitMQ
    |--------------------------------------------------------------------------
    |
    | Configuración de la cola usada para comunicar el backend con el worker
    | de Python. Los valores por defecto funcionan con docker compose.
    |
    */

    'host' => env('RABBITMQ_HOST', 'rabbitmq'),
    'port' => (int) env('RABBITMQ_PORT', 5672),
    'user' => env('RABBITMQ_USER'),
    'password' => env('RABBITMQ_PASSWORD'),
    'queue' => env('RABBITMQ_QUEUE', 'inventory_events'),
    'dead_letter_exchange' => env('RABBITMQ_DLX', 'inventory_dlx'),
    'dead_letter_queue' => env('RABBITMQ_DLQ', 'inventory_events_dlq'),
    'dead_letter_routing_key' => env('RABBITMQ_DLQ_ROUTING_KEY', 'inventory_events_dlq'),

];
