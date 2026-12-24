<?php

namespace Tests\Feature;

use App\Models\AchievementCategory;
use App\Models\AchievementEvent;
use App\Models\SchoolClass;
use App\Models\StudentAchievement;
use App\Models\User;
use App\Services\AchievementNarrativeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AchievementOverhaulTest extends TestCase
{
    use RefreshDatabase;

    private function authHeaders(User $user): array
    {
        $this->app['auth']->forgetGuards();

        return [
            'Authorization' => 'Bearer ' . $user->createToken('test')->plainTextToken,
            'X-Device-ID'   => $user->device_id ?: 'test-device-1',
        ];
    }

    public function test_student_phone_is_required_and_validated(): void
    {
        Storage::fake('public');

        $category = AchievementCategory::create(['name' => 'Akademik', 'points' => 20, 'is_active' => true]);
        $guru     = User::factory()->create(['role' => 'guru', 'device_id' => 'guru-ov-1']);
        $siswa    = User::factory()->create(['role' => 'siswa', 'phone' => null, 'device_id' => 'siswa-ov-1']);

        // Kosong -> 422
        $res = $this->withHeaders($this->authHeaders($siswa))
            ->post('/api/v1/achievements', [
                'title'            => 'OSN Matematika',
                'category_id'      => $category->id,
                'pembina_id'       => $guru->id,
                'level'            => 'nasional',
                'rank'             => 'Juara 1',
                'achievement_date' => now()->subDays(2)->toDateString(),
                'photo'            => UploadedFile::fake()->image('piala.jpg'),
            ], ['Accept' => 'application/json']);

        $res->assertStatus(422)
            ->assertJsonValidationErrors(['student_phone']);

        // Terlalu pendek -> 422
        $resShort = $this->withHeaders($this->authHeaders($siswa))
            ->post('/api/v1/achievements', [
                'title'            => 'OSN Matematika',
                'category_id'      => $category->id,
                'pembina_id'       => $guru->id,
                'level'            => 'nasional',
                'rank'             => 'Juara 1',
                'student_phone'    => '12345',
                'achievement_date' => now()->subDays(2)->toDateString(),
                'photo'            => UploadedFile::fake()->image('piala.jpg'),
            ], ['Accept' => 'application/json']);

        $resShort->assertStatus(422)
            ->assertJsonValidationErrors(['student_phone']);
    }

    public function test_partisipasi_track_sets_defaults_and_does_not_publish_to_web(): void
    {
        Storage::fake('public');

        $category = AchievementCategory::create(['name' => 'Sains', 'points' => 10, 'is_active' => true]);
        $guru     = User::factory()->create(['role' => 'guru', 'device_id' => 'guru-ov-2']);
        $siswa    = User::factory()->create(['role' => 'siswa', 'phone' => null, 'device_id' => 'siswa-ov-2']);

        $res = $this->withHeaders($this->authHeaders($siswa))
            ->post('/api/v1/achievements', [
                'report_type'         => 'partisipasi',
                'title'               => 'Kompetisi Sains Nasional',
                'category_id'         => $category->id,
                'pembina_id'          => $guru->id,
                'level'               => 'kabupaten',
                'student_phone'       => '081234567890',
                'certificate_pending' => '1',
                'achievement_date'    => now()->subDays(3)->toDateString(),
                'photo'               => UploadedFile::fake()->image('ikut.jpg'),
            ], ['Accept' => 'application/json']);

        $res->assertStatus(201);

        $ach = StudentAchievement::firstOrFail();
        $this->assertSame('partisipasi', $ach->report_type);
        $this->assertSame('Peserta', $ach->rank);
        $this->assertSame('pending', $ach->status);
        $this->assertSame('not_curatable', $ach->curation_status);
        $this->assertFalse((bool) $ach->publish_to_web);
        $this->assertTrue((bool) $ach->certificate_pending);
        $this->assertSame('081234567890', $ach->student_phone);
        $this->assertSame('081234567890', $siswa->fresh()->phone);
    }

    public function test_juara_track_generates_web_description_and_respects_parent_phone_conflict(): void
    {
        Storage::fake('public');

        $category = AchievementCategory::create(['name' => 'Seni', 'points' => 25, 'is_active' => true]);
        $guru     = User::factory()->create(['role' => 'guru', 'device_id' => 'guru-ov-3']);
        User::factory()->create(['role' => 'orangtua', 'phone' => '081999888777']);
        $siswa    = User::factory()->create(['role' => 'siswa', 'phone' => null, 'device_id' => 'siswa-ov-3']);
        $event    = AchievementEvent::create([
            'name'                 => 'FLS2N Bali 2026',
            'organizer'            => 'Balai Bahasa Bali',
            'level'                => 'provinsi',
            'field_category'       => 'seni_budaya',
            'curation_eligibility' => 'curated_simt',
            'event_url'            => 'https://example.com/fls2n',
            'is_active'            => true,
        ]);

        $res = $this->withHeaders($this->authHeaders($siswa))
            ->post('/api/v1/achievements', [
                'report_type'          => 'juara',
                'achievement_event_id' => $event->id,
                'title'                => 'Juara 1 Baca Puisi',
                'category_id'          => $category->id,
                'pembina_id'           => $guru->id,
                'level'                => 'provinsi',
                'rank'                 => 'Juara 1',
                'student_phone'        => '081999888777',
                'story_branch'         => 'Baca Puisi',
                'story_scale'          => '35 peserta se-Bali',
                'story_quote'          => 'Tetap berlatih dan percaya diri.',
                'achievement_date'     => now()->subDays(1)->toDateString(),
                'photo'                => UploadedFile::fake()->image('juara.jpg'),
            ], ['Accept' => 'application/json']);

        $res->assertStatus(201);

        $ach = StudentAchievement::firstOrFail();
        $this->assertSame('juara', $ach->report_type);
        $this->assertTrue((bool) $ach->publish_to_web);
        $this->assertNotEmpty($ach->web_description);
        $this->assertStringContainsString('Juara 1', $ach->web_description);
        $this->assertStringContainsString('FLS2N Bali 2026', $ach->web_description);
        $this->assertSame('081999888777', $ach->student_phone);
        // Karena bentrok dengan akun orangtua, users.phone siswa tetap kosong
        $this->assertNull($siswa->fresh()->phone);
        // Metadata terisi dari Bank Lomba
        $this->assertSame('Balai Bahasa Bali', $ach->organizer);
        $this->assertSame('https://example.com/fls2n', $ach->event_url);
    }

    public function test_supplement_endpoint_clears_pending_certificate_and_resets_revision(): void
    {
        Storage::fake('public');

        $guru  = User::factory()->create(['role' => 'guru', 'device_id' => 'guru-ov-4']);
        $siswa = User::factory()->create(['role' => 'siswa', 'device_id' => 'siswa-ov-4']);

        $ach = StudentAchievement::create([
            'student_id'          => $siswa->id,
            'pembina_id'          => $guru->id,
            'title'               => 'Olimpiade Biologi',
            'achievement_date'    => now()->subDays(5)->toDateString(),
            'level'               => 'provinsi',
            'rank'                => 'Juara 2',
            'report_type'         => 'juara',
            'status'              => 'pending',
            'curation_status'     => 'revision',
            'certificate_pending' => true,
            'student_phone'       => '081222333444',
        ]);

        $res = $this->withHeaders($this->authHeaders($siswa))
            ->post('/api/v1/achievements/' . $ach->id . '/supplement', [
                'certificate' => UploadedFile::fake()->create('piagam.pdf', 100, 'application/pdf'),
                'event_url'   => 'https://example.com/hasil-bio',
            ], ['Accept' => 'application/json']);

        $res->assertOk();

        $ach->refresh();
        $this->assertFalse((bool) $ach->certificate_pending);
        $this->assertNotEmpty($ach->certificate);
        $this->assertSame('pending', $ach->curation_status);
        $this->assertSame('pending', $ach->status);
        $this->assertSame('https://example.com/hasil-bio', $ach->event_url);
    }

    public function test_quick_message_records_reminder_and_builds_whatsapp_url(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $siswa = User::factory()->create(['role' => 'siswa', 'phone' => '081234567890']);

        $ach = StudentAchievement::create([
            'student_id'       => $siswa->id,
            'title'            => 'Lomba Debat',
            'achievement_date' => now()->subDays(2)->toDateString(),
            'level'            => 'kabupaten',
            'rank'             => 'Juara 3',
            'report_type'      => 'juara',
            'status'           => 'pending',
            'student_phone'    => '081234567890',
        ]);

        $res = AchievementNarrativeService::sendQuickMessage(
            record: $ach,
            message: 'Mohon segera unggah piagam lomba.',
            sendPush: false,
            markRevision: true,
            actorId: $admin->id
        );

        $this->assertSame(1, $res['affected']);
        $this->assertNotNull($res['wa_url']);
        $this->assertStringStartsWith('https://wa.me/6281234567890', $res['wa_url']);

        $ach->refresh();
        $this->assertNotNull($ach->last_reminded_at);
        $this->assertSame('Mohon segera unggah piagam lomba.', $ach->last_reminded_note);
        $this->assertSame('revision', $ach->curation_status);
    }

    public function test_homeroom_competition_api_returns_summary(): void
    {
        $guru   = User::factory()->create(['role' => 'guru', 'device_id' => 'guru-ov-5']);
        $class  = SchoolClass::create(['name' => 'XI A1', 'grade' => 'XI', 'homeroom_teacher_id' => $guru->id]);
        $siswa1 = User::factory()->create(['role' => 'siswa', 'class_id' => $class->id]);
        User::factory()->create(['role' => 'siswa', 'class_id' => $class->id]);

        StudentAchievement::create([
            'student_id'       => $siswa1->id,
            'title'            => 'Lomba Poster',
            'achievement_date' => now()->subDays(4)->toDateString(),
            'level'            => 'sekolah',
            'report_type'      => 'partisipasi',
            'status'           => 'pending',
        ]);

        $res = $this->withHeaders($this->authHeaders($guru))
            ->getJson('/api/v1/guru/homeroom/competitions');

        $res->assertOk()
            ->assertJsonPath('has_class', true)
            ->assertJsonPath('summary.total_students', 2)
            ->assertJsonPath('summary.achieved_count', 1)
            ->assertJsonPath('summary.not_achieved_count', 1)
            ->assertJsonPath('summary.percentage', 50);
    }

    public function test_app_version_endpoint_enforces_1_7_0_for_android_and_ios(): void
    {
        $android = $this->getJson('/api/v1/app/version?platform=android');
        $android->assertOk()
            ->assertJsonPath('platform', 'android')
            ->assertJsonPath('min_required_version', '1.7.0')
            ->assertJsonPath('latest_version', '1.7.0')
            ->assertJsonPath('force_update', true);

        $ios = $this->getJson('/api/v1/app/version?platform=ios');
        $ios->assertOk()
            ->assertJsonPath('platform', 'ios')
            ->assertJsonPath('min_required_version', '1.7.0')
            ->assertJsonPath('latest_version', '1.7.0')
            ->assertJsonPath('force_update', true);
    }
}
