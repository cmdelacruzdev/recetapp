#!/usr/bin/env bash
#
# Compila el frontend Angular (configuración production) y copia el resultado
# a public/, lista para servirlo con Laravel en el mismo dominio (/api + SPA).
# Todos los entornos comparten el mismo build: solo cambian su .env, su base
# de datos y su carpeta storage/ del servidor.
#
# Limpieza:
#  - frontend/dist se borra entero antes de cada compilación.
#  - public/ se limpia en cada build: ficheros del manifiesto anterior
#    (.spa-manifest en la raíz, NO se sube al servidor) + patrones seguros de
#    salida Angular. Nunca toca index.php, .htaccess ni logo-*.png.
#  - --clean fuerza una limpieza completa de public/ (todo salvo .htaccess,
#    index.php, .well-known y logo-*).
#
# Uso:
#   ./scripts/build.sh            Compila y copia el build a public/
#   ./scripts/build.sh --clean    Limpieza completa de public/ antes de copiar
#   ./scripts/build.sh --serve    Además arranca Laravel en http://127.0.0.1:8000
#   ./scripts/build.sh --help     Muestra esta ayuda
#
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FRONTEND_DIR="$ROOT_DIR/frontend"
PUBLIC_DIR="$ROOT_DIR/public"
DIST_DIR="$FRONTEND_DIR/dist"
MANIFEST_FILE="$ROOT_DIR/.spa-manifest"
SERVE=0
CLEAN=0

usage() {
    cat <<'EOF'
Uso: ./scripts/build.sh [--clean] [--serve] [--help]

Compila Angular con la configuración production y sincroniza el build en public/.
Limpia los ficheros generados por builds anteriores (manifiesto .spa-manifest +
patrones seguros de Angular), sin tocar index.php, .htaccess ni logo-*.png.

Opciones:
  --clean   Limpieza completa de public/ antes de copiar (deja solo backend:
            .htaccess, index.php, .well-known y logo-*)
  --serve   Arranca Laravel en http://127.0.0.1:8000 sirviendo el build (PWA incluida)
  --help    Muestra esta ayuda
EOF
}

for arg in "$@"; do
    case "$arg" in
        --serve) SERVE=1 ;;
        --clean) CLEAN=1 ;;
        -h|--help) usage; exit 0 ;;
        *) echo "ERROR: opción no reconocida: $arg" >&2; usage >&2; exit 1 ;;
    esac
done

command -v npm >/dev/null 2>&1 || { echo "ERROR: no se encuentra npm." >&2; exit 1; }

if [ "$SERVE" -eq 1 ]; then
    command -v php >/dev/null 2>&1 || { echo "ERROR: no se encuentra php." >&2; exit 1; }
fi

if [ ! -d "$FRONTEND_DIR/node_modules" ]; then
    echo "==> Instalando dependencias de frontend (npm ci)..."
    (cd "$FRONTEND_DIR" && npm ci)
fi

echo "==> Compilando Angular (production)..."
rm -rf "$DIST_DIR"
(cd "$FRONTEND_DIR" && npx ng build --configuration production)

for required in index.html ngsw-worker.js ngsw.json manifest.webmanifest; do
    if [ ! -f "$DIST_DIR/$required" ]; then
        echo "ERROR: el build no contiene $required en $DIST_DIR" >&2
        exit 1
    fi
done

if [ "$CLEAN" -eq 1 ]; then
    echo "==> Limpieza completa de public/ (--clean)..."
    # Conserva solo lo propio del backend y .well-known (renovación SSL).
    find "$PUBLIC_DIR" -mindepth 1 -maxdepth 1 \
        ! -name '.htaccess' \
        ! -name 'index.php' \
        ! -name '.well-known' \
        ! -name 'logo-*' \
        -exec rm -rf {} +
else
    echo "==> Limpiando ficheros generados por builds anteriores en public/..."

    # 1) Ficheros copiados por el build anterior según .spa-manifest
    if [ -f "$MANIFEST_FILE" ]; then
        while IFS= read -r rel || [ -n "$rel" ]; do
            [ -z "$rel" ] && continue
            case "$rel" in
                /*|*..*)
                    echo "Aviso: ruta no válida en .spa-manifest ignorada: $rel" >&2
                    continue
                    ;;
            esac
            rm -f "$PUBLIC_DIR/$rel"
        done < "$MANIFEST_FILE"
    else
        echo "    Aviso: no existe .spa-manifest; se aplica limpieza segura por patrones."
    fi

    # 2) Red de seguridad por patrones de salida Angular (también cubre el caso
    #    de manifiesto ausente/corrupto o restos de builds muy antiguos).
    find "$PUBLIC_DIR" -maxdepth 1 -type f \
        \( -name '*.js' -o -name '*.css' -o -name '*.map' \) -delete
    for name in \
        index.html index.csr.html ngsw-worker.js ngsw.json manifest.webmanifest \
        3rdpartylicenses.txt favicon.ico robots.txt; do
        rm -f "$PUBLIC_DIR/$name"
    done
    for dir in assets icons screenshots; do
        rm -rf "$PUBLIC_DIR/$dir"
    done
    find "$PUBLIC_DIR" -mindepth 1 -type d -empty -delete 2>/dev/null || true
fi

echo "==> Copiando build a public/..."
TMP_MANIFEST="$(mktemp)"
trap 'rm -f "$TMP_MANIFEST"' EXIT
COUNT=0

while IFS= read -r -d '' rel; do
    rel="${rel#./}"
    # Nunca copiar ningún .htaccess del frontend: pisaría el endurecido de Laravel.
    if [ "$(basename "$rel")" = ".htaccess" ]; then
        continue
    fi
    mkdir -p "$PUBLIC_DIR/$(dirname "$rel")"
    cp "$DIST_DIR/$rel" "$PUBLIC_DIR/$rel"
    printf '%s\n' "$rel" >> "$TMP_MANIFEST"
    COUNT=$((COUNT + 1))
done < <(cd "$DIST_DIR" && find . -type f -print0)

sort "$TMP_MANIFEST" > "$MANIFEST_FILE"
echo "==> Build copiado: $COUNT ficheros. Manifiesto: $MANIFEST_FILE"

if [ "$SERVE" -eq 1 ]; then
    echo "==> Sirviendo la app compilada (SPA + PWA) en http://127.0.0.1:8000"
    echo "    Pulsa Ctrl+C para detener."
    cd "$ROOT_DIR"
    exec php artisan serve --host=127.0.0.1 --port=8000
fi

echo "Listo. Para probar la PWA compilada: ./scripts/build.sh --serve"
