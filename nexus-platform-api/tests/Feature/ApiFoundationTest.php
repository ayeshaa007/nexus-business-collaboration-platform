<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiFoundationTest extends TestCase
{
    public function test_api_info_endpoint_returns_the_standard_envelope(): void
    {
        $response = $this->getJson('/api/v1');

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.api_version', 'v1')
            ->assertJsonStructure([
                'success',
                'message',
                'data' => ['name', 'api_version'],
            ]);
    }

    public function test_health_endpoint_reports_the_database_connection(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.database', 'ok');
    }

    public function test_unknown_api_routes_return_the_standard_error_envelope(): void
    {
        $response = $this->getJson('/api/v1/does-not-exist');

        $response
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Endpoint not found.');
    }

    public function test_unsupported_api_methods_return_the_standard_error_envelope(): void
    {
        $response = $this->postJson('/api/v1');

        $response
            ->assertMethodNotAllowed()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Method not allowed.');
    }

    public function test_api_responses_allow_the_configured_spa_origin_without_credentials(): void
    {
        config(['cors.allowed_origins' => ['http://localhost:5173']]);

        $response = $this
            ->withHeaders(['Origin' => 'http://localhost:5173'])
            ->getJson('/api/v1');

        $response
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173')
            ->assertHeaderMissing('Access-Control-Allow-Credentials');
    }

    public function test_cors_preflight_requests_allow_the_authorization_header_without_credentials(): void
    {
        config(['cors.allowed_origins' => ['http://localhost:5173']]);

        $response = $this
            ->withHeaders([
                'Origin' => 'http://localhost:5173',
                'Access-Control-Request-Method' => 'GET',
                'Access-Control-Request-Headers' => 'Content-Type, Authorization',
            ])
            ->options('/api/v1');

        $response
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173')
            ->assertHeaderMissing('Access-Control-Allow-Credentials');

        $allowedHeaders = strtolower((string) $response->headers->get('Access-Control-Allow-Headers'));

        $this->assertStringContainsString('authorization', $allowedHeaders);
        $this->assertStringContainsString('content-type', $allowedHeaders);
    }

    public function test_bearer_token_cors_configuration_disables_credentials(): void
    {
        $this->assertFalse((bool) config('cors.supports_credentials'));
    }
}
