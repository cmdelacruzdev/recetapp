#!/usr/bin/env bash
#
# Genera un paquete de despliegue limpio para un entorno en deploy/<entorno>/ y
# dos ZIP:
#   - deploy/recetapp-<entorno>.zip         (paquete completo)
#   - deploy/recetapp-<entorno>-public.zip  (solo public/, para actualizar el frontend)
#
# Por defecto compila antes Angular (./scripts/build.sh). Usa --skip-build para
# reutilizar el build que ya haya en public/.
#
# Incluye vendor/ copiado del proyecto porque en el servidor no se pueden
# ejecutar comandos (no hay Composer/SSH). NO incluye .env, frontend/, tests/,
# docs/, scripts/, node_modules/, .git, .spa-manifest ni storage local privado.
#
# Uso:
#   ./scripts/package.sh <entorno>                  compila y empaqueta
#   ./scripts/package.sh <entorno> --skip-build     empaqueta el build existente
#
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DEPLOY_ROOT="$ROOT_DIR/deploy"

usage() {
    cat <<'EOF'
Uso: ./scripts/package.sh <entorno> [--skip-build]

Genera:
  deploy/<entorno>/                        carpeta completa lista para subir
  deploy/recetapp-<entorno>.zip            ZIP del paquete completo
  deploy/recetapp-<entorno>-public.zip     ZIP solo con public/ (updates de frontend)

Opciones:
  --skip-build   No compila Angular; usa el build actual de public/
  --help         Muestra esta ayuda

Sin --skip-build ejecuta ./scripts/build.sh antes de empaquetar.
Incluye vendor/ del proyecto (el servidor no ejecuta Composer).
NO incluye .env, frontend/, tests/, docs/, scripts/, node_modules/, .git,
.spa-manifest ni archivos locales de storage/.
EOF
}

ENTORNO=""
SKIP_BUILD=0

for arg in "$@"; do
    case "$arg" in
        --skip-build) SKIP_BUILD=1 ;;
        -h|--help) usage; exit 0 ;;
        -*) echo "ERROR: opción no reconocida: $arg" >&2; usage >&2; exit 1 ;;
        *)
            if [ -n "$ENTORNO" ]; then
                echo "ERROR: solo se indica un entorno." >&2
                usage >&2
                exit 1
            fi
            ENTORNO="$arg"
            ;;
    esac
done

if [ -z "$ENTORNO" ]; then
    usage
    exit 0
fi

if ! printf '%s' "$ENTORNO" | grep -Eq '^[A-Za-z0-9._-]+$'; then
    echo "ERROR: el nombre del entorno solo puede tener letras, números, punto, guion o guion bajo." >&2
    exit 1
fi

if [ "$SKIP_BUILD" -eq 0 ]; then
    echo "==> Compilando frontend antes de empaquetar..."
    "$ROOT_DIR/scripts/build.sh"
fi

if [ ! -f "$ROOT_DIR/public/index.html" ] || [ ! -f "$ROOT_DIR/public/ngsw.json" ]; then
    echo "ERROR: no hay build en public/. Ejecuta ./scripts/build.sh (o quita --skip-build)." >&2
    exit 1
fi

OUT_DIR="$DEPLOY_ROOT/$ENTORNO"
ZIP_FILE="$DEPLOY_ROOT/recetapp-$ENTORNO.zip"
PUBLIC_ZIP="$DEPLOY_ROOT/recetapp-$ENTORNO-public.zip"

rm -rf "$OUT_DIR" "$ZIP_FILE" "$PUBLIC_ZIP"
mkdir -p "$OUT_DIR"

echo "==> Copiando ficheros de producción a deploy/$ENTORNO ..."

# Ficheros y directorios de producción (código propio + vendor incluido)
for item in app config lang public routes vendor artisan composer.json composer.lock .env.example README.md; do
    if [ -e "$ROOT_DIR/$item" ]; then
        cp -a "$ROOT_DIR/$item" "$OUT_DIR/"
    fi
done

