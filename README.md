# 📦 Sistema de Inventario Event-Driven con Forecast de Demanda

Sistema de gestión de inventario con forecast de agotamiento de stock. Arquitectura event-driven que utiliza Laravel (backend API), Python (forecast worker), RabbitMQ (mensajería), Redis (caché) y MySQL (base de datos).

> **Estado:** demo funcional de portafolio. No está pensada para producción: las credenciales, la API key y los límites del modelo están documentados a propósito.

## 🎯 Qué demuestra este proyecto

No es solo un CRUD con un dashboard bonito. El objetivo es demostrar decisiones de arquitectura y consistencia:

- **Consistencia entre la transacción y el evento:** venta, stock y evento se guardan juntos en una transacción; el outbox garantiza que un fallo de RabbitMQ no pierda la venta.
- **Mensajería real:** cola durable, mensajes persistentes, dead-letter queue y reintentos con backoff.
- **Worker políglota:** Laravel expone la API y el worker en Python procesa el forecast; la comunicación es por contrato de eventos, no por llamadas síncronas.
- **Forecast explicable:** media móvil diaria de 14 días, con velocidad, confianza y datos estructurados en lugar de una frase opaca.
- **Operación:** Docker Compose, healthchecks, tests de backend y worker, CI y documentación de API con Scribe.

## ✨ Características Principales

- 🤖 **Forecast de demanda** con media móvil diaria de 14 días
- 📈 **Predicción estructurada** con días restantes, velocidad diaria y confianza
- 🧾 **CRUD de productos** con selector dinámico en el dashboard
- 🔐 **Dashboard con login** y API key para endpoints de escritura
- 🔄 **Procesamiento asíncrono** de eventos mediante RabbitMQ
- ⚡ **Caché en Redis** para acceso rápido a predicciones
- 📤 **Outbox pattern** para no perder eventos si RabbitMQ no está disponible
- 🛟 **Cola durable con Dead Letter Queue** para mensajes inválidos o fallidos
- 📊 **API REST** completamente documentada con Scribe
- 🐳 **Dockerizado** para fácil despliegue y desarrollo
- ❤️ **Health endpoint** para consultar MySQL, Redis y RabbitMQ

## 🏗️ Arquitectura del Sistema

El sistema está compuesto por los siguientes componentes:

```
┌─────────────┐      ┌──────────────┐      ┌─────────────┐
│   Cliente   │──────│  Laravel API │──────│   MySQL     │
│  (Frontend) │      │   (Backend)  │      │  (Base de   │
│             │      │              │      │   Datos)    │
└─────────────┘      └──────┬───────┘      └─────────────┘
                            │
                            │ Eventos
                            ▼
                    ┌──────────────┐
                    │   RabbitMQ   │
                    │  (Mensajería)│
                    └──────┬───────┘
                           │
                           │ Consumo
                           ▼
                    ┌──────────────┐      ┌─────────────┐
                    │  Forecast    │◄─────│    Redis    │
                    │   Worker     │      │   (Caché)   │
                    └──────────────┘      └─────────────┘
```

### Componentes

- **Backend (Laravel)**: API REST principal que gestiona ventas, productos y stock. Persiste cada evento en una tabla de outbox antes de intentar publicarlo.
- **Forecast Worker (Python)**: Procesa eventos de ventas y reabastecimientos desde RabbitMQ y calcula el forecast de agotamiento de stock.
- **Outbox Worker (Laravel)**: Reintenta cada 5 segundos los eventos que no pudieron publicarse en RabbitMQ.
- **RabbitMQ**: Cola durable `inventory_events`, exchange de dead-letter y cola `inventory_events_dlq`.
- **Redis**: Caché en memoria para el forecast (TTL: 24 horas).
- **MySQL**: Base de datos persistente para productos, ventas, predicciones y outbox.

### Flujo de Trabajo

