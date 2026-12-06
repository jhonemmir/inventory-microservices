<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#f3efe6">
    <meta name="description" content="Acceso al dashboard de Inventory Forecast.">
    <title>Acceso · Inventory Forecast</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600;700&family=Space+Grotesk:wght@400;500;600;700&display=swap"
        rel="stylesheet">

    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
</head>

<body class="login-page">
    <div class="hazard-strip" aria-hidden="true"></div>

    <main class="login-shell">
        <section class="login-visual">
            <a href="/" class="brand brand--inverse">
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

            <div class="login-visual-copy">
                <p class="kicker kicker--light">Portafolio · Demo funcional</p>
                <h1>Stock exacto.<br><span>Demanda anticipada.</span></h1>
                <p>
                    Un pipeline event-driven que mantiene ventas, stock y eventos en la misma transacción.
                    El forecast se calcula en segundo plano con Laravel, Python, RabbitMQ y Redis.
                </p>
                <div class="stack-row">
                    <span class="stack-chip">Laravel 12</span>
                    <span class="stack-chip">Python 3.12</span>
                    <span class="stack-chip">RabbitMQ</span>
                    <span class="stack-chip">Redis</span>
                    <span class="stack-chip">MySQL 8</span>
                </div>
            </div>

            <div class="login-visual-foot">
                <span>Forecast 14d</span>
                <span>Outbox pattern</span>
                <span>At-least-once</span>
            </div>
        </section>

        <section class="login-form-side">
            <div class="panel login-card">
                <p class="kicker">Acceso al panel</p>
                <h2>Entra al control room</h2>
                <p class="login-sub">
                    Consulta stock, registra ventas y observa cómo se actualiza el forecast en tiempo real.
                </p>

                @if ($errors->any())
                    <div class="alert alert-error" role="alert">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" />
                            <path d="M12 9v4M12 17h.01" />
                        </svg>
                        {{ $errors->first() }}
                    </div>
                @endif

                <form method="POST" action="/login" class="login-form">
                    @csrf

                    <div>
                        <label for="email" class="field-label">Email</label>
                        <input id="email" name="email" type="email"
                            value="{{ old('email', config('app.demo_user_email')) }}" required autofocus
                            autocomplete="email" class="field" placeholder="demo@example.com">
                    </div>

                    <div>
                        <label for="password" class="field-label">Contraseña</label>
                        <input id="password" name="password" type="password" required
                            autocomplete="current-password" class="field" placeholder="••••••••">
                    </div>

                    <label class="check-row">
                        <input type="checkbox" name="remember" value="1">
                        Recordarme en este equipo
                    </label>

                    <button type="submit" class="btn btn-primary btn-block">
                        Entrar al panel
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M5 12h14M13 6l6 6-6 6" />
                        </svg>
                    </button>
                </form>

                <div class="demo-note">
                    <p class="kicker">Credenciales demo</p>
                    <p>
                        <span class="mono">{{ config('app.demo_user_email') }}</span>
                        /
                        <span class="mono">{{ config('app.demo_user_password') }}</span>
                    </p>
                    <p class="tiny">
                        Demo local de portafolio. Las credenciales y la API key son públicas a propósito;
                        no usar en producción.
                    </p>
                </div>
            </div>
        </section>
    </main>
</body>

</html>
