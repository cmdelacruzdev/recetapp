<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class LegacyMediaMigrationService
{
    private string $publicStoragePath;
    private string $publicDiskPath;
    private string $destinationRoot;
    private string $conflictsRoot;
    private string $lockFile;
    private string $logFile;
    private bool $normalizeDatabase;

    public function __construct(?array $paths = null)
    {
        $paths = $paths ?? [];
        $this->publicStoragePath = $paths['public_storage'] ?? public_path('storage');
        $this->publicDiskPath = $paths['public_disk'] ?? storage_path('app/public');
        $this->destinationRoot = rtrim($paths['destination'] ?? storage_path('app/private/images'), '/');
        $this->conflictsRoot = rtrim($paths['conflicts'] ?? storage_path('app/private/migration-conflicts'), '/');
        $this->lockFile = $paths['lock_file'] ?? storage_path('app/private/migracion-archivos.lock');
        $this->logFile = $paths['log_file'] ?? storage_path('logs/migracion-archivos.log');
        $this->normalizeDatabase = $paths['normalize_database'] ?? true;
    }

    public function isLocked(): bool
    {
        return is_file($this->lockFile);
    }

    public function lockData(): ?array
    {
        if (!$this->isLocked()) {
            return null;
        }

        $decoded = json_decode((string) @file_get_contents($this->lockFile), true);

        return is_array($decoded) ? $decoded : [];
    }

    public function writeLock(array $report): void
    {
        $this->ensureDirectory(dirname($this->lockFile));
        @file_put_contents(
            $this->lockFile,
            json_encode([
                'completed_at' => now()->toIso8601String(),
                'files' => $report['files'] ?? [],
                'database' => $report['database'] ?? [],
                'missing_references' => $report['missing_references'] ?? [],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );
    }

    public function logReport(array $report): void
    {
        try {
            $this->ensureDirectory(dirname($this->logFile));
            $line = json_encode([
                'timestamp' => $report['timestamp'] ?? now()->toIso8601String(),
                'dry_run' => $report['dry_run'] ?? false,
                'sources' => $report['sources'] ?? [],
                'files' => $report['files'] ?? [],
                'database' => array_diff_key($report['database'] ?? [], ['changes' => true]),
                'missing_references' => [
                    'count' => $report['missing_references']['count'] ?? 0,
                    'sample' => $report['missing_references']['sample'] ?? [],
                ],
                'conflicts' => $report['conflicts']['sample'] ?? [],
                'errors' => $report['errors']['sample'] ?? [],
                'notes' => $report['notes'] ?? [],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            @file_put_contents($this->logFile, $line . PHP_EOL, FILE_APPEND);
        } catch (Throwable) {
            // El informe nunca debe romper la migración.
        }
    }

    public function run(bool $dryRun = false): array
    {
        $report = [
            'dry_run' => $dryRun,
            'timestamp' => now()->toIso8601String(),
            'sources' => [],
            'files' => [
                'moved' => 0,
                'would_move' => 0,
                'skipped_identical' => 0,
                'duplicates_removed' => 0,
                'conflicts' => 0,
                'errors' => 0,
                'bytes_moved' => 0,
                'bytes_to_move' => 0,
            ],
            'conflicts' => ['count' => 0, 'sample' => []],
            'errors' => ['count' => 0, 'sample' => []],
            'database' => [
                'updated' => 0,
                'would_update' => 0,
                'changes' => [],
                'skipped_tables' => [],
            ],
            'missing_references' => ['count' => 0, 'sample' => []],
            'notes' => [],
        ];

        [$sources, $symlinkToRemove, $sourceNotes] = $this->resolveSources();
        $report['sources'] = array_column($sources, 'path');
        array_push($report['notes'], ...$sourceNotes);

        if (!is_dir($this->destinationRoot)) {
            if (!$dryRun) {
                $this->ensureDirectory($this->destinationRoot);
            }
        }

        foreach ($sources as $source) {
            $this->migrateSource($source['path'], $dryRun, $report);
        }

        if (!$dryRun) {
            foreach ($sources as $source) {
                $this->removeEmptyDirectories($source['path']);
            }

            if ($symlinkToRemove !== null && is_link($symlinkToRemove)) {
                @unlink($symlinkToRemove);
                $report['notes'][] = "Enlace simbólico eliminado: {$symlinkToRemove}";
            } elseif (is_dir($this->publicStoragePath) && !is_link($this->publicStoragePath)) {
                $this->removeEmptyDirectories($this->publicStoragePath);
                if ($this->isDirectoryEmpty($this->publicStoragePath)) {
                    @rmdir($this->publicStoragePath);
                    $report['notes'][] = 'Carpeta pública antigua public/storage eliminada (vacía).';
                }
            }
        }

        if ($this->normalizeDatabase) {
            try {
                $this->normalizeDatabasePaths($dryRun, $report);
                $this->checkMissingReferences($dryRun, $report);
            } catch (Throwable $e) {
                $report['database']['error'] = $e->getMessage();
                $report['notes'][] = 'No se pudo acceder a la base de datos para normalizar rutas: ' . $e->getMessage();
            }
        } else {
            $report['notes'][] = 'Normalización de base de datos omitida por configuración.';
        }

        return $report;
    }

    /**
     * @return array{0: array<int, array{path: string}>, 1: ?string, 2: array<int, string>}
     */
    private function resolveSources(): array
    {
        $sources = [];
        $seen = [];
        $symlinkToRemove = null;
        $notes = [];

        $addSource = function (?string $path) use (&$sources, &$seen): void {
            if (!$path || !is_dir($path)) {
                return;
            }
            $real = realpath($path) ?: $path;
            $normalized = rtrim(str_replace('\\', '/', $real), '/');
            if ($normalized === str_replace('\\', '/', $this->destinationRoot)) {
                return;
            }
            if (isset($seen[$normalized])) {
                return;
            }
            $seen[$normalized] = true;
            $sources[] = ['path' => $real];
        };

        if (is_link($this->publicStoragePath)) {
            $target = realpath($this->publicStoragePath);
            $symlinkToRemove = $this->publicStoragePath;
            if ($target !== false) {
                $addSource($target);
                $notes[] = "public/storage es un enlace simbólico a {$target}; se procesará su destino y se eliminará el enlace.";
            } else {
                $notes[] = 'public/storage es un enlace simbólico roto; se eliminará.';
            }
        } elseif (is_dir($this->publicStoragePath)) {
            $addSource($this->publicStoragePath);
        }

        $addSource($this->publicDiskPath);

        if ($sources === []) {
            $notes[] = 'No se encontraron directorios de origen con archivos que migrar.';
        }

        return [$sources, $symlinkToRemove, $notes];
    }

    private function migrateSource(string $sourceRoot, bool $dryRun, array &$report): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($sourceRoot, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );

        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->isLink()) {
                continue;
            }

            $basename = $file->getFilename();
            if (str_starts_with($basename, '.')) {
                continue;
            }

            $fullPath = $file->getPathname();
            $relative = ltrim(str_replace('\\', '/', substr($fullPath, strlen(rtrim($sourceRoot, '/')))), '/');

            if ($relative === '' || str_contains($relative, '..')) {
                $this->addError($report, "Ruta inválida ignorada: {$relative}");
                continue;
            }

            $destination = $this->destinationRoot . '/' . $relative;

            try {
                if (file_exists($destination)) {
                    if ($this->sameContent($fullPath, $destination)) {
                        $report['files']['skipped_identical']++;
                        if (!$dryRun) {
                            @unlink($fullPath);
                            $report['files']['duplicates_removed']++;
                        }
                        continue;
                    }

                    $report['files']['conflicts']++;
                    $report['conflicts']['count']++;
                    $this->addSample($report['conflicts']['sample'], $relative);

                    if (!$dryRun) {
                        $this->moveToConflicts($fullPath, $relative);
                    }
                    continue;
                }

                $size = (int) $file->getSize();
                if ($dryRun) {
                    $report['files']['would_move']++;
                    $report['files']['bytes_to_move'] += $size;
                    continue;
                }

                $this->moveFile($fullPath, $destination);
                $report['files']['moved']++;
                $report['files']['bytes_moved'] += $size;
            } catch (Throwable $e) {
                $this->addError($report, "{$relative}: {$e->getMessage()}");
            }
        }
    }

    private function moveFile(string $source, string $destination): void
    {
        $this->ensureDirectory(dirname($destination));

        if (@rename($source, $destination)) {
            return;
        }

        $tmp = $destination . '.tmp.' . bin2hex(random_bytes(6));
        if (!@copy($source, $tmp)) {
            @unlink($tmp);
            throw new \RuntimeException('No se pudo copiar el archivo');
        }

        $sourceHash = @hash_file('sha256', $source);
        $destHash = @hash_file('sha256', $tmp);
        if ($sourceHash === false || $destHash === false || !hash_equals($sourceHash, $destHash)) {
            @unlink($tmp);
            throw new \RuntimeException('La verificación de copia falló');
        }

        if (!@rename($tmp, $destination)) {
            @unlink($tmp);
            throw new \RuntimeException('No se pudo finalizar el movimiento');
        }

        if (!@unlink($source)) {
            throw new \RuntimeException('Copiado y verificado, pero no se pudo eliminar el origen');
        }
    }

    private function moveToConflicts(string $source, string $relative): void
    {
        $target = $this->conflictsRoot . '/' . $relative;
        $this->ensureDirectory(dirname($target));

        if (file_exists($target)) {
            $info = pathinfo($relative);
            $dir = $info['dirname'] === '.' ? '' : $info['dirname'] . '/';
            $target = $this->conflictsRoot . '/' . $dir . $info['filename'] . '-' . date('YmdHis') . '.' . ($info['extension'] ?? 'bin');
        }

        $this->moveFile($source, $target);
    }

    private function sameContent(string $a, string $b): bool
    {
        if (filesize($a) !== filesize($b)) {
            return false;
        }

        $hashA = @hash_file('sha256', $a);
        $hashB = @hash_file('sha256', $b);

        return $hashA !== false && $hashB !== false && hash_equals($hashA, $hashB);
    }

    private function normalizeDatabasePaths(bool $dryRun, array &$report): void
    {
        $targets = [
            ['table' => 'users', 'column' => 'foto'],
            ['table' => 'recipes', 'column' => 'imagen'],
        ];

        foreach ($targets as $target) {
            $table = $target['table'];
            $column = $target['column'];

            if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) {
                $report['database']['skipped_tables'][] = "{$table}.{$column}";
                continue;
            }

            $rows = DB::table($table)
                ->select('id', $column)
                ->whereNotNull($column)
                ->where($column, '!=', '')
                ->orderBy('id')
                ->get();

            $updates = [];
            foreach ($rows as $row) {
                $original = (string) $row->{$column};
                $normalized = $this->normalizeStorageUrl($original);
                if ($normalized !== $original) {
                    $updates[] = ['id' => $row->id, 'from' => $original, 'to' => $normalized];
                }
            }

            if ($updates === []) {
                continue;
            }

            if ($dryRun) {
                $report['database']['would_update'] += count($updates);
            } else {
                DB::transaction(function () use ($table, $column, $updates) {
                    foreach ($updates as $update) {
                        DB::table($table)->where('id', $update['id'])->update([$column => $update['to']]);
                    }
                });
                $report['database']['updated'] += count($updates);
            }

            foreach ($updates as $update) {
                $this->addSample($report['database']['changes'], [
                    'table' => "{$table}.{$column}",
                    'id' => $update['id'],
                    'from' => $update['from'],
                    'to' => $update['to'],
                ]);
            }
        }
    }

    public function normalizeStorageUrl(string $value): string
    {
        $trimmed = trim($value);

        if ($trimmed === '') {
            return $value;
        }

        if (str_starts_with($trimmed, '/storage/')) {
            return $trimmed;
        }

        if (str_starts_with($trimmed, 'storage/')) {
            return '/' . $trimmed;
        }

        if (preg_match('#^https?://[^/]+(/storage/.*)$#i', $trimmed, $matches)) {
            return $matches[1];
        }

        if (preg_match('#^//[^/]+(/storage/.*)$#', $trimmed, $matches)) {
            return $matches[1];
        }

        return $value;
    }

    private function checkMissingReferences(bool $dryRun, array &$report): void
    {
        $targets = [
            ['table' => 'users', 'column' => 'foto'],
            ['table' => 'recipes', 'column' => 'imagen'],
        ];

        foreach ($targets as $target) {
            $table = $target['table'];
            $column = $target['column'];

            if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) {
                continue;
            }

            foreach (DB::table($table)->select('id', $column)->whereNotNull($column)->orderBy('id')->cursor() as $row) {
                $value = trim((string) $row->{$column});
                if (!str_starts_with($value, '/storage/')) {
                    continue;
                }

                $relative = ltrim(substr($value, strlen('/storage/')), '/');
                if ($relative === '' || str_contains($relative, '..')) {
                    continue;
                }

                $exists = is_file($this->destinationRoot . '/' . $relative);
                if (!$exists && $dryRun) {
                    $exists = is_file($this->publicStoragePath . '/' . $relative)
                        || is_file($this->publicDiskPath . '/' . $relative);
                }

                if (!$exists) {
                    $report['missing_references']['count']++;
                    $this->addSample($report['missing_references']['sample'], [
                        'table' => "{$table}.{$column}",
                        'id' => $row->id,
                        'path' => $value,
                    ]);
                }
            }
        }
    }

    private function removeEmptyDirectories(string $root): void
    {
        if (!is_dir($root)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        /** @var \SplFileInfo $item */
        foreach ($iterator as $item) {
            if ($item->isDir() && !$item->isLink() && $this->isDirectoryEmpty($item->getPathname())) {
                @rmdir($item->getPathname());
            }
        }
    }

    private function isDirectoryEmpty(string $directory): bool
    {
        if (!is_dir($directory)) {
            return false;
        }

        foreach (scandir($directory) ?: [] as $item) {
            if ($item !== '.' && $item !== '..') {
                return false;
            }
        }

        return true;
    }

    private function ensureDirectory(string $directory): void
    {
        if (is_dir($directory)) {
            return;
        }

        if (!@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new \RuntimeException("No se pudo crear el directorio: {$directory}");
        }
    }

    private function addError(array &$report, string $message): void
    {
        $report['files']['errors']++;
        $report['errors']['count']++;
        $this->addSample($report['errors']['sample'], $message);
    }

    private function addSample(array &$list, mixed $item, int $limit = 100): void
    {
        if (count($list) < $limit) {
            $list[] = $item;
        }
    }
}
