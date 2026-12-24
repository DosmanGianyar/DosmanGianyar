<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\StudentAchievement;
use Illuminate\Support\Carbon;

class AchievementNarrativeService
{
    public static function generateForWeb(StudentAchievement $record): string
    {
        $record->loadMissing([
            'student.schoolClass',
            'pembina',
            'extracurricular.teachers',
            'extracurricular.pembina',
        ]);

        $teamMembers = $record->isBeregu() ? $record->team_members : collect([$record]);
        $studentLabels = [];
        foreach ($teamMembers as $member) {
            $name = trim((string) ($member->student?->name ?? ''));
            if ($name === '') {
                continue;
            }
            $cls = trim((string) ($member->student?->schoolClass?->name ?? ''));
            $studentLabels[] = $cls !== '' ? "{$name} ({$cls})" : $name;
        }

        if (empty($studentLabels)) {
            $studentText = 'Peserta didik SMAN 1 Gianyar';
        } elseif (count($studentLabels) === 1) {
            $studentText = $studentLabels[0];
        } elseif (count($studentLabels) === 2) {
            $studentText = $studentLabels[0] . ' dan ' . $studentLabels[1];
        } else {
            $last = array_pop($studentLabels);
            $studentText = implode(', ', $studentLabels) . ', dan ' . $last;
        }

        $eventName = trim((string) ($record->event_name ?: $record->title));
        $rank = trim((string) ($record->rank ?? ''));
        $level = $record->levelLabel();
        $levelPhrase = $level !== '—' ? " tingkat {$level}" : '';
        $organizer = trim((string) ($record->organizer ?? ''));
        $organizerPhrase = $organizer !== '' ? " yang diselenggarakan oleh {$organizer}" : '';
        $datePhrase = '';
        if ($record->achievement_date) {
            try {
                $datePhrase = ' pada ' . Carbon::parse($record->achievement_date)->translatedFormat('d F Y');
            } catch (\Throwable) {
                $datePhrase = '';
            }
        }

        $branch = trim((string) ($record->story_branch ?? ''));
        $scale = trim((string) ($record->story_scale ?? ''));

        if ($record->isParticipation()) {
            $p1 = "{$studentText} telah berpartisipasi aktif mewakili SMA Negeri 1 Gianyar dalam ajang {$eventName}{$levelPhrase}{$organizerPhrase}{$datePhrase}.";
        } elseif ($rank !== '') {
            $p1 = "{$studentText} berhasil meraih prestasi membanggakan sebagai {$rank} pada ajang {$eventName}{$levelPhrase}{$organizerPhrase}{$datePhrase}.";
        } else {
            $p1 = "{$studentText} berhasil menorehkan prestasi membanggakan pada ajang {$eventName}{$levelPhrase}{$organizerPhrase}{$datePhrase}.";
        }

        if ($branch !== '') {
            $p1 .= " Capaian ini diraih pada bidang/cabang {$branch}.";
        }
        if ($scale !== '') {
            $p1 .= " Kompetisi ini melibatkan {$scale}.";
        }

        $pembina = $record->pembinaName();
        $extra = $record->extracurricularName();
        $supportParts = [];
        if ($pembina !== '—') {
            $supportParts[] = "bimbingan {$pembina}";
        }
        if ($extra !== '—') {
            $supportParts[] = "wadah ekstrakurikuler {$extra}";
        }

        $p2 = count($supportParts) > 0
            ? 'Keberhasilan ini merupakan hasil kerja keras siswa serta ' . implode(' melalui ', $supportParts) . '.'
            : 'Keberhasilan ini menjadi bukti semangat belajar dan daya saing peserta didik SMA Negeri 1 Gianyar.';

        $quote = trim((string) ($record->story_quote ?? ''));
        if ($quote !== '') {
            $cleanQuote = trim($quote, "\"'“”");
            $p2 .= " \"{$cleanQuote}\"";
        }

        return trim($p1 . "\n\n" . $p2);
    }