1. Se registra una venta mediante `POST /api/sales`.
2. En una misma transacción se guarda la venta, se descuenta el stock y se escribe el evento en `outbox_messages`.
3. El backend intenta publicar el evento en RabbitMQ inmediatamente.
4. Si RabbitMQ falla, el `outbox_worker` reintenta el envío con backoff.
5. El Forecast Worker consume el evento, calcula la predicción y actualiza MySQL y Redis.

## 🧠 Decisiones y trade-offs

| Decisión | Por qué | Coste / límite |
|---|---|---|
| **Outbox en MySQL** en vez de publicar el evento directamente | La venta y el evento son atómicos; si RabbitMQ cae, el evento no se pierde | Más complejidad; entrega at-least-once y posible duplicado |
| **RabbitMQ + worker Python** en vez de solo las queues de Laravel | Demuestra desacoplamiento real y un worker políglota con contrato de eventos | Más infraestructura y observabilidad que mantener |
| **Redis cache-aside** con fallback a MySQL | Lecturas rápidas sin perder persistencia | Consistencia eventual y TTL de 24 horas |
| **Media móvil de 14 días** en vez de un modelo de ML | Es explicable, testeable y no necesita un dataset grande | No captura estacionalidad, promociones ni quiebres de stock |
| **Dashboard server-rendered** con JS puntual | El foco está en el backend y la operación, no en montar un SPA | Menos profundidad de frontend |
| **Auth de demo** con login + API key | Permite enseñar el flujo de escritura protegida sin montar identidad real | Las credenciales están publicadas; no es seguridad de producción |

## 🛠️ Stack Tecnológico

### Backend
- **Laravel 12.x** - Framework PHP
- **PHP 8.2** - Lenguaje de programación
- **Scribe** - Generador de documentación API

### Forecast Worker (Python)
- **Python 3.12** - Lenguaje de programación
- **Pandas** - Análisis de datos
- **SQLAlchemy** - ORM para MySQL
- **Pika** - Cliente RabbitMQ
- **Redis** - Cliente Python para Redis

### Infraestructura
- **Docker & Docker Compose** - Contenedores
- **MySQL 8.0** - Base de datos
- **Redis Alpine** - Caché en memoria
- **RabbitMQ 3 Management** - Mensajería

## 🚀 Instalación y Despliegue

### Requisitos Previos

- Docker >= 20.10
- Docker Compose >= 2.20 (por los healthchecks y `depends_on: condition`)
- Git
- Puertos libres: 8000, 3306, 6379, 5672, 15672

### Instalación rápida

1. **Clonar el repositorio**
```bash
git clone <repository-url>
cd inventory-microservices
```

2. **Iniciar todos los servicios**
```bash
docker compose up --build
```

La primera vez, el contenedor del backend se encarga automáticamente de:

- crear `backend/.env` a partir de `.env.example`,
- generar `APP_KEY`,
- instalar las dependencias de Composer,
- ejecutar las migraciones,
- sembrar el producto de demostración (`Camisa Laravel`, stock inicial 50) y el usuario demo del dashboard.

No hace falta ejecutar `php artisan migrate` a mano. El backend espera a que MySQL, Redis y RabbitMQ estén saludables antes de arrancar. También se levanta `outbox_worker` para reintentar eventos pendientes.

Para detener los servicios:

```bash
docker compose down
```

Si quieres empezar de cero y borrar también los datos de MySQL:

```bash
docker compose down -v
```

> Los valores de `.env.example` y `docker-compose.yml` son para una demo local. No los uses tal cual en producción.

### Acceso a los Servicios

Una vez iniciados los servicios, puedes acceder a:

- **API Backend**: http://localhost:8000
- **Dashboard**: http://localhost:8000 (login: `demo@example.com` / `password`)
- **Documentación API**: http://localhost:8000/docs
- **Health check**: http://localhost:8000/api/health
- **RabbitMQ Management**: http://localhost:15672 (usuario: `inventory`, contraseña: `inventorypassword`)
- **MySQL**: localhost:3306 (app: `inventory` / `inventorypassword`; admin: `root` / `rootpassword`; base de datos `inventory_db`)
- **Redis**: localhost:6379

