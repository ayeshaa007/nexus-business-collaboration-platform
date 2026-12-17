<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ExceptionSanitizationTest extends TestCase
{
    public function test_production_errors_are_generic_and_carry_a_request_id(): void
    {
        config(['app.env' => 'production', 'app.debug' => false]);

        Route::get('api/v1/test/boom', function (): never {
            throw new RuntimeException('SECRET SQL: select * from users; /srv/app/Secret.php:42');
        });

        $response = $this->getJson('/api/v1/test/boom');

        $response->assertStatus(500)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'An unexpected error occurred.')
            ->assertJsonStructure(['meta' => ['request_id']]);

        $this->assertNotEmpty($response->headers->get('X-Request-Id'));
        $this->assertStringNotContainsString('SECRET SQL', (string) $response->getContent());
        $this->assertStringNotContainsString('/srv/app/Secret.php', (string) $response->getContent());
    }

    public function test_production_with_debug_enabled_still_does_not_leak_details(): void
    {
        config(['app.env' => 'production', 'app.debug' => true]);

        Route::get('api/v1/test/debug-boom', function (): never {
            throw new RuntimeException('SECRET DEBUG MESSAGE');
        });

        $this->getJson('/api/v1/test/debug-boom')
            ->assertStatus(500)
            ->assertJsonPath('message', 'An unexpected error occurred.')
            ->assertJsonMissing(['message' => 'SECRET DEBUG MESSAGE']);
    }

    public function test_local_debugging_keeps_exception_details(): void
    {
        config(['app.env' => 'local', 'app.debug' => true]);

        Route::get('api/v1/test/local-boom', function (): never {
            throw new RuntimeException('LOCAL DEBUG DETAIL');
        });

        $this->getJson('/api/v1/test/local-boom')
            ->assertStatus(500)
            ->assertJsonPath('message', 'LOCAL DEBUG DETAIL');
    }

    public function test_expected_client_errors_keep_their_message_and_status(): void
    {
        config(['app.env' => 'production', 'app.debug' => false]);

        Route::get('api/v1/test/expected', fn () => abort(422, 'Expected client error.'));

        $this->getJson('/api/v1/test/expected')
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Expected client error.');
    }

    public function test_server_side_http_exceptions_are_sanitized_in_production(): void
    {
        config(['app.env' => 'production', 'app.debug' => false]);

        Route::get('api/v1/test/server-error', fn () => abort(503, 'SECRET UPSTREAM DETAIL'));

        $this->getJson('/api/v1/test/server-error')
            ->assertStatus(503)
            ->assertJsonPath('message', 'An unexpected error occurred.')
            ->assertJsonStructure(['meta' => ['request_id']]);
    }
}