    /**
     * @return array{
     *   eligible_basic: bool,
     *   reason: ?string,
     *   items: array<string, array{label: string, ok: bool, detail: string}>,
     *   score: int,
     *   total: int,
     *   summary: string
     * }
     */
    public static function curationChecklist(StudentAchievement $record): array
    {
        $eligibleBasic = true;
        $reason = null;

        if ($record->isParticipation()) {
            $eligibleBasic = false;
            $reason = 'Status Partisipasi (bukan juara) — masuk rekap 1 Siswa 1 Kompetisi';
        } elseif ($record->level === 'sekolah') {
            $eligibleBasic = false;
            $reason = 'Tingkat Sekolah (minimal Kab/Kota untuk Kurasi Puspresnas)';
        }

        $hasCert = filled($record->certificate) && ! $record->certificate_pending;
        $hasPhoto = count($record->activityPhotoPaths()) > 0;
        $hasLinkOrSk = filled($record->event_url)
            || filled($record->doc_standard_file)
            || filled($record->doc_standard_url)
            || filled($record->reward_recap_file)
            || filled($record->achievementEvent?->event_url)
            || filled($record->achievementEvent?->juknis_file);
        $hasLetter = filled($record->assignment_letter);

        $items = [
            'piagam' => [
                'label'  => 'Piagam',
                'ok'     => $hasCert,
                'detail' => $hasCert
                    ? 'Piagam sudah diunggah'
                    : ($record->certificate_pending ? 'Menunggu susulan piagam' : 'Piagam belum diunggah'),
            ],
            'foto' => [
                'label'  => 'Foto',
                'ok'     => $hasPhoto,
                'detail' => $hasPhoto
                    ? count($record->activityPhotoPaths()) . ' foto tersedia'
                    : 'Belum ada foto kegiatan',
            ],
            'link_atau_sk' => [
                'label'  => 'Link/SK',
                'ok'     => $hasLinkOrSk,
                'detail' => $hasLinkOrSk
                    ? 'Tautan / SK / Juknis tersedia'
                    : 'Belum ada link resmi / SK pemenang / Juknis',
            ],
            'surat_tugas' => [
                'label'  => 'S. Tugas',
                'ok'     => $hasLetter,
                'detail' => $hasLetter
                    ? 'Surat tugas tersedia'
                    : 'Diunggah oleh Admin / TU / Pembina',
            ],
        ];

        $score = collect($items)->where('ok', true)->count();

        return [
            'eligible_basic' => $eligibleBasic,
            'reason'         => $reason,
            'items'          => $items,
            'score'          => $score,
            'total'          => 4,
            'summary'        => "{$score}/4",
        ];
    }

    public static function normalizeWhatsappNumber(?string $phone): ?string
    {
        if (blank($phone)) {
            return null;
        }
        $clean = preg_replace('/[^0-9]/', '', (string) $phone);
        if (! $clean) {
            return null;
        }
        if (str_starts_with($clean, '0')) {
            $clean = '62' . substr($clean, 1);
        } elseif (str_starts_with($clean, '8')) {
            $clean = '62' . $clean;
        }
        if (strlen($clean) < 10 || strlen($clean) > 15) {
            return null;
        }

        return $clean;
    }

    public static function buildWhatsappUrl(?string $phone, ?string $message = null): ?string
    {
        $clean = static::normalizeWhatsappNumber($phone);
        if (! $clean) {
            return null;
        }
        $url = "https://wa.me/{$clean}";
        if (filled($message)) {
            $url .= '?text=' . rawurlencode(trim((string) $message));
        }

        return $url;
    }

