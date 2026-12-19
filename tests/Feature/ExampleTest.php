<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * La raíz sirve la SPA compilada (public/index.html) o, si no hay build,
     * el JSON informativo de arranque; en ambos casos responde 200.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }

    /**
     * La API es pura: sin token responde 401 JSON aunque el cliente no envíe
     * «Accept: application/json».
     */
    public function test_api_no_autenticada_responde_401_json(): void
    {
        $this->get('/api/me')
            ->assertStatus(401)
            ->assertJson(['message' => 'Unauthenticated.']);

        $this->getJson('/api/me')
            ->assertStatus(401)
            ->assertJson(['message' => 'Unauthenticated.']);
    }

    /**
     * Rutas inexistentes de la API: 404 JSON, nunca el index.html del SPA.
     */
    public function test_api_inexistente_responde_404_json(): void
    {
        $this->get('/api/no-existe')
            ->assertStatus(404)
            ->assertHeader('content-type', 'application/json');

        $this->getJson('/api/no-existe')
            ->assertStatus(404)
            ->assertHeader('content-type', 'application/json');
    }

    /**
     * Rutas con extensión de fichero (backend, assets que falten) responden
     * 404, nunca el index.html del SPA.
     */
    public function test_rutas_de_fichero_no_sirven_el_spa(): void
    {
        foreach (['/composer.json', '/.env', '/vendor/composer/installed.json', '/assets/no-existe.js'] as $url) {
            $this->get($url)->assertStatus(404);
        }
    }

    /**
     * Cualquier ruta del SPA (path location) responde 200 (HTML si hay build;
     * JSON informativo en el entorno de tests sin compilar).
     */
    public function test_ruta_profunda_del_spa_responde_200(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);

        if (is_file(public_path('index.html'))) {
            $this->assertStringContainsString('text/html', (string) $response->headers->get('content-type'));
        } else {
            $this->assertStringContainsString('application/json', (string) $response->headers->get('content-type'));
        }
    }

    public function test_rutas_de_script_temporales_no_existen(): void
    {
        foreach (['/script', '/script?token=x', '/script/recetas', '/script/recetas/rollback', '/limpiar-todo'] as $url) {
            $this->get($url)->assertStatus(404);
        }
    }

    public function test_health_check_responde_200(): void
    {
        $this->get('/up')->assertStatus(200);
    }

    public function test_imagenes_privadas_se_sirven_por_la_ruta_storage(): void
    {
        Storage::fake('images');
        Storage::disk('images')->put('1/profiles/test.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');

        $this->get('/storage/1/profiles/test.svg')
            ->assertStatus(200)
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->get('/storage/1/profiles/no-existe.svg')->assertStatus(404);
        $this->get('/storage/1/profiles/test.txt')->assertStatus(404);
        $this->get('/storage/logs/laravel.log')->assertStatus(404);
    }
}
