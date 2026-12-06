<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Sale;
use App\Services\OutboxService;
use App\Services\RabbitMQService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @group Gestión de Ventas
 *
 * Endpoints para procesar transacciones de ventas y eventos asíncronos.
 *
 * Cuando se registra una venta, el sistema:
 * 1. Guarda la transacción en MySQL
 * 2. Actualiza el stock del producto
 * 3. Envía un evento a RabbitMQ para procesamiento asíncrono por el Forecast Worker
 * 4. El Forecast Worker calcula y actualiza la predicción de agotamiento de stock
 */
class SaleController extends Controller
{
    /**
     * Registrar Nueva Venta
     *
     * Este endpoint recibe una orden de compra, la guarda en MySQL y envía un evento asíncrono
     * a RabbitMQ ('inventory_events') para que el Forecast Worker procese la predicción de stock.
     *
     * El evento en RabbitMQ contiene información sobre la venta y permite al Forecast Worker
     * recalcular las predicciones de cuándo se agotará el inventario basándose en la velocidad de ventas.
     *
     * @authenticated
     *
     * @bodyParam product_id integer required ID del producto a vender. Debe existir en la base de datos. Example: 1
     * @bodyParam quantity integer required Cantidad de unidades a vender. Debe ser mayor a 0. Example: 5
     *
     * @response 201 scenario="Venta registrada exitosamente" {
     *   "message": "Venta registrada y notificada al Forecast Worker",
     *   "data": {
     *     "id": 15,
     *     "product_id": 1,
     *     "quantity": 5,
     *     "created_at": "2024-01-15T10:30:00.000000Z",
     *     "updated_at": "2024-01-15T10:30:00.000000Z"
     *   },
     *   "event_published": true
     * }
     * @response 422 scenario="Validación fallida" {
     *   "message": "The given data was invalid.",
     *   "errors": {
     *     "product_id": ["The product id field is required."],
     *     "quantity": ["The quantity must be at least 1."]
     *   }
     * }
     * @response 404 scenario="Producto no encontrado" {
     *   "message": "No query results for model [App\\Models\\Product] 999"
     * }
     */
    public function store(Request $request, RabbitMQService $mqService, OutboxService $outboxService)
    {
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'quantity' => 'required|integer|min:1',
        ]);

        $timestamp = now()->toIso8601String();

        [$sale, $outboxMessage] = DB::transaction(function () use ($validated, $timestamp, $outboxService) {
            // Bloquea la fila para que dos ventas concurrentes no puedan
            // vender más unidades de las que hay en stock.
            $product = Product::query()
                ->lockForUpdate()
                ->findOrFail($validated['product_id']);

            if ($product->stock < $validated['quantity']) {
                throw ValidationException::withMessages([
                    'quantity' => "Stock insuficiente. Disponible: {$product->stock} unidades.",
                ]);
            }

            $sale = Sale::create([
                'product_id' => $validated['product_id'],
                'quantity' => $validated['quantity'],
            ]);

            $product->decrement('stock', $validated['quantity']);

            $outboxMessage = $outboxService->enqueue('sale_created', [
                'event' => 'sale_created',
                'product_id' => $sale->product_id,
                'quantity' => $sale->quantity,
                'timestamp' => $timestamp,
            ]);

            return [$sale, $outboxMessage];
        });

        $published = $outboxService->publishNow($outboxMessage, $mqService) === true;

        return response()->json([
            'message' => $published
                ? 'Venta registrada y notificada al Forecast Worker'
                : 'Venta registrada; la predicción se procesará en segundo plano',
            'data' => $sale,
            'event_published' => $published,
        ], 201);
    }
}
