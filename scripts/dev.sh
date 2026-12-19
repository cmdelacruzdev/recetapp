#!/usr/bin/env bash
#
# Desarrollo local: Laravel en 127.0.0.1:8000 y Angular con `ng serve` en
# localhost:4200. Las llamadas del SPA a /api y /storage se proxan a Laravel
# mediante frontend/proxy.conf.json, igual que en producción (mismo origen).
#
# Uso: ./scripts/dev.sh   (Ctrl+C detiene ambos servidores)
#
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FRONTEND_DIR="$ROOT_DIR/frontend"
API_HOST="${API_HOST:-127.0.0.1}"
API_PORT="${API_PORT:-8000}"

command -v php >/dev/null 2>&1 || { echo "ERROR: no se encuentra php." >&2; exit 1; }
command -v npm >/dev/null 2>&1 || { echo "ERROR: no se encuentra npm." >&2; exit 1; }

if [ ! -f "$ROOT_DIR/.env" ]; then
    echo "ERROR: falta .env en $ROOT_DIR (copia .env.example y configúralo)." >&2
    exit 1
fi

if [ ! -d "$FRONTEND_DIR/node_modules" ]; then
    echo "==> Instalando dependencias de frontend (npm ci)..."
    (cd "$FRONTEND_DIR" && npm ci)
fi

API_PID=""
WEB_PID=""

cleanup() {
    trap - EXIT INT TERM
    echo
    echo "==> Deteniendo servidores..."
    # Cada servidor arranca en su propia sesión (setsid): matar el grupo -PID
    # elimina también los procesos hijos (PHP built-in, ng serve, workers...).
    for pid in "$API_PID" "$WEB_PID"; do
        if [ -n "$pid" ]; then
            kill -TERM -- "-$pid" 2>/dev/null || true
            kill -TERM "$pid" 2>/dev/null || true
        fi
    done
    sleep 1
    for pid in "$API_PID" "$WEB_PID"; do
        if [ -n "$pid" ]; then
            kill -KILL -- "-$pid" 2>/dev/null || true
        fi
    done
    wait 2>/dev/null || true
}

trap cleanup EXIT INT TERM

echo "==> Arrancando Laravel en http://$API_HOST:$API_PORT ..."
if command -v setsid >/dev/null 2>&1; then
    (cd "$ROOT_DIR" && exec setsid php artisan serve --host="$API_HOST" --port="$API_PORT") &
else
    (cd "$ROOT_DIR" && exec php artisan serve --host="$API_HOST" --port="$API_PORT") &
fi
API_PID=$!

echo "==> Arrancando Angular en http://localhost:4200 (proxy /api y /storage -> http://$API_HOST:$API_PORT) ..."
if command -v setsid >/dev/null 2>&1; then
    (cd "$FRONTEND_DIR" && exec setsid npx ng serve --proxy-config proxy.conf.json) &
else
    (cd "$FRONTEND_DIR" && exec npx ng serve --proxy-config proxy.conf.json) &
fi
WEB_PID=$!

echo
echo "  SPA Angular : http://localhost:4200"
echo "  API Laravel : http://$API_HOST:$API_PORT/api"
echo "  Ctrl+C para detener ambos."
echo

wait -n "$API_PID" "$WEB_PID" || true