### Autenticación

- El dashboard requiere login por sesión. Credenciales de demo: `demo@example.com` / `password`.
- Las lecturas de la API (`/api/products`, `/api/health`) son públicas.
- Las escrituras (`/api/sales`, CRUD de productos, restock y reset) requieren el header `X-API-Key: demo-api-key`.
- Ambos valores se configuran con `DEMO_USER_EMAIL`, `DEMO_USER_PASSWORD` y `API_KEY` en `.env`. No uses estas credenciales en producción.

> **Alcance de seguridad:** esto es una demo. Las credenciales y la API key están en el repositorio y en la documentación; cualquiera que las lea puede entrar. Sirve para demostrar el flujo, no para proteger datos reales.
>
> En producción cambiaría: autenticación con Sanctum/OAuth, roles y policies, secretos fuera del repositorio, TLS, rotación de claves, rate limiting por usuario, auditoría y `DEMO_MODE=false`.

### Solución de problemas

- Si vienes de una versión anterior, ejecuta `docker compose down -v` antes de levantar. Esta versión cambió el usuario de MySQL, el usuario de RabbitMQ y el nombre de la cola; el volumen antiguo no crea el usuario nuevo.
- Si ya existe un `backend/.env` antiguo, el entrypoint lo respeta. Puedes borrarlo y volver a ejecutar `docker compose up` para generarlo de nuevo desde `.env.example`.
- Si vienes de una versión anterior sin `API_KEY`, el entrypoint añade una clave de demo automáticamente. Revisa `backend/.env` si los endpoints de escritura devuelven `401`.
- Si el backend tarda en arrancar la primera vez, revisa el progreso con `docker compose logs -f backend`.
- Si quieres ver los reintentos del outbox: `docker compose logs -f outbox_worker`.
- Si un mensaje falla en el worker, revisa la cola `inventory_events_dlq` en RabbitMQ Management.

## 🎮 Guía de Uso (Demo)

El producto de demostración se crea automáticamente con `id = 1`.

### 1. Registrar una Venta

```bash
curl -X POST http://localhost:8000/api/sales \
  -H "Content-Type: application/json" \
  -H "X-API-Key: demo-api-key" \
  -d '{"product_id": 1, "quantity": 5}'
```

### 2. Consultar Información del Producto

```bash
curl http://localhost:8000/api/products/1
```

La respuesta incluirá el forecast de agotamiento calculado por el Forecast Worker:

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
    "calculated_at": "2026-12-06T01:00:00"
  },
  "prediction_updated_at": "2026-12-06T01:00:00+00:00",
  "source": "Redis (RAM)"
}
```

### 3. Reabastecer Stock

```bash
curl -X POST http://localhost:8000/api/products/1/restock \
  -H "Content-Type: application/json" \
  -H "X-API-Key: demo-api-key" \
  -d '{"quantity": 20}'
```

### 4. Reiniciar Simulación (Solo para demos)

```bash
curl -X POST http://localhost:8000/api/reset \
  -H "Content-Type: application/json" \
  -H "X-API-Key: demo-api-key" \
  -d '{"product_id": 1}'
