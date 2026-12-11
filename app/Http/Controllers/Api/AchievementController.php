<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AchievementCategory;
use App\Models\Extracurricular;
use App\Models\StudentAchievement;
use App\Models\User;
use App\Services\AchievementPembinaMatcher;
use App\Services\ImageService;
use App\Services\StudentDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AchievementController extends Controller
{
    public function searchStudents(Request $request): JsonResponse
    {
        $q = trim($request->get('q', ''));
        $query = User::whereIn('role', ['siswa', 'pengelola'])
            ->where('id', '!=', Auth::id())
            ->with('schoolClass');

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('name', 'like', "%{$q}%")
                    ->orWhere('nisn', 'like', "%{$q}%")
                    ->orWhereHas('schoolClass', fn ($c) => $c->where('name', 'like', "%{$q}%"));
            });
        }

        $students = $query->orderBy('name')->limit(30)->get(['id', 'name', 'nisn', 'class_id']);

        return response()->json([
            'students' => $students->map(fn ($s) => [
                'id'         => $s->id,
                'name'       => $s->name,
                'nisn'       => $s->nisn,
                'class_name' => $s->schoolClass?->name ?? '—',
            ]),
        ]);
    }

    public function categories(): JsonResponse
    {
        $cats = AchievementCategory::orderBy('name')->get(['id', 'name']);

        return response()->json([
            'categories'       => $cats,
            'pembinas'         => $this->getPembinaOptions(),
            'extracurriculars' => $this->getExtracurricularOptions(),
        ]);
    }

    public function index(): JsonResponse
    {
        /** @var \App\Models\User $siswa */
        $siswa = Auth::user();

        $payload = StudentDataService::achievements($siswa);
        $payload['pembinas']         = $this->getPembinaOptions();
        $payload['extracurriculars'] = $this->getExtracurricularOptions();

        return response()->json($payload);
    }

    protected function getPembinaOptions(): array
    {
        return User::where('role', 'guru')
            ->with('extracurricularsAsTeacher')
            ->orderBy('name')
            ->get(['id', 'name', 'nip', 'subject'])
            ->map(function (User $guru) {
                $extras = $guru->extracurricularsAsTeacher?->pluck('name')->implode(', ');
                return [
                    'id'                   => $guru->id,
                    'name'                 => $guru->name,
                    'nip'                  => $guru->nip,
                    'subject'              => $guru->subject,
                    'extracurricular_name' => $extras ?: null,
                    'label'                => $guru->name . ($extras ? " — Pembina {$extras}" : ($guru->subject ? " ({$guru->subject})" : '')),
                ];
            })
            ->values()
            ->toArray();
    }

    protected function getExtracurricularOptions(): array
    {
        return Extracurricular::with(['pembina', 'teachers'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(function (Extracurricular $e) {
                return [
                    'id'            => $e->id,
                    'name'          => $e->name,
                    'pembina_id'    => $e->pembina_id ?: $e->teachers->first()?->id,
                    'pembina_names' => $e->pembina_names !== '—' ? $e->pembina_names : null,
                ];
            })
            ->values()
            ->toArray();
    }

    public function store(Request $request): JsonResponse
    {
        $rules = [
            'is_curation'        => 'nullable|boolean',
            'title'              => 'required|string|max:200',
            'event_name'         => 'nullable|string|max:200',
            'organizer'          => 'nullable|string|max:200',
            'category_id'        => 'required|exists:achievement_categories,id',
            'extracurricular_id' => 'nullable|exists:extracurriculars,id',
            'pembina_id'         => 'required|exists:users,id',
            'field_category'     => 'nullable|string|in:sains_riset,olahraga,seni_budaya,bahasa_debat,keagamaan,akademik,lainnya',
            'level'              => 'required|in:sekolah,kabupaten,provinsi,nasional,internasional',
            'rank'               => 'nullable|string|max:50',
            'participation_type' => 'nullable|in:individu,beregu',
            'team_member_ids'    => 'nullable|array',
            'team_member_ids.*'  => 'exists:users,id',
            'achievement_date'   => 'required|date|before_or_equal:today',
            'description'        => 'nullable|string|max:1000',
            'event_url'          => 'nullable|string|max:500',
            'photo'                       => 'required_without:photos|nullable|image|max:10240',
            'photos'                      => 'required_without:photo|nullable|array|max:5',
            'photos.*'                    => 'image|max:10240',
            'certificate'                 => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'assignment_letter'           => 'nullable|file|mimes:jpeg,png,jpg,pdf|max:10240',

            // Berkas pendukung / kurasi (opsional)
            'doc_standard_checklist'      => 'nullable|array',
            'doc_standard_checklist.*'    => 'string',
            'doc_standard_file'           => 'nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240',
            'doc_standard_url'            => 'nullable|string|max:500',

            'selection_level'             => 'nullable|in:3_tingkat,2_tingkat,1_tingkat',
            'selection_level_file'        => 'nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240',
            'selection_level_url'         => 'nullable|url|max:500',

            'frequency_consistency'       => 'nullable|in:berturut_gt3,berturut_3,berturut_2,tidak_berturut',
            'frequency_consistency_file'  => 'nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png,zip|max:20480',
            'frequency_consistency_url'   => 'nullable|url|max:500',

            'infrastructure_type'         => 'nullable|in:utama_pendukung,utama,pendukung',
            'infrastructure_file'         => 'nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240',

            'reward_types'                => 'nullable|array',
            'reward_types.*'              => 'string',
            'reward_certificate_file'     => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'reward_photo_file'           => 'nullable|file|mimes:jpg,jpeg,png|max:10240',
            'reward_recap_file'           => 'nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240',
        ];

        $data = $request->validate($rules, [
            'title.required'                   => 'Judul prestasi wajib diisi.',
            'category_id.required'             => 'Kategori lomba wajib dipilih.',
            'category_id.exists'               => 'Kategori lomba yang dipilih tidak valid.',
            'pembina_id.required'              => 'Wajib memilih nama guru pembina pada ajuan prestasi. Jika pilihan guru pembina belum muncul, silakan perbarui aplikasi SIMAK DOSMAN di Play Store.',
            'pembina_id.exists'                => 'Guru pembina yang dipilih tidak valid.',
            'level.required'                   => 'Tingkat prestasi wajib dipilih.',
            'achievement_date.required'        => 'Tanggal lomba wajib diisi.',
            'achievement_date.before_or_equal' => 'Tanggal lomba tidak boleh melebihi hari ini.',
            'photo.required'                   => 'Foto kegiatan / penyerahan piala wajib diunggah.',
            'photo.required_without'           => 'Minimal 1 foto kegiatan / penyerahan piala wajib diunggah.',
            'photo.image'                      => 'Foto kegiatan harus berupa gambar (JPG/PNG).',
            'photo.max'                        => 'Ukuran foto kegiatan maksimal 10 MB.',
            'photos.required_without'          => 'Minimal 1 foto kegiatan / penyerahan piala wajib diunggah.',
            'photos.max'                       => 'Maksimal 5 foto kegiatan untuk setiap prestasi.',
            'photos.*.image'                   => 'Semua foto kegiatan harus berupa gambar (JPG/PNG).',
            'photos.*.max'                     => 'Ukuran setiap foto kegiatan maksimal 10 MB.',
            'certificate.mimes'                => 'Sertifikat / piagam harus berformat PDF, JPG, atau PNG.',
            'certificate.max'                  => 'Ukuran file sertifikat maksimal 10 MB.',
            'assignment_letter.mimes'          => 'Surat tugas harus berformat PDF, JPG, atau PNG.',
            'assignment_letter.max'            => 'Ukuran file surat tugas maksimal 10 MB.',
            'doc_standard_file.mimes'          => 'Dokumen juknis/SK rekap harus berformat PDF, DOC, DOCX, JPG, atau PNG.',
            'doc_standard_file.max'            => 'Ukuran dokumen juknis/SK rekap maksimal 10 MB.',
        ]);

        /** @var \App\Models\User $siswa */
        $siswa = Auth::user();

        $teamMemberIds = $data['team_member_ids'] ?? [];
        unset($data['team_member_ids']);

        $data['student_id']      = $siswa->id;
        $data['status']          = 'pending';
        $data['curation_status'] = 'pending';
        $data['is_curation']    = false; // Ditentukan oleh Admin/Tim Kurasi Sekolah saat verifikasi

        if (empty($data['extracurricular_id'])) {
            $matched = AchievementPembinaMatcher::matchForAchievement(
                title: $data['title'] ?? null,
                eventName: $data['event_name'] ?? null,
                description: $data['description'] ?? null,
                fieldCategory: $data['field_category'] ?? null,
                studentId: $siswa->id,
                existingExtracurricularId: null,
                existingPembinaId: (int) $data['pembina_id']
            );
            $data['extracurricular_id'] = $matched['extracurricular_id'];
        }

        if (($data['participation_type'] ?? 'individu') === 'beregu') {
            $data['team_code'] = 'TEAM-' . strtoupper(\Illuminate\Support\Str::random(8)) . '-' . time();
        }

        $uploadedPhotoFiles = [];
        if ($request->hasFile('photos')) {
            $rawFiles = $request->file('photos');
            $uploadedPhotoFiles = is_array($rawFiles) ? array_slice($rawFiles, 0, 5) : [$rawFiles];
        } elseif ($request->hasFile('photo')) {
            $uploadedPhotoFiles = [$request->file('photo')];
        }

        $storedPhotos = [];
        foreach ($uploadedPhotoFiles as $imgFile) {
            if ($imgFile && $imgFile->isValid()) {
                $storedPhotos[] = ImageService::store(
                    $imgFile,
                    'achievements/photos/' . $siswa->id,
                    1280,
                    80
                );
            }
        }
        $data['photos'] = array_values(array_slice($storedPhotos, 0, 5));
        $data['photo']  = $data['photos'][0] ?? null;

        if ($request->hasFile('certificate')) {
            $data['certificate'] = $request->file('certificate')->store('achievements/certificates/' . $siswa->id, 'public');
        }

        if ($request->hasFile('assignment_letter')) {
            $file = $request->file('assignment_letter');
            if (in_array(strtolower($file->getClientOriginalExtension()), ['jpg', 'jpeg', 'png'])) {
                $data['assignment_letter'] = ImageService::store($file, 'achievements/letters/' . $siswa->id, 1600, 85);
            } else {
                $data['assignment_letter'] = $file->store('achievements/letters/' . $siswa->id, 'public');
            }
        }

        // Simpan berkas kurasi pendukung jika ada
        $curationFileFields = [
            'doc_standard_file'          => 'curations/doc_standards/' . $siswa->id,
            'selection_level_file'       => 'curations/selection_levels/' . $siswa->id,
            'frequency_consistency_file' => 'curations/frequencies/' . $siswa->id,
            'infrastructure_file'        => 'curations/infrastructures/' . $siswa->id,
            'reward_certificate_file'    => 'curations/rewards/certificates/' . $siswa->id,
            'reward_photo_file'          => 'curations/rewards/photos/' . $siswa->id,
            'reward_recap_file'          => 'curations/rewards/recaps/' . $siswa->id,
        ];

        foreach ($curationFileFields as $field => $path) {
            if ($request->hasFile($field)) {
                $file = $request->file($field);
                if (in_array(strtolower($file->getClientOriginalExtension()), ['jpg', 'jpeg', 'png'])) {
                    $data[$field] = ImageService::store($file, $path, 1600, 85);
                } else {
                    $data[$field] = $file->store($path, 'public');
                }
            }
        }

        $achievement = StudentAchievement::create($data);
        $achievement->load(['category', 'pembina', 'extracurricular.teachers', 'extracurricular.pembina']);

        if (($data['participation_type'] ?? 'individu') === 'beregu' && ! empty($teamMemberIds)) {
            foreach ($teamMemberIds as $memberId) {
                if ((int) $memberId === (int) $siswa->id) {
                    continue;
                }
                $memberData = $data;
                $memberData['student_id'] = $memberId;
                StudentAchievement::create($memberData);
            }
        }

        return response()->json([
            'message'     => 'Laporan prestasi & berkas berhasil dikirim! Admin akan meninjau dan menentukan status kurasi prestasi Anda.',
            'achievement' => StudentDataService::formatAchievement($achievement),
        ], 201);
    }
}