    /**
     * @return array<string, array{label: string, body: string}>
     */
    public static function quickMessageTemplates(StudentAchievement $record): array
    {
        $record->loadMissing('student');
        $name = $record->student?->name ?? 'Siswa';
        $title = $record->title ?: ($record->event_name ?: 'lomba yang dilaporkan');

        return [
            'lengkapi_piagam' => [
                'label' => '📄 Minta unggah piagam/sertifikat susulan',
                'body'  => "Halo {$name}, terkait laporan prestasi \"{$title}\" di aplikasi SIMAK DOSMAN, mohon segera melengkapi scan/foto Piagam/Sertifikat yang jelas melalui menu Lengkapi Berkas di aplikasi agar proses verifikasi dapat diselesaikan. Terima kasih.",
            ],
            'piagam_buram' => [
                'label' => '🔍 Minta foto/scan ulang piagam (buram/terpotong)',
                'body'  => "Halo {$name}, piagam yang diunggah pada laporan \"{$title}\" terlihat kurang jelas/terpotong. Mohon unggah ulang hasil scan/foto piagam yang terang, utuh, dan nama terlihat jelas melalui menu Lengkapi Berkas di aplikasi SIMAK DOSMAN. Terima kasih.",
            ],
            'lengkapi_foto' => [
                'label' => '📷 Minta tambahan foto kegiatan/penyerahan piala',
                'body'  => "Halo {$name}, untuk dokumentasi dan publikasi di Website SMAN 1 Gianyar terkait prestasi \"{$title}\", mohon tambahkan foto penyerahan piala/sertifikat atau foto kegiatan lomba yang jelas melalui aplikasi SIMAK DOSMAN. Terima kasih.",
            ],
            'lengkapi_link' => [
                'label' => '🔗 Minta link pengumuman resmi / juknis (Kurasi)',
                'body'  => "Halo {$name}, untuk keperluan pengajuan Kurasi Puspresnas/SIMT atas prestasi \"{$title}\", mohon kirimkan tautan (link) pengumuman pemenang resmi, akun media sosial penyelenggara, atau juknis lomba melalui menu Lengkapi Berkas di SIMAK DOSMAN. Terima kasih.",
            ],
            'lengkapi_cerita' => [
                'label' => '✍️ Minta cerita singkat untuk Website Sekolah',
                'body'  => "Halo {$name}, prestasi \"{$title}\" akan ditayangkan di Website SMAN 1 Gianyar. Mohon lengkapi cabang lomba, perkiraan jumlah peserta, serta kesan singkat 1–2 kalimat di aplikasi SIMAK DOSMAN. Terima kasih.",
            ],
            'custom' => [
                'label' => '💬 Pesan khusus (ketik manual)',
                'body'  => "Halo {$name}, terkait laporan prestasi \"{$title}\" di SIMAK DOSMAN, ",
            ],
        ];
    }

    /**
     * @return array{affected: int, student_ids: array<int, int>, wa_url: ?string, phone: ?string}
     */
    public static function sendQuickMessage(
        StudentAchievement $record,
        string $message,
        bool $sendPush = true,
        bool $markRevision = false,
        ?int $actorId = null
    ): array {
        $cleanMessage = trim($message);
        $query = ($record->isBeregu() && filled($record->team_code))
            ? StudentAchievement::where('team_code', $record->team_code)
            : StudentAchievement::where('id', $record->id);

        $rows = (clone $query)->get(['id', 'student_id']);
        $studentIds = $rows->pluck('student_id')->filter()->unique()->values()->all();

        $updatePayload = [
            'last_reminded_at'   => now(),
            'last_reminded_note' => $cleanMessage,
        ];

        if ($markRevision) {
            $updatePayload['status'] = 'pending';
            $updatePayload['curation_status'] = 'revision';
            $updatePayload['curation_note'] = $cleanMessage;
            $updatePayload['verified_by'] = $actorId;
            $updatePayload['verified_at'] = now();
        }

        $affected = $query->update($updatePayload);

        if ($sendPush && ! empty($studentIds)) {
            $notifTitle = $markRevision
                ? 'Perlu Lengkapi Berkas Prestasi'
                : 'Pesan Admin Prestasi SIMAK';
            NotificationService::sendToMany(
                $studentIds,
                $notifTitle,
                $cleanMessage,
                'warning',
                '/siswa/prestasi'
            );
        }

        $record->loadMissing('student.schoolClass');
        ActivityLog::record('achievement_quick_message', $record, [
            'channel'       => 'admin',
            'student_id'    => $record->student_id,
            'student_name'  => $record->student?->name,
            'class_name'    => $record->student?->schoolClass?->name,
            'title'         => $record->title,
            'affected'      => $affected,
            'send_push'     => $sendPush,
            'mark_revision' => $markRevision,
            'summary'       => "Mengirim pesan cepat ke {$record->student?->name} ({$affected} siswa) untuk \"{$record->title}\"",
        ]);

        $phone = $record->effectivePhone();
        $waUrl = static::buildWhatsappUrl($phone, $cleanMessage);

        return [
            'affected'    => $affected,
            'student_ids' => $studentIds,
            'wa_url'      => $waUrl,
            'phone'       => $phone,
        ];
    }
}
