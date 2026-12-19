<?php

namespace Tests\Feature;

use App\Services\LegacyMediaMigrationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LegacyMediaMigrationTest extends TestCase
{
    private string $basePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->basePath = storage_path('framework/testing/migration-' . bin2hex(random_bytes(6)));
        File::ensureDirectoryExists($this->basePath);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->basePath);
        if (in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            Schema::dropIfExists('users');
            Schema::dropIfExists('recipes');
        }

        parent::tearDown();
    }

    private function service(array $override = []): LegacyMediaMigrationService
    {
        return new LegacyMediaMigrationService(array_merge([
            'public_storage' => $this->basePath . '/public-storage',
            'public_disk' => $this->basePath . '/app-public',
            'destination' => $this->basePath . '/private-images',
            'conflicts' => $this->basePath . '/conflicts',
            'lock_file' => $this->basePath . '/migration.lock',
            'log_file' => $this->basePath . '/migration.log',
        ], $override));
    }

    public function test_migra_archivos_con_verificacion_conflictos_e_idempotencia(): void
    {
        $publicStorage = $this->basePath . '/public-storage';
        $destination = $this->basePath . '/private-images';

        File::ensureDirectoryExists($publicStorage . '/1/recipes');
        File::ensureDirectoryExists($publicStorage . '/1/profiles');
        File::ensureDirectoryExists($destination . '/1/recipes');

        File::put($publicStorage . '/1/recipes/new.jpg', 'new-image');
        File::put($publicStorage . '/1/recipes/same.jpg', 'same-image');
        File::put($publicStorage . '/1/recipes/conflict.jpg', 'source-conflict');
        File::put($publicStorage . '/1/profiles/avatar.svg', '<svg>avatar</svg>');
        File::put($publicStorage . '/.gitignore', "*\n");

        File::put($destination . '/1/recipes/same.jpg', 'same-image');
        File::put($destination . '/1/recipes/conflict.jpg', 'existing-conflict');

        $report = $this->service()->run(true);

        $this->assertTrue($report['dry_run']);
        $this->assertSame(2, $report['files']['would_move']);
        $this->assertSame(1, $report['files']['conflicts']);
        $this->assertFileExists($publicStorage . '/1/recipes/new.jpg');
        $this->assertFileDoesNotExist($destination . '/1/recipes/new.jpg');

        $report = $this->service()->run(false);

        $this->assertSame(2, $report['files']['moved']);
        $this->assertSame(1, $report['files']['conflicts']);
        $this->assertSame(1, $report['files']['skipped_identical']);
        $this->assertSame(1, $report['files']['duplicates_removed']);
        $this->assertFileExists($destination . '/1/recipes/new.jpg');
        $this->assertFileExists($destination . '/1/profiles/avatar.svg');
        $this->assertFileDoesNotExist($publicStorage . '/1/recipes/new.jpg');
        $this->assertFileDoesNotExist($publicStorage . '/1/recipes/same.jpg');
        $this->assertSame('existing-conflict', File::get($destination . '/1/recipes/conflict.jpg'));
        $this->assertFileExists($this->basePath . '/conflicts/1/recipes/conflict.jpg');
        $this->assertFileExists($publicStorage . '/.gitignore');

        $second = $this->service()->run(false);
        $this->assertSame(0, $second['files']['moved']);
        $this->assertSame(0, $second['files']['conflicts']);
    }

    public function test_procesa_symlink_public_storage_sin_duplicar(): void
    {
        $target = $this->basePath . '/app-public';
        $publicStorage = $this->basePath . '/public-storage';
        File::ensureDirectoryExists($target . '/3/recipes');
        File::put($target . '/3/recipes/photo.jpg', 'photo');
        @symlink($target, $publicStorage);

        if (!is_link($publicStorage)) {
            $this->markTestSkipped('El sistema no permite crear enlaces simbólicos en la carpeta de test.');
        }

        $report = $this->service()->run(false);

        $this->assertSame(1, $report['files']['moved']);
        $this->assertFileExists($this->basePath . '/private-images/3/recipes/photo.jpg');
        $this->assertFalse(is_link($publicStorage));
    }

    public function test_normaliza_rutas_en_memoria_sin_tocar_urls_externas(): void
    {
        $service = $this->service();

        $this->assertSame('/storage/1/profiles/a.jpg', $service->normalizeStorageUrl('https://api.old.example/storage/1/profiles/a.jpg'));
        $this->assertSame('/storage/1/profiles/b.jpg', $service->normalizeStorageUrl('storage/1/profiles/b.jpg'));
        $this->assertSame('/storage/1/recipes/r.jpg', $service->normalizeStorageUrl('//api.old.example/storage/1/recipes/r.jpg'));
        $this->assertSame('/storage/1/profiles/c.jpg', $service->normalizeStorageUrl('/storage/1/profiles/c.jpg'));
        $this->assertSame('https://cdn.example/avatar.png', $service->normalizeStorageUrl('https://cdn.example/avatar.png'));
        $this->assertSame('', $service->normalizeStorageUrl(''));
    }

    public function test_normaliza_rutas_de_base_de_datos_sin_tocar_urls_externas(): void
    {
        if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('La extensión pdo_sqlite no está disponible en este entorno.');
        }

        Schema::create('users', function ($table) {
            $table->increments('id');
            $table->string('foto')->nullable();
        });
        Schema::create('recipes', function ($table) {
            $table->increments('id');
            $table->string('imagen')->nullable();
        });

        DB::table('users')->insert([
            ['id' => 1, 'foto' => 'https://api.old.example/storage/1/profiles/a.jpg'],
            ['id' => 2, 'foto' => 'storage/1/profiles/b.jpg'],
            ['id' => 3, 'foto' => 'https://cdn.example/avatar.png'],
            ['id' => 4, 'foto' => '/storage/1/profiles/c.jpg'],
        ]);
        DB::table('recipes')->insert([
            ['id' => 1, 'imagen' => '//api.old.example/storage/1/recipes/r.jpg'],
            ['id' => 2, 'imagen' => ''],
        ]);

        $report = $this->service()->run(false);

        $this->assertSame(3, $report['database']['updated']);
        $this->assertSame('/storage/1/profiles/a.jpg', DB::table('users')->where('id', 1)->value('foto'));
        $this->assertSame('/storage/1/profiles/b.jpg', DB::table('users')->where('id', 2)->value('foto'));
        $this->assertSame('https://cdn.example/avatar.png', DB::table('users')->where('id', 3)->value('foto'));
        $this->assertSame('/storage/1/profiles/c.jpg', DB::table('users')->where('id', 4)->value('foto'));
        $this->assertSame('/storage/1/recipes/r.jpg', DB::table('recipes')->where('id', 1)->value('imagen'));
    }

    public function test_ruta_script_requiere_token_y_gestiona_lock(): void
    {
        $publicStorage = $this->basePath . '/public-storage';
        File::ensureDirectoryExists($publicStorage . '/1/recipes');
        File::put($publicStorage . '/1/recipes/foto.jpg', 'foto');

        $service = $this->service(['normalize_database' => false]);
        $this->app->instance(LegacyMediaMigrationService::class, $service);

        config(['migration.token' => null]);
        $this->get('/script?token=x')->assertStatus(404);

        config(['migration.token' => 'secret-token']);
        $this->get('/script')->assertStatus(403);
        $this->get('/script?token=wrong')->assertStatus(403);

        $this->getJson('/script?token=secret-token&dry_run=1')
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('files.would_move', 1);

        $this->assertFalse($service->isLocked());
        $this->assertFileExists($publicStorage . '/1/recipes/foto.jpg');

        $this->getJson('/script?token=secret-token')
            ->assertStatus(200)
            ->assertJsonPath('already_migrated', false)
            ->assertJsonPath('files.moved', 1);

        $this->assertTrue($service->isLocked());
        $this->assertFileExists($this->basePath . '/private-images/1/recipes/foto.jpg');

        $this->getJson('/script?token=secret-token')
            ->assertStatus(200)
            ->assertJsonPath('already_migrated', true);

        $this->get('/script?token=secret-token')
            ->assertStatus(200)
            ->assertSee('Migración ya ejecutada');
    }
}
