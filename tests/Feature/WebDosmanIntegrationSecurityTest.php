<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\WebDosmanIntegrationController;
use App\Http\Middleware\ForcePasswordChange;
use App\Models\Extracurricular;
use App\Models\ExtracurricularMember;
use App\Models\User;
use App\Services\WebDosmanSyncNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebDosmanIntegrationSecurityTest extends TestCase
{
    use RefreshDatabase;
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

    public function test_force_password_change_middleware_alias_is_registered(): void
    {
        $aliases = $this->app->make('router')->getMiddleware();
        $this->assertArrayHasKey('force.password.change', $aliases);
        $this->assertSame(ForcePasswordChange::class, $aliases['force.password.change']);
    }

    public function test_osis_migration_and_managers_combine_members_students_and_pembina(): void
    {
        config([
            'integrations.web_dosman.api_key' => 'test-integration-key',
            'integrations.web_dosman.allowed_ips' => [],
        ]);

        $pembina = User::create([
            'name' => 'Pembina OSIS',
            'email' => 'pembina@example.com',
            'nip' => '198001012005011001',
            'password' => Hash::make('secret123'),
            'role' => 'guru',
        ]);
        $ketuaOsis = User::create([
            'name' => 'Ketua OSIS',
            'email' => 'ketuaosis@example.com',
            'nisn' => '0011223344',
            'password' => Hash::make('secret123'),
            'role' => 'siswa',
        ]);
        $pengelolaEkstra = User::create([
            'name' => 'Pengelola Konten',
            'email' => 'pengelola@example.com',
            'nisn' => '0055667788',
            'password' => Hash::make('secret123'),
            'role' => 'siswa',
        ]);
        $ordinaryStudent = User::create([
            'name' => 'Siswa Biasa',
            'email' => 'biasa@example.com',
            'nisn' => '0099887766',
            'password' => Hash::make('secret123'),
            'role' => 'siswa',
        ]);

        $osis = Extracurricular::where('name', 'OSIS')->firstOrFail();
        $osis->update(['pembina_id' => $pembina->id]);

        DB::table('extracurricular_students')->insert([
            'extracurricular_id' => $osis->id,
            'student_id' => $ketuaOsis->id,
            'role' => 'ketua',
            'can_manage_content' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ekstra = Extracurricular::create([
            'name' => 'Teater Genta Malini',
            'unit_type' => 'ekstrakurikuler',
            'is_active' => true,
        ]);

        ExtracurricularMember::create([
            'extracurricular_id' => $ekstra->id,
            'user_id' => $pengelolaEkstra->id,
            'role' => 'member',
            'status' => 'active',
            'can_manage_content' => true,
        ]);

        $res = $this->getJson('/api/v1/integration/web-dosman/extracurricular-managers', [
            'X-Integration-Key' => 'test-integration-key',
        ])->assertOk()->json();

        $osisPayload = collect($res['extracurriculars'])->firstWhere('name', 'OSIS');
        $this->assertNotNull($osisPayload);
        $this->assertSame('osis', $osisPayload['unit_type']);
        $this->assertCount(1, $osisPayload['pembinas']);
        $this->assertSame('198001012005011001', $osisPayload['pembinas'][0]['nip']);
        $this->assertCount(1, $osisPayload['student_managers']);
        $this->assertSame('ketua', $osisPayload['student_managers'][0]['role']);
        $this->assertSame('0011223344', $osisPayload['student_managers'][0]['nisn']);

        // Ketua OSIS (only in extracurricular_students) must receive OSIS in verify-login
        $this->postJson('/api/v1/integration/web-dosman/auth/verify', [
            'login' => '0011223344',
            'password' => 'secret123',
        ], ['X-Integration-Key' => 'test-integration-key'])
            ->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('extracurriculars.0.name', 'OSIS')
            ->assertJsonPath('extracurriculars.0.unit_type', 'osis');

        // Guru pembina login using NIP with spaces must succeed
        $this->postJson('/api/v1/integration/web-dosman/auth/verify', [
            'login' => '19800101 200501 1 001',
            'password' => 'secret123',
        ], ['X-Integration-Key' => 'test-integration-key'])
            ->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('extracurriculars.0.role', 'pembina');

        // Student with 0 managed units must be rejected with 403
        $this->postJson('/api/v1/integration/web-dosman/auth/verify', [
            'login' => '0099887766',
            'password' => 'secret123',
        ], ['X-Integration-Key' => 'test-integration-key'])
            ->assertForbidden();
    }

    public function test_realtime_sync_webhook_notifier_sends_secret_and_handles_failures_safely(): void
    {
        config([
            'integrations.web_dosman.sync_webhook_url' => 'http://192.168.50.249/api/sync/simak',
            'integrations.web_dosman.sync_webhook_secret' => 'webhook-secret-123',
        ]);

        Http::fake([
            '192.168.50.249/*' => Http::sequence()
                ->push(['created' => 1], 200)
                ->push(['error' => 'down'], 503),
        ]);

        $this->assertTrue(WebDosmanSyncNotifier::trigger());
        Http::assertSent(fn ($request) =>
            $request->url() === 'http://192.168.50.249/api/sync/simak'
            && $request->hasHeader('X-Sync-Secret', 'webhook-secret-123')
        );

        $this->assertFalse(WebDosmanSyncNotifier::trigger());
    }
}
