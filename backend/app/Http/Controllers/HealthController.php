<?php

namespace App\Http\Controllers;

use App\Services\HealthService;

class HealthController extends Controller
{
    public function __invoke(HealthService $health)
    {
        $checks = $health->check();
        $healthy = ! in_array(false, $checks, true);

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'checks' => $checks,
        ], $healthy ? 200 : 503);
    }
}
