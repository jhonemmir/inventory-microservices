<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\OutboxService;
use App\Services\RabbitMQService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

/**
 * @group Gestión de Inventario
 *
 * APIs para consultar y gestionar productos, stock y predicciones de agotamiento.
 *
 * Las predicciones se almacenan tanto en Redis (para acceso rápido) como en MySQL
 * (para persistencia). El endpoint muestra de dónde proviene la predicción actual.
 */
class ProductController extends Controller
{
    /**
     * Listar Productos
     *
     * Devuelve todos los productos con su stock y la última predicción conocida.
     *
     * @response scenario="Listado de productos" [
     *   {
     *     "id": 1,
     *     "name": "Camisa Laravel",
     *     "price": "25.00",
     *     "stock": 50,
     *     "ai_prediction": "Calculando...",
     *     "prediction": null
     *   }
     * ]
     */
    public function index()
    {
        $products = Product::orderBy('id')->get()->map(fn (Product $product) => [
            'id' => $product->id,
            'name' => $product->name,
            'price' => $product->price,
            'stock' => $product->stock,
            'ai_prediction' => $product->sales_prediction ?? 'Calculando...',
            'prediction' => $product->sales_prediction_data,
        ]);

        return response()->json($products);
    }

    /**
     * Consultar Producto
     *
     * Obtiene la información actual del producto, incluyendo la predicción de agotamiento de stock
     * calculada por el Forecast Worker y la fuente de los datos (Redis o MySQL).
     *
     * La respuesta incluye:
     * - Información básica del producto (nombre, precio, stock actual)
     * - Texto de la predicción para mostrar en el dashboard
     * - Objeto estructurado con días restantes, velocidad diaria y confianza
     * - Fuente de la predicción (Redis para acceso rápido o MySQL como respaldo)
     *
     * @urlParam id integer required ID del producto a consultar. Example: 1
     *
     * @response scenario="Producto con predicción en Redis" {
     *   "product": "Camisa Laravel",
     *   "price": "25.00",
     *   "stock": 45,
     *   "ai_prediction": "Se agota en 9.0 días",
     *   "prediction_text": "Se agota en 9.0 días",
     *   "prediction": {
     *     "text": "Se agota en 9.0 días",
     *     "days_left": 9.0,
     *     "daily_velocity": 5.0,
     *     "confidence": "baja",
     *     "method": "moving_average_14d",
     *     "sample_days": 1,
     *     "active_days": 1,
     *     "calculated_at": "2026-12-06T01:00:00"
     *   },
     *   "prediction_updated_at": "2026-12-06T01:00:00+00:00",
     *   "source": "Redis (RAM)"
     * }
     * @response scenario="Producto sin predicción aún" {
     *   "product": "Camisa Laravel",
     *   "price": "25.00",
     *   "stock": 50,
     *   "ai_prediction": "Calculando...",
     *   "prediction_text": "Calculando...",
     *   "prediction": null,
     *   "prediction_updated_at": null,
     *   "source": "MySQL (Disk)"
     * }
     * @response 404 scenario="Producto no encontrado" {
     *   "message": "No query results for model [App\\Models\\Product] 999"
     * }
     */
    public function show($id)
    {
        $redisKey = "product_{$id}_prediction";
        $redisAvailable = true;
        $predictionRaw = null;

        try {
            $predictionRaw = Redis::get($redisKey);
        } catch (\Throwable) {
            $redisAvailable = false;
        }

        $product = Product::findOrFail($id);
        $predictionData = $this->decodePrediction($predictionRaw);

        if (! $predictionData) {
            $predictionData = $product->sales_prediction_data;
        }

        $predictionText = $predictionData['text'] ?? $product->sales_prediction ?? 'Calculando...';

        if ($redisAvailable) {
            try {
                $redisAvailable = (bool) Redis::exists($redisKey);
            } catch (\Throwable) {
                $redisAvailable = false;
            }
        }

        return response()->json([
            'product' => $product->name,
            'price' => $product->price,
            'stock' => $product->stock,
            'ai_prediction' => $predictionText,
            'prediction_text' => $predictionText,
            'prediction' => $predictionData,
            'prediction_updated_at' => $product->prediction_updated_at?->toIso8601String(),
            'source' => $redisAvailable ? 'Redis (RAM)' : 'MySQL (Disk)',
        ]);
    }

