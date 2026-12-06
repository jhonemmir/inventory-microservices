<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="api-key" content="{{ config('app.api_key') }}">
    <meta name="theme-color" content="#f3efe6">
    <meta name="description" content="Inventory Forecast: control de inventario event-driven con forecast de demanda.">
    <title>Inventory Forecast · Control de inventario</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600;700&family=Space+Grotesk:wght@400;500;600;700&display=swap"
        rel="stylesheet">

    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
</head>

<body class="app-page">
    <div class="hazard-strip" aria-hidden="true"></div>
    <a class="sr-only" href="#dashboard-content">Saltar al contenido</a>

    <header class="topbar">
        <div class="topbar-inner">
            <a href="/" class="brand">
                <span class="brand-mark" aria-hidden="true">
                    <svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="m12 3 8 4.5v9L12 21l-8-4.5v-9L12 3Z" />
                        <path d="m4 7.5 8 4.5 8-4.5M12 12v9" />
                    </svg>
                </span>
                <span>
                    <span class="brand-name">Inventory <span>Forecast</span></span>
                    <span class="brand-sub">Event-driven control room</span>
                </span>
            </a>

            <div class="topbar-actions">
                <span class="system-chip">
                    <span class="live-dot" aria-hidden="true"></span>
                    Pipeline activo
                </span>

                <div class="user-chip">
                    <span class="avatar" aria-hidden="true">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
                    <span class="user-name">{{ auth()->user()->name }}</span>
                </div>

                <form method="POST" action="/logout">
                    @csrf
                    <button type="submit" class="btn btn-ghost btn-sm" aria-label="Salir">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M10 17l5-5-5-5M15 12H3" />
                            <path d="M14 3h5a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-5" />
                        </svg>
                        <span class="btn-text">Salir</span>
                    </button>
                </form>

                <button type="button" onclick="resetSimulation()" class="btn btn-danger btn-sm"
                    aria-label="Reset demo">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M21 12a9 9 0 1 1-2.6-6.4M21 3v6h-6" />
                    </svg>
                    <span class="btn-text">Reset demo</span>
                </button>
            </div>
        </div>
    </header>

    <main id="dashboard-content" class="app-main">
        <section class="page-heading">
            <div>
                <p class="kicker">Panel de operaciones · {{ now()->format('d.m.Y') }}</p>
                <h1>Inventario bajo <span>control.</span></h1>
                <p>
                    Ventas, stock y eventos en una sola transacción. El forecast se calcula en segundo plano
                    y se actualiza sin recargar la página.
                </p>
            </div>
            <div class="heading-meta">
                <span class="live-chip">
                    <span class="live-dot" aria-hidden="true"></span>
                    Live forecast
                </span>
                <span class="mono" id="last-sync">Sincronizando…</span>
            </div>
        </section>

        <div class="dashboard-grid">
            <aside class="control-column">
                <section class="panel panel-pad">
                    <div class="panel-head">
                        <div>
                            <p class="kicker">Producto activo</p>
                            <h2 id="product-title">Producto</h2>
                        </div>
                        <span id="data-source" class="source-badge">Cargando…</span>
                    </div>

                    <label for="product-select" class="field-label">Seleccionar producto</label>
                    <select id="product-select" class="field">
                        <option value="1">Cargando productos…</option>
                    </select>

                    <div class="product-meta">
                        <span id="product-id">SKU #—</span>
                        <span id="product-price">$ —</span>
                    </div>

                    <div class="product-actions">
                        <button type="button" id="btn-new-product" class="btn btn-secondary btn-sm">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 5v14M5 12h14" />
                            </svg>
                            Nuevo
                        </button>
                        <button type="button" id="btn-edit-product" class="btn btn-secondary btn-sm">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 20h9" />
                                <path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z" />
                            </svg>
                            Editar
                        </button>
                        <button type="button" id="btn-delete-product" class="btn btn-danger btn-sm">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M3 6h18M8 6V4h8v2M19 6l-1 15H6L5 6M10 11v5M14 11v5" />
                            </svg>
                            Eliminar
                        </button>
                    </div>

                    <div class="stock-block">
                        <div class="stock-head">
                            <span class="kicker">Stock actual</span>
                            <span id="stock-state" class="stock-state">—</span>
                        </div>
                        <p id="stock-count" class="stock-value">--</p>
                        <div class="stock-gauge" aria-hidden="true">
                            <span id="stock-gauge-fill" class="stock-gauge-fill"></span>
                        </div>
                        <div class="stock-scale">
                            <span>0</span>
                            <span>50</span>
                            <span>100+</span>
                        </div>
                    </div>

                    <div id="ai-box" class="forecast-card">
                        <div class="forecast-head">
                            <span class="kicker">Forecast de demanda</span>
                            <span class="forecast-badge">14D</span>
                        </div>
                        <p id="prediction-text">Cargando…</p>
                        <p id="prediction-meta"></p>
                    </div>

                    <div class="action-grid">
                        <button type="button" id="btn-sell" class="btn btn-sell">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M20.6 13.6 13.6 20.6a2 2 0 0 1-2.8 0L3 12.8V3h9.8l7.8 7.8a2 2 0 0 1 0 2.8Z" />
                                <circle cx="7.5" cy="7.5" r="1.5" />
                            </svg>
                            <span class="btn-label">Vender 5</span>
                        </button>
                        <button type="button" id="btn-restock" class="btn btn-restock">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M3 6h11v10H3z" />
                                <path d="M14 10h4l3 3v3h-7z" />
                                <circle cx="7" cy="18" r="1.5" />
                                <circle cx="17" cy="18" r="1.5" />
                            </svg>
                            <span class="btn-label">Surtir 20</span>
                        </button>
                    </div>
                    <p class="action-note">Eventos asíncronos vía RabbitMQ · outbox pattern</p>
                </section>

                <section class="panel infra-panel">
                    <div class="panel-head">
                        <div>
                            <p class="kicker">Infraestructura</p>
                            <h2>Estado del pipeline</h2>
                        </div>
                    </div>
                    <div class="infra-list">
                        <div class="infra-row">
                            <span class="infra-name">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                                    stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <ellipse cx="12" cy="5" rx="8" ry="3" />
                                    <path d="M4 5v6c0 1.7 3.6 3 8 3s8-1.3 8-3V5M4 11v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6" />
                                </svg>
                                MySQL
                            </span>
                            <span class="infra-state">
                                <span id="mysql-status" class="service-state">Comprobando…</span>
                                <span id="mysql-dot" class="status-dot" aria-hidden="true"></span>
                            </span>
                        </div>
                        <div class="infra-row">
                            <span class="infra-name">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                                    stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M13 2 3 14h8l-1 8 10-12h-8l1-8Z" />
                                </svg>
                                Redis
                            </span>
                            <span class="infra-state">
                                <span id="redis-status" class="service-state">Comprobando…</span>
                                <span id="redis-dot" class="status-dot" aria-hidden="true"></span>
                            </span>
                        </div>
                        <div class="infra-row">
                            <span class="infra-name">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                                    stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="m12 3 9 5-9 5-9-5 9-5Z" />
                                    <path d="m3 12 9 5 9-5M3 16l9 5 9-5" />
                                </svg>
                                RabbitMQ
                            </span>
                            <span class="infra-state">
                                <span id="rabbitmq-status" class="service-state">Comprobando…</span>
                                <span id="rabbitmq-dot" class="status-dot" aria-hidden="true"></span>
                            </span>
                        </div>
                    </div>
                </section>
            </aside>

            <section class="main-column">
                <section class="panel chart-panel">
                    <div class="panel-head">
                        <div>
                            <p class="kicker">Telemetría</p>
                            <h2>Tendencia de stock</h2>
                        </div>
                        <div class="chart-head-meta">
                            <span class="chart-meta">15 muestras</span>
                            <span class="live-badge">Live</span>
                        </div>
                    </div>
                    <div id="stockChart" role="img" aria-label="Gráfico de tendencia de stock"></div>
                </section>

                <section class="panel terminal-panel">
                    <div class="panel-head">
                        <div>
                            <p class="kicker">Event stream</p>
                            <h2>Log de operaciones</h2>
                        </div>
                        <span class="terminal-meta">polling 5s</span>
                    </div>
                    <div id="terminal-log" class="terminal-log" role="log" aria-live="polite">
                        <div class="log-line log-muted">root@inventory-system:~$ ./dashboard.sh</div>
                    </div>
                </section>
            </section>
        </div>
    </main>

    <footer class="app-footer">
        <span>Laravel 12 · Python 3.12 · RabbitMQ · Redis · MySQL</span>
        <span>Outbox pattern · at-least-once</span>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="{{ asset('js/dashboard.js') }}"></script>
</body>

</html>
