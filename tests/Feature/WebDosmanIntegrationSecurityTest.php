<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\WebDosmanIntegrationController;
use Illuminate\Http\JsonResponse;
use Tests\TestCase;

class WebDosmanIntegrationSecurityTest extends TestCase
{
    public function test_integration_api_requires_a_configured_matching_key(): void
    {
        config(['integrations.web_dosman.api_key' => '']);

        $this->getJson('/api/v1/integration/web-dosman/extracurricular-managers')
            ->assertUnauthorized();

        config(['integrations.web_dosman.api_key' => 'test-integration-key']);

        $this->getJson('/api/v1/integration/web-dosman/extracurricular-managers')
            ->assertUnauthorized();

        $this->getJson('/api/v1/integration/web-dosman/extracurricular-managers', [
            'X-Integration-Key' => 'wrong-integration-key',
        ])->assertUnauthorized();
    }

    public function test_integration_api_rejects_ips_outside_the_allowlist(): void
    {
        config([
            'integrations.web_dosman.api_key' => 'test-integration-key',
            'integrations.web_dosman.allowed_ips' => ['192.0.2.10'],
        ]);

        $this->getJson('/api/v1/integration/web-dosman/extracurricular-managers', [
            'X-Integration-Key' => 'test-integration-key',
        ])->assertForbidden();
    }

    public function test_integration_api_is_rate_limited(): void
    {
        config([
            'integrations.web_dosman.api_key' => 'test-integration-key',
            'integrations.web_dosman.allowed_ips' => [],
        ]);
        $this->app->instance(
            WebDosmanIntegrationController::class,
            new class extends WebDosmanIntegrationController {
                public function extracurricularManagers(): JsonResponse
                {
                    return response()->json(['extracurriculars' => []]);
                }
            }
        );

        for ($attempt = 0; $attempt < 60; $attempt++) {
            $this->getJson('/api/v1/integration/web-dosman/extracurricular-managers', [
                'X-Integration-Key' => 'test-integration-key',
            ])->assertOk();
        }

        $this->getJson('/api/v1/integration/web-dosman/extracurricular-managers', [
            'X-Integration-Key' => 'test-integration-key',
        ])->assertTooManyRequests();
    }
}
