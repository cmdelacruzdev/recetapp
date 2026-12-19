<?php

namespace App\Http\Controllers;

use App\Services\LegacyMediaMigrationService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MigrationController extends Controller
{
    public function __invoke(Request $request, LegacyMediaMigrationService $service)
    {
        $expected = trim((string) config('migration.token'));

        if ($expected === '') {
            abort(404);
        }

        $provided = (string) $request->query('token', '');
        if ($provided === '' || !hash_equals($expected, $provided)) {
            return response()->json(['error' => 'No autorizado.'], 403);
        }

        $dryRun = $request->boolean('dry_run');
        $force = $request->boolean('force');

        if ($service->isLocked() && !$force && !$dryRun) {
            return $this->respond($request, [
                'already_migrated' => true,
                'message' => 'La migración ya se ejecutó. Usa force=1 para volver a comprobarla.',
                'lock' => $service->lockData(),
            ]);
        }

        $report = $service->run($dryRun);

        if (!$dryRun && ($report['files']['errors'] ?? 0) === 0 && empty($report['database']['error'])) {
            $service->writeLock($report);
            $report['lock_written'] = true;
        }

        if (!$dryRun) {
            $service->logReport($report);
        }

        $report['already_migrated'] = false;

        return $this->respond($request, $report);
    }

    private function respond(Request $request, array $data)
    {
        if ($request->expectsJson()) {
            return response()->json($data)
                ->header('Cache-Control', 'no-store, no-cache, must-revalidate')
                ->header('Referrer-Policy', 'no-referrer');
        }

        $html = $this->renderHtml($data);

        return response($html, 200)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->header('Referrer-Policy', 'no-referrer');
    }

    private function renderHtml(array $data): string
    {
        $esc = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $title = !empty($data['already_migrated'])
            ? 'Migración ya ejecutada'
            : (!empty($data['dry_run']) ? 'Simulación de migración' : 'Resultado de la migración');

        ob_start();
        ?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $esc($title) ?> · RecetAPP</title>
<style>
body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;background:#f4f7fb;color:#1a1a1a;margin:0;padding:24px}
.wrap{max-width:820px;margin:0 auto}
.card{background:#fff;border:1px solid #e3e8ef;border-radius:16px;padding:24px;margin-bottom:16px;box-shadow:0 4px 18px rgba(20,40,80,.06)}
h1{margin:0 0 8px;font-size:1.5rem}h2{font-size:1.05rem;margin:0 0 12px}
p{line-height:1.5;color:#4a5568}table{width:100%;border-collapse:collapse;font-size:.92rem}
td,th{padding:8px 10px;border-bottom:1px solid #edf1f6;text-align:left}th{color:#64748b;font-weight:600}
code{background:#f1f5f9;padding:2px 6px;border-radius:6px;font-size:.85em;word-break:break-all}
pre{background:#0f172a;color:#e2e8f0;padding:14px;border-radius:10px;overflow:auto;font-size:.82rem}
.badge{display:inline-block;padding:3px 10px;border-radius:999px;background:#e8f1ff;color:#0d6efd;font-size:.78rem;font-weight:600}
.ok{background:#e8f7ee;color:#157347}.warn{background:#fff4e5;color:#b45309}.err{background:#fdecec;color:#b42318}
ul{margin:8px 0;padding-left:20px;line-height:1.5}li{word-break:break-word}
a{color:#0d6efd}
</style>
</head>
<body>
<div class="wrap">
  <div class="card">
    <span class="badge">RecetAPP</span>
    <h1><?= $esc($title) ?></h1>
    <?php if (!empty($data['already_migrated'])): ?>
      <p><?= $esc($data['message'] ?? 'La migración ya se ejecutó.') ?></p>
      <?php if (!empty($data['lock'])): ?>
        <pre><?= $esc(json_encode($data['lock'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></pre>
      <?php endif; ?>
    <?php else: ?>
      <p><?= !empty($data['dry_run']) ? 'No se ha modificado ningún archivo ni fila de la base de datos.' : 'Migración completada. Revisa el resumen y retira MIGRATION_TOKEN del .env cuando termines.' ?></p>
    <?php endif; ?>
  </div>

  <?php if (empty($data['already_migrated'])): ?>
  <div class="card">
    <h2>Archivos</h2>
    <table>
      <tr><th>Movidos</th><td><?= $esc($data['files']['moved'] ?? 0) ?></td></tr>
      <?php if (!empty($data['dry_run'])): ?>
      <tr><th>Se moverían</th><td><?= $esc($data['files']['would_move'] ?? 0) ?> (<?= $esc(number_format(($data['files']['bytes_to_move'] ?? 0) / 1048576, 2)) ?> MB)</td></tr>
      <?php else: ?>
      <tr><th>Bytes movidos</th><td><?= $esc(number_format(($data['files']['bytes_moved'] ?? 0) / 1048576, 2)) ?> MB</td></tr>
      <?php endif; ?>
      <tr><th>Idénticos omitidos</th><td><?= $esc($data['files']['skipped_identical'] ?? 0) ?></td></tr>
      <tr><th>Duplicados eliminados</th><td><?= $esc($data['files']['duplicates_removed'] ?? 0) ?></td></tr>
      <tr><th>Conflictos preservados</th><td><?= $esc($data['files']['conflicts'] ?? 0) ?></td></tr>
      <tr><th>Errores</th><td><?= $esc($data['files']['errors'] ?? 0) ?></td></tr>
    </table>
    <?php if (!empty($data['sources'])): ?>
      <p><strong>Orígenes:</strong> <?php foreach ($data['sources'] as $source): ?><code><?= $esc($source) ?></code> <?php endforeach; ?></p>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2>Base de datos</h2>
    <table>
      <tr><th>Rutas actualizadas</th><td><?= $esc($data['database']['updated'] ?? 0) ?></td></tr>
      <?php if (!empty($data['dry_run'])): ?>
      <tr><th>Se actualizarían</th><td><?= $esc($data['database']['would_update'] ?? 0) ?></td></tr>
      <?php endif; ?>
    </table>
    <?php if (!empty($data['database']['changes'])): ?>
      <ul>
      <?php foreach ($data['database']['changes'] as $change): ?>
        <li><code><?= $esc($change['table'] ?? '') ?> #<?= $esc($change['id'] ?? '') ?></code>: <?= $esc($change['from'] ?? '') ?> → <?= $esc($change['to'] ?? '') ?></li>
      <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>

  <?php if (!empty($data['conflicts']['sample'])): ?>
  <div class="card">
    <h2>Conflictos (no se ha sobrescrito nada)</h2>
    <ul><?php foreach ($data['conflicts']['sample'] as $item): ?><li><code><?= $esc($item) ?></code></li><?php endforeach; ?></ul>
  </div>
  <?php endif; ?>

  <?php if (!empty($data['errors']['sample'])): ?>
  <div class="card">
    <h2>Errores</h2>
    <ul><?php foreach ($data['errors']['sample'] as $item): ?><li><?= $esc($item) ?></li><?php endforeach; ?></ul>
  </div>
  <?php endif; ?>

  <?php if (!empty($data['missing_references']['sample'])): ?>
  <div class="card">
    <h2>Referencias sin archivo (<?= $esc($data['missing_references']['count'] ?? 0) ?>)</h2>
    <ul><?php foreach ($data['missing_references']['sample'] as $item): ?><li><code><?= $esc(($item['table'] ?? '') . ' #' . ($item['id'] ?? '')) ?></code>: <?= $esc($item['path'] ?? '') ?></li><?php endforeach; ?></ul>
  </div>
  <?php endif; ?>

  <?php if (!empty($data['notes'])): ?>
  <div class="card">
    <h2>Notas</h2>
    <ul><?php foreach ($data['notes'] as $note): ?><li><?= $esc($note) ?></li><?php endforeach; ?></ul>
  </div>
  <?php endif; ?>
  <?php endif; ?>

  <p><a href="/">Volver a RecetAPP</a></p>
</div>
</body>
</html>
<?php
        return (string) ob_get_clean();
    }
}
