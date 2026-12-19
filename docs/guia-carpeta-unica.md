# Guía reutilizable: unificar API Laravel + SPA Angular en una carpeta y un subdominio

Esta guía documenta el plan que se ha aplicado a Gevent Pro para convertir dos
despliegues separados (API Laravel en un subdominio y SPA Angular en otro) en
**una única carpeta desplegable y un único subdominio**, sin reescribir la
aplicación, conservando la PWA y reforzando la seguridad. Sirve como
procedimiento para otras aplicaciones con la misma arquitectura y como
instrucción directa para un agente de IA.

> Referencia implementada: `/home/carlos/Documentos/VSC Proyectos/geventpro`.
> Scripts plantilla: `scripts/build.sh`, `scripts/dev.sh`, `scripts/package.sh`.
> También aplicada en RecetAPP (Laravel en raíz, Angular en `frontend/`,
> imágenes en `storage/app/private/images` servidas por `/storage/{path}`, sin
> `public/storage`).

---

## 0. Instrucción para un agente de IA

Copia el siguiente bloque como prompt inicial en el repositorio de la
aplicación a migrar (o adáptalo indicando nombre de proyecto y entorno):

```text
Lee este documento completo (`docs/guia-carpeta-unica.md`) y los AGENTS.md del
proyecto antes de tocar nada. Implementa el plan de "una carpeta y un
subdominio" para esta aplicación:

1. NO modifiques el repositorio/carpeta actual: copia primero todo el proyecto a
   una carpeta hermana nueva (p. ej. ../<nombre-proyecto>) y trabaja allí.
2. Respeta las reglas de bases de datos del proyecto (no crear bases _test, no
   usar migrate:fresh, no vaciar datos; tests con transacciones revertidas).
3. Reorganiza: Laravel en la raíz de la copia y Angular en `frontend/`.
4. Elimina los entornos Angular: `API_URL = '/api'` en api.config.ts, quita
   `fileReplacements` y configuraciones por entorno en angular.json, deja una
   sola configuración `production` y añade `frontend/proxy.conf.json` para
   desarrollo.
5. En Laravel: ruta fallback SPA en routes/web.php que sirva public/index.html
   para GET fuera de /api, /up, /storage y /sanctum; fallback JSON si no hay
   build. Actualiza tests afectados.
6. Unifica en APP_URL: elimina FRONTEND_URL del código y de .env/.env.production;
   CORS con allowed_origins vacío; los enlaces de correo usan config('app.url').
   Añade .env.example saneado y SESSION_SECURE_COOKIE=true en producción.
7. Endurece public/.htaccess (bloquear dotfiles permitiendo .well-known,
   ficheros sensibles, listados de directorios, cabeceras de seguridad y
   no-cache para index.html, ngsw.json, ngsw-worker.js y manifest.webmanifest).
   NO añadas .htaccess en la raíz del proyecto si el docroot es public/ (Apache
   lo lee en la ruta padre y puede dar 500 con AllowOverride None).
8. Crea scripts build.sh (compila Angular y sincroniza public/: borra
   frontend/dist completa, limpia public/ con manifiesto .spa-manifest raíz
   —ignorado en git y no desplegado— más limpieza segura por patrones Angular
   aunque falte el manifiesto, sin tocar index.php/.htaccess/.well-known/logo-*;
   opciones --clean y --serve), dev.sh (Laravel + ng serve con proxy /api) y
   package.sh <entorno> [--skip-build] (compila por defecto; genera
   deploy/<entorno>/, ZIP completo con vendor/ copiado del proyecto y ZIP solo
   public/; excluye .env, .spa-manifest, frontend, tests, docs, scripts,
   node_modules, .git y storage local; database solo migrations/seeders y
   resources solo views). Sin dependencias nuevas.
9. Actualiza README.md, AGENTS.md y docs de IA con la nueva estructura y
   comandos (instalación, desarrollo, compilación, empaquetado y despliegue).
   No borres archivos del proyecto original.
10. Verifica: build, tests backend y frontend, base de datos intacta, curl a /,
    ruta profunda, /api/me (401 JSON con y sin Accept), /api/no-existe (404
    JSON), /up, estáticos, ngsw; y revisa manualmente que el build no pise
    public/.htaccess. Deja constancia de lo que no se pueda probar en local
    (reglas .htaccess requieren Apache/hosting) para verificarlo tras subir.

Entrega un resumen con ficheros cambiados, comandos ejecutados, resultados de
tests y pasos de despliegue/transición pendientes.
```

