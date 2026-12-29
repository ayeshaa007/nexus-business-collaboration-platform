<?php

namespace Tests\Feature;

use Tests\TestCase;

class ProductionConfigurationTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function safeProductionConfig(): array
    {
        return [
            'app.env' => 'production',
            'app.debug' => false,
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'app.url' => 'https://api.example.com',
            'app.frontend_url' => 'https://app.example.com',
            'session.secure' => true,
            'session.encrypt' => true,
            'session.http_only' => true,
            'session.same_site' => 'lax',
            'cors.allowed_origins' => ['https://app.example.com'],
            'cors.supports_credentials' => false,
        ];
    }

    public function test_api_requests_are_blocked_when_production_debug_is_enabled(): void
    {
        config([
            'app.env' => 'production',
            'app.debug' => true,
            'cors.allowed_origins' => ['https://app.example.com'],
            'cors.supports_credentials' => false,
        ]);

        $response = $this->getJson('/api/v1/health');

        $response->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Service is temporarily unavailable due to a configuration error.')
            ->assertJsonStructure(['meta' => ['request_id']]);

        $this->assertNotEmpty($response->headers->get('X-Request-Id'));
    }

    public function test_api_requests_are_served_when_production_configuration_is_safe(): void
    {
        config($this->safeProductionConfig());

        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_security_check_fails_with_unsafe_production_debug(): void
    {
        config($this->safeProductionConfig());
        config(['app.debug' => true]);

        $this->artisan('security:check')
            ->expectsOutputToContain('APP_DEBUG must be false.')
            ->assertExitCode(1);
    }

    public function test_security_check_passes_with_safe_production_configuration(): void
    {
        config($this->safeProductionConfig());

        $this->artisan('security:check')
            ->expectsOutput('Production security configuration looks safe.')
            ->assertExitCode(0);
    }

    public function test_security_check_rejects_missing_app_key(): void
    {
        config($this->safeProductionConfig());
        config(['app.key' => '']);

        $this->artisan('security:check')
            ->expectsOutputToContain('APP_KEY must be a valid 32-byte key')
            ->assertExitCode(1);
    }

    public function test_security_check_rejects_invalid_app_key(): void
    {
        config($this->safeProductionConfig());
        config(['app.key' => 'base64:not-a-valid-key']);

        $this->artisan('security:check')
            ->expectsOutputToContain('APP_KEY must be a valid 32-byte key')
            ->assertExitCode(1);
    }

    public function test_api_requests_are_blocked_when_production_app_key_is_missing(): void
    {
        $config = $this->safeProductionConfig();
        $config['app.key'] = '';
        config($config);

        $this->getJson('/api/v1/health')
            ->assertStatus(503)
            ->assertJsonPath('success', false);
    }

    public function test_security_check_rejects_plain_http_cors_origins(): void
    {
        config($this->safeProductionConfig());
        config(['cors.allowed_origins' => ['http://app.example.com']]);

        $this->artisan('security:check')
            ->expectsOutputToContain('CORS_ALLOWED_ORIGINS must use https:// for every origin.')
            ->assertExitCode(1);
    }

    public function test_security_check_rejects_local_cors_origins(): void
    {
        config($this->safeProductionConfig());
        config(['cors.allowed_origins' => ['https://localhost:5173']]);

        $this->artisan('security:check')
            ->expectsOutputToContain('CORS_ALLOWED_ORIGINS must not contain local development origins.')
            ->assertExitCode(1);
    }

    public function test_security_check_rejects_plain_http_frontend_url(): void
    {
        config($this->safeProductionConfig());
        config(['app.frontend_url' => 'http://app.example.com']);

        $this->artisan('security:check')
            ->expectsOutputToContain('FRONTEND_URL must be a valid https:// URL in production.')
            ->assertExitCode(1);
    }

    public function test_security_check_rejects_local_frontend_url(): void
    {
        config($this->safeProductionConfig());
        config(['app.frontend_url' => 'https://localhost:5173']);

        $this->artisan('security:check')
            ->expectsOutputToContain('FRONTEND_URL must not point at a local development host.')
            ->assertExitCode(1);
    }

    public function test_security_check_rejects_credentialed_cors_for_bearer_tokens(): void
    {
        config($this->safeProductionConfig());
        config(['cors.supports_credentials' => true]);

        $this->artisan('security:check')
            ->expectsOutputToContain('CORS supports_credentials must be false for bearer-token authentication.')
            ->assertExitCode(1);
    }

    public function test_api_requests_are_blocked_when_production_enables_credentialed_cors(): void
    {
        $config = $this->safeProductionConfig();
        $config['cors.supports_credentials'] = true;
        config($config);

        $this->getJson('/api/v1/health')
            ->assertStatus(503)
            ->assertJsonPath('success', false);
    }

    public function test_security_check_is_advisory_outside_production(): void
    {
        config(['app.env' => 'testing']);

        $this->artisan('security:check')
            ->assertExitCode(0);
    }

    public function test_local_development_is_not_blocked_by_the_guard(): void
    {
        config(['app.env' => 'local', 'app.debug' => true]);

        $this->getJson('/api/v1/health')->assertOk();
    }
}
