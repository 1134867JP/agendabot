#!/usr/bin/env bash
# Sobe o app para os testes E2E num banco próprio (apagado e recriado a cada
# execução) com a barbearia de demonstração. Nunca aponta para o banco de dev.
set -euo pipefail

export DB_CONNECTION=pgsql
export DB_HOST="${E2E_DB_HOST:-127.0.0.1}"
export DB_PORT="${E2E_DB_PORT:-5432}"
export DB_DATABASE="${E2E_DB_DATABASE:-agendou_e2e}"
export DB_USERNAME="${E2E_DB_USERNAME:-postgres}"
# Sem senha por padrão (o Postgres do CI usa trust); local: E2E_DB_PASSWORD=...
export DB_PASSWORD="${E2E_DB_PASSWORD:-}"
export APP_ENV=local APP_DEBUG=true APP_URL="http://127.0.0.1:${E2E_PORT:-8010}"
# O servidor embutido do PHP atende uma requisição por vez: com vários workers
# e ciclos curtos o stream de tempo real não trava o resto do painel.
export PHP_CLI_SERVER_WORKERS=6 TEMPO_REAL_SSE=true TEMPO_REAL_DURACAO=4
export SESSION_DRIVER=file CACHE_STORE=array QUEUE_CONNECTION=sync MAIL_MAILER=array
export DEMO_BARBEARIA_EMAIL="${E2E_EMAIL:-e2e@agendou.test}"
export DEMO_BARBEARIA_PASSWORD="${E2E_PASSWORD:-senha-e2e-agendou}"
export SUPERADMIN_EMAIL="${E2E_ADMIN_EMAIL:-admin-e2e@agendou.test}"
export SUPERADMIN_PASSWORD="${E2E_ADMIN_PASSWORD:-senha-admin-e2e}"

if [ "$DB_DATABASE" = "agendou" ] || [ "$DB_DATABASE" = "agendou_testing" ]; then
    echo "Recusado: use um banco só para E2E." >&2
    exit 1
fi

export PGPASSWORD="$DB_PASSWORD"
if ! psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USERNAME" -d postgres -tAc "SELECT 1 FROM pg_database WHERE datname = '$DB_DATABASE'" | grep -q 1; then
    psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USERNAME" -d postgres -c "CREATE DATABASE \"$DB_DATABASE\""
fi

php artisan migrate:fresh --force --no-interaction
php artisan db:seed --class='Database\Seeders\BarbeariaDemoSeeder' --force --no-interaction
php artisan db:seed --class='Database\Seeders\SuperAdminSeeder' --force --no-interaction
exec php artisan serve --host=127.0.0.1 --port="${E2E_PORT:-8010}" --no-reload