---

## 1. Objetivo y resultado esperado

**Antes:** API Laravel en `api.tudominio.com` y SPA Angular (build estático) en
`app.tudominio.com`, con configuración Angular por entorno y CORS.

**Después:** una sola carpeta Laravel en el servidor cuyo `public/` es la ÚNICA
raíz web del dominio:

```text
https://app.tudominio.com/          -> Angular SPA (index.html y rutas profundas)
https://app.tudominio.com/api/...   -> Laravel API
https://app.tudominio.com/up        -> health check Laravel
```

```text
proyecto/
├── app/ bootstrap/ config/ database/ lang/ resources/ routes/ storage/ tests/ vendor/
├── public/                  # raíz web: index.php + .htaccess + build Angular
├── frontend/                # fuente Angular (antes carpeta aparte)
├── scripts/{build.sh,dev.sh,package.sh}
├── docs/
├── .env.example
├── README.md / AGENTS.md
```

> **Importante**: no colocar `.htaccess` en la raíz del proyecto cuando el
> docroot sea `public/`. Apache lee los `.htaccess` de los directorios padre de
> la ruta y, si el hosting tiene `AllowOverride None` en esa carpeta, devuelve
> 500. Si el hosting obliga a un docroot en la raíz del proyecto, entonces sí se
> pone un `.htaccess` raíz que bloquee dotfiles y redirija a `public/`.

Ventajas: un dominio y un certificado, sin CORS, un solo despliegue, una sola
compilación para todos los entornos, y archivos de backend fuera del alcance web.

---

## 2. Decisiones clave (no cambiar sin motivo)

1. **Mantener el dominio actual del frontend** como dominio único. El origen
   determina la PWA instalada, el Service Worker y el `localStorage` (token).
   Si se cambia el dominio, los usuarios deben reinstalar la PWA y reloguearse.
2. **Servir Angular en la raíz `/`** (no en subcarpeta) para conservar
   `<base href="/">`, manifest, scope del Service Worker y rutas actuales.
3. **Un único build para todos los entornos.** Al ser `API_URL = '/api'`
   relativo, el SPA es idéntico en todos los entornos. Solo cambian por entorno:
   `.env` del servidor (`APP_URL`, BD, SMTP, `APP_KEY`, límites), base de datos,
   `storage/app/private` (documentos, logos, firmas), dominio/SSL/cron y permisos.
4. **No reescribir Angular** ni migrarlo a Vite/React. Laravel sirve el build
   estático y gestiona `/api`.
5. **Sin dependencias nuevas** (npm/Composer). Scripts bash estándar.

---

## 3. Pasos detallados

### Paso 0. Copia de seguridad y baseline
- Copiar el proyecto a una carpeta hermana nueva (incluyendo `.git`, `.env` local
  y `.env.production`), excluyendo `node_modules`, `vendor` y cachés; reinstalar
  dependencias en la copia (`composer install`, `npm ci`).
- Anotar el baseline de la BD (p. ej. `SELECT COUNT(*) FROM gp_users;`) y no
  ejecutar `migrate:fresh`, `db:wipe` ni crear bases `_test`.

### Paso 1. Reorganizar
- Mover el contenido de la carpeta Laravel (API) a la raíz de la nueva copia.
- Mover la carpeta Angular a `frontend/` (no llamarla `app` para no chocar con
  `app/` de Laravel).