```

⚠️ **Nota**: Este endpoint elimina las ventas del producto seleccionado y restablece su stock a 50. Solo funciona si `DEMO_MODE=true`; en producción déjalo en `false`. Envía `{"product_id": 1}` para elegir el producto.

### 5. Consultar la Salud del Sistema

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

Si algún servicio falla, el endpoint responde `503` con `status: "degraded"`.

## 📈 Modelo de Forecast

El worker calcula una **media móvil diaria de 14 días**:

1. Agrupa las ventas por día.
2. Toma como máximo los últimos 14 días (o los días transcurridos desde la primera venta, si son menos).
3. Calcula `daily_velocity = unidades_vendidas / días_muestreados`.
4. Calcula `days_left = stock_actual / daily_velocity`.
5. Estima la confianza según la cantidad de días con ventas y la variación entre días.

El resultado se guarda como objeto JSON en `products.sales_prediction_data` y en Redis. El campo `ai_prediction` se mantiene por compatibilidad con el dashboard, pero el dato principal es `prediction`.

**Límites del modelo:** no modela estacionalidad, promociones ni quiebres de stock; es un forecast estadístico simple y explicable. Para producción se podría evolucionar a regresión sobre series temporales o Prophet.

## 🧾 CRUD de Productos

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

El dashboard incluye un selector para cambiar entre productos sin recargar la página.

## 📤 Outbox, reintentos y Dead Letter Queue

- Cada venta o reabastecimiento crea un registro en `outbox_messages` dentro de la misma transacción que modifica el stock.
- El backend intenta publicar el evento inmediatamente en la cola durable `inventory_events`.
- Si RabbitMQ está caído, el registro queda `pending` y el servicio `outbox_worker` lo reintenta cada 5 segundos con backoff exponencial (máximo 5 minutos).
- Los mensajes inválidos o con errores de procesamiento se envían a `inventory_events_dlq` mediante el exchange `inventory_dlx`.
- La entrega es **at-least-once**. Recalcular una predicción es idempotente, así que un mensaje duplicado no corrompe el stock.

Comandos útiles:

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

Ese es el comportamiento que diferencia al proyecto de un CRUD que publica en RabbitMQ sin manejar fallos.

## 📚 Documentación de API

La API está completamente documentada usando [Scribe](https://scribe.knuckles.wtf/), que genera documentación interactiva automáticamente desde las anotaciones en el código.

### Acceder a la Documentación

Una vez que el proyecto esté en ejecución, puedes acceder a:

- **Documentación HTML Interactiva**: http://localhost:8000/docs
- **Colección de Postman**: http://localhost:8000/docs.postman
- **Especificación OpenAPI**: http://localhost:8000/docs.openapi

### Regenerar Documentación

Si realizas cambios en los controladores o rutas, regenera la documentación ejecutando:

```bash
docker compose exec backend php artisan scribe:generate
```

La documentación incluye ejemplos de código en múltiples lenguajes (bash, JavaScript, PHP, Python) y permite probar los endpoints directamente desde el navegador.

## 🚧 Alcance y próximos pasos

Este repositorio está cerrado como **demo de portafolio**, no como producto production-ready. Lo que queda fuera es intencional:

- Auth de producción, RBAC y gestión de usuarios.
- Secretos fuera del repositorio, TLS, backups y recuperación.
- Observabilidad: métricas, tracing, alertas y dashboards operativos.
- Forecast con estacionalidad, promociones o intervalos de confianza más formales.
- SPA o frontend separado.
- Tests E2E de navegador y pruebas de carga.

Si tuviera que llevarlo a producción, empezaría por tres cosas: autenticación y secretos reales, observabilidad/backups, y validación del forecast con datos reales antes de tocar la infraestructura.

## 🧪 Tests y CI

Con los servicios levantados:

```bash
# API Laravel
docker compose exec backend php artisan test

# Predicción y validación de eventos del worker (Python)
docker compose exec ai_worker python -m unittest discover -s tests -v

# Formato de PHP
docker compose exec backend vendor/bin/pint --test
```

El repositorio incluye un workflow de GitHub Actions (`.github/workflows/ci.yml`) que ejecuta ambos suites y `pint --test` en cada push y pull request.

## 📊 Dashboard

![Dashboard del Sistema](dashboard.png)

*Captura del dashboard mostrando el estado del inventario y el forecast de demanda*

## 👤 Autor

**Jhon Emmir**

### 🔗 Contacto

- **GitHub**: [jhonemmir](https://github.com/jhonemmir?tab=repositories)
- **LinkedIn**: [emmir](https://www.linkedin.com/in/emmir)

---

⭐ Si te gusta este proyecto, ¡dale una estrella!
