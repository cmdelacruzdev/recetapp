# RecetAPP

Aplicación **Progressive Web App (PWA)** para la gestión de recetas, planificación semanal de comidas y lista de la compra. Está pensada para un uso diario en dispositivos móviles, pero también ofrece una experiencia de escritorio.

El proyecto se despliega como **una carpeta Laravel y un único subdominio**: Laravel sirve la API en `/api` y el build estático de Angular en `/` (incluidas las rutas profundas del SPA), sin CORS ni despliegues separados.

| Capa | Ubicación | Tecnología |
| ---- | --------- | ---------- |
| Backend (API REST) + servidor SPA | raíz del proyecto | Laravel 13, PHP 8.3+, MySQL 8.0+ |
| Frontend (SPA + PWA) | `frontend/` | Angular 21, Bootstrap 5 |

---

## Índice

1. [Stack tecnológico](#stack-tecnológico)
2. [Requisitos previos](#requisitos-previos)
3. [Estructura del proyecto](#estructura-del-proyecto)
4. [Instalación y desarrollo local](#instalación-y-desarrollo-local)
5. [Variables de entorno](#variables-de-entorno)
6. [Scripts de build, desarrollo y empaquetado](#scripts-de-build-desarrollo-y-empaquetado)
7. [Base de datos](#base-de-datos)
8. [Almacenamiento de imágenes](#almacenamiento-de-imágenes)
9. [Endpoints de la API](#endpoints-de-la-api)
10. [Datos predefinidos](#datos-predefinidos)
11. [Despliegue en producción](#despliegue-en-producción)
12. [Seguridad](#seguridad)
13. [PWA: transición sin sorpresas](#pwa-transición-sin-sorpresas)
14. [Tests](#tests)
15. [Autoría](#autoría)

---

## Stack tecnológico

| Capa | Tecnología |
| ---- | ---------- |
| Backend | Laravel 13, PHP 8.3+, MySQL 8.0+ |
| Frontend | Angular 21 (standalone), Bootstrap 5, bootstrap-icons |
| Autenticación | Laravel Sanctum (tokens Bearer) |
| PWA | Angular Service Worker, manifest, instalable en Android/iOS/Windows |
| Archivos | `storage/app/private/images` servido por Laravel en `/storage/...` (nunca en `public/storage`) |
| Despliegue | Una carpeta Laravel; docroot web en `public/` |

> **Nota sobre SSR:** aunque la dependencia `@angular/ssr` está presente, la aplicación se construye como **SPA estática** (sin renderizado de servidor). El build de producción queda directamente en `frontend/dist/` y se copia a `public/` con `scripts/build.sh`.

---

## Requisitos previos

- PHP **8.3+** con extensiones: `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`, `fileinfo`.
- MySQL **8.0+**.
- Composer **2.x**.
- Node.js **20+** y npm.
- Git.
- `zip` (opcional, necesario para generar los ZIP de `scripts/package.sh`).

---

## Estructura del proyecto

```text
recetapp/
├── app/                         # Backend Laravel
│   ├── Http/Controllers/        # AuthController, ApiController, SuperAdminController
│   ├── Models/                  # User, House, Recipe, Ingredient, Planning, ShoppingItem
│   ├── Mail/                    # WelcomeMail, InvitationMail, ResetPasswordMail
│   ├── Services/                # JsonDatabase
│   └── Traits/                  # IsSuperAdmin
├── bootstrap/  config/  database/  routes/  storage/  tests/  vendor/
├── public/                      # ÚNICA raíz web
│   ├── index.php                # Front controller Laravel
│   ├── .htaccess                # Endurecido (cabeceras, bloqueos, no-cache PWA)
│   └── ...                      # Build Angular generado por scripts/build.sh (ignorado en git)
├── frontend/                    # Fuente Angular (antes recetapp-angular/)
│   ├── angular.json             # Una sola configuración production + proxy de desarrollo
│   ├── proxy.conf.json          # /api y /storage -> http://127.0.0.1:8000
│   └── src/
│       ├── app/
│       │   ├── pages/           # Login, Register, Home, ForgotPassword, ResetPassword, Activate, DesktopLanding
│       │   ├── components/      # Navbars, tabs, modales, confirm-dialog, toast
│       │   ├── services/        # ApiService, ToastService, DialogService
│       │   ├── guards/          # authGuard, desktopGuard
│       │   └── core/            # api.config.ts (API_URL = '/api'), pwa-install, update, version
│       └── ...                  # Sin src/environments/: un único build para todos los entornos
├── scripts/                     # build.sh, dev.sh, package.sh
├── docs/                        # guia-carpeta-unica.md y documentación
├── .env.example                 # Plantilla saneada (sin secretos)
├── AGENTS.md                    # Reglas para desarrollo y agentes de IA
└── README.md
```

---

## Instalación y desarrollo local

### 1. Clonar e instalar dependencias

```bash
git clone <url-del-repositorio>
cd recetapp

# Dependencias PHP
composer install

# Dependencias Node
cd frontend && npm ci && cd ..
```

### 2. Configurar el `.env` local

```bash
cp .env.example .env
php artisan key:generate
```

Ajusta al menos:

```dotenv
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:4200
SESSION_SECURE_COOKIE=false
SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=sync
MAIL_MAILER=log

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=recetapp
DB_USERNAME=root
DB_PASSWORD=
```

`APP_URL=http://localhost:4200` hace que los enlaces de correo (activación, recuperación) apunten a `ng serve`, igual que en desarrollo.

### 3. Preparar la base de datos

```bash
mysql -u root -e "CREATE DATABASE recetapp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# Crear el esquema (nunca migrate:fresh / db:wipe sobre datos reales)
php artisan migrate

# Opcional: cargar ingredientes y recetas predefinidos
php artisan db:seed
```

No ejecutes `php artisan storage:link`: las imágenes se guardan en `storage/app/private/images` y se sirven por la ruta Laravel `/storage/{path}`.

### 4. Arrancar en desarrollo

```bash
./scripts/dev.sh
```

- Laravel: `http://127.0.0.1:8000`
- Angular: `http://localhost:4200`
- El proxy de `frontend/proxy.conf.json` reenvía `/api` y `/storage` a Laravel, por lo que el SPA usa siempre URLs relativas (`API_URL = '/api'`) igual que en producción.
- `Ctrl+C` detiene ambos servidores (y sus procesos hijos).

Alternativa manual: `php artisan serve` en una terminal y `cd frontend && npx ng serve --proxy-config proxy.conf.json` en otra.

### 5. Probar el build compilado

```bash
./scripts/build.sh --serve
```

Compila Angular, copia el resultado a `public/` y sirve Laravel con la SPA y la PWA en `http://127.0.0.1:8000`.

---

## Variables de entorno

Archivo de referencia saneado: [`.env.example`](.env.example). Copia el ejemplo y ajusta los valores. **Nunca subas el `.env` real al repositorio ni a los paquetes.**

| Variable | Descripción | Ejemplo local |
| -------- | ----------- | ------------- |
| `APP_NAME` | Nombre de la aplicación | `RecetAPP` |
| `APP_ENV` | Entorno (`local`, `production`) | `local` |
| `APP_KEY` | Clave de encriptación (generar con `key:generate`) | `base64:...` |
| `APP_DEBUG` | Mostrar errores detallados (`true` en local, `false` en prod) | `true` |
| `APP_URL` | **URL base única** del dominio (SPA + API) | `http://localhost:4200` / `https://app.tudominio.com` |
| `SUPERADMIN_EMAIL` | Email del usuario superadmin global | `admin@example.com` |
| `DB_CONNECTION` | Motor de BD | `mysql` |
| `DB_HOST` | Host de MySQL | `127.0.0.1` |
| `DB_PORT` | Puerto de MySQL | `3306` |
| `DB_DATABASE` | Nombre de la BD | `recetapp` |
| `DB_USERNAME` | Usuario de MySQL | `root` |
| `DB_PASSWORD` | Contraseña de MySQL | `(vacío)` |
| `SESSION_DRIVER` | Driver de sesión | `database` (prod) / `file` (local) |
| `SESSION_SECURE_COOKIE` | Cookie de sesión solo HTTPS (`true` en producción) | `true` |
| `SANCTUM_STATEFUL_DOMAINS` | Dominios con cookies Sanctum | `localhost,localhost:4200,127.0.0.1` |
| `MAIL_MAILER` | Mailer (`log` en local, `smtp` en prod) | `log` |
| `MAIL_HOST` / `MAIL_PORT` / `MAIL_USERNAME` / `MAIL_PASSWORD` | Config SMTP para enviar emails | — |
| `MAIL_FROM_ADDRESS` / `MAIL_FROM_NAME` | Remitente de los emails | — |

- **`FRONTEND_URL` ya no existe.** `APP_URL` es la URL base única y los enlaces de correo usan `config('app.url')`.
- **CORS** (`config/cors.php`): `allowed_origins => []`; SPA y API comparten origen.
- **Configuración custom (`config/recetapp.php`):**
  - `superadmin_email` → toma el valor de `SUPERADMIN_EMAIL`.
  - `invitation_token_hours` → horas de validez del token de invitación (48 por defecto).
  - `limits` → límites por casa: `ingredients` (750), `recipes` (250), `shopping` (250), `users_per_house` (5), `total_users` (100).
- **Frontend**: no hay `src/environments/` ni `fileReplacements`. `frontend/src/app/core/config/api.config.ts` define `API_URL = '/api'`; el mismo build sirve para todos los entornos.

---

## Scripts de build, desarrollo y empaquetado

| Comando | Qué hace |
| ------- | -------- |
| `./scripts/build.sh` | Compila Angular (`production`) y sincroniza `public/` con limpieza de hashes anteriores. |
| `./scripts/build.sh --clean` | Igual, forzando limpieza completa de `public/` (salvo `.htaccess`, `index.php`, `.well-known` y `logo-*`). |
| `./scripts/build.sh --serve` | Compila y arranca Laravel en `http://127.0.0.1:8000` sirviendo SPA + API + PWA. |
| `./scripts/dev.sh` | Laravel (8000) + `ng serve` (4200) con proxy `/api` y `/storage`; `Ctrl+C` detiene ambos. |
| `./scripts/package.sh <entorno>` | Compila y genera el paquete completo `deploy/<entorno>/` + ZIP y el ZIP solo de `public/`. |
| `./scripts/package.sh <entorno> --skip-build` | Genera los paquetes usando el build ya existente en `public/`. |

### Qué hace `build.sh`

1. Si falta `frontend/node_modules`, ejecuta `npm ci`.
2. Borra `frontend/dist` entero y compila Angular con `--configuration production`.
3. Verifica que existen `index.html`, `ngsw-worker.js`, `ngsw.json` y `manifest.webmanifest`.
4. Limpia `public/`:
   - borra los ficheros del build anterior según `.spa-manifest` (raíz, ignorado por git y **no** se sube al servidor);
   - aplica además una limpieza segura por patrones Angular (`*.js`, `*.css`, `*.map`, `index.html`, `index.csr.html`, `ngsw*`, `manifest.webmanifest`, ...), aunque falte el manifiesto;
   - `--clean` deja solo ficheros del backend (`.htaccess`, `index.php`, `.well-known`, `logo-*`).
5. Copia todo el build a `public/` **excluyendo cualquier `.htaccess`** (nunca pisa el de Laravel) y escribe el nuevo `.spa-manifest`.

No se añaden dependencias nuevas: los scripts usan bash estándar.

---

## Base de datos

El esquema completo se crea con una **migración única** (`database/migrations/2026_08_25_000000_create_recetapp_full_schema.php`).

Tablas de negocio:

| Tabla | Descripción |
| ----- | ----------- |
| `houses` | Casas/familias (agrupa usuarios). Tenante central. |
| `users` | Usuarios de la app (`username` = email, `foto` = URL, `casa_id`). |
| `recipes` | Recetas (`imagen` = URL en storage). |
| `ingredients` | Ingredientes globales y por casa. |
| `recipe_ingredient` | Relación receta-ingrediente (con cantidad). |
| `plannings` | Planificación semanal por casa. |
| `shopping_items` | Lista de la compra por casa. |
| `activation_tokens` | Tokens de activación de cuenta / invitaciones. |
| `password_reset_tokens` | Tokens de restablecimiento de contraseña. |
| `personal_access_tokens` | Tokens de autenticación Sanctum. |

Tablas del framework (se crean con la migración): `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `sessions`.

**Roles de usuario:**
- `admin` / `user` → por casa.
- `superadmin` → global (identificado por `SUPERADMIN_EMAIL`).

Reglas importantes: no crear bases `_test`, no usar `migrate:fresh`/`db:wipe` sobre datos reales y no vaciar datos. Los tests usan SQLite en memoria según `phpunit.xml`. Más detalle en [`AGENTS.md`](AGENTS.md).

---

## Almacenamiento de imágenes

- Las fotos de perfil y las imágenes de recetas viven en **`storage/app/private/images/`** (disco `images` de Laravel), fuera de `public/`.
- Laravel las sirve en `GET /storage/{path}` (con validación de ruta y extensión), por lo que las URLs guardadas en la BD (`/storage/<casa>/profiles/...`, `/storage/<casa>/recipes/...`) siguen siendo válidas.
- **No se crea ni se usa `public/storage` ni el enlace simbólico `storage:link`.**
- En desarrollo, `frontend/proxy.conf.json` reenvía también `/storage` a Laravel para que las imágenes se vean con `ng serve`.
- En una migración desde una instalación antigua que tuviera `public/storage`, mueve su contenido a `storage/app/private/images/` conservando la estructura de subcarpetas.

---

## Endpoints de la API

Formato de respuesta JSON estandarizado (`{ success: true, ... }` o `{ error: '...' }`). Todas las rutas protegidas requieren `Authorization: Bearer <token>`.

### Públicos

| Método | Ruta | Descripción |
| ------ | ---- | ----------- |
| POST | `/api/login` | Iniciar sesión (retorna token). |
| POST | `/api/register` | Registrar usuario + casa. |
| GET | `/api/activate/{token}` | Activar cuenta (redirige al frontend). |
| POST | `/api/activate-account` | Activar cuenta mediante formulario. |
| POST | `/api/forgot-password` | Solicitar restablecimiento de contraseña. |
| POST | `/api/reset-password` | Restablecer contraseña con token. |

### Protegidos (requieren token)

**Auth**

| Método | Ruta | Descripción |
| ------ | ---- | ----------- |
| POST | `/api/logout` | Cerrar sesión (revoca token). |
| GET | `/api/me` | Obtener usuario autenticado. |

**Datos y perfil**

| Método | Ruta | Descripción |
| ------ | ---- | ----------- |
| GET | `/api/get_all` | Obtener todos los datos del usuario (recetas, ingredientes, planning, compra). |
| POST | `/api/update_profile` | Actualizar perfil. |
| GET | `/api/admin_stats` | Estadísticas de administrador. |
| GET | `/api/tips` | Obtener consejos rotativos. |

**Usuarios**

| Método | Ruta | Descripción |
| ------ | ---- | ----------- |
| POST | `/api/invite_user` | Invitar usuario por email. |
| POST | `/api/resend_invitation` | Reenviar invitación pendiente. |
| POST | `/api/delete_user` | Eliminar usuario. |

**Recetas y planning**

| Método | Ruta | Descripción |
| ------ | ---- | ----------- |
| POST | `/api/save_recipe` | Crear/editar receta. |
| POST | `/api/delete_recipe` | Eliminar receta. |
| POST | `/api/save_planning` | Guardar planificación semanal. |

**Ingredientes**

| Método | Ruta | Descripción |
| ------ | ---- | ----------- |
| POST | `/api/save_ingredient` | Crear/editar ingrediente. |
| POST | `/api/delete_ingredient` | Eliminar ingrediente. |

**Compras**

| Método | Ruta | Descripción |
| ------ | ---- | ----------- |
| POST | `/api/update_shopping` | Actualizar lista de la compra. |
| POST | `/api/toggle_shopping_item` | Marcar/desmarcar elemento de la compra. |
| POST | `/api/delete_shopping_item` | Eliminar elemento de la compra. |
| POST | `/api/add_shopping_item` | Añadir elemento de la compra. |
| POST | `/api/add_recipe_to_shopping` | Añadir ingredientes de una receta a la compra. |

**Uploads**

| Método | Ruta | Descripción |
| ------ | ---- | ----------- |
| POST | `/api/upload/profile-photo` | Subir foto de perfil. |
| POST | `/api/upload/recipe-image` | Subir imagen de receta. |
| POST | `/api/delete_profile_photo` | Eliminar foto de perfil. |
| POST | `/api/delete_recipe_image` | Eliminar imagen de receta. |

### Solo SuperAdmin (prefijo `/api/admin`, token + rol superadmin)

| Método | Ruta | Descripción |
| ------ | ---- | ----------- |
| POST | `/api/admin/load-predefined` | Cargar recetas/ingredientes base en una casa. |
| POST | `/api/admin/delete-predefined` | Eliminar datos predefinidos. |
| POST | `/api/admin/clear-cache` | Limpiar caché del servidor. |

### Rutas web (`routes/web.php`)

| Método | Ruta | Descripción |
| ------ | ---- | ----------- |
| GET | `/` y rutas SPA (`/login`, `/home`, ...) | Sirve `public/index.html` (o JSON informativo si no hay build). Excluye `/api`, `/sanctum`, `/up`, `/storage` y rutas con extensión de fichero. |
| GET | `/up` | Health check de Laravel. |
| GET | `/storage/{path}` | Sirve imágenes desde `storage/app/private/images`. |
| GET | `/script?token=...` | Migración puntual de imágenes privadas y normalización de rutas en BD (protegida por `MIGRATION_TOKEN`). |
| GET | `/limpiar-todo` | Ruta de mantenimiento heredada (pensada para retirarse). |

---

## Datos predefinidos

La app incluye ingredientes y recetas base en `storage/app/private/data/` (JSON). Para insertarlos en la BD:

```bash
php artisan db:seed
```

Los datos se copian a la casa del usuario cuando este ejecuta "Cargar Recetas Base" desde el panel de administrador (superadmin → `/api/admin/load-predefined`).

---

## Despliegue en producción

### 1. Generar el paquete

```bash
./scripts/package.sh produccion            # compila y empaqueta
./scripts/package.sh produccion --skip-build
```

Genera en `deploy/` (ignorada por git):

| Salida | Contenido | Uso |
| ------ | --------- | --- |
| `deploy/<entorno>/` | Carpeta completa lista para subir | Subida por FTP/hosting sin SSH |
| `deploy/recetapp-<entorno>.zip` | ZIP del paquete completo | Subir y descomprimir en el servidor |
| `deploy/recetapp-<entorno>-public.zip` | Solo `public/` (build Angular + `index.php` + `.htaccess`) | Actualizaciones en las que solo cambia el frontend |

**Contenido del paquete completo:**

- `app/`, `bootstrap/` (caché vacía salvo `.gitignore`), `config/`, `routes/`, `vendor/` (copiado del proyecto: en el servidor no se ejecutan comandos ni Composer), `artisan`, `composer.json`, `composer.lock`.
- `database/migrations/`, `database/seeders/` y `database/tips.json` (lo lee `/api/tips`).
- `resources/views/` (plantillas de correo; sin CSS/JS de Vite sin uso).
- `public/` completo y limpio: `index.php`, `.htaccess` endurecido y build actual de Angular.
- `storage/` solo con la estructura de directorios y `.gitignore` (sin datos locales ni imágenes subidas).
- `.env.example` y `README.md`.

**No incluye:** `.env` real, `.spa-manifest`, `frontend/`, `tests/`, `docs/`, `scripts/`, `node_modules/`, `.git/`, `database/factories/`, `resources/css|js` ni datos locales de `storage/`.

### 2. Subir y configurar en el servidor (por entorno)

1. **Backup** del servidor actual (carpeta, BD, `storage/app` y, si existe, `public/storage`).
2. Subir el paquete completo a una carpeta nueva del servidor (o descomprimir el ZIP completo), sin encima de la carpeta antigua.
3. **Conservar datos privados**: copiar/mover `storage/app/private` del servidor antiguo a la nueva carpeta (datos JSON y, sobre todo, las imágenes). Si la instalación antigua tenía `public/storage`, mover su contenido a `storage/app/private/images/` conservando las subcarpetas.
4. Crear `.env` en el servidor desde `.env.example` con:
   - `APP_ENV=production`, `APP_DEBUG=false`.
   - `APP_URL=https://<dominio-único-del-entorno>` (el dominio actual del frontend).
   - `SESSION_SECURE_COOKIE=true`.
   - Credenciales reales de BD y SMTP; mismo `APP_KEY` si ya existía.
   - **No subir nunca el `.env` local** ni incluirlo en el ZIP.
5. Dar permisos de escritura a `storage/` y `bootstrap/cache/`; limpiar cachés (`php artisan optimize:clear` o pantalla de mantenimiento).
6. Configurar el cron del scheduler si existe (`php artisan schedule:run`).
7. Apuntar el **document root del dominio a `public/`**. No crear `.htaccess` en la raíz del proyecto (Apache lo lee en directorios padre y puede devolver 500 con `AllowOverride None`).
8. Mantener vivo el subdominio antiguo de la API hasta completar la transición de la PWA.

### Migración puntual de archivos privados (`/script`)

Si la instalación antigua guardaba imágenes en `public/storage` o en `storage/app/public`, hay una ruta puntual para moverlas a `storage/app/private/images` y normalizar las rutas guardadas en la base de datos.

1. Añade un token temporal al `.env` del servidor (nunca lo subas al repositorio):
   ```dotenv
   MIGRATION_TOKEN=un-token-largo-y-aleatorio
   ```
2. Primero simula sin cambios:
   ```text
   https://<tu-dominio>/script?token=un-token-largo-y-aleatorio&dry_run=1
   ```
3. Ejecuta la migración abriendo la misma URL sin `dry_run` (también devuelve JSON si se pide con `Accept: application/json`):
   ```text
   https://<tu-dominio>/script?token=un-token-largo-y-aleatorio
   ```
4. Revisa el informe: archivos movidos, conflictos conservados en `storage/app/private/migration-conflicts` (nunca se sobrescriben), filas de `users.foto` y `recipes.imagen` normalizadas y referencias sin archivo. El resumen queda en `storage/logs/migracion-archivos.log`.
5. Tras una ejecución correcta se crea `storage/app/private/migracion-archivos.lock`; la ruta no volverá a ejecutarse salvo con `force=1`. **Elimina `MIGRATION_TOKEN` del `.env`** cuando termines.

Notas: la ruta devuelve 404 si no hay token configurado y 403 si el token no coincide. Es idempotente y no toca `storage/app/private/data`. Si `public/storage` era un enlace simbólico, se procesa su destino una sola vez y se elimina el enlace.

### Actualizaciones posteriores

- **Solo cambió el frontend**: subir el ZIP `recetapp-<entorno>-public.zip` y **reemplazar el `public/` remoto completo** por ese `public/` limpio (borrando el anterior o subiendo a una carpeta nueva y cambiando el docroot). No borrar `.env`, `storage/` ni `storage/app/private/images`.
- **Cambió backend o ambos**: subir el paquete completo a una carpeta nueva (o reemplazar la carpeta de aplicación conservando `.env` y `storage/` en el servidor) y dejar el docroot en `public/`.
- Al reemplazar `public/` se eliminan los JS/CSS con hash antiguos que ya no referencia `ngsw.json`.

**Rollback**: volver a apuntar el dominio al hosting estático antiguo y dejar el subdominio antiguo de la API (que no se toca hasta el final).

### Verificación tras subir a Apache

`php artisan serve` no aplica `.htaccess`, por lo que estas comprobaciones hay que hacerlas en el servidor:

- `curl -I` a `/.env`, `/.git/config`, `/composer.json`, `/artisan`, `/vendor/...`, `/storage/logs/laravel.log`, `/.htaccess`: deben responder 403/404 y **nunca** devolver contenido del backend.
- Cabeceras de seguridad presentes en HTML y API (`X-Content-Type-Options`, `Referrer-Policy`, `X-Frame-Options`, `Permissions-Policy`).
- `no-cache` en `/index.html`, `/ngsw.json`, `/ngsw-worker.js` y `/manifest.webmanifest`.
- `/assets/` sin listado de directorios.
- Document root del dominio apuntando a `public/` y sin `.htaccess` en la carpeta padre del docroot.

---

## Seguridad

- **Raíz web = `public/`**: `.env`, `vendor/`, `storage/`, `config/`, `database/`, `composer.json`, `artisan`, etc. quedan fuera del alcance web.
- **`public/.htaccess`**:
  - conserve `Authorization` y `X-XSRF-Token`; elimina barra final; front controller a `index.php`;
  - bloquea dotfiles (permitiendo `.well-known` para renovar SSL) y ficheros sensibles (`composer.*`, `package*.json`, `artisan`, `phpunit.xml`, `*.sql`, `*.log`, `*.bak`, `*.old`, `*.swp`, `*.md`);
  - `Options -Indexes`; cabeceras de seguridad; HSTS comentado hasta comprobar SSL;
  - `no-cache` para `index.html`, `ngsw.json`, `ngsw-worker.js` y `manifest.webmanifest`.
- **CORS**: `allowed_origins => []` (mismo origen no necesita CORS).
- **API**: invitado en `/api/*` → 401 JSON aunque no envíe `Accept: application/json`; rutas inexistentes `/api/*` → 404 JSON; rutas con extensión de fichero en el fallback SPA → 404 (nunca `index.html`).
- **Imágenes privadas**: en `storage/app/private/images`, servidas por `/storage/{path}` con validación de ruta/extensión y `X-Content-Type-Options: nosniff`. Nunca crear `public/storage`.
- **CSP** no se activa de entrada (Angular usa estilos inline y el `index.html` tiene un script inline de `beforeinstallprompt`); queda como mejora posterior.

---

## PWA: transición sin sorpresas

- Se conserva el **dominio actual del frontend** como dominio único: no se pierde la PWA instalada, ni el Service Worker, ni la sesión guardada en `localStorage`.
- La SPA se sirve en la **raíz** (`<base href="/">`, `manifest` y scope `/` sin cambios; `manifest.webmanifest` y `ngsw-config.json` sin cambios).
- `index.html`, `ngsw.json`, `ngsw-worker.js` y `manifest.webmanifest` se sirven sin caché HTTP para detectar actualizaciones.
- Mantener **vivo el subdominio antiguo de la API** hasta que las PWAs instaladas actualicen (llaman a la URL antigua hasta recibir el nuevo bundle); después retirarlo.
- En cada actualización, reemplazar `public/` remoto por el `public/` limpio del paquete.

---

## Tests

Backend (desde la raíz):

```bash
composer test
# Un fichero: php artisan test tests/Feature/ExampleTest.php --filter nombre_test
```

Frontend (desde `frontend/`):

```bash
npx ng test --watch=false
# Un fichero: npx ng test --include=src/app/app.spec.ts --watch=false
```

Reglas críticas de BD/tests: sin bases `_test`, sin `migrate:fresh`/`db:wipe`, tests con SQLite en memoria según `phpunit.xml`, sin `config:cache` en local y sin tocar `storage/` real (usar `Storage::fake('images')`). Ver [`AGENTS.md`](AGENTS.md).

---

## Autoría

- **Desarrollo**: Carlos de la Cruz Romero — [LinkedIn](https://www.linkedin.com/in/carlos-de-la-cruz-romero/) · <hola@cmdelacruzdev.es>