- Fusionar `.gitignore`: mantener los ignores de Laravel + backend, añadir
  `frontend/node_modules`, `frontend/dist`, `frontend/.angular`, `.spa-manifest`,
  `deploy/` y los artefactos generados en `public/` (`index.html`,
  `index.csr.html`, `ngsw*`, `manifest.webmanifest`, `assets/`, `icons/`,
  `screenshots/`, `public/*.js`, `public/*.css`).
- Si el proyecto no tiene `.env.example`, crear uno saneado sin secretos.

### Paso 2. Angular sin entornos
- En `frontend/src/app/core/config/api.config.ts`:
  ```ts
  export const API_URL = '/api';
  ```
- Eliminar `frontend/src/environments/` y toda referencia a `environment` en
  `api.config.ts` y `angular.json`.
- En `angular.json`:
  - Un solo proyecto (p. ej. `"<nombre-proyecto>"`) y configuraciones
    `production` (presupuestos, `outputHashing: "all"`, `serviceWorker`) y
    `development`.
  - Quitar `fileReplacements` y configuraciones por entorno.
  - `outputPath` explícito (p. ej. `{ "base": "dist", "browser": "" }`) para que
    el build quede directamente en `frontend/dist/`.
  - En `serve`, añadir `"options": { "proxyConfig": "proxy.conf.json" }`.
- Crear `frontend/proxy.conf.json`:
  ```json
  { "/api": { "target": "http://127.0.0.1:8000", "secure": false, "changeOrigin": false } }
  ```
- Comprobar que `SwBypassInterceptor` (u homólogo) sigue detectando `/api`
  (`req.url.startsWith('/api')`).

### Paso 3. Laravel sirviendo la SPA
En `routes/web.php`:
- Ruta GET `/` y ruta catch-all GET para las rutas del SPA que devuelva
  `response()->file(public_path('index.html'), [...])` con `Content-Type:
  text/html; charset=UTF-8` y `Cache-Control: no-cache, no-store,
  must-revalidate`.
- Si `public/index.html` no existe (tests/locales sin build), devolver 200 con
  el JSON informativo de arranque (o 404 controlado) para no romper tests.
- El catch-all debe excluir `api`, `sanctum`, `up` y `storage`, y también las
  rutas con extensión de fichero (para que backend/assets ausentes den 404 y no
  devuelvan `index.html`):
  ```php
  Route::get('/{any}', $serveFrontend)
      ->where('any', '^(?!api(?:/|$)|sanctum(?:/|$)|up$|storage(?:/|$))(?!.*\.[A-Za-z0-9]+$).*$');
  ```
- En `bootstrap/app.php`, si la API devolvía 500 al pedir `/api/*` sin
  `Accept: application/json`, configurar:
  ```php
  $middleware->redirectGuestsTo(
      fn (Request $request) => $request->is('api/*') ? null : '/'
  );
  ```
- Ajustar tests que dependan de la ruta raíz; añadir comprobaciones de
  `/api/me` 401 JSON, `/api/no-existe` 404 JSON y ruta profunda 200.

### Paso 4. Variables de entorno y CORS
- `FRONTEND_URL` desaparece: el nuevo dominio sirve API y SPA.
- `APP_URL` queda como URL base única: p. ej.
  `APP_URL=https://app.tudominio.com`.
- Sustituir usos de `config('notifications.frontend_url')` (o equivalente) por
  `config('app.url')` en correos de notificación, recuperación de contraseña y
  enlace de firma de contrato. Eliminar la clave `frontend_url` de
  `config/notifications.php`.
- `config/cors.php`: `'allowed_origins' => []` (mismo origen no necesita CORS).
- `.env.production` del servidor: `SESSION_SECURE_COOKIE=true`, `APP_DEBUG=false`,
  `APP_ENV=production`; sin `FRONTEND_URL`.
- `.env` local: `APP_URL=http://localhost:4200` (para que los enlaces de correo
  apunten a `ng serve`; el proxy se encarga de `/api`).
