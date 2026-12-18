<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    public function test_web_errors_use_laravels_default_responses(): void
    {
        config(['app.debug' => false]);

        foreach (['/missing-page', '/offline', '/maintenance', '/server-error'] as $path) {
            $this->get($path)
                ->assertNotFound()
                ->assertDontSee('error-state');
        }

        Route::get('/_test/server-error', function (): never {
            throw new RuntimeException('Test server error');
        });

        $this->get('/_test/server-error')
            ->assertServerError()
            ->assertDontSee('error-state')
            ->assertDontSee('Terjadi gangguan saat memuat data.');
    }
}
