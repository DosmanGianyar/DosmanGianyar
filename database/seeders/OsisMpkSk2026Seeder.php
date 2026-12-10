<?php

namespace Database\Seeders;

use App\Models\Extracurricular;
use App\Models\ExtracurricularMember;
use App\Models\User;
use App\Services\WebDosmanSyncNotifier;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OsisMpkSk2026Seeder extends Seeder
{
    public const PERIOD = '2026/2027';
    public const SK_NUMBER = 'B.10.000/5456-5458/SMAN 1 GIANYAR/DIKPORA';

    public function run(): void
    {
        $now = now();
        $actorId = User::where('role', 'admin')->value('id');

        $osis = $this->ensureUnit('OSIS', 'Organisasi Siswa Intra Sekolah SMA Negeri 1 Gianyar');
        $mpk  = $this->ensureUnit('MPK', 'Majelis Perwakilan Kelas SMA Negeri 1 Gianyar');

        // ─── I. SUSUNAN PEMBINA SEKBID OSIS (22 Guru / Kepala Sekolah) ───────
        $pembinas = [
            ['197104151997031007', 'I Wayan Sudra Astra, S.Pd., M.Pd',        'Pembina',                          'Pimpinan & Pengarah'],
            ['198809302022211001', 'I Putu Darma Putra, S.Pd',                 'Wakil Pembina 1',                  'Pimpinan & Pengarah'],
            ['196706271990021001', 'I Gusti Nyoman Susanta, S.Pd',             'Wakil Pembina 2',                  'Pimpinan & Pengarah'],
            ['199505022019031005', 'I Wayan Sumartika, S.Pd., M.Pd',           'Wakil Pembina 3',                  'Pimpinan & Pengarah'],
            ['196806231993031008', 'Drs. I Ketut Reta, M.Pd',                  'Wakil Pembina 4',                  'Pimpinan & Pengarah'],
            ['199106242023211012', 'I Ketut Alit Juniartha, S.Pd',             'Pengarah',                         'Pimpinan & Pengarah'],
            ['199411252023212014', 'Ni Kadek Risma Sagitarini, S.Pd., M.Pd',   'Pengarah',                         'Pimpinan & Pengarah'],
            ['200001202025211042', 'Made Windu Agung Purwanto, S.Pd',          'Pengarah',                         'Pimpinan & Pengarah'],
            ['199202132025212043', 'Ni Putu Riska Pradanita, S.Pd., M.Pd',     'Sekretaris',                       'Pimpinan & Pengarah'],
            ['197206182009022001', 'Ni Wayan Setiawati, S.Pd',                 'Bendahara',                        'Pimpinan & Pengarah'],
            ['198609212015031003', 'I Nyoman Sutarjana, S.Pd.H',               'Pembina Sekbid 1',                 'Sekbid 1 — Keimanan dan Ketaqwaan Terhadap Tuhan Yang Maha Esa'],
            ['198607212010012026', 'Ni Kadek Juwi Damayanti, S.Pd., M.Pd',     'Pembina Sekbid 2',                 'Sekbid 2 — Budi Pekerti Luhur dan Akhlak Mulia'],
            ['199209122024211007', 'I Wayan Gede Purna Martha, S.Pd',          'Pembina Sekbid 3',                 'Sekbid 3 — Kepribadian Unggul, Wawasan Kebangsaan, dan Bela Negara'],
            ['198307252008032001', 'Ni Wayan Giri Wahyuni, S.Pd',              'Pembina Sekbid 4 (Sub. Akademik)', 'Sekbid 4 (Sub. Akademik) — Prestasi Akademik Sesuai Minat dan Bakat'],
            ['199007282024211019', 'Putu Gede Pramana Putra, S.Pd',            'Pembina Sekbid 4 (Sub. Seni)',     'Sekbid 4 (Sub. Seni) — Prestasi Seni Sesuai Minat dan Bakat'],
            ['199105162023212025', 'Ni Putu Abas Sugiasih, S.Pd',              'Pembina Sekbid 4 (Sub. Olahraga)', 'Sekbid 4 (Sub. Olahraga) — Prestasi Olahraga Sesuai Minat dan Bakat'],
            ['198704172023211012', 'I Nyoman Aryadi, S.Pd',                    'Pembina Sekbid 5',                 'Sekbid 5 — Demokrasi, HAM, Pendidikan Politik, Lingkungan Hidup, Kepekaan, dan Toleransi Sosial'],
            ['198407112024212011', 'Ni Luh Putu Warmini, S.Pd',                'Pembina Sekbid 6',                 'Sekbid 6 — Kreativitas, Keterampilan, dan Kewirausahaan'],
            ['199305292024212031', 'Ni Komang Ayu Melisusanti, S.Pd',          'Pembina Sekbid 7',                 'Sekbid 7 — Kualitas Jasmani, Kesehatan Gizi Berbasis Sumber Gizi yang Terdiversifikasi'],
            ['199310242023212022', 'Dewa Ayu Sri Wisnontari, S.Pd',            'Pembina Sekbid 8',                 'Sekbid 8 — Sastra dan Budaya'],
            ['200009222024211001', 'I Made Widiana, S.Pd',                     'Pembina Sekbid 9',                 'Sekbid 9 — Teknologi Informasi dan Komunikasi'],
            ['198807052023212037', 'Ida Ayu Made Surya Astini, S.Pd',          'Pembina Sekbid 10',                'Sekbid 10 — Komunikasi dalam Bahasa Inggris'],
        ];

        $pembinaSynced = 0;
        $headPembinaId = null;

        foreach ($pembinas as $idx => [$nip, $name, $position, $division]) {
            $teacher = $this->findTeacher($nip, $name);
            if (! $teacher) {
                $this->command?->warn("Guru tidak ditemukan: {$name} ({$nip})");
                continue;
            }

            if ($idx === 0) {
                $headPembinaId = $teacher->id;
            }

            DB::table('extracurricular_teachers')->updateOrInsert(
                [
                    'extracurricular_id' => $osis->id,
                    'teacher_id'         => $teacher->id,
                ],
                [
                    'position'   => $position,
                    'division'   => $division,
                    'period'     => self::PERIOD,
                    'sk_number'  => self::SK_NUMBER,
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
            $pembinaSynced++;
        }

        if ($headPembinaId) {
            $osis->update(['pembina_id' => $headPembinaId]);
        }

        // ─── II. SUSUNAN PENGURUS OSIS (37 Siswa) ────────────────────────────
        $osisMembers = [
            // Pengurus Inti
            ['Ni Kadek Elisya Ananda Wedari',          'Ketua OSIS',            'Pengurus Inti OSIS', true],
            ['I Gede Satria Wiguna',                   'Wakil Ketua OSIS',      'Pengurus Inti OSIS', false],
            ['Ida Ayu Athalia Widyantari',             'Sekretaris OSIS',       'Pengurus Inti OSIS', false],
            ['Ida Ayu Komang Putri Anjani',            'Wakil Sekretaris OSIS', 'Pengurus Inti OSIS', false],
            ['Dandy Varenza Hendrawan',                'Bendahara OSIS',        'Pengurus Inti OSIS', false],
            ['Ida I Dewa Ayu Ariwardhani Sthira Putri','Wakil Bendahara OSIS',  'Pengurus Inti OSIS', false],

            // Sekbid 1
            ['I Gusti Ayu Mariska Juniantari Dewi',    'Ketua Sekbid 1',        'Sekbid 1 — Keimanan dan Ketaqwaan Terhadap Tuhan Yang Maha Esa', false],
            ['Kadek Tuvia Hertafi',                    'Wakil Ketua Sekbid 1',  'Sekbid 1 — Keimanan dan Ketaqwaan Terhadap Tuhan Yang Maha Esa', false],
            ['Kadek Devina Anindya Putri',             'Anggota Sekbid 1',      'Sekbid 1 — Keimanan dan Ketaqwaan Terhadap Tuhan Yang Maha Esa', false],

            // Sekbid 2
            ['Ni Kadek Cahaya Dharmayanti',            'Ketua Sekbid 2',        'Sekbid 2 — Budi Pekerti Luhur dan Akhlak Mulia', false],
            ['I Made Purna Dinata',                    'Wakil Ketua Sekbid 2',  'Sekbid 2 — Budi Pekerti Luhur dan Akhlak Mulia', false],

            // Sekbid 3
            ['I Gusti Ngurah Surya Dharma Vhiguna',    'Ketua Sekbid 3',        'Sekbid 3 — Kepribadian Unggul, Wawasan Kebangsaan, dan Bela Negara', false],
            ['I Gede Bagus Krishnadana',               'Wakil Ketua Sekbid 3',  'Sekbid 3 — Kepribadian Unggul, Wawasan Kebangsaan, dan Bela Negara', false],

            // Sekbid 4 - Sub Akademik
            ['Ni Putu Pradnya Sasvita',                'Ketua Sekbid 4 (Sub Akademik)',       'Sekbid 4 (Sub Akademik) — Prestasi Akademik Sesuai Minat dan Bakat', false],
            ['Dewa Ayu Nijananda Pramantari',          'Wakil Ketua Sekbid 4 (Sub Akademik)', 'Sekbid 4 (Sub Akademik) — Prestasi Akademik Sesuai Minat dan Bakat', false],

            // Sekbid 4 - Sub Seni
            ['Ni Luh Gita Yuandina',                   'Ketua Sekbid 4 (Sub Seni)',       'Sekbid 4 (Sub Seni) — Prestasi Seni Sesuai Minat dan Bakat', false],
            ['I Made Parantapa Wijaya',                'Wakil Ketua Sekbid 4 (Sub Seni)', 'Sekbid 4 (Sub Seni) — Prestasi Seni Sesuai Minat dan Bakat', false],
            ['I Wayan Adhika Kayana Pradinanta',       'Anggota Sekbid 4 (Sub Seni)',     'Sekbid 4 (Sub Seni) — Prestasi Seni Sesuai Minat dan Bakat', false],

            // Sekbid 4 - Sub Olahraga
            ['I Dewa Gede Agastya Krisna',             'Ketua Sekbid 4 (Sub Olahraga)',       'Sekbid 4 (Sub Olahraga) — Prestasi Olahraga Sesuai Minat dan Bakat', false],
            ['Desak Ayu Putu Saina Calya Artanti',     'Wakil Ketua Sekbid 4 (Sub Olahraga)', 'Sekbid 4 (Sub Olahraga) — Prestasi Olahraga Sesuai Minat dan Bakat', false],
            ['Pande Putu Daniswara Wirawan',           'Anggota Sekbid 4 (Sub Olahraga)',     'Sekbid 4 (Sub Olahraga) — Prestasi Olahraga Sesuai Minat dan Bakat', false],

            // Sekbid 5
            ['Ni Putu Kayla Nitya Eva',                'Ketua Sekbid 5',       'Sekbid 5 — Demokrasi, HAM, Pendidikan Politik, Lingkungan Hidup, Kepekaan, dan Toleransi Sosial', false],
            ['Luh Komang Laksmi Gati',                 'Wakil Ketua Sekbid 5', 'Sekbid 5 — Demokrasi, HAM, Pendidikan Politik, Lingkungan Hidup, Kepekaan, dan Toleransi Sosial', false],

            // Sekbid 6
            ['Luh Putu Vidyanara Anandita Negara',     'Ketua Sekbid 6',       'Sekbid 6 — Kreativitas, Keterampilan, dan Kewirausahaan', false],
            ['Araya Dika Aisyahbrana',                 'Wakil Ketua Sekbid 6', 'Sekbid 6 — Kreativitas, Keterampilan, dan Kewirausahaan', false],

            // Sekbid 7
            ['I Dewa Ayu Kesa Cahyani',                'Ketua Sekbid 7',       'Sekbid 7 — Kualitas Jasmani, Kesehatan Gizi Berbasis Sumber Gizi yang Terdiversifikasi', false],
            ['Ni Putu Oktavia Prajena Paramita Indriani', 'Wakil Ketua Sekbid 7', 'Sekbid 7 — Kualitas Jasmani, Kesehatan Gizi Berbasis Sumber Gizi yang Terdiversifikasi', false],
            ['Ni Kadek Syahira Khalysta Putri',        'Anggota Sekbid 7',     'Sekbid 7 — Kualitas Jasmani, Kesehatan Gizi Berbasis Sumber Gizi yang Terdiversifikasi', false],

            // Sekbid 8
            ['Ni Komang Bening Ayu Handini',           'Ketua Sekbid 8',       'Sekbid 8 — Sastra dan Budaya', false],
            ['Gusti Ayu Julistya Suandari',            'Wakil Ketua Sekbid 8', 'Sekbid 8 — Sastra dan Budaya', false],
            ['Pande Putu Hanindya Pramana',            'Anggota Sekbid 8',     'Sekbid 8 — Sastra dan Budaya', false],

            // Sekbid 9
            ['Putu Gaveri Wulandari Wijaya',           'Ketua Sekbid 9',       'Sekbid 9 — Teknologi Informasi dan Komunikasi', false],
            ['Putu Eka Surya Pramana',                 'Wakil Ketua Sekbid 9', 'Sekbid 9 — Teknologi Informasi dan Komunikasi', false],
            ['Nyoman Ayu Sari Kinasih',                'Anggota Sekbid 9',     'Sekbid 9 — Teknologi Informasi dan Komunikasi', false],

            // Sekbid 10
            ['Kevin Setya Bintang Pratama',            'Ketua Sekbid 10',       'Sekbid 10 — Komunikasi dalam Bahasa Inggris', false],
            ['Najwa Zahabia Altaf',                    'Wakil Ketua Sekbid 10', 'Sekbid 10 — Komunikasi dalam Bahasa Inggris', false],
            ['Kadek Bagas Adhi Pradana',               'Anggota Sekbid 10',     'Sekbid 10 — Komunikasi dalam Bahasa Inggris', false],
        ];

        $osisSynced = $this->syncStudentMembers($osis, $osisMembers, $actorId, $now);

        // ─── III. SUSUNAN PENGURUS MPK (21 Siswa) ────────────────────────────
        $mpkMembers = [
            // Pengurus Inti
            ['Gusti Ayu Made Aida Julianti',           'Ketua MPK',        'Pengurus Inti MPK', true],
            ['Made Anggita Cahyani',                   'Wakil Ketua MPK',  'Pengurus Inti MPK', false],
            ['Ni Wayan Wahyu Suartami',                'Sekretaris 1 MPK', 'Pengurus Inti MPK', false],
            ['Komang Therta Orysa Vini A.',            'Sekretaris 2 MPK', 'Pengurus Inti MPK', false],
            ['Ida Ayu Mas Puspita Dewi',               'Bendahara 1 MPK',  'Pengurus Inti MPK', false],
            ['I Wayan Satya Herlambang',               'Bendahara 2 MPK',  'Pengurus Inti MPK', false],

            // Komisi I
            ['Gusti Ayu Issaiswari',                   'Ketua Komisi I MPK',       'Komisi I', false],
            ['I Gusti Agung Gde Advira Narayana',      'Wakil Ketua Komisi I MPK', 'Komisi I', false],
            ['I Gusti Ayu Medita Putri',               'Anggota Komisi I MPK',     'Komisi I', false],

            // Komisi II
            ['Ni Wayan Dinda Mahadewi Saraswati',      'Ketua Komisi II MPK',       'Komisi II', false],
            ['Putu Keisya Puspita Dewi',               'Wakil Ketua Komisi II MPK', 'Komisi II', false],
            ['I Kadek Rama Paramartha',                'Anggota Komisi II MPK',     'Komisi II', false],
            ['Kadek Lucky Cahya Paramartha S.',        'Anggota Komisi II MPK',     'Komisi II', false],

            // Komisi III
            ['Ni Wayan Radha Nalini Wistari',          'Ketua Komisi III MPK',       'Komisi III', false],
            ['Putu Agastya Utama Wirajaya',            'Wakil Ketua Komisi III MPK', 'Komisi III', false],

            // Komisi IV
            ['Ni Putu Anggi Damayanti',                'Ketua Komisi IV MPK',       'Komisi IV', false],
            ['Ni Kadek Risna Anindya',                 'Wakil Ketua Komisi IV MPK', 'Komisi IV', false],
            ['Anak Agung Gede Bama Krisnanda',         'Anggota Komisi IV MPK',     'Komisi IV', false],

            // Komisi V
            ['Putu Eka Chandrika Dharma Wijayanti S.', 'Ketua Komisi V MPK',       'Komisi V', false],
            ['I Komang Agus Himawan',                  'Wakil Ketua Komisi V MPK', 'Komisi V', false],
            ['Putu Tiya Ambalika Dewi',                'Anggota Komisi V MPK',     'Komisi V', false],
        ];

        $mpkSynced = $this->syncStudentMembers($mpk, $mpkMembers, $actorId, $now);

        WebDosmanSyncNotifier::trigger();

        $this->command?->info("Selesai sinkron SK OSIS/MPK 2026/2027: Pembina={$pembinaSynced}, OSIS={$osisSynced}, MPK={$mpkSynced}");
    }

    private function ensureUnit(string $name, string $description): Extracurricular
    {
        $unit = Extracurricular::whereRaw('LOWER(TRIM(name)) = ?', [strtolower($name)])->first();
        if ($unit) {
            $unit->update([
                'unit_type' => 'organisasi',
                'is_active' => true,
            ]);
            return $unit;
        }

        return Extracurricular::create([
            'name'        => $name,
            'unit_type'   => 'organisasi',
            'description' => $description,
            'max_members' => 100,
            'is_active'   => true,
        ]);
    }

    private function findTeacher(string $nip, string $name): ?User
    {
        $cleanNip = preg_replace('/\s+/', '', $nip);
        $user = User::whereRaw("REPLACE(IFNULL(nip, ''), ' ', '') = ?", [$cleanNip])->first();
        if ($user) {
            return $user;
        }

        $baseName = trim(explode(',', $name)[0]);
        $baseName = trim(str_replace('Drs. ', '', $baseName));

        return User::whereIn('role', ['guru', 'admin'])
            ->where('name', 'like', "%{$baseName}%")
            ->first();
    }

    private function findStudent(string $name): ?User
    {
        $exact = User::whereIn('role', ['siswa', 'pengelola'])
            ->whereRaw('LOWER(TRIM(name)) = ?', [strtolower(trim($name))])
            ->first();
        if ($exact) {
            return $exact;
        }

        $aliases = [
            'Ni Putu Oktavia Prajena Paramita Indriani' => 'NI PUTU OKTAVIA PRADJNA PARAMITA INDRIANI',
            'Ni Kadek Risna Anindya'                    => 'NI KADEK RISNA ANINDIYA',
            'Ida I Dewa Ayu Ariwardhani Sthira Putri'   => 'IDA IDEWA AYU ARIWARDHANI STHIRA PUTRI',
            'Komang Therta Orysa Vini A.'               => 'Komang Therta Orysa Vini.A.',
            'Kadek Lucky Cahya Paramartha S.'           => 'Kadek Lucky Cahya Paramartha. S.',
            'Putu Eka Chandrika Dharma Wijayanti S.'    => 'Putu Eka Chandrika Dharma Wijayanti',
        ];

        if (isset($aliases[$name])) {
            $aliased = User::whereIn('role', ['siswa', 'pengelola'])
                ->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($aliases[$name])])
                ->first();
            if ($aliased) {
                return $aliased;
            }
        }

        $clean = rtrim($name, '.');
        $parts = array_values(array_filter(preg_split('/\s+/', $clean), fn ($p) => strlen($p) > 2));
        $query = User::whereIn('role', ['siswa', 'pengelola']);
        foreach (array_slice($parts, 0, 3) as $part) {
            $query->where('name', 'like', "%{$part}%");
        }

        return $query->first();
    }

    private function syncStudentMembers(Extracurricular $unit, array $rows, ?int $actorId, $now): int
    {
        $hasPivotTable = Schema::hasTable('extracurricular_students');
        $count = 0;

        foreach ($rows as [$studentName, $position, $division, $isKetua]) {
            $student = $this->findStudent($studentName);
            if (! $student) {
                $this->command?->warn("Siswa tidak ditemukan ({$unit->name}): {$studentName}");
                continue;
            }

            $role = $isKetua ? 'ketua' : 'member';
            $canManage = $isKetua;

            ExtracurricularMember::updateOrCreate(
                [
                    'extracurricular_id' => $unit->id,
                    'user_id'            => $student->id,
                ],
                [
                    'role'               => $role,
                    'position'           => $position,
                    'division'           => $division,
                    'period'             => self::PERIOD,
                    'sk_number'          => self::SK_NUMBER,
                    'status'             => 'active',
                    'approved_by'        => $actorId,
                    'approved_at'        => $now,
                    'can_manage_content' => $canManage,
                    'content_managed_by' => $canManage ? $actorId : null,
                    'content_managed_at' => $canManage ? $now : null,
                ]
            );

            if ($hasPivotTable) {
                DB::table('extracurricular_students')->updateOrInsert(
                    [
                        'extracurricular_id' => $unit->id,
                        'student_id'         => $student->id,
                    ],
                    [
                        'role'               => $isKetua ? 'ketua' : 'anggota',
                        'position'           => $position,
                        'division'           => $division,
                        'period'             => self::PERIOD,
                        'sk_number'          => self::SK_NUMBER,
                        'can_manage_content' => $canManage,
                        'content_managed_by' => $canManage ? $actorId : null,
                        'content_managed_at' => $canManage ? $now : null,
                        'updated_at'         => $now,
                        'created_at'         => $now,
                    ]
                );
            }

            $count++;
        }

        return $count;
    }
}