- Nunca incluir `.env` real en paquetes ni repositorios.

### Paso 5. Seguridad (Apache)
`public/.htaccess` (raíz web recomendada):
- Rewrite: conservar `Authorization` y `X-XSRF-Token`; redirigir barra final;
  front controller a `index.php`; bloquear dotfiles con excepción `.well-known`:
  ```apache
  RewriteRule (^|/)\.(?!well-known(?:/|$)) - [F]
  ```
- Bloquear con `<FilesMatch>` ficheros sensibles (dotfiles, `composer.json/lock`,
  `package*.json`, `artisan`, `phpunit.xml`, `*.sql`, `*.log`, `*.bak`, `*.old`,
  `*.swp`, `*.md`) con `Require all denied` (y fallback Apache 2.2).
- `Options -Indexes` / `Options -MultiViews`.
- Cabeceras: `X-Content-Type-Options: nosniff`,
  `Referrer-Policy: strict-origin-when-cross-origin`,
  `X-Frame-Options: SAMEORIGIN`,
  `Permissions-Policy: camera=(), microphone=(), geolocation=()`; HSTS comentado
  hasta comprobar SSL en todo el dominio.
- Caché: `no-cache, no-store, must-revalidate` para `index.html`, `ngsw.json`,
  `ngsw-worker.js`, `manifest.webmanifest`.
- CSP: dejar para una fase posterior; Angular usa estilos inline y el
  `index.html` tiene un script inline de `beforeinstallprompt`.

Consideraciones:
- La capa decisiva es apuntar el document root del dominio a `public/`.
- **No añadir `.htaccess` en la raíz del proyecto** si el docroot es `public/`:
  Apache lee los `.htaccess` de los directorios padre de la ruta y puede dar 500
  si `AllowOverride` no está permitido ahí. Solo se usaría un `.htaccess` raíz
  cuando el hosting obligue a que el docroot sea la raíz del proyecto.
- Los ficheros subidos viven en `storage/app/private` (fuera de `public/`), nunca
  crear enlace `public/storage`.
- El `.htaccess` del frontend (si existe en `frontend/public/.htaccess`) NO debe
  copiarse nunca: pisaría el de Laravel. El script de build lo excluye.

### Paso 6. Scripts
**`scripts/build.sh [--clean] [--serve]`**
1. Si no hay `frontend/node_modules`, ejecutar `npm ci`.
2. `rm -rf frontend/dist` (se borra entero en cada build, sin acumulación) y
   `npx ng build --configuration production`.
3. Verificar que existen `dist/index.html`, `ngsw-worker.js`, `ngsw.json`,
   `manifest.webmanifest`.
4. Limpiar `public/`:
   - Sin `--clean`: leer `.spa-manifest` (raíz, ignorado por git y **no** se
     despliega) y borrar sus ficheros del build anterior; aplicar además una
     limpieza segura por patrones Angular (`*.js`, `*.css`, `*.map`,
     `index.html`, `index.csr.html`, `ngsw*`, `manifest.webmanifest`,
     `3rdpartylicenses.txt`, `favicon.ico`, `robots.txt`, `assets/`, `icons/`,
     `screenshots/`) para cubrir manifiesto ausente/corrupto o restos antiguos;
     podar directorios vacíos. Nunca toca `index.php`, `.htaccess`, `.well-known`
     ni `logo-*.png`.
   - Con `--clean`: limpieza completa de `public/` dejando solo `.htaccess`,
     `index.php`, `.well-known` y `logo-*`.
5. Copiar todos los ficheros del build a `public/` excepto `.htaccess`; escribir
   el nuevo `.spa-manifest` ordenado (estado local del build).
6. Con `--serve`, `exec php artisan serve --host=127.0.0.1 --port=8000`.

**`scripts/dev.sh`**
- Arrancar en paralelo `php artisan serve` (8000) y
  `cd frontend && npx ng serve --proxy-config proxy.conf.json` (4200).
