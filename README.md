# Inventory Forecast

[![CI](https://github.com/jhonemmir/inventory-microservices/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/jhonemmir/inventory-microservices/actions/workflows/ci.yml)
![PHP 8.2](https://img.shields.io/badge/PHP-8.2-777BB4?logo=php&logoColor=white)
![Laravel 12](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white)
![Python 3.12](https://img.shields.io/badge/Python-3.12-3776AB?logo=python&logoColor=white)
![Docker Compose](https://img.shields.io/badge/Docker_Compose-ready-2496ED?logo=docker&logoColor=white)

Sistema de gestión de inventario con **forecast de agotamiento de stock** y arquitectura **event-driven**. Laravel expone la API y el dashboard, un worker en Python calcula la predicción, y RabbitMQ, Redis y MySQL completan el pipeline.

> [!WARNING]
> **Demo de portafolio, no production-ready.** Las credenciales, la API key y los límites del modelo están publicados a propósito para que la demo se pueda probar sin configuración adicional.

![Dashboard de Inventory Forecast](dashboard.png)

*Dashboard server-rendered con selector de producto, gauge de stock, forecast, tendencia y log de eventos.*

## Tabla de contenidos

- [Qué demuestra este proyecto](#qué-demuestra-este-proyecto)
- [Características](#características)
- [Arquitectura](#arquitectura)
- [Decisiones y trade-offs](#decisiones-y-trade-offs)
- [Stack tecnológico](#stack-tecnológico)
- [Inicio rápido](#inicio-rápido)
- [Guía de uso](#guía-de-uso)
- [API](#api)
- [Modelo de forecast](#modelo-de-forecast)
- [Outbox, reintentos y DLQ](#outbox-reintentos-y-dlq)
- [Estructura del proyecto](#estructura-del-proyecto)
- [Configuración](#configuración)
- [Tests y CI](#tests-y-ci)
- [Solución de problemas](#solución-de-problemas)
- [Alcance y próximos pasos](#alcance-y-próximos-pasos)
- [Contribuciones](#contribuciones)
- [Licencia](#licencia)
- [Autor](#autor)

## Qué demuestra este proyecto

No es solo un CRUD con un dashboard. El objetivo es demostrar decisiones de arquitectura y consistencia:

- **Consistencia entre la transacción y el evento:** la venta, el stock y el evento se guardan en una sola transacción; el outbox garantiza que un fallo de RabbitMQ al publicar no pierda la venta.
- **Concurrencia:** la venta bloquea la fila del producto con `SELECT ... FOR UPDATE` para evitar sobreventa cuando llegan solicitudes simultáneas.
- **Mensajería real:** cola durable, mensajes persistentes, dead-letter queue y reintentos con backoff.
- **Worker políglota:** Laravel expone la API y Python procesa el forecast; la comunicación es por contrato de eventos, no por llamadas síncronas.
- **Forecast explicable:** media móvil diaria de 14 días con velocidad, confianza y datos estructurados, no una frase opaca.
- **Operación:** Docker Compose, healthchecks, tests de backend y worker, CI y documentación de API con Scribe.

## Características

- **Forecast de demanda** con media móvil diaria de 14 días.
- **Predicción estructurada** con días restantes, velocidad diaria, confianza y método.
- **CRUD de productos** con selector dinámico en el dashboard.
- **Dashboard con login** y API key para endpoints de escritura.
- **Procesamiento asíncrono** de eventos mediante RabbitMQ.
- **Caché en Redis** con TTL de 24 horas y fallback a MySQL.
- **Outbox pattern** para no perder eventos si RabbitMQ no está disponible.
- **Cola durable con Dead Letter Queue** para mensajes inválidos o fallidos.
- **API REST** documentada con Scribe, con ejemplos en bash, JavaScript, PHP y Python.
- **Dockerizado** con healthchecks y dependencias ordenadas.
- **Health endpoint** para consultar MySQL, Redis y RabbitMQ.
- **Tests y CI** para backend, worker y formato de código.

## Arquitectura

```mermaid
flowchart LR
    Client["Dashboard / cliente HTTP"] -->|"HTTP + API key"| API["Laravel API"]
    API -->|"venta + stock + outbox<br/>en una transacción"| DB[("MySQL")]
    API -.->|"publicación inmediata"| MQ[("RabbitMQ")]
    OUT["Outbox Worker"] -->|"lee pendientes"| DB
    OUT -->|"reintenta con backoff"| MQ
    MQ -->|"sale_created / stock_added"| Worker["Forecast Worker<br/>(Python)"]
    Worker -->|"predicción"| DB
    Worker -->|"caché TTL 24 h"| Redis[("Redis")]
    API -->|"cache-aside"| Redis
```

### Componentes

| Componente | Tecnología | Responsabilidad |
|---|---|---|
| **API** | Laravel 12 / PHP 8.2 | CRUD, ventas, transacciones, dashboard y documentación. |
| **Forecast Worker** | Python 3.12 | Consume eventos, calcula la media móvil y actualiza MySQL y Redis. |
| **Outbox Worker** | Laravel Command | Hace polling cada 5 segundos y reintenta los eventos pendientes. |
| **RabbitMQ** | 3 Management | Cola durable `inventory_events`, exchange `inventory_dlx` y cola `inventory_events_dlq`. |
| **Redis** | Alpine | Caché de predicciones con TTL de 24 horas. |
| **MySQL** | 8.0 | Productos, ventas, predicciones y outbox. |

### Modelo de datos

| Tabla | Campos clave | Propósito |
|---|---|---|
| `products` | `id`, `name`, `price`, `stock`, `sales_prediction`, `sales_prediction_data`, `prediction_updated_at` | Producto, stock y última predicción. |
| `sales` | `id`, `product_id`, `quantity`, `created_at` | Historial de ventas que alimenta el forecast. |
| `outbox_messages` | `id`, `event_type`, `payload`, `status`, `attempts`, `available_at`, `publishing_at`, `published_at`, `last_error` | Eventos pendientes de publicar y su estado. |
| `users` | `id`, `name`, `email`, `password` | Login del dashboard demo. |

### Flujo de una venta

```mermaid
sequenceDiagram
    autonumber
    actor C as Cliente
    participant API as Laravel API
    participant DB as MySQL
    participant MQ as RabbitMQ
    participant W as Forecast Worker
    participant R as Redis

    C->>API: POST /api/sales (X-API-Key)
    API->>DB: BEGIN
    API->>DB: INSERT venta + UPDATE stock + INSERT outbox
    DB-->>API: COMMIT
    alt RabbitMQ disponible
        API->>MQ: publica sale_created
        API-->>C: 201 event_published=true
        MQ-->>W: entrega evento (asíncrono)
        W->>DB: actualiza predicción
        W->>R: SETEX 24 h
    else RabbitMQ caído
        API-->>C: 201 event_published=false
        Note over API,DB: outbox_worker reintenta con backoff
    end
```

El punto clave: la respuesta al cliente no depende de que el worker termine. Si RabbitMQ falla, la venta ya está persistida y el evento queda en el outbox para reintentarse.

### Contrato de eventos

`POST /api/sales` y `POST /api/products/{id}/restock` publican mensajes JSON en `inventory_events`:

```json
{
  "event": "sale_created",
  "product_id": 1,
  "quantity": 5,
  "timestamp": "2026-12-05T23:30:00-05:00"
}
```

```json
{
  "event": "stock_added",
  "product_id": 1,
  "quantity": 20,
  "timestamp": "2026-12-05T23:35:00-05:00"
}
```

El worker valida `event` y `product_id`, y recalcula la predicción a partir de las ventas guardadas en MySQL. `quantity` queda como dato de trazabilidad del evento. Los mensajes inválidos se rechazan y se envían a la DLQ.

## Decisiones y trade-offs

| Decisión | Por qué | Coste / límite |
|---|---|---|
| **Outbox en MySQL** en vez de publicar el evento directamente | La venta y el evento son atómicos; si RabbitMQ cae, el evento no se pierde. | Más complejidad; entrega at-least-once y posible duplicado. |
| **Bloqueo `SELECT ... FOR UPDATE`** en la venta | Evita sobreventa cuando llegan ventas concurrentes del mismo producto. | Serializa las ventas de ese producto y reduce el throughput bajo carga. |
| **RabbitMQ + worker Python** en vez de solo las queues de Laravel | Demuestra desacoplamiento real y un worker políglota con contrato de eventos. | Más infraestructura y observabilidad que mantener. |
| **Redis cache-aside** con fallback a MySQL | Lecturas rápidas sin perder persistencia. | Consistencia eventual y TTL de 24 horas. |
| **Media móvil de 14 días** en vez de un modelo de ML | Es explicable, testeable y no necesita un dataset grande. | No captura estacionalidad, promociones ni quiebres de stock. |
| **Dashboard server-rendered** con JS puntual | El foco está en el backend y la operación, no en montar un SPA. | Menos profundidad de frontend. |
| **Auth de demo** con login + API key | Permite enseñar el flujo de escritura protegida sin montar identidad real. | Las credenciales están publicadas; no es seguridad de producción. |

## Stack tecnológico

| Capa | Tecnologías |
|---|---|
| **Backend** | Laravel 12, PHP 8.2, php-amqplib, Scribe, PHPUnit, Pint |
| **Worker** | Python 3.12, Pandas, SQLAlchemy, mysql-connector-python, Pika, redis-py |
| **Infraestructura** | Docker Compose, MySQL 8.0, Redis Alpine, RabbitMQ 3 Management |
| **Frontend** | Blade, CSS y JavaScript vanilla, ApexCharts, SweetAlert2 |

## Inicio rápido

### Requisitos

- Docker >= 20.10
- Docker Compose >= 2.20 (healthchecks y `depends_on: condition`)
- Git
- Puertos libres: `8000`, `3306`, `6379`, `5672` y `15672`

### Levantar el entorno

```bash
git clone https://github.com/jhonemmir/inventory-microservices.git
cd inventory-microservices
docker compose up --build
```

En el primer arranque, el contenedor del backend:

1. crea `backend/.env` a partir de `.env.example`,
2. genera `APP_KEY`,
3. instala las dependencias de Composer,
4. ejecuta las migraciones,
5. siembra el producto demo (`Camisa Laravel`, stock 50) y el usuario del dashboard.

No hace falta ejecutar `php artisan migrate` a mano. El backend espera a que MySQL, Redis y RabbitMQ estén saludables, y el `outbox_worker` arranca cuando el backend está healthy.

### Servicios y credenciales

| Servicio | URL | Credenciales |
|---|---|---|
| **Dashboard** | http://localhost:8000 | `demo@example.com` / `password` |
| **API (base)** | http://localhost:8000/api | Lectura pública; escritura con API key |
| **Documentación API** | http://localhost:8000/docs | — |
| **Health de la app** | http://localhost:8000/api/health | — |
| **Health del contenedor** | http://localhost:8000/up | — |
| **RabbitMQ Management** | http://localhost:15672 | `inventory` / `inventorypassword` |
| **MySQL** | localhost:3306 | `inventory` / `inventorypassword` · root: `rootpassword` · DB `inventory_db` |
| **Redis** | localhost:6379 | Sin autenticación |

### Detener o reiniciar

```bash
# Detener los servicios sin borrar datos
docker compose down

# Detener y borrar también el volumen de MySQL
docker compose down -v
```

> [!CAUTION]
> `docker compose down -v` elimina la base de datos. Úsalo solo si quieres empezar de cero.

### Autenticación

- El dashboard usa sesión con login. Credenciales demo: `demo@example.com` / `password`.
- Las lecturas de la API (`GET /api/products`, `GET /api/products/{id}`, `GET /api/health`) son públicas.
- Las escrituras (`POST /api/sales`, CRUD de productos, restock y reset) requieren `X-API-Key: demo-api-key` y están limitadas a 60 requests por minuto.
- El endpoint de reset también requiere `DEMO_MODE=true`.
- `DEMO_USER_EMAIL`, `DEMO_USER_PASSWORD` y `API_KEY` se configuran en `backend/.env`.

> [!WARNING]
> **Alcance de seguridad:** esto es una demo. Las credenciales y la API key están en el repositorio y en la documentación; cualquiera que las lea puede entrar. Sirve para demostrar el flujo, no para proteger datos reales.
>
> En producción cambiaría: autenticación con Sanctum/OAuth, roles y policies, secretos fuera del repositorio, TLS, rotación de claves, rate limiting por usuario, auditoría y `DEMO_MODE=false`.

## Guía de uso

El producto demo se crea automáticamente con `id = 1`.

### 1. Registrar una venta

```bash
curl -X POST http://localhost:8000/api/sales \
  -H "Content-Type: application/json" \
  -H "X-API-Key: demo-api-key" \
  -d '{"product_id": 1, "quantity": 5}'
```

La respuesta incluye `event_published`:

- `true`: el evento se publicó en RabbitMQ y el worker lo procesará.
- `false`: la venta quedó guardada, pero RabbitMQ no estaba disponible; el `outbox_worker` la reintentará.

Si no hay stock suficiente, la API responde `422` y no crea la venta.

### 2. Consultar un producto

```bash
curl http://localhost:8000/api/products/1
```

La respuesta incluye el forecast calculado por el worker:

```json
{
  "product": "Camisa Laravel",
  "price": "25.00",
  "stock": 45,
  "ai_prediction": "Se agota en 9.0 días",
  "prediction_text": "Se agota en 9.0 días",
  "prediction": {
    "text": "Se agota en 9.0 días",
    "days_left": 9.0,
    "daily_velocity": 5.0,
    "confidence": "baja",
    "method": "moving_average_14d",
    "sample_days": 1,
    "active_days": 1,
    "calculated_at": "2026-12-05T23:30:00"
  },
  "prediction_updated_at": "2026-12-05T23:30:00+00:00",
  "source": "Redis (RAM)"
}
```

`source` indica de dónde salió la predicción: `Redis (RAM)` si está en caché o `MySQL (Disk)` si se usó el fallback.

### 3. Reabastecer stock

```bash
curl -X POST http://localhost:8000/api/products/1/restock \
  -H "Content-Type: application/json" \
  -H "X-API-Key: demo-api-key" \
  -d '{"quantity": 20}'
```

### 4. Reiniciar la demo

```bash
curl -X POST http://localhost:8000/api/reset \
  -H "Content-Type: application/json" \
  -H "X-API-Key: demo-api-key" \
  -d '{"product_id": 1}'
```

> [!WARNING]
> Este endpoint elimina las ventas del producto, vacía `outbox_messages`, restablece el stock a 50, borra la predicción y limpia la caché de Redis. Solo funciona con `DEMO_MODE=true`; déjalo en `false` fuera de la demo.

### 5. Consultar la salud del sistema

```bash
curl http://localhost:8000/api/health
```

Respuesta esperada:

```json
{
  "status": "ok",
  "checks": {
    "database": true,
    "redis": true,
    "rabbitmq": true
  }
}
```

Si algún servicio falla, responde `503` con `status: "degraded"`. El check de RabbitMQ valida que el puerto AMQP esté accesible; no hace un handshake de autenticación.

## API

| Método | Ruta | Auth | Descripción |
|---|---|---|---|
| `GET` | `/api/health` | Pública | Estado de MySQL, Redis y RabbitMQ. |
| `GET` | `/api/products` | Pública | Lista productos con su última predicción. |
| `GET` | `/api/products/{id}` | Pública | Detalle del producto y forecast. |
| `POST` | `/api/sales` | `X-API-Key` | Registra una venta y dispara el evento. |
| `POST` | `/api/products` | `X-API-Key` | Crea un producto. |
| `PUT` | `/api/products/{id}` | `X-API-Key` | Actualiza nombre, precio o stock. |
| `DELETE` | `/api/products/{id}` | `X-API-Key` | Elimina un producto (el ID 1 está protegido). |
| `POST` | `/api/products/{id}/restock` | `X-API-Key` | Suma stock y emite `stock_added`. |
| `POST` | `/api/reset` | `X-API-Key` + `DEMO_MODE` | Reinicia la simulación. |

### Documentación interactiva

La API está documentada con [Scribe](https://scribe.knuckles.wtf/):

- **HTML interactivo:** http://localhost:8000/docs
- **Colección de Postman:** http://localhost:8000/docs.postman
- **Especificación OpenAPI:** http://localhost:8000/docs.openapi

Incluye ejemplos en bash, JavaScript, PHP y Python, y botón **Try It Out** para probar endpoints desde el navegador.

Si cambias controladores o rutas, regenera la documentación:

```bash
docker compose exec backend php artisan scribe:generate
```

### CRUD de productos

```bash
# Listar productos
curl http://localhost:8000/api/products

# Crear producto
curl -X POST http://localhost:8000/api/products \
  -H "Content-Type: application/json" \
  -H "X-API-Key: demo-api-key" \
  -d '{"name": "Pantalón Django", "price": 45, "stock": 20}'

# Actualizar stock (invalida el forecast anterior)
curl -X PUT http://localhost:8000/api/products/2 \
  -H "Content-Type: application/json" \
  -H "X-API-Key: demo-api-key" \
  -d '{"stock": 35}'

# Eliminar un producto (el producto demo ID 1 está protegido)
curl -X DELETE http://localhost:8000/api/products/2 \
  -H "X-API-Key: demo-api-key"
```

El dashboard incluye un selector para cambiar entre productos sin recargar la página. Al cambiar el stock con `PUT`, la predicción se invalida y se recalcula con el próximo evento de venta o restock. Al eliminar un producto, sus ventas se borran en cascada.

## Modelo de forecast

El worker calcula una **media móvil diaria de 14 días**:

1. Agrupa las ventas por día.
2. Toma como máximo los últimos 14 días, o los días transcurridos desde la primera venta si son menos.
3. Calcula `daily_velocity = unidades_vendidas / días_muestreados`.
4. Calcula `days_left = stock_actual / daily_velocity`.
5. Estima la confianza según los días con ventas y la variación entre días.

### Estados de la predicción

| Estado | Condición | Texto |
|---|---|---|
| Sin stock | `stock <= 0` | `⚠️ ¡CRÍTICO! Sin stock` |
| Sin historial | No hay ventas | `Insuficientes datos` |
| Ventas detenidas | No hay ventas en la ventana | `Ventas detenidas` |
| Crítico | `days_left < 1` | `⚠️ ¡CRÍTICO! Se agota hoy` |
| Normal | `days_left >= 1` | `Se agota en X días` |

### Confianza

- **Baja:** menos de 3 días de muestra o un solo día con ventas.
- **Media:** al menos 3 días de muestra y 2 días con ventas, sin cumplir los criterios de alta.
- **Alta:** al menos 7 días de muestra, 3 días con ventas y coeficiente de variación <= 0.75.

El resultado se guarda como objeto JSON en `products.sales_prediction_data` y en Redis. El campo `sales_prediction` de MySQL y `ai_prediction` de la API se mantienen por compatibilidad con el dashboard; el dato principal es `prediction`.

**Límites del modelo:** no modela estacionalidad, promociones ni quiebres de stock; es un forecast estadístico simple y explicable. Para producción se podría evolucionar a regresión sobre series temporales o Prophet.

## Outbox, reintentos y DLQ

- Cada venta o reabastecimiento crea un registro en `outbox_messages` dentro de la misma transacción que modifica el stock.
- El backend intenta publicar el evento inmediatamente en la cola durable `inventory_events`.
- API y worker reclaman el mensaje con un `UPDATE` atómico (`pending` → `publishing`) para que no lo publiquen dos procesos a la vez.
- Si RabbitMQ está caído, el registro queda `pending`; el `outbox_worker` hace polling cada 5 segundos y reintenta cada mensaje con backoff exponencial (máximo 5 minutos).
- Los mensajes en `publishing` que quedan colgados se recuperan después de 5 minutos.
- Los mensajes inválidos o con errores de procesamiento se envían a `inventory_events_dlq` mediante el exchange `inventory_dlx`.
- La entrega es **at-least-once**. Recalcular una predicción es idempotente, así que un mensaje duplicado no corrompe el stock.

### Estados del outbox

| Estado | Significado |
|---|---|
| `pending` | Esperando publicación; `available_at` define el próximo intento. |
| `publishing` | Reclamado por la API o el worker; si se queda colgado, se recupera a los 5 minutos. |
| `published` | Publicado en RabbitMQ. |

> [!NOTE]
> El outbox cubre el caso de RabbitMQ caído antes de publicar. No usa publisher confirms de RabbitMQ; para producción conviene añadirlos para confirmar que el broker persistió el mensaje.

### Comandos útiles

```bash
# Forzar una pasada del outbox manualmente
docker compose exec backend php artisan outbox:publish

# Ver los reintentos
docker compose logs -f outbox_worker

# Inspeccionar tablas
docker compose exec backend php artisan tinker
>>> App\Models\OutboxMessage::latest()->get();
```

En RabbitMQ Management puedes inspeccionar `inventory_events` y `inventory_events_dlq`.

### Probar la resiliencia

```bash
# 1. Apagar RabbitMQ
docker stop inventory_rabbitmq

# 2. Registrar una venta: responde 201 con event_published=false
curl -X POST http://localhost:8000/api/sales \
  -H "Content-Type: application/json" \
  -H "X-API-Key: demo-api-key" \
  -d '{"product_id": 1, "quantity": 3}'

# 3. El evento queda en outbox_messages como pending
# 4. Volver a levantar RabbitMQ
docker start inventory_rabbitmq

# 5. El outbox worker lo publica y el Forecast Worker actualiza la predicción
docker compose logs -f outbox_worker
```

Ese comportamiento diferencia al proyecto de un CRUD que publica en RabbitMQ sin manejar fallos.

## Estructura del proyecto

```text
inventory-microservices/
├── backend/                     # API Laravel 12
│   ├── app/
│   │   ├── Console/Commands/    # outbox:publish
│   │   ├── Http/Controllers/    # Auth, Health, Product, Sale
│   │   ├── Http/Middleware/     # VerifyApiKey
│   │   ├── Models/              # Product, Sale, OutboxMessage
│   │   └── Services/            # Outbox, RabbitMQ, Health
│   ├── database/
│   │   ├── migrations/          # products, sales, outbox_messages
│   │   └── seeders/             # producto y usuario demo
│   ├── public/
│   │   ├── css/dashboard.css
│   │   └── js/dashboard.js      # dashboard sin build step
│   ├── resources/views/         # dashboard, login y docs
│   └── routes/api.php
├── ai_worker/                   # Forecast Worker Python
│   ├── main.py                  # consumo RabbitMQ + MySQL/Redis
│   ├── predictor.py             # media móvil de 14 días
│   ├── events.py                # validación del contrato
│   └── tests/
├── design-system/               # guía visual del dashboard
├── docker-compose.yml
├── .github/workflows/ci.yml
└── README.md
```

## Configuración

Los valores de `.env.example` y `docker-compose.yml` son para una demo local. No los uses tal cual en producción.

### Variables de entorno

| Variable | Valor demo | Uso |
|---|---|---|
| `APP_URL` | `http://localhost:8000` | URL base de la API y la documentación. |
| `APP_KEY` | Generada al arrancar | Clave de cifrado de Laravel. |
| `DEMO_MODE` | `true` | Habilita `/api/reset`; usa `false` fuera de la demo. |
| `DEMO_USER_EMAIL` / `DEMO_USER_PASSWORD` | `demo@example.com` / `password` | Login del dashboard. |
| `API_KEY` | `demo-api-key` | Header `X-API-Key` para escrituras. |
| `DB_HOST` / `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` | `db` / `inventory_db` / `inventory` / `inventorypassword` | Conexión a MySQL. |
| `REDIS_HOST` / `REDIS_PORT` / `REDIS_PREFIX` | `redis` / `6379` / vacío | Caché. El prefijo debe quedar vacío para compartir claves con Python. |
| `RABBITMQ_HOST` / `RABBITMQ_USER` / `RABBITMQ_PASSWORD` | `rabbitmq` / `inventory` / `inventorypassword` | Conexión a RabbitMQ. |
| `RABBITMQ_QUEUE` / `RABBITMQ_DLX` / `RABBITMQ_DLQ` | `inventory_events` / `inventory_dlx` / `inventory_events_dlq` | Cola durable y dead-letter queue. |

## Tests y CI

Con los servicios levantados:

```bash
# Suite de Laravel (29 tests)
docker compose exec backend php artisan test

# Predictor y validación de eventos del worker (14 tests)
docker compose exec ai_worker python -m unittest discover -s tests -v

# Formato de PHP
docker compose exec backend vendor/bin/pint --test
```

Los tests de backend usan SQLite en memoria y mockean Redis y RabbitMQ; los del worker son unitarios y no necesitan infraestructura. El workflow de GitHub Actions (`.github/workflows/ci.yml`) ejecuta ambas suites y `pint --test` en cada push y pull request.

### Ejecutar los tests sin Docker

Para esta ruta necesitas PHP 8.2 con las extensiones de `backend/Dockerfile`, Composer y Python 3.12.

```bash
# Backend (desde la raíz del repositorio)
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan test
```

```bash
# Worker (desde la raíz del repositorio)
cd ai_worker
python -m venv .venv
source .venv/bin/activate
pip install -r requirements.txt
python -m unittest discover -s tests -v
```

## Solución de problemas

- **Vienes de una versión anterior:** ejecuta `docker compose down -v` antes de levantar. Esta versión cambió el usuario de MySQL, el usuario de RabbitMQ y el nombre de la cola; el volumen antiguo no crea el usuario nuevo.
- **Ya existe un `backend/.env` antiguo:** el entrypoint lo respeta. Bórralo y vuelve a ejecutar `docker compose up` para generarlo de nuevo desde `.env.example`.
- **Los endpoints de escritura devuelven 401:** revisa que `X-API-Key` coincida con `API_KEY` en `backend/.env`.
- **El backend tarda en arrancar la primera vez:** sigue el progreso con `docker compose logs -f backend`.
- **El forecast se queda en "Calculando...":** revisa `docker compose logs -f ai_worker`, el estado de la cola `inventory_events` y que el worker esté consumiendo.
- **Quieres ver los reintentos del outbox:** `docker compose logs -f outbox_worker`.
- **Un mensaje falla en el worker:** revisa la cola `inventory_events_dlq` en RabbitMQ Management.
- **Un puerto está ocupado:** cambia el mapeo en `docker-compose.yml` o detén el servicio que lo usa, por ejemplo con `ss -ltnp | grep 8000`.

## Alcance y próximos pasos

Este repositorio está cerrado como **demo de portafolio**, no como producto production-ready. Lo que queda fuera es intencional:

- Auth de producción, RBAC y gestión de usuarios.
- Secretos fuera del repositorio, TLS, backups y recuperación.
- Observabilidad: métricas, tracing, alertas y dashboards operativos.
- Forecast con estacionalidad, promociones o intervalos de confianza formales.
- SPA o frontend separado.
- Tests E2E de navegador y pruebas de carga.

Si tuviera que llevarlo a producción, empezaría por tres cosas: autenticación y secretos reales, observabilidad/backups, y validación del forecast con datos reales antes de tocar la infraestructura.

## Contribuciones

Este repositorio es una demo de portafolio. Si encuentras un bug o quieres proponer una mejora, abre un issue o un pull request con el contexto y los pasos para reproducirlo.

## Licencia

Este repositorio no incluye un archivo de licencia. El código se publica como demo de portafolio; si quieres reutilizarlo o adaptarlo, contacta al autor.

> El `composer.json` del backend conserva la licencia MIT del esqueleto de Laravel; el proyecto no incluye un `LICENSE` propio.

## Autor

**Jhon Emmir**

- **GitHub:** [jhonemmir](https://github.com/jhonemmir)
- **LinkedIn:** [emmir](https://www.linkedin.com/in/emmir)
- **Repositorio:** [inventory-microservices](https://github.com/jhonemmir/inventory-microservices)

---

⭐ Si te gusta este proyecto, ¡dale una estrella!
