<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\SaleController;
use App\Http\Middleware\VerifyApiKey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;

// Lectura pública
Route::get('/health', HealthController::class);
Route::get('/products', [ProductController::class, 'index']);
Route::get('/products/{id}', [ProductController::class, 'show']);

// Escritura protegida por API key y rate limiting
Route::middleware(['throttle:60,1', VerifyApiKey::class])->group(function () {
    Route::post('/sales', [SaleController::class, 'store']);
    Route::post('/products', [ProductController::class, 'store']);
    Route::put('/products/{id}', [ProductController::class, 'update']);
    Route::delete('/products/{id}', [ProductController::class, 'destroy']);
    Route::post('/products/{id}/restock', [ProductController::class, 'restock']);

    /**
     * Reiniciar Simulación
     *
     * ⚠️ **ZONA DE PELIGRO** ⚠️
     *
     * Este endpoint borra el historial de ventas del producto seleccionado en MySQL, restablece su stock
     * a 50 unidades, elimina la predicción y borra la memoria caché de Redis.
     *
     * **Se usa únicamente para reiniciar la demo desde cero.** No usar en producción.
     *
     * Acciones realizadas:
     * - Elimina las ventas del producto seleccionado
     * - Elimina los eventos pendientes de `outbox_messages`
     * - Restablece el stock del producto seleccionado a 50 unidades
     * - Elimina la predicción de ventas del producto
     * - Borra la caché de Redis para la predicción del producto
     *
     * Solo funciona si `DEMO_MODE=true`.
     *
     * @authenticated
     *
     * @group Sistema
     *
     * @bodyParam product_id integer ID del producto a reiniciar. Default: 1. Example: 1
     *
     * @response scenario="Simulación reiniciada exitosamente" {
     *   "message": "Simulación reiniciada"
     * }
     * @response 403 scenario="Reset deshabilitado" {
     *   "message": "El reset solo está disponible en modo demo."
     * }
     */
    Route::post('/reset', function (Request $request) {
        abort_unless(config('app.demo_mode'), 403, 'El reset solo está disponible en modo demo.');

        $validated = $request->validate([
            'product_id' => 'sometimes|integer|exists:products,id',
        ]);

        $productId = $validated['product_id'] ?? 1;

        DB::table('sales')->where('product_id', $productId)->delete();
        DB::table('outbox_messages')->truncate();

        DB::table('products')->where('id', $productId)->update([
            'stock' => 50,
            'sales_prediction' => null,
            'sales_prediction_data' => null,
            'prediction_updated_at' => null,
        ]);

        Redis::del("product_{$productId}_prediction");

        return response()->json(['message' => 'Simulación reiniciada']);
    });
});