# database/: solo migraciones, seeders y tips.json (lo lee /api/tips)
mkdir -p "$OUT_DIR/database"
for sub in migrations seeders; do
    if [ -d "$ROOT_DIR/database/$sub" ]; then
        cp -a "$ROOT_DIR/database/$sub" "$OUT_DIR/database/"
    fi
done
if [ -f "$ROOT_DIR/database/tips.json" ]; then
    cp -a "$ROOT_DIR/database/tips.json" "$OUT_DIR/database/"
fi

# resources/: solo vistas (plantillas Blade de correo; sin CSS/JS Vite sin uso)
mkdir -p "$OUT_DIR/resources"
if [ -d "$ROOT_DIR/resources/views" ]; then
    cp -a "$ROOT_DIR/resources/views" "$OUT_DIR/resources/"
fi

# bootstrap/ sin cachés locales (solo el .gitignore de bootstrap/cache)
cp -a "$ROOT_DIR/bootstrap" "$OUT_DIR/"
if [ -f "$OUT_DIR/bootstrap/cache/.gitignore" ]; then
    find "$OUT_DIR/bootstrap/cache" -mindepth 1 ! -name '.gitignore' -delete
else
    rm -rf "$OUT_DIR/bootstrap/cache"
    mkdir -p "$OUT_DIR/bootstrap/cache"
fi

# storage/ con la estructura de directorios y .gitignore, sin archivos locales
mkdir -p "$OUT_DIR/storage"
cp -a "$ROOT_DIR/storage/." "$OUT_DIR/storage/"
find "$OUT_DIR/storage" -type f ! -name '.gitignore' -delete

# Comprobaciones de seguridad y completitud del paquete
if find "$OUT_DIR" \( -name '.env' -o -name '.env.*' \) ! -name '.env.example' | grep -q .; then
    echo "ERROR: el paquete contiene algún .env; abortando." >&2
    rm -rf "$OUT_DIR"
    exit 1
fi
for required in public/.htaccess public/index.php public/index.html public/ngsw.json vendor/autoload.php artisan database/tips.json; do
    if [ ! -f "$OUT_DIR/$required" ]; then
        echo "ERROR: falta $required en el paquete." >&2
        exit 1
    fi
done
for forbidden in .spa-manifest frontend tests docs scripts node_modules .git database/factories resources/css resources/js; do
    if [ -e "$OUT_DIR/$forbidden" ]; then
        echo "ERROR: el paquete contiene un elemento no deseado: $forbidden" >&2
        rm -rf "$OUT_DIR"
        exit 1
    fi
done

if command -v zip >/dev/null 2>&1; then
    echo "==> Comprimiendo ZIP completo ..."
    (cd "$DEPLOY_ROOT" && zip -qr "$ZIP_FILE" "$ENTORNO")
    echo "==> Comprimiendo ZIP solo de public/ ..."
    (cd "$OUT_DIR" && zip -qr "$PUBLIC_ZIP" public)
    echo "Paquete completo: $ZIP_FILE"
    echo "Solo frontend   : $PUBLIC_ZIP"
else
    echo "Aviso: 'zip' no está instalado; se dejan solo las carpetas $OUT_DIR y $OUT_DIR/public"
fi

echo "Carpeta lista: $OUT_DIR"
echo
echo "Recuerda antes de activar/actualizar el dominio:"
echo "  - Crear el .env del servidor (mirar .env.example) con APP_URL del dominio único."
echo "  - Copiar/mover el storage/app/private del servidor antiguo (datos, imágenes, etc.)."
echo "  - Si el servidor antiguo tenía public/storage, mover su contenido a storage/app/private/images/."
echo "  - Dar permisos de escritura a storage/ y bootstrap/cache/."
echo "  - Apuntar el dominio (el actual del frontend) a la carpeta public/ del paquete."
echo "  - En actualizaciones, reemplazar el public/ remoto por el public/ limpio del paquete"
echo "    para eliminar chunks antiguos (el ZIP -public contiene solo public/)."
echo "  - Mantener vivo el subdominio antiguo de la API durante la transición de la PWA."