- `trap` de limpieza (EXIT/INT/TERM). Cada servidor se arranca con `setsid`
  (su propia sesión/grupo de procesos) y se mata el grupo `-PID` para eliminar
  también los hijos (`php8.5 -S`, `ng serve`, workers).

**`scripts/package.sh <entorno> [--skip-build]`**
- Por defecto ejecuta `scripts/build.sh`; con `--skip-build` reutiliza el build
  actual de `public/`.
- Genera tres salidas:
  - `deploy/<entorno>/` — carpeta completa lista para subir.
  - `deploy/geventpro-<entorno>.zip` — ZIP completo.
  - `deploy/geventpro-<entorno>-public.zip` — solo `public/` (para actualizar
    únicamente el frontend sustituyendo el `public/` remoto).
- Allowlist del paquete completo: `app`, `bootstrap` (cache sin ficheros locales
  salvo `.gitignore`), `config`, `database/migrations`, `database/seeders`,
  `lang`, `public`, `resources/views`, `routes`, `vendor` (**copiado del
  proyecto**, porque en el servidor no se ejecutan comandos/Composer), `artisan`,
  `composer.json`, `composer.lock`, `.env.example`, `README.md`.
- `storage/` solo con estructura de directorios y `.gitignore`; sin datos locales.
- Excluye y comprueba: `.env` real, `.spa-manifest`, `frontend/`, `tests/`,
  `docs/`, `scripts/`, `node_modules/`, `.git/`, `database/factories`,
  `resources/css`, `resources/js`.
- Recordar al final los pasos de servidor (`.env`, `storage` antiguo, permisos y
  reemplazar `public/` remoto en actualizaciones).

### Paso 7. PWA: puntos críticos
- App servida en la raíz del dominio, sin subcarpetas; `<base href="/">`,
  `manifest.webmanifest` y `ngsw-config.json` sin cambios.
- `ngsw-worker.js`, `ngsw.json`, `manifest.webmanifest`, `index.html` en la
  raíz de `public/`.
- Sin cachés HTTP en `index.html`, `ngsw.json`, `ngsw-worker.js` y manifest.
- El build se copia desde la raíz de `public/` y se limpian hashes antiguos en
  cada compilación (manifiesto + patrones seguros; opción `--clean`) para no
  dejar ficheros huérfanos en local.
- No copiar `frontend/public/.htaccess`.
- Transición: mantener el dominio actual del frontend; mantener vivo el
  subdominio antiguo de la API (con su `.env` y `FRONTEND_URL` originales) hasta
  que las PWAs instaladas actualicen el Service Worker. Después retirarlo.

### Paso 8. Documentación y verificación
Actualizar `README.md`, `AGENTS.md`, documentación de IA y esta guía.

**Verificación local (Laravel `artisan serve` no aplica `.htaccess`):**
- `./scripts/build.sh` → comprobar `public/index.html`, `ngsw*`, manifest y que
  `public/.htaccess` e `index.php` siguen intactos.
- `./scripts/build.sh` repetido (o tras borrar `.spa-manifest`) → no deja chunks
  antiguos en `public/`; `./scripts/build.sh --clean` deja solo backend + build.
- `./scripts/package.sh <entorno> --skip-build` → comprobar que `deploy/<entorno>/`
  incluye `vendor/` y no tiene `.env`, `.spa-manifest`, `frontend`, `tests`,
  `database/factories` ni `resources/css|js`; y que existe el ZIP `-public`.
- Tests backend y frontend según las reglas del proyecto; BD intacta (contar
  usuarios antes y después, sin bases `_test`).
- Con `php artisan serve`:
  - `GET /` → 200 HTML; `GET /eventos/detalle/1` → 200 HTML.
  - `GET /api/me` con y sin `Accept: application/json` → 401 JSON.
  - `GET /api/no-existe` → 404 JSON.
  - `GET /up` → 200; `GET /api/app-version` → 200 JSON.
  - JS principal, `/ngsw.json`, `/ngsw-worker.js` → 200 con content-type correcto.
