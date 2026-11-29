<?php

namespace Tests\Feature;

use App\Filament\Pages\DapodikSyncPage;
use App\Models\AppSetting;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\DapodikSyncService;
use App\Services\DapodikWebServiceClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class DapodikSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_config_encrypts_token_and_validates_url(): void
    {
        $client = app(DapodikWebServiceClient::class);

        $client->saveConfig([
            'url'               => '192.168.1.50:5774/WebService/getSekolah',
            'npsn'              => '5010-2022',
            'token'             => 'rahasia-token-dapodik',
            'overwrite_contact' => true,
            'sync_homeroom'     => false,
        ]);

        $config = $client->getConfig();
        $this->assertSame('http://192.168.1.50:5774', $config['url']);
        $this->assertSame('50102022', $config['npsn']);
        $this->assertTrue($config['has_token']);
        $this->assertTrue($config['overwrite_contact']);
        $this->assertFalse($config['sync_homeroom']);
        $this->assertSame('rahasia-token-dapodik', $client->getDecryptedToken());

        $rawEncrypted = AppSetting::where('key', DapodikWebServiceClient::KEY_TOKEN_ENCRYPTED)->value('value');
        $this->assertNotNull($rawEncrypted);
        $this->assertStringNotContainsString('rahasia-token-dapodik', $rawEncrypted);

        $this->expectException(\InvalidArgumentException::class);
        $client->normalizeUrl('http://169.254.169.254/latest/meta-data');
    }

    public function test_non_http_url_scheme_is_rejected(): void
    {
        $client = app(DapodikWebServiceClient::class);

        $this->expectException(\InvalidArgumentException::class);
        $client->normalizeUrl('file:///etc/passwd');
    }

    public function test_connection_sends_bearer_token_and_handles_auth_error(): void
    {
        Http::fake([
            'http://100.64.0.10:5774/WebService/getSekolah*' => Http::sequence()
                ->push([
                    'rows' => [
                        'sekolah_id'  => 'sch-1',
                        'nama'        => 'SMAN 1 GIANYAR',
                        'npsn'        => '50102022',
                        'alamat_jalan'=> 'Jl. Ratna',
                        'semester_id' => '20261',
                    ],
                ], 200)
                ->push(['message' => 'Unauthorized'], 401),
        ]);

        $client = app(DapodikWebServiceClient::class);
        $client->saveConfig([
            'url'   => 'http://100.64.0.10:5774',
            'npsn'  => '50102022',
            'token' => 'token-valid-123',
        ]);

        $info = $client->testConnection();
        $this->assertSame('SMAN 1 GIANYAR', $info['school_name']);
        $this->assertSame('50102022', $info['npsn']);
        $this->assertSame('20261', $info['semester_id']);

        Http::assertSent(function ($request) {
            return str_starts_with($request->url(), 'http://100.64.0.10:5774/WebService/getSekolah')
                && $request['npsn'] === '50102022'
                && $request->hasHeader('Authorization', 'Bearer token-valid-123');
        });

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('401');
        $client->testConnection();
    }

    public function test_class_sync_filters_regular_rombel_and_matches_names_and_homeroom(): void
    {
        $existingClass = SchoolClass::create(['name' => 'XII-A', 'grade' => '12']);
        $oldClass = SchoolClass::create(['name' => 'XI-1', 'grade' => '11']);
        $guru = User::create([
            'name'     => 'I Made Budi, S.Pd., M.Pd.',
            'email'    => 'budi@guru.sims.sch.id',
            'password' => bcrypt('secret123'),
            'role'     => 'guru',
            'nip'      => '198001012005011001',
        ]);

        $rombels = [
            [
                'rombongan_belajar_id'  => 'rombel-xii-a',
                'nama'                  => 'XII A',
                'tingkat_pendidikan_id' => '12',
                'jenis_rombel'          => 1,
                'nama_ptk'              => 'I Made Budi',
            ],
            [
                'rombongan_belajar_id'  => 'rombel-x-new',
                'nama'                  => 'X-11',
                'tingkat_pendidikan_id' => '10',
                'jenis_rombel'          => 1,
                'nama_ptk'              => 'Guru Lain',
            ],
            [
                'rombongan_belajar_id'  => 'rombel-ekskul',
                'nama'                  => 'Basket Putra',
                'tingkat_pendidikan_id' => '10',
                'jenis_rombel'          => 51,
            ],
        ];

        $sync = app(DapodikSyncService::class);
        $summary = $sync->syncClasses($rombels, true, false);

        $this->assertSame(2, $summary['rombel_total']);
        $this->assertSame(1, $summary['matched']);
        $this->assertSame(1, $summary['created']);
        $this->assertSame(['X-11'], $summary['new_class_names']);
        $this->assertDatabaseMissing('classes', ['name' => 'Basket Putra']);

        $existingClass->refresh();
        $this->assertSame($guru->id, $existingClass->homeroom_teacher_id);

        $createdClass = SchoolClass::where('name', 'X-11')->first();
        $this->assertNotNull($createdClass);
        $this->assertSame('10', $createdClass->grade);
        $this->assertSame($existingClass->id, $summary['rombel_id_map']['rombel-xii-a']);
        $this->assertSame($createdClass->id, $summary['rombel_id_map']['rombel-x-new']);
        $this->assertNotNull($oldClass);
    }

    public function test_full_sync_creates_updates_moves_class_and_preserves_protected_fields(): void
    {
        $oldClass = SchoolClass::create(['name' => 'XI-A', 'grade' => '11']);
        $newClass = SchoolClass::create(['name' => 'XII-A', 'grade' => '12']);

        $existingPasswordHash = Hash::make('RahasiaSiswa#1');
        $existingStudent = User::create([
            'name'                 => 'Nama Lama Siswa',
            'email'                => 'lama@siswa.sims.sch.id',
            'password'             => $existingPasswordHash,
            'must_change_password' => false,
            'role'                 => 'pengelola',
            'photo'                => 'photos/siswa-lama.jpg',
            'qr_code_token'        => 'qr-tetap-123',
            'device_id'            => 'device-tetap-abc',
            'nisn'                 => '0081111111',
            'nis'                  => '2024001',
            'phone'                => '08111111111',
            'parent_phone'         => '08199999999',
            'class_id'             => $oldClass->id,
        ]);

        // Siswa lain dengan email & nis konflik yang harus diselesaikan aman
        $conflictStudent = User::create([
            'name'     => 'Siswa Konflik',
            'email'    => 'baru.dapodik@gmail.com',
            'password' => bcrypt('pass'),
            'role'     => 'siswa',
            'nisn'     => '0082222222',
            'nis'      => '2024999',
            'class_id' => $oldClass->id,
        ]);

        // Siswa yang tidak ada di Dapodik (harus tetap ada & masuk daftar missing_in_dapodik)
        $alumniCandidate = User::create([
            'name'     => 'Alumni Kandidat',
            'email'    => 'alumni@siswa.sims.sch.id',
            'password' => bcrypt('pass'),
            'role'     => 'siswa',
            'nisn'     => '0070000001',
            'nis'      => '2022001',
            'class_id' => $newClass->id,
        ]);

        $rombels = [
            [
                'rombongan_belajar_id'  => 'rombel-xii-a',
                'nama'                  => 'XII-A',
                'tingkat_pendidikan_id' => '12',
                'jenis_rombel'          => 1,
            ],
        ];

        $pdRows = [
            // Baris duplikat untuk NISN 0081111111: baris ekskul (tanpa rombel reguler) & baris kelas reguler
            [
                'peserta_didik_id'     => 'pd-1',
                'nisn'                 => '0081111111',
                'nipd'                 => '2024999',
                'nama'                 => 'Nama Baru Dapodik',
                'jenis_kelamin'        => 'L',
                'rombongan_belajar_id' => 'rombel-ekskul-lain',
                'nama_rombel'          => '',
            ],
            [
                'peserta_didik_id'     => 'pd-1',
                'nisn'                 => '0081111111',
                'nipd'                 => '2024999',
                'nama'                 => 'Nama Baru Dapodik',
                'jenis_kelamin'        => 'P',
                'tempat_lahir'         => 'Gianyar',
                'tanggal_lahir'        => '2009-05-10',
                'agama_id_str'         => 'Hindu',
                'email'                => 'baru.dapodik@gmail.com',
                'nomor_telepon_seluler'=> '+62 812-3456-7890',
                'alamat_jalan'         => 'Jl. Dharma Giri No. 1',
                'nama_ayah'            => 'Wayan Ayah',
                'pekerjaan_ayah_id_str'=> 'Wiraswasta',
                'nama_ibu'             => 'Ni Ibu',
                'rombongan_belajar_id' => 'rombel-xii-a',
                'nama_rombel'          => 'XII-A',
            ],
            // Siswa baru
            [
                'peserta_didik_id'     => 'pd-baru',
                'nisn'                 => '0093333333',
                'nipd'                 => '2026001',
                'nama'                 => 'Siswa Baru Dapodik',
                'jenis_kelamin'        => 'L',
                'tempat_lahir'         => 'Denpasar',
                'tanggal_lahir'        => '2010-08-17',
                'agama_id_str'         => 'Islam',
                'email'                => 'siswa.baru@gmail.com',
                'nomor_telepon_seluler'=> '085200011122',
                'nama_ayah'            => 'Ayah Baru',
                'rombongan_belajar_id' => 'rombel-xii-a',
                'nama_rombel'          => 'XII-A',
            ],
        ];

        $sync = app(DapodikSyncService::class);
        $classSummary = $sync->syncClasses($rombels, false, false);
        $deduped = $sync->deduplicateStudents($pdRows, array_keys($classSummary['rombel_id_map']));
        $this->assertCount(2, $deduped);

        $chunkRes = $sync->syncStudentChunk(
            $deduped,
            $classSummary['rombel_id_map'],
            $classSummary['rombel_name_map'],
            true
        );

        $this->assertSame(1, $chunkRes['created']);
        $this->assertSame(1, $chunkRes['updated']);
        $this->assertSame(1, $chunkRes['moved_class']);

        $existingStudent->refresh();
        $this->assertSame('Nama Baru Dapodik', $existingStudent->name);
        $this->assertSame('baru.dapodik@gmail.com', $existingStudent->email);
        $this->assertSame('081234567890', $existingStudent->phone);
        $this->assertSame($newClass->id, $existingStudent->class_id);
        $this->assertSame('Gianyar', $existingStudent->birth_place);
        $this->assertSame('2009-05-10', $existingStudent->birth_date?->format('Y-m-d'));
        $this->assertSame('Hindu', $existingStudent->religion);
        $this->assertSame('Wayan Ayah', $existingStudent->father_name);
        // Field terproteksi tetap aman
        $this->assertSame($existingPasswordHash, $existingStudent->password);
        $this->assertSame('photos/siswa-lama.jpg', $existingStudent->photo);
        $this->assertSame('qr-tetap-123', $existingStudent->qr_code_token);
        $this->assertSame('device-tetap-abc', $existingStudent->device_id);
        $this->assertSame('pengelola', $existingStudent->role);
        $this->assertSame('08199999999', $existingStudent->parent_phone);

        // Konflik user diselesaikan
        $conflictStudent->refresh();
        $this->assertNull($conflictStudent->nis);
        $this->assertStringStartsWith('old_', $conflictStudent->email);

        // Siswa baru dibuat dengan password default = NISN
        $newStudent = User::where('nisn', '0093333333')->first();
        $this->assertNotNull($newStudent);
        $this->assertSame('Siswa Baru Dapodik', $newStudent->name);
        $this->assertTrue(Hash::check('0093333333', $newStudent->password));
        $this->assertTrue($newStudent->must_change_password);
        $this->assertNotEmpty($newStudent->qr_code_token);
        $this->assertSame($newClass->id, $newStudent->class_id);

        // Siswa yang tidak ada di Dapodik tetap ada & tercatat
        $final = $sync->finalizeSync(['0081111111', '0093333333'], ['2024999', '2026001'], $chunkRes);
        $this->assertNotNull(User::find($alumniCandidate->id));
        $missingIds = array_column($final['missing_in_dapodik'], 'id');
        $this->assertContains($alumniCandidate->id, $missingIds);
        $this->assertContains($conflictStudent->id, $missingIds);
    }

    public function test_safe_mode_does_not_overwrite_existing_email_and_phone(): void
    {
        $class = SchoolClass::create(['name' => 'X-01', 'grade' => '10']);
        $student = User::create([
            'name'     => 'Siswa Aman',
            'email'    => 'pribadi@gmail.com',
            'phone'    => '081234000111',
            'password' => bcrypt('pass'),
            'role'     => 'siswa',
            'nisn'     => '0085555555',
            'class_id' => $class->id,
        ]);

        $sync = app(DapodikSyncService::class);
        $sync->syncStudentChunk([[
            'nisn'                  => '0085555555',
            'nama'                  => 'Siswa Aman Update',
            'email'                 => 'dapodik@gmail.com',
            'nomor_telepon_seluler' => '089999999999',
            'nama_rombel'           => 'X-01',
        ]], [], [strtolower('X-01') => $class->id], false);

        $student->refresh();
        $this->assertSame('Siswa Aman Update', $student->name);
        $this->assertSame('pribadi@gmail.com', $student->email);
        $this->assertSame('081234000111', $student->phone);
    }

    public function test_preview_dry_run_does_not_modify_database(): void
    {
        $class = SchoolClass::create(['name' => 'X-01', 'grade' => '10']);
        $student = User::create([
            'name'     => 'Nama Asli',
            'email'    => 'asli@gmail.com',
            'password' => bcrypt('pass'),
            'role'     => 'siswa',
            'nisn'     => '0087777777',
            'class_id' => $class->id,
        ]);

        $sync = app(DapodikSyncService::class);
        $preview = $sync->preview(
            [[
                'rombongan_belajar_id'  => 'rombel-baru',
                'nama'                  => 'X-99',
                'tingkat_pendidikan_id' => '10',
                'jenis_rombel'          => 1,
            ]],
            [
                [
                    'nisn'                 => '0087777777',
                    'nama'                 => 'Nama Preview Berubah',
                    'rombongan_belajar_id' => 'rombel-baru',
                    'nama_rombel'          => 'X-99',
                ],
                [
                    'nisn'                 => '0088888888',
                    'nama'                 => 'Calon Siswa Baru',
                    'rombongan_belajar_id' => 'rombel-baru',
                    'nama_rombel'          => 'X-99',
                ],
            ]
        );

        $this->assertSame(1, $preview['classes_to_create']);
        $this->assertSame(1, $preview['to_create']);
        $this->assertSame(1, $preview['to_update']);
        $this->assertSame(1, $preview['to_move_class']);

        $this->assertDatabaseMissing('classes', ['name' => 'X-99']);
        $this->assertDatabaseMissing('users', ['nisn' => '0088888888']);
        $student->refresh();
        $this->assertSame('Nama Asli', $student->name);
    }

    public function test_page_access_authorization_and_livewire_render(): void
    {
        $admin = User::create([
            'name'     => 'Super Admin',
            'email'    => 'admin.dapodik@sims.sch.id',
            'password' => bcrypt('password'),
            'role'     => 'admin',
        ]);
        $kesiswaan = User::create([
            'name'     => 'Admin Kesiswaan',
            'email'    => 'kesiswaan.dapodik@sims.sch.id',
            'password' => bcrypt('password'),
            'role'     => 'admin_kesiswaan',
        ]);
        $siswa = User::create([
            'name'     => 'Siswa Biasa',
            'email'    => 'siswa.dapodik@sims.sch.id',
            'password' => bcrypt('password'),
            'role'     => 'siswa',
        ]);

        $this->actingAs($admin)->get('/admin/dapodik-sync')->assertOk();
        $this->assertForbiddenOrRedirect($this->actingAs($kesiswaan)->get('/admin/dapodik-sync'));
        $this->assertForbiddenOrRedirect($this->actingAs($siswa)->get('/admin/dapodik-sync'));

        Http::fake([
            'http://127.0.0.1:5774/WebService/getSekolah*' => Http::response([
                'rows' => ['nama' => 'SMAN 1 TEST', 'npsn' => '50102022', 'semester_id' => '20261'],
            ], 200),
        ]);

        Livewire::actingAs($admin)
            ->test(DapodikSyncPage::class)
            ->set('data.dapodik_url', 'http://127.0.0.1:5774')
            ->set('data.dapodik_npsn', '50102022')
            ->set('data.dapodik_token', 'tok-livewire')
            ->call('testConnection')
            ->assertSet('hasStoredToken', true)
            ->assertSet('lastConnection.school_name', 'SMAN 1 TEST');
    }

    public function test_artisan_dapodik_sync_commands(): void
    {
        app(DapodikWebServiceClient::class)->saveConfig([
            'url'   => 'http://127.0.0.1:5774',
            'npsn'  => '50102022',
            'token' => 'cli-token',
        ]);

        Http::fake([
            'http://127.0.0.1:5774/WebService/getSekolah*' => Http::response([
                'rows' => ['nama' => 'SMAN 1 GIANYAR', 'npsn' => '50102022'],
            ], 200),
            'http://127.0.0.1:5774/WebService/getRombonganBelajar*' => Http::response([
                'rows' => [
                    ['rombongan_belajar_id' => 'r1', 'nama' => 'X-01', 'tingkat_pendidikan_id' => '10', 'jenis_rombel' => 1],
                ],
            ], 200),
            'http://127.0.0.1:5774/WebService/getPesertaDidik*' => Http::response([
                'rows' => [
                    ['nisn' => '0091234567', 'nama' => 'Siswa CLI', 'rombongan_belajar_id' => 'r1', 'nama_rombel' => 'X-01'],
                ],
            ], 200),
        ]);

        $this->artisan('dapodik:sync --test')->assertExitCode(0);
        $this->artisan('dapodik:sync --dry-run')->assertExitCode(0);
        $this->assertDatabaseMissing('users', ['nisn' => '0091234567']);
    }

    private function assertForbiddenOrRedirect($response): void
    {
        $this->assertContains($response->getStatusCode(), [302, 403]);
    }
}