    /**
     * Crear Producto
     *
     * @authenticated
     *
     * @bodyParam name string required Nombre del producto. Example: Pantalón Django
     * @bodyParam price number required Precio unitario. Example: 45.00
     * @bodyParam stock integer required Stock inicial. Example: 20
     *
     * @response 201 scenario="Producto creado" {
     *   "message": "Producto creado",
     *   "data": {
     *     "id": 2,
     *     "name": "Pantalón Django",
     *     "price": "45.00",
     *     "stock": 20,
     *     "sales_prediction": null,
     *     "sales_prediction_data": null,
     *     "prediction_updated_at": null
     *   }
     * }
     * @response 422 scenario="Validación fallida" {
     *   "message": "The given data was invalid.",
     *   "errors": {
     *     "name": ["The name field is required."]
     *   }
     * }
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'price' => 'required|numeric|min:0',
            'stock' => 'required|integer|min:0',
        ]);

        $product = Product::create($validated);

        return response()->json([
            'message' => 'Producto creado',
            'data' => $product->fresh(),
        ], 201);
    }

    /**
     * Actualizar Producto
     *
     * Si cambia el stock, se invalida la predicción anterior hasta que el worker
     * procese el siguiente evento.
     *
     * @authenticated
     *
     * @urlParam id integer required ID del producto a actualizar. Example: 2
     *
     * @bodyParam name string Nombre del producto. Example: Pantalón Django
     * @bodyParam price number Precio unitario. Example: 49.00
     * @bodyParam stock integer Stock actual. Example: 25
     *
     * @response scenario="Producto actualizado" {
     *   "message": "Producto actualizado",
     *   "data": {
     *     "id": 2,
     *     "name": "Pantalón Django",
     *     "price": "49.00",
     *     "stock": 25,
     *     "sales_prediction": null,
     *     "sales_prediction_data": null,
     *     "prediction_updated_at": null
     *   }
     * }
     * @response 404 scenario="Producto no encontrado" {
     *   "message": "No query results for model [App\\Models\\Product] 999"
     * }
     */
    public function update(Request $request, $id)
    {
        $product = Product::findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'price' => 'sometimes|required|numeric|min:0',
            'stock' => 'sometimes|required|integer|min:0',
        ]);

        if (array_key_exists('stock', $validated) && (int) $validated['stock'] !== $product->stock) {
            $validated['sales_prediction'] = null;
            $validated['sales_prediction_data'] = null;
            $validated['prediction_updated_at'] = null;

            try {
                Redis::del("product_{$product->id}_prediction");
            } catch (\Throwable) {
                // La actualización en MySQL sigue siendo válida aunque Redis esté caído.
            }
        }

        $product->update($validated);

        return response()->json([
            'message' => 'Producto actualizado',
            'data' => $product->fresh(),
        ]);
    }

    /**
     * Eliminar Producto
     *
     * El producto de demostración (ID 1) está protegido para no romper el dashboard.
     *
     * @authenticated
     *
     * @urlParam id integer required ID del producto a eliminar. Example: 2
     *
     * @response 204 scenario="Producto eliminado"
     * @response 422 scenario="Producto de demostración protegido" {
     *   "message": "El producto de demostración no se puede eliminar."
     * }
     */
    public function destroy($id)
    {
        $product = Product::findOrFail($id);

        if ($product->id === 1) {
            return response()->json([
                'message' => 'El producto de demostración no se puede eliminar.',
            ], 422);
        }

        try {
            Redis::del("product_{$product->id}_prediction");
        } catch (\Throwable) {
            // La eliminación en MySQL sigue siendo válida aunque Redis esté caído.
        }

        $product->delete();

        return response()->json(null, 204);
    }

    /**
     * Reabastecer Stock
     *
     * Agrega unidades al inventario del producto y dispara un evento a RabbitMQ para que
     * el Forecast Worker recalcule la predicción de agotamiento basándose en el nuevo stock.
     *
     * @authenticated
     *
     * @urlParam id integer required ID del producto a reabastecer. Example: 1
     *
     * @bodyParam quantity integer required Cantidad de unidades a agregar al stock. Debe ser mayor a 0. Example: 20
     *
     * @response scenario="Stock reabastecido exitosamente" {
     *   "message": "Stock actualizado",
     *   "new_stock": 70,
     *   "event_published": true
     * }
     * @response 422 scenario="Validación fallida" {
     *   "message": "The given data was invalid.",
     *   "errors": {
     *     "quantity": ["The quantity field is required."]
     *   }
     * }
     * @response 404 scenario="Producto no encontrado" {
     *   "message": "No query results for model [App\\Models\\Product] 999"
     * }
     */
    public function restock(Request $request, RabbitMQService $mqService, OutboxService $outboxService, $id)
    {
        $validated = $request->validate([
            'quantity' => 'required|integer|min:1',
        ]);

        [$product, $outboxMessage] = DB::transaction(function () use ($id, $validated, $outboxService) {
            $product = Product::findOrFail($id);
            $product->increment('stock', $validated['quantity']);

            $outboxMessage = $outboxService->enqueue('stock_added', [
                'event' => 'stock_added',
                'product_id' => $product->id,
                'quantity' => $validated['quantity'],
                'timestamp' => now()->toIso8601String(),
            ]);

            return [$product, $outboxMessage];
        });

        $product->refresh();
        $published = $outboxService->publishNow($outboxMessage, $mqService) === true;

        return response()->json([
            'message' => 'Stock actualizado',
            'new_stock' => $product->stock,
            'event_published' => $published,
        ]);
    }

    private function decodePrediction(?string $raw): ?array
    {
        if (! is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }
}