- PWA en navegador: Service Worker activo con scope `/`, manifest correcto,
  recarga profunda sirve `index.html`, actualización tras nuevo build.

**Verificación en servidor Apache (tras subir):**
- `curl -I` a `/.env`, `/.git/config`, `/composer.json`, `/artisan`,
  `/vendor/...`, `/storage/logs/laravel.log`, `/database/...`, `/app/...`,
  `/.htaccess` → 403/404 (o 200 con el `index.html` del SPA si la ruta no tiene
  extensión, pero **nunca** con contenido del backend).
- Cabeceras de seguridad presentes en HTML y API; `/assets/` sin listado.
- Document root apuntando a `public/`.
- Comprobar que no existe `.htaccess` en la carpeta padre del docroot (causa 500
  en Apache con `AllowOverride None`).

---

## 4. Despliegue y transición por entorno

1. Backup del servidor (carpeta actual, BD y `storage/app`).
2. `./scripts/package.sh <entorno>` (compila y empaqueta) y subir el paquete
   completo a una carpeta nueva del servidor (no encima de la carpeta antigua).
3. En **actualizaciones** sobre una carpeta existente: reemplazar el `public/`
   remoto completo por el `public/` limpio del paquete (o subir
   `deploy/geventpro-<entorno>-public.zip` si solo cambia el frontend) para
   eliminar los chunks antiguos; no borrar `.env` ni `storage/` del servidor.
4. **Conservar datos privados**: copiar/mover `storage/app` (al menos
   `storage/app/private`) del servidor antiguo a la nueva carpeta.
5. Crear `.env` del servidor desde `.env.example` con `APP_URL` del dominio único,
   mismas credenciales BD/SMTP y mismo `APP_KEY`; `APP_DEBUG=false`,
   `SESSION_SECURE_COOKIE=true`. No subir `.env` local.
6. Permisos de escritura en `storage/` y `bootstrap/cache/`; limpiar cachés
   (`php artisan optimize:clear` o pantalla de desarrollo/mantenimiento).
7. Actualizar cron/scheduler si existe (`php artisan schedule:run`).
8. Apuntar el dominio actual del frontend a la nueva carpeta `public/`. Mantener
   vivo el subdominio antiguo de la API hasta terminar la transición de la PWA.
9. Repetir por cada entorno solo los pasos de `.env`, BD y `storage`; el paquete
   y el build son los mismos.
10. Rollback: volver a apuntar el dominio al hosting estático antiguo y dejar el
    subdominio antiguo de la API (que no se toca hasta el final).

---

## 5. Lista de comprobación rápida

- [ ] Copia de trabajo en carpeta nueva; original intacta.
- [ ] Laravel en raíz y Angular en `frontend/`.
- [ ] Sin `src/environments`; `API_URL = '/api'`; una sola config `production`.
- [ ] Proxy local `/api` y `dev.sh` funcionando.
- [ ] Fallback SPA en `routes/web.php` sin capturar `/api`, `/up`, `/storage`, `/sanctum`.
- [ ] `APP_URL` unificada; `FRONTEND_URL` eliminada; CORS sin orígenes externos; enlaces por `config('app.url')`.
- [ ] `public/.htaccess` endurecido (sin `.htaccess` raíz si el docroot es `public/`); sin caché en `index.html`/`ngsw*`.
- [ ] `build.sh` limpia `frontend/dist` y `public/` (manifiesto + patrones seguros + `--clean`) y excluye `.htaccess`.
- [ ] `dev.sh` y `package.sh` operativos; `package.sh` compila por defecto, incluye `vendor/` del proyecto y excluye `.env`, `.spa-manifest`, `frontend`, tests, factories y storage local; genera ZIP completo y `-public.zip`.
- [ ] Tests backend/frontend OK; BD intacta; sin `_test`.
- [ ] Verificación HTTP local y manual de PWA correcta.
- [ ] README/AGENTS/guía actualizados.
