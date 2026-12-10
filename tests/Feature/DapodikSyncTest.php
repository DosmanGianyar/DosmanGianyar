<?php

namespace Tests\Feature;

use App\Filament\Pages\DapodikSyncPage;
use App\Models\AppSetting;
use App\Models\Room;
use App\Models\SchoolClass;
use App\Models\Subject;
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

        $this->assertSame(
            'http://192.168.50.247:5774',
            $client->normalizeUrl('http://192.168.50.247:5774/#dashboard')
        );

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
                'rows' => [
                    'sekolah_id'        => 'sch-cli',
                    'nama'              => 'SMAN 1 GIANYAR',
                    'npsn'              => '50102022',
                    'nss'               => '301220401001',
                    'alamat_jalan'      => 'Jl. Ratna',
                    'lintang'           => -8.5441,
                    'bujur'             => 115.3255,
                    'semester_id'       => '20261',
                ],
            ], 200),
            'http://127.0.0.1:5774/WebService/getGtk*' => Http::response([
                'rows' => [
                    [
                        'ptk_id'                  => 'ptk-cli-1',
                        'nama'                    => 'Guru CLI, S.Pd.',
                        'nip'                     => '198101012006041001',
                        'nuptk'                   => '1234567890123456',
                        'jenis_kelamin'           => 'L',
                        'jenis_ptk_id_str'        => 'Guru Mapel',
                        'status_kepegawaian_id_str'=> 'PNS',
                        'pendidikan_terakhir'     => 'S1',
                        'bidang_studi_terakhir'   => 'Fisika',
                    ],
                ],
            ], 200),
            'http://127.0.0.1:5774/WebService/getRombonganBelajar*' => Http::response([
                'rows' => [
                    [
                        'rombongan_belajar_id'  => 'r1',
                        'nama'                  => 'X-01',
                        'tingkat_pendidikan_id' => '10',
                        'jenis_rombel'          => 1,
                        'kurikulum_id_str'      => 'Kurikulum Merdeka',
                        'semester_id'           => '20261',
                        'nama_ruang'            => 'Ruang X-01',
                        'ptk_id'                => 'ptk-cli-1',
                        'pembelajaran'          => [
                            ['mata_pelajaran_id_str' => 'Fisika', 'ptk_id' => 'ptk-cli-1'],
                        ],
                    ],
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

        $this->artisan('dapodik:sync')->assertExitCode(0);
        $this->assertDatabaseHas('users', ['nisn' => '0091234567', 'name' => 'Siswa CLI']);
        $this->assertDatabaseHas('users', ['dapodik_id' => 'ptk-cli-1', 'role' => 'guru', 'study_field' => 'Fisika']);
        $this->assertDatabaseHas('subjects', ['name' => 'Fisika']);
        $class = SchoolClass::where('name', 'X-01')->first();
        $guru = User::where('dapodik_id', 'ptk-cli-1')->first();
        $this->assertNotNull($class);
        $this->assertNotNull($guru);
        $this->assertSame($guru->id, $class->homeroom_teacher_id);
        $this->assertSame('Kurikulum Merdeka', $class->curriculum);
        $this->assertDatabaseHas('teacher_subjects', ['teacher_id' => $guru->id]);
    }

    public function test_school_profile_is_saved_on_test_connection(): void
    {
        Http::fake([
            'http://127.0.0.1:5774/WebService/getSekolah*' => Http::response([
                'rows' => [[
                    'sekolah_id'        => 'sch-abc',
                    'nama'              => 'SMA Negeri 1 Gianyar',
                    'npsn'              => '50102022',
                    'nss'               => '301220401001',
                    'bentuk_pendidikan' => 'SMA',
                    'status_sekolah'    => 'Negeri',
                    'alamat_jalan'      => 'Jl. Ratna No. 1',
                    'kecamatan'         => 'Kec. Gianyar',
                    'kabupaten_kota'    => 'Kab. Gianyar',
                    'provinsi'          => 'Prov. Bali',
                    'kode_pos'          => '80511',
                    'lintang'           => -8.5441,
                    'bujur'             => 115.3255,
                    'semester_id'       => '20261',
                ]],
            ], 200),
        ]);

        $client = app(DapodikWebServiceClient::class);
        $client->saveConfig(['url' => 'http://127.0.0.1:5774', 'npsn' => '50102022', 'token' => 't1']);
        $client->testConnection();

        $profile = AppSetting::get(DapodikWebServiceClient::KEY_SCHOOL_PROFILE);
        $this->assertIsArray($profile);
        $this->assertSame('SMA Negeri 1 Gianyar', $profile['nama']);
        $this->assertSame('301220401001', $profile['nss']);
        $this->assertSame('Jl. Ratna No. 1', $profile['alamat_jalan']);
        $this->assertSame(-8.5441, $profile['lintang']);
        $this->assertSame(115.3255, $profile['bujur']);
        $this->assertSame('20261', $profile['semester_id']);
    }

    public function test_gtk_sync_preserves_admin_role_and_links_homeroom_subjects_and_rooms(): void
    {
        $adminPass = Hash::make('AdminPass!');
        $existingAdmin = User::create([
            'name'     => 'Kepala Sekolah Admin',
            'email'    => 'kepsek@sims.sch.id',
            'password' => $adminPass,
            'role'     => 'admin',
            'nip'      => '197001011995011001',
        ]);

        $gtkRows = [
            [
                'ptk_id'                   => 'ptk-kepsek',
                'nama'                     => 'Kepala Sekolah Admin, M.Pd.',
                'nip'                      => '197001011995011001',
                'nuptk'                    => '1111222233334444',
                'jenis_ptk_id_str'         => 'Kepala Sekolah',
                'status_kepegawaian_id_str'=> 'PNS',
                'pangkat_golongan_terakhir'=> 'Pembina Utama Muda (IV/c)',
                'pendidikan_terakhir'      => 'S2',
                'bidang_studi_terakhir'    => 'Matematika',
            ],
            [
                'ptk_id'                   => 'ptk-guru-baru',
                'nama'                     => 'Ni Luh Guru Baru, S.Pd.',
                'nip'                      => '199002022015012001',
                'jenis_kelamin'            => 'P',
                'jenis_ptk_id_str'         => 'Guru Mapel',
                'status_kepegawaian_id_str'=> 'PPPK',
                'pendidikan_terakhir'      => 'S1',
                'bidang_studi_terakhir'    => 'Biologi',
            ],
            [
                'ptk_id'           => 'ptk-tu-baru',
                'nama'             => 'Made Staf TU',
                'nik'              => '5104010101900001',
                'jenis_kelamin'    => 'L',
                'jenis_ptk_id_str' => 'Tenaga Administrasi Sekolah',
            ],
        ];

        $rombelRows = [
            [
                'rombongan_belajar_id'  => 'rombel-xi-a',
                'nama'                  => 'XI-A',
                'tingkat_pendidikan_id' => '11',
                'jenis_rombel'          => 1,
                'kurikulum_id_str'      => 'Kurikulum Merdeka',
                'semester_id'           => '20261',
                'nama_ruang'            => 'Lab Biologi',
                'ptk_id'                => 'ptk-guru-baru',
                'pembelajaran'          => [
                    ['mata_pelajaran_id_str' => 'Biologi', 'ptk_id' => 'ptk-guru-baru'],
                    ['mata_pelajaran_id_str' => 'Matematika Lanjut', 'ptk_id' => 'ptk-kepsek'],
                ],
            ],
        ];

        $sync = app(DapodikSyncService::class);
        $gtkSummary = $sync->syncGtk($gtkRows, true, false);
        $this->assertSame(2, $gtkSummary['created']);
        $this->assertSame(1, $gtkSummary['updated']);

        $existingAdmin->refresh();
        $this->assertSame('admin', $existingAdmin->role);
        $this->assertSame($adminPass, $existingAdmin->password);
        $this->assertSame('ptk-kepsek', $existingAdmin->dapodik_id);
        $this->assertSame('S2 (Magister)', $existingAdmin->last_education);

        $newGuru = User::where('dapodik_id', 'ptk-guru-baru')->first();
        $newStaff = User::where('dapodik_id', 'ptk-tu-baru')->first();
        $this->assertNotNull($newGuru);
        $this->assertSame('guru', $newGuru->role);
        $this->assertSame('PPPK', $newGuru->employment_status);
        $this->assertNotNull($newStaff);
        $this->assertSame('pegawai', $newStaff->role);

        $classSummary = $sync->syncClasses($rombelRows, true, false, $gtkSummary['ptk_id_map'], true);
        $this->assertSame(1, $classSummary['rooms_created']);
        $this->assertDatabaseHas('rooms', ['name' => 'Lab Biologi']);

        $class = SchoolClass::where('name', 'XI-A')->first();
        $this->assertNotNull($class);
        $this->assertSame($newGuru->id, $class->homeroom_teacher_id);
        $this->assertSame('Lab Biologi', $class->room_name);

        $subSummary = $sync->syncSubjectsAndTeaching($rombelRows, $gtkSummary['ptk_id_map'], false);
        $this->assertSame(2, $subSummary['subjects_created']);
        $this->assertSame(2, $subSummary['assignments_linked']);
        $bio = Subject::where('name', 'Biologi')->first();
        $this->assertNotNull($bio);
        $this->assertTrue($newGuru->subjects()->where('subjects.id', $bio->id)->exists());
    }

    public function test_additional_student_school_fields_are_synced_and_resource_pages_load(): void
    {
        $class = SchoolClass::create(['name' => 'X-02', 'grade' => '10']);
        $sync = app(DapodikSyncService::class);

        $sync->syncStudentChunk([[
            'peserta_didik_id'          => 'pd-full-1',
            'registrasi_id'             => 'reg-full-1',
            'nisn'                      => '0094444444',
            'nipd'                      => '2026100',
            'nama'                      => 'Siswa Data Lengkap',
            'jenis_kelamin'             => 'P',
            'nik'                       => '5104015505090001',
            'no_kk'                     => '5104010101010002',
            'no_registrasi_akta_lahir'  => '5104-LU-123456',
            'kode_pos'                  => '80511',
            'lintang'                   => -8.540123,
            'bujur'                     => 115.320456,
            'kebutuhan_khusus'          => 'Netra',
            'jenis_pendaftaran_id_str'  => 'Siswa Baru',
            'kurikulum_id_str'          => 'Kurikulum Merdeka',
            'no_seri_ijazah'            => 'DN-22/D-SMP/000123',
            'no_peserta_ujian'          => '2-26-22-04-0001',
            'jml_saudara_kandung'       => 2,
            'jarak_rumah_ke_sekolah_km' => 3.5,
            'waktu_tempuh_ke_sekolah'   => 15,
            'penerima_kip'              => '1',
            'nomor_kip'                 => 'KIP-998877',
            'nama_kip'                  => 'SISWA DATA LENGKAP',
            'penerima_kps'              => 1,
            'no_kps'                    => 'KPS-554433',
            'layak_pip'                 => 'Ya',
            'alasan_layak_pip'          => 'Pemegang KIP',
            'nik_ayah'                  => '5104010101700001',
            'nik_ibu'                   => '5104010101750002',
            'nik_wali'                  => '5104010101650003',
            'nama_rombel'               => 'X-02',
        ]], [], [strtolower('X-02') => $class->id], true);

        $student = User::where('dapodik_id', 'pd-full-1')->first();
        $this->assertNotNull($student);
        $this->assertSame('reg-full-1', $student->dapodik_registrasi_id);
        $this->assertSame('5104010101010002', $student->no_kk);
        $this->assertSame('5104-LU-123456', $student->birth_certificate_no);
        $this->assertSame('80511', $student->postal_code);
        $this->assertEqualsWithDelta(-8.540123, $student->home_latitude, 0.0001);
        $this->assertEqualsWithDelta(115.320456, $student->home_longitude, 0.0001);
        $this->assertSame('Netra', $student->special_needs);
        $this->assertSame('Siswa Baru', $student->registration_type);
        $this->assertSame('Kurikulum Merdeka', $student->curriculum);
        $this->assertSame('DN-22/D-SMP/000123', $student->prev_sttb_no);
        $this->assertSame('2-26-22-04-0001', $student->prev_exam_no);
        $this->assertSame(2, $student->siblings_count);
        $this->assertEqualsWithDelta(3.5, $student->distance_km, 0.01);
        $this->assertSame(15, $student->travel_time_minutes);
        $this->assertTrue($student->is_kip_recipient);
        $this->assertSame('KIP-998877', $student->kip_number);
        $this->assertSame('SISWA DATA LENGKAP', $student->kip_name);
        $this->assertTrue($student->is_kps_recipient);
        $this->assertSame('KPS-554433', $student->kps_number);
        $this->assertTrue($student->is_pip_eligible);
        $this->assertSame('Pemegang KIP', $student->pip_eligible_reason);
        $this->assertSame('5104010101700001', $student->father_nik);
        $this->assertSame('5104010101750002', $student->mother_nik);
        $this->assertSame('5104010101650003', $student->guardian_nik);

        $admin = User::create([
            'name'     => 'Admin Resource Check',
            'email'    => 'admin.res@sims.sch.id',
            'password' => bcrypt('password'),
            'role'     => 'admin',
        ]);

        $this->actingAs($admin)->get('/admin/users')->assertOk();
        $this->actingAs($admin)->get('/admin/gurus')->assertOk();
    }

    public function test_merge_rules_fill_empty_simak_preserve_existing_when_dapodik_empty_and_expose_diff_list(): void
    {
        $class = SchoolClass::create(['name' => 'XI-B', 'grade' => '']);

        $student = User::create([
            'name'        => 'I Ketut Adhi',
            'email'       => 'adhi.simak@gmail.com',
            'password'    => bcrypt('pass'),
            'role'        => 'siswa',
            'nisn'        => '0089998881',
            'nis'         => '2025001',
            'class_id'    => $class->id,
            'birth_place' => null,        // Kosong di SIMAK -> harus diisi dari Dapodik
            'religion'    => '',          // Kosong di SIMAK -> harus diisi dari Dapodik
            'phone'       => null,        // Kosong di SIMAK -> harus diisi dari Dapodik
            'address'     => 'Jl. Patih Jelantik No. 10', // Ada di SIMAK -> biarkan jika Dapodik kosong
            'father_name' => 'I Wayan Sujana',            // Ada di SIMAK -> biarkan jika Dapodik kosong/'-'
        ]);

        $rombelRows = [
            [
                'rombongan_belajar_id'  => 'r-xib',
                'nama'                  => 'XI-B',
                'tingkat_pendidikan_id' => '11',
                'jenis_rombel'          => 1,
                'kurikulum_id_str'      => 'Kurikulum Merdeka',
            ],
        ];

        $pdRows = [
            [
                'peserta_didik_id'      => 'pd-adhi',
                'nisn'                  => '0089998881',
                'nipd'                  => '2025001',
                'nama'                  => 'I Ketut Adhi',
                'tempat_lahir'          => 'Gianyar',
                'agama_id_str'          => 'Hindu',
                'nomor_telepon_seluler' => '081236000999',
                'email'                 => '',           // Kosong di Dapodik -> biarkan email SIMAK
                'alamat_jalan'          => '',           // Kosong di Dapodik -> biarkan address SIMAK
                'nama_ayah'             => '-',          // Placeholder Dapodik -> biarkan father_name SIMAK
                'rombongan_belajar_id'  => 'r-xib',
                'nama_rombel'           => 'XI-B',
            ],
        ];

        $sync = app(DapodikSyncService::class);

        // Preview memunculkan list perbedaan atas nama siapa + nilai lama vs baru
        $preview = $sync->preview($rombelRows, $pdRows, false, false);
        $this->assertNotEmpty($preview['change_details']);
        $studentPreview = collect($preview['change_details'])->first(
            fn ($item) => $item['entity_type'] === 'Siswa' && $item['name'] === 'I Ketut Adhi'
        );
        $this->assertNotNull($studentPreview);
        $this->assertSame('Dilengkapi', $studentPreview['action']);
        $changedFields = array_column($studentPreview['diffs'], 'field');
        $this->assertContains('birth_place', $changedFields);
        $this->assertContains('religion', $changedFields);
        $this->assertContains('phone', $changedFields);
        $this->assertNotContains('email', $changedFields);
        $this->assertNotContains('address', $changedFields);
        $this->assertNotContains('father_name', $changedFields);

        // Jalankan sync nyata
        $classSummary = $sync->syncClasses($rombelRows, false, false);
        $class->refresh();
        $this->assertSame('11', $class->grade);

        $chunkRes = $sync->syncStudentChunk($pdRows, $classSummary['rombel_id_map'], $classSummary['rombel_name_map'], false);
        $this->assertSame(1, $chunkRes['updated']);
        $this->assertNotEmpty($chunkRes['change_details']);

        $student->refresh();
        $this->assertSame('Gianyar', $student->birth_place);
        $this->assertSame('Hindu', $student->religion);
        $this->assertSame('081236000999', $student->phone);
        // Data SIMAK tetap terjaga saat Dapodik kosong / '-'
        $this->assertSame('adhi.simak@gmail.com', $student->email);
        $this->assertSame('Jl. Patih Jelantik No. 10', $student->address);
        $this->assertSame('I Wayan Sujana', $student->father_name);
    }

    public function test_livewire_sync_displays_change_details_and_exports_csv(): void
    {
        $admin = User::create([
            'name'     => 'Admin Diff UI',
            'email'    => 'admin.diff@sims.sch.id',
            'password' => bcrypt('password'),
            'role'     => 'admin',
        ]);

        $class = SchoolClass::create(['name' => 'XII-C', 'grade' => '12']);
        User::create([
            'name'     => 'Ni Luh Lama',
            'email'    => 'niluh@siswa.sims.sch.id',
            'password' => bcrypt('pass'),
            'role'     => 'siswa',
            'nisn'     => '0081002003',
            'class_id' => $class->id,
        ]);

        Http::fake([
            'http://127.0.0.1:5774/WebService/getSekolah*' => Http::response([
                'rows' => ['nama' => 'SMAN 1 GIANYAR', 'npsn' => '50102022', 'semester_id' => '20261'],
            ], 200),
            'http://127.0.0.1:5774/WebService/getGtk*' => Http::response(['rows' => []], 200),
            'http://127.0.0.1:5774/WebService/getRombonganBelajar*' => Http::response([
                'rows' => [[
                    'rombongan_belajar_id'  => 'r-xiic',
                    'nama'                  => 'XII-C',
                    'tingkat_pendidikan_id' => '12',
                    'jenis_rombel'          => 1,
                ]],
            ], 200),
            'http://127.0.0.1:5774/WebService/getPesertaDidik*' => Http::response([
                'rows' => [[
                    'peserta_didik_id'     => 'pd-niluh',
                    'nisn'                 => '0081002003',
                    'nama'                 => 'Ni Luh Pembaharuan',
                    'tempat_lahir'         => 'Ubud',
                    'rombongan_belajar_id' => 'r-xiic',
                    'nama_rombel'          => 'XII-C',
                ]],
            ], 200),
        ]);

        $component = Livewire::actingAs($admin)
            ->test(DapodikSyncPage::class)
            ->set('data.dapodik_url', 'http://127.0.0.1:5774')
            ->set('data.dapodik_npsn', '50102022')
            ->set('data.dapodik_token', 'tok-diff')
            ->call('startSync')
            ->call('processChunk');

        $results = $component->get('results');
        $this->assertIsArray($results);
        $this->assertNotEmpty($results['change_details']);
        $studentChange = collect($results['change_details'])->first(
            fn ($item) => ($item['entity_type'] ?? '') === 'Siswa' && ($item['name'] ?? '') === 'Ni Luh Lama'
        );
        $this->assertNotNull($studentChange);
        $classChange = collect($results['change_details'])->first(
            fn ($item) => ($item['entity_type'] ?? '') === 'Kelas' && ($item['name'] ?? '') === 'XII-C'
        );
        $this->assertNotNull($classChange);

        $component->assertSee('Daftar Perubahan Data yang Disinkronkan');
        $component->assertSee('Ni Luh Pembaharuan');
        $component->assertSee('Ubud');
        $component->call('downloadChangesCsv')->assertFileDownloaded();
    }

    private function assertForbiddenOrRedirect($response): void
    {
        $this->assertContains($response->getStatusCode(), [302, 403]);
    }
}
