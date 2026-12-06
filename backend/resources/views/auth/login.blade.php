<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login · Inventory Forecast</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
    </style>
</head>
<body class="bg-gray-900 text-white min-h-screen flex items-center justify-center px-4">
    <div class="w-full max-w-md bg-gray-800 border border-gray-700 rounded-2xl p-8 shadow-2xl">
        <div class="mb-6">
            <h1 class="text-2xl font-bold">📦 Inventory Forecast</h1>
            <p class="text-sm text-gray-400 mt-1">Accede al dashboard de inventario.</p>
        </div>

        @if ($errors->any())
            <div class="mb-4 rounded-lg border border-red-700 bg-red-900/40 px-4 py-3 text-sm text-red-200">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="/login" class="space-y-4">
            @csrf

            <div>
                <label for="email" class="block text-sm text-gray-300 mb-1">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email', config('app.demo_user_email')) }}" required autofocus
                       class="w-full rounded-lg border border-gray-600 bg-gray-700 px-3 py-2 text-sm text-white focus:border-indigo-500 focus:outline-none">
            </div>

            <div>
                <label for="password" class="block text-sm text-gray-300 mb-1">Contraseña</label>
                <input id="password" name="password" type="password" required
                       class="w-full rounded-lg border border-gray-600 bg-gray-700 px-3 py-2 text-sm text-white focus:border-indigo-500 focus:outline-none">
            </div>

            <label class="flex items-center gap-2 text-sm text-gray-400">
                <input type="checkbox" name="remember" value="1" class="rounded bg-gray-700 border-gray-600">
                Recordarme
            </label>

            <button type="submit"
                    class="w-full rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-bold text-white transition hover:bg-indigo-500">
                Entrar
            </button>
        </form>

        <p class="mt-6 text-xs text-gray-500">
            Demo local. Las credenciales de prueba están documentadas en el README.
        </p>
    </div>
</body>
</html>
