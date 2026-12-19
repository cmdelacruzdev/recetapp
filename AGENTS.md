# Instrucciones del proyecto — RecetAPP

## Base de datos y tests (IMPORTANTE)

- **No crees ni uses bases de datos con sufijo `_test`** (por ejemplo `recetapp_test`) ni bases paralelas.
- **Nunca borres ni vacíes datos reales**: nada de `migrate:fresh`, `migrate:refresh`, `db:wipe` ni `php artisan migrate:fresh` sobre una base de trabajo. Si una migración nueva es necesaria, aplicar solo con `php artisan migrate`.
- Los tests backend usan **SQLite en memoria** configurado en `phpunit.xml` (`DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`). No lo cambies a MySQL ni a una base `_test`.
- No ejecutes `php artisan config:cache` en local (puede dejar la app/tests apuntando a valores incorrectos). Si lo haces, limpia con `php artisan optimize:clear`.
- Los tests no deben tocar datos reales de `storage/`: para probar imágenes usar `Storage::fake('images')`. No generar archivos en `storage/app/private/images` ni en `public/storage`.
- Antes y después de tocar backend, comprobar que no se ha creado ninguna base `_test` ni se ha vaciado nada:
  `mysql -uroot -e "SHOW DATABASES;" | grep -i recetapp` (si no existe BD local `recetapp`, los tests igualmente funcionan con SQLite en memoria).

## Entorno y estructura (carpeta única, un dominio)

- **Laravel en la raíz**: `app/`, `config/`, `routes/`, `database/`, `storage/`, `tests/`, `vendor/`.
- **Angular en `frontend/`** (antes `recetapp-angular/`): fuentes, `angular.json`, `proxy.conf.json`, `ngsw-config.json`.
  - Sin `src/environments/` ni `fileReplacements`.
  - `API_URL = '/api'` relativo en `frontend/src/app/core/config/api.config.ts`.
  - Un único build (`production`) sirve para todos los entornos.
- **`public/`**: única raíz web. Contiene `index.php`, `.htaccess` endurecido y el **build generado** de Angular (ignorado por git: `index.html`, `ngsw*`, `manifest.webmanifest`, `assets/`, `icons/`, `*.js`, `*.css`). Lo sincroniza `scripts/build.sh`.
- **Imágenes**: disco `images` con raíz `storage/app/private/images` (fuera de `public/`), servido por `GET /storage/{path}` en `routes/web.php`. Nunca crear enlace ni carpeta `public/storage` ni ejecutar `storage:link`.
- **Datos JSON**: `storage/app/private/data/` (seed/predefinidos usados por el seeder y superadmin).

## Scripts

- `./scripts/build.sh [--clean] [--serve]` — compila Angular production y copia a `public/`. Borra `frontend/dist` entero, limpia los ficheros del `.spa-manifest` (raíz, ignorado por git y no se sube) y aplica limpieza segura por patrones Angular aunque falte el manifiesto; nunca toca `index.php`, `.htaccess`, `.well-known` ni `logo-*`. Excluye cualquier `.htaccess` del frontend. `--clean` hace limpieza completa de `public/` dejando solo ficheros del backend. `--serve` arranca Laravel en 8000.
- `./scripts/dev.sh` — Laravel en 8000 + `ng serve` en 4200 con proxy `/api` y `/storage`.
- `./scripts/package.sh <entorno> [--skip-build]` — compila por defecto y genera `deploy/<entorno>/`, `deploy/recetapp-<entorno>.zip` (completo) y `deploy/recetapp-<entorno>-public.zip` (solo `public/`). Incluye `vendor/` copiado del proyecto y `database/tips.json`; excluye `.env`, `.spa-manifest`, `frontend/`, `tests/`, `docs/`, `scripts/`, `node_modules/`, `.git/`, `database/factories/`, `resources/css|js` y datos locales de `storage/`.

## Migración de archivos privados (`/script`)

- `GET /script?token=...` ejecuta `LegacyMediaMigrationService` a través de `MigrationController`.
- Protegido por `MIGRATION_TOKEN` (`config/migration.php`): vacío → 404; token incorrecto → 403. Usar siempre `hash_equals`.
- Mueve archivos de `public/storage` (directorio real o symlink) y `storage/app/public` a `storage/app/private/images`, verifica copias, no sobrescribe conflictos (los conserva en `storage/app/private/migration-conflicts`) y elimina symlinks/duplicados seguros.
- Normaliza `users.foto` y `recipes.imagen` con `/storage/...` en formato relativo; no toca URLs externas.
- Parámetros: `dry_run=1` simula sin cambios; `force=1` ignora el lock. Tras una ejecución correcta crea `storage/app/private/migracion-archivos.lock` y escribe resumen en `storage/logs/migracion-archivos.log`.
- Retirar `MIGRATION_TOKEN` del `.env` del servidor cuando termine la migración. No ejecutar el script en tests contra `storage/` ni BD reales (usar directorios temporales y SQLite en memoria).

## Rutas y entorno

- `/api/*` → `routes/api.php`.
- `/` y rutas SPA → fallback en `routes/web.php` que devuelve `public/index.html` (si no hay build devuelve JSON informativo). Excluye `/api`, `/sanctum`, `/up`, `/storage` y rutas con extensión de fichero (404).
- `/up` → health check.
- `/storage/{path}` → sirve imágenes desde `storage/app/private/images` validando traversal y extensión.
- En producción `APP_URL` es el dominio único del entorno; `FRONTEND_URL` ya no existe. Los enlaces de correo usan `config('app.url')`. `config/cors.php` tiene `allowed_origins => []`.
- `.env.example` está saneado; nunca incluir `.env` real en el repo ni en paquetes. En local `APP_URL=http://localhost:4200` y `SESSION_SECURE_COOKIE=false`; en producción `SESSION_SECURE_COOKIE=true`.

## Seguridad y PWA

- Document root del hosting **siempre** en `public/`; no poner `.htaccess` en la raíz del proyecto (Apache lo lee en la ruta padre y puede dar 500 con `AllowOverride None`). Solo si el hosting obliga a docroot raíz se usaría un `.htaccess` raíz que bloquee dotfiles y redirija a `public/`.
- `public/.htaccess`: bloqueo de dotfiles (permitiendo `.well-known`), ficheros sensibles, `Options -Indexes`, cabeceras de seguridad y `no-cache` para `index.html`, `ngsw.json`, `ngsw-worker.js`, `manifest.webmanifest`.
- PWA servida en la raíz del dominio, conservando el dominio actual del frontend y el scope `/`. Mantener vivo el subdominio antiguo de la API hasta que las PWAs instaladas actualicen. El build no debe copiar `.htaccess` del frontend.
- En actualizaciones, reemplazar el `public/` remoto completo por el `public/` limpio del paquete.

## Comandos de verificación

- Backend: `composer test` (un test: `php artisan test tests/Feature/ExampleTest.php --filter nombre_test`).
- Frontend: `cd frontend && npx ng test --watch=false`.
- Build: `./scripts/build.sh` y comprobar `public/index.html`, `public/ngsw.json`, `public/ngsw-worker.js` y que `public/.htaccess` e `public/index.php` siguen intactos.
- Paquete: `./scripts/package.sh <entorno> --skip-build` y revisar que no contiene `.env`, `.spa-manifest`, `frontend`, `tests`, `docs`, `scripts`, `database/factories` ni `resources/css|js`.

## Documentación

- **Guía reutilizable** para otras apps y agentes de IA: `docs/guia-carpeta-unica.md`.
- `README.md`: instalación, desarrollo, build, empaquetado, despliegue y transición PWA.
