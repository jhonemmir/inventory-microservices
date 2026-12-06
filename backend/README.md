# Backend · Laravel 12

API REST del proyecto **Inventory Forecast**. La documentación completa, arquitectura, credenciales de demo y decisiones están en el [README principal](../README.md).

## Responsabilidades

- Gestionar productos, ventas y stock.
- Persistir eventos en `outbox_messages` dentro de la misma transacción que la venta.
- Publicar eventos en RabbitMQ y reintentar los pendientes con `outbox:publish`.
- Leer el forecast desde Redis con fallback a MySQL.
- Exponer documentación interactiva con Scribe.
- Servir el dashboard autenticado.

## Endpoints

| Método | Ruta | Auth |
|---|---|---|
| GET | `/api/health` | Pública |
| GET | `/api/products` | Pública |
| GET | `/api/products/{id}` | Pública |
| POST | `/api/sales` | `X-API-Key` |
| POST | `/api/products` | `X-API-Key` |
| PUT | `/api/products/{id}` | `X-API-Key` |
| DELETE | `/api/products/{id}` | `X-API-Key` |
| POST | `/api/products/{id}/restock` | `X-API-Key` |
| POST | `/api/reset` | `X-API-Key` + `DEMO_MODE` |

La documentación interactiva está en `/docs`.

## Comandos útiles

```bash
# Desde la raíz del repositorio
docker compose up --build
docker compose exec backend php artisan test
docker compose exec backend vendor/bin/pint --test
docker compose exec backend php artisan outbox:publish
docker compose exec backend php artisan scribe:generate
```

## Estructura relevante

```text
app/
  Console/Commands/PublishOutbox.php   Reintenta eventos pendientes
  Http/Controllers/                    Sale, Product, Health, Auth
  Http/Middleware/VerifyApiKey.php      Protege escrituras
  Models/                              Product, Sale, User, OutboxMessage
  Services/                            RabbitMQ, Outbox, Health
database/migrations/                   Esquema de productos, ventas y outbox
tests/Feature/                         Ventas, stock, outbox, auth, health y CRUD
```

## Configuración

El backend crea su `.env` desde `.env.example` en el primer arranque. Las variables relevantes son:

- `DB_*`: conexión MySQL.
- `REDIS_*`: caché del forecast.
- `RABBITMQ_*`: cola durable y dead-letter queue.
- `API_KEY`: clave de escritura de la demo.
- `DEMO_USER_EMAIL` / `DEMO_USER_PASSWORD`: login del dashboard.
- `DEMO_MODE`: habilita `/api/reset`.

No uses estos valores en producción.
