#!/bin/sh

set -e

cd /var/www

# El .env se genera la primera vez y queda fuera de git.
if [ ! -f .env ]; then
    echo "[entrypoint] Creando .env desde .env.example"
    cp .env.example .env
fi

if ! grep -q '^API_KEY=.' .env; then
    echo "[entrypoint] Añadiendo API_KEY de demo"
    echo "API_KEY=demo-api-key" >> .env
fi

if [ ! -f vendor/autoload.php ]; then
    echo "[entrypoint] Instalando dependencias de Composer"
    composer install --no-interaction --prefer-dist --no-progress
fi

if ! grep -q '^APP_KEY=base64:' .env; then
    echo "[entrypoint] Generando APP_KEY"
    php artisan key:generate --force
fi

echo "[entrypoint] Limpiando caché de configuración"
php artisan config:clear

echo "[entrypoint] Ejecutando migraciones"
php artisan migrate --force

echo "[entrypoint] Sembrando producto de demostración"
php artisan db:seed --force

echo "[entrypoint] Iniciando servidor en http://0.0.0.0:8000"
exec php artisan serve --host=0.0.0.0 --port=8000
