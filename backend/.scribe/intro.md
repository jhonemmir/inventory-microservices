# Introduction

API REST para gestión de inventario con forecast de demanda mediante media móvil de 14 días. Arquitectura event-driven con Laravel (backend), Python (forecast worker), RabbitMQ (mensajería), Redis (caché) y MySQL (base de datos).

<aside>
    <strong>Base URL</strong>: <code>http://localhost:8000</code>
</aside>

    # Sistema de Inventario Event-Driven

    Esta API permite gestionar productos, ventas, stock y forecasts de agotamiento de stock.

    ## Arquitectura

    El sistema está compuesto por los siguientes componentes:

    - **Backend (Laravel)**: API REST principal que gestiona ventas, productos, stock y outbox
    - **Forecast Worker (Python)**: Procesa eventos desde RabbitMQ y calcula un forecast diario
    - **Outbox Worker (Laravel)**: Reintenta eventos que no pudieron publicarse en RabbitMQ
    - **RabbitMQ**: Cola durable `inventory_events` con dead-letter queue
    - **Redis**: Caché en memoria para el forecast
    - **MySQL**: Base de datos persistente para productos, ventas, predicciones y outbox

    ## Flujo de Trabajo

    1. Se registra una venta mediante `POST /api/sales`
    2. La venta, el stock y el evento de outbox se guardan en una transacción
    3. El backend intenta publicar el evento en RabbitMQ
    4. El Forecast Worker calcula la media móvil diaria y actualiza MySQL y Redis

    ## Endpoints Principales

    - **Ventas**: Registrar nuevas transacciones
    - **Productos**: Listar, crear, consultar, actualizar y eliminar productos
    - **Inventario**: Reabastecer stock de productos
    - **Sistema**: Health check y reinicio de demo

    <aside>Al hacer scroll, verás ejemplos de código para trabajar con la API en diferentes lenguajes de programación en el área oscura a la derecha (o como parte del contenido en móvil).
    Puedes cambiar el lenguaje usado con las pestañas en la esquina superior derecha (o desde el menú de navegación en la parte superior izquierda en móvil).</aside>

