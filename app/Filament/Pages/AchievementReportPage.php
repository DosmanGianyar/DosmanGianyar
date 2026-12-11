<?php

namespace App\Filament\Pages;

use App\Filament\Resources\StudentAchievementResource;
use App\Filament\Resources\UserResource;
use App\Filament\Support\AdminAccess;
use App\Filament\Widgets\AchievementStatsOverview;
use App\Models\Extracurricular;
use App\Models\SchoolClass;
use App\Models\StudentAchievement;
use App\Models\User;
use App\Services\AchievementPembinaMatcher;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class AchievementReportPage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon  = 'heroicon-o-trophy';
    protected static string|\UnitEnum|null   $navigationGroup = 'Prestasi & Ekstrakurikuler';
    protected static ?string                 $navigationLabel = 'Rekap & Laporan Prestasi';
    protected static ?string                 $title           = 'Rekapitulasi & Detail Prestasi Disetujui';

    public function getMaxContentWidth(): Width | string | null
    {
        return Width::Full;
    }
    protected static ?string                 $slug            = 'achievement-report';
    protected static ?int                    $navigationSort  = 2;

    protected string $view = 'filament.pages.achievement-report';

    public static function canAccess(): bool
    {
        return AdminAccess::can('Prestasi & Ekskul');
    }

    protected function getHeaderWidgets(): array
    {
        return [
            AchievementStatsOverview::class,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('auto_sync_pembina')
                ->label('Sinkronkan Otomatis Pembina & Ekstra')
                ->icon('heroicon-o-sparkles')
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading('Sinkronkan Otomatis Pembina Ekstra & Lomba')
                ->modalDescription('Sistem akan mencocokkan prestasi siswa yang belum memiliki Ekstrakurikuler atau Guru Pembina ke ekstrakurikuler yang paling mendekati beserta guru pembinanya.')
                ->action(function (): void {
                    $count = AchievementPembinaMatcher::syncAllAchievements();
                    Notification::make()
                        ->title("Sinkronisasi selesai ({$count} data prestasi dikaitkan dengan Pembina Ekstra)")
                        ->success()
                        ->send();
                }),

            Action::make('export_pdf')
                ->label('Cetak PDF Laporan')
                ->icon('heroicon-o-printer')
                ->color('danger')
                ->url(fn (): string => route('admin.achievement-report.pdf', [
                    'curation_status'    => $this->tableFilters['curation_status']['value'] ?? null,
                    'participation_type' => $this->tableFilters['participation_type']['value'] ?? null,
                    'level'              => $this->tableFilters['level']['value'] ?? null,
                    'field_category'     => $this->tableFilters['field_category']['value'] ?? null,
                    'extracurricular_id' => $this->tableFilters['extracurricular_id']['value'] ?? null,
                    'pembina_id'         => $this->tableFilters['pembina_id']['value'] ?? null,
                    'class_id'           => $this->tableFilters['class_id']['value'] ?? null,
                    'year'               => $this->tableFilters['year']['value'] ?? null,
                    'month'              => $this->tableFilters['month']['value'] ?? null,
                    'from'               => $this->tableFilters['date_range']['from'] ?? null,
                    'until'              => $this->tableFilters['date_range']['until'] ?? null,
                ]))
                ->openUrlInNewTab(),

            Action::make('export_excel')
                ->label('Export CSV / Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->url(fn (): string => route('admin.achievement-report.excel', [
                    'curation_status'    => $this->tableFilters['curation_status']['value'] ?? null,
                    'participation_type' => $this->tableFilters['participation_type']['value'] ?? null,
                    'level'              => $this->tableFilters['level']['value'] ?? null,
                    'field_category'     => $this->tableFilters['field_category']['value'] ?? null,
                    'extracurricular_id' => $this->tableFilters['extracurricular_id']['value'] ?? null,
                    'pembina_id'         => $this->tableFilters['pembina_id']['value'] ?? null,
                    'class_id'           => $this->tableFilters['class_id']['value'] ?? null,
                    'year'               => $this->tableFilters['year']['value'] ?? null,
                    'month'              => $this->tableFilters['month']['value'] ?? null,
                    'from'               => $this->tableFilters['date_range']['from'] ?? null,
                    'until'              => $this->tableFilters['date_range']['until'] ?? null,
                ]))
                ->openUrlInNewTab(),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(function (): Builder {
                $representativeIds = StudentAchievement::query()
                    ->where(function ($q) {
                        $q->where('status', 'approved')
                          ->orWhereIn('curation_status', ['curated', 'not_curatable']);
                    })
                    ->orderBy('id')
                    ->get(['id', 'student_id', 'team_code', 'title', 'achievement_date', 'rank', 'level', 'participation_type'])
                    ->groupBy(fn (StudentAchievement $item) => $item->competitionGroupKey())
                    ->map(fn ($group) => $group->first()->id)
                    ->values()
                    ->all();

                return StudentAchievement::query()
                    ->whereIn('id', $representativeIds ?: [0])
                    ->with(['student.schoolClass', 'pembina', 'extracurricular.teachers', 'extracurricular.pembina']);
            })
            ->defaultPaginationPageOption(50)
            ->paginationPageOptions([25, 50, 100, 'all'])
            ->columns([
                TextColumn::make('row_num')
                    ->label('No')
                    ->rowIndex()
                    ->alignCenter()
                    ->extraCellAttributes(['style' => 'vertical-align: top;'])
                    ->width('40px'),

                TextColumn::make('photo')
                    ->label('Foto Kegiatan')
                    ->html()
                    ->extraCellAttributes(['style' => 'vertical-align: top;'])
                    ->state(function (StudentAchievement $record): array {
                        $urls = $record->activityPhotoUrls();
                        if (empty($urls)) {
                            foreach ($record->team_members as $m) {
                                $mUrls = $m->activityPhotoUrls();
                                if (! empty($mUrls)) {
                                    $urls = $mUrls;
                                    break;
                                }
                            }
                        }
                        return $urls;
                    })
                    ->formatStateUsing(function ($state): string {
                        $urls = is_array($state) ? $state : (filled($state) ? [$state] : []);
                        if (empty($urls)) {
                            return '<span style="display:inline-flex;align-items:center;justify-content:center;width:72px;height:54px;border-radius:8px;border:1px dashed #cbd5e1;background:#f8fafc;color:#94a3b8;font-size:0.68rem;font-weight:600;">Tanpa Foto</span>';
                        }
                        $url = e($urls[0]);
                        $extraCount = count($urls) - 1;
                        $badge = $extraCount > 0
                            ? '<span style="position:absolute;right:4px;bottom:4px;background:rgba(15,23,42,0.82);color:#fff;font-size:0.64rem;font-weight:700;padding:1px 5px;border-radius:6px;">+' . $extraCount . '</span>'
                            : '';
                        return '<div style="position:relative;width:72px;height:54px;cursor:zoom-in;">'
                            . '<img src="' . $url . '" alt="Foto Kegiatan" loading="lazy" style="width:72px;height:54px;object-fit:cover;border-radius:8px;border:1px solid #cbd5e1;background:#f8fafc;display:block;" />'
                            . $badge
                            . '</div>';
                    })
                    ->tooltip('Klik untuk melihat seluruh foto kegiatan')
                    ->action(
                        Action::make('preview_activity_photo')
                            ->modalHeading(fn (StudentAchievement $record): string => 'Foto Kegiatan — ' . $record->title)
                            ->modalSubmitAction(false)
                            ->modalCancelActionLabel('Tutup')
                            ->modalWidth('4xl')
                            ->modalContent(function (StudentAchievement $record): HtmlString {
                                $urls = $record->activityPhotoUrls();
                                if (empty($urls)) {
                                    foreach ($record->team_members as $m) {
                                        $mUrls = $m->activityPhotoUrls();
                                        if (! empty($mUrls)) {
                                            $urls = $mUrls;
                                            break;
                                        }
                                    }
                                }
                                if (empty($urls)) {
                                    return new HtmlString('<div style="padding:2rem;text-align:center;color:#64748b;">Siswa belum mengunggah foto kegiatan.</div>');
                                }
                                $cards = collect($urls)->values()->map(function (string $rawUrl, int $idx): string {
                                    $url = e($rawUrl);
                                    $num = $idx + 1;
                                    return '<div style="display:flex;flex-direction:column;align-items:center;gap:8px;padding:10px;border-radius:12px;border:1px solid #e2e8f0;background:#f8fafc;">'
                                        . '<div style="font-size:0.74rem;font-weight:700;color:#334155;">Foto ' . $num . ($idx === 0 ? ' (Utama)' : '') . '</div>'
                                        . '<img src="' . $url . '" alt="Foto Kegiatan ' . $num . '" style="max-height:55vh;width:100%;border-radius:10px;border:1px solid #e2e8f0;object-fit:contain;background:#fff;" />'
                                        . '<a href="' . $url . '" target="_blank" rel="noopener" style="font-size:0.75rem;font-weight:600;color:#0369a1;text-decoration:underline;">Buka Ukuran Penuh ↗</a>'
                                        . '</div>';
                                })->implode('');

                                $cols = count($urls) === 1 ? '1fr' : 'repeat(auto-fit, minmax(260px, 1fr))';
                                return new HtmlString(
                                    '<div style="display:grid;grid-template-columns:' . $cols . ';gap:14px;">' . $cards . '</div>'
                                );
                            })
                    ),

                TextColumn::make('title')
                    ->label('Nama Lomba')
                    ->searchable()
                    ->weight('bold')
                    ->wrap()
                    ->extraCellAttributes(['style' => 'vertical-align: top;'])
                    ->description(function (StudentAchievement $record): ?string {
                        $desc = [];
                        if ($record->event_name && mb_strtolower(trim($record->event_name)) !== mb_strtolower(trim($record->title))) {
                            $desc[] = 'Ajang: ' . $record->event_name;
                        }
                        if ($record->organizer) {
                            $desc[] = 'Penyelenggara: ' . $record->organizer;
                        }
                        if ($record->achievement_code) {
                            $desc[] = 'Kode: ' . $record->achievement_code;
                        }
                        return count($desc) ? implode(' • ', $desc) : null;
                    }),

                TextColumn::make('student.name')
                    ->label('Siswa / Tim')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->where(function ($q) use ($search) {
                            $q->whereHas('student', fn (Builder $s) => $s->where('name', 'like', "%{$search}%")->orWhere('nisn', 'like', "%{$search}%")->orWhere('nis', 'like', "%{$search}%"))
                              ->orWhereIn('team_code', function ($sub) use ($search) {
                                  $sub->select('team_code')
                                      ->from('student_achievements')
                                      ->join('users', 'users.id', '=', 'student_achievements.student_id')
                                      ->where('users.name', 'like', "%{$search}%")
                                      ->orWhere('users.nisn', 'like', "%{$search}%")
                                      ->orWhere('users.nis', 'like', "%{$search}%");
                              })
                              ->orWhereIn('title', function ($sub) use ($search) {
                                  $sub->select('title')
                                      ->from('student_achievements')
                                      ->join('users', 'users.id', '=', 'student_achievements.student_id')
                                      ->where('users.name', 'like', "%{$search}%")
                                      ->orWhere('users.nisn', 'like', "%{$search}%")
                                      ->orWhere('users.nis', 'like', "%{$search}%");
                              });
                        });
                    })
                    ->html()
                    ->wrap()
                    ->extraCellAttributes(['style' => 'vertical-align: top;'])
                    ->formatStateUsing(function (StudentAchievement $record): string {
                        $members = $record->team_members;
                        $totalMembers = $members->count();
                        if ($totalMembers > 1 || $record->isBeregu()) {
                            $lines = $members->values()->map(function (StudentAchievement $m, int $idx) use ($totalMembers) {
                                $name = e($m->student?->name ?? 'Siswa');
                                $cls = $m->student?->schoolClass?->name ? ' <span style="font-size:0.74rem; color:#0369a1; font-weight:600;">(' . e($m->student->schoolClass->name) . ')</span>' : '';
                                $border = ($idx < $totalMembers - 1) ? 'border-bottom:1px solid rgba(148,163,184,0.28);' : '';
                                return "<div style=\"line-height:1.4; padding:3px 0; {$border}\"><strong>" . ($idx + 1) . ". {$name}</strong>{$cls}</div>";
                            })->implode('');

                            return "<div style=\"display:flex; flex-direction:column;\">"
                                . "<div style=\"font-size:0.68rem; font-weight:700; color:#b45309; text-transform:uppercase; letter-spacing:0.03em; padding-bottom:4px; border-bottom:1px solid rgba(148,163,184,0.45); margin-bottom:2px;\">👥 Kelompok Juara ({$totalMembers} Siswa):</div>"
                                . $lines
                                . "</div>";
                        }

                        $name = e($record->student?->name ?? '—');
                        $cls = $record->student?->schoolClass?->name
                            ? "<div style=\"font-size:0.75rem; color:#0369a1; font-weight:600;\">Kelas " . e($record->student->schoolClass->name) . "</div>"
                            : '';

                        return "<div><strong>{$name}</strong>{$cls}</div>";
                    })
                    ->url(fn (StudentAchievement $record): ?string => StudentAchievementResource::getUrl('view', ['record' => $record]))
                    ->tooltip('Klik untuk lihat detail prestasi & seluruh anggota tim'),

                TextColumn::make('field_category')
                    ->label('Bidang')
                    ->badge()
                    ->color('info')
                    ->extraCellAttributes(['style' => 'vertical-align: top;'])
                    ->formatStateUsing(fn (StudentAchievement $record): string => $record->fieldCategoryLabel())
                    ->description(fn (StudentAchievement $record): ?string => $record->extracurricularName() !== '—' ? '🏅 ' . $record->extracurricularName() : null),

                TextColumn::make('level')
                    ->label('Tingkat')
                    ->html()
                    ->extraCellAttributes(['style' => 'vertical-align: top;'])
                    ->formatStateUsing(function (StudentAchievement $record): string {
                        $levelLabel = e($record->levelLabel());
                        $levelColors = match ($record->level) {
                            'sekolah'       => 'background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1;',
                            'kabupaten'     => 'background: #e0f2fe; color: #0369a1; border: 1px solid #7dd3fc;',
                            'provinsi'      => 'background: #fef3c7; color: #92400e; border: 1px solid #fde68a;',
                            'nasional'      => 'background: #dcfce7; color: #166534; border: 1px solid #86efac;',
                            'internasional' => 'background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5;',
                            default         => 'background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1;',
                        };

                        $teamCount = $record->team_members->count();
                        if ($record->isBeregu() || $teamCount > 1) {
                            $names = e($record->team_members->pluck('student.name')->filter()->implode(', '));
                            $tooltipAttr = $names ? "title=\"Anggota Tim: {$names}\"" : '';
                            $partBadge = "<span {$tooltipAttr} style=\"display: inline-block; padding: 2px 7px; border-radius: 6px; font-size: 0.68rem; font-weight: 700; background: #f3e8ff; color: #6b21a8; border: 1px solid #d8b4fe; white-space: nowrap;\">👥 Beregu ({$teamCount})</span>";
                        } else {
                            $partBadge = "<span style=\"display: inline-block; padding: 2px 7px; border-radius: 6px; font-size: 0.68rem; font-weight: 700; background: #f8fafc; color: #475569; border: 1px solid #cbd5e1; white-space: nowrap;\">👤 Perorangan</span>";
                        }

                        return "<div style=\"display: inline-flex; flex-direction: column; align-items: flex-start; gap: 4px;\">
                            <span style=\"display: inline-block; padding: 2px 8px; border-radius: 6px; font-size: 0.72rem; font-weight: 700; {$levelColors}\">{$levelLabel}</span>
                            {$partBadge}
                        </div>";
                    }),

                TextColumn::make('rank')
                    ->label('Peringkat')
                    ->badge()
                    ->color('warning')
                    ->icon('heroicon-o-trophy')
                    ->extraCellAttributes(['style' => 'vertical-align: top;'])
                    ->placeholder('—'),

                TextColumn::make('pembina_id')
                    ->label('Pembina')
                    ->html()
                    ->wrap()
                    ->extraCellAttributes(['style' => 'vertical-align: top;'])
                    ->formatStateUsing(function (StudentAchievement $record): string {
                        $list = $record->pembinaList();
                        $extraName = $record->extracurricularName();
                        $extraBadge = $extraName !== '—'
                            ? "<div style=\"font-size:0.75rem; color:#4338ca; margin-top:2px; font-weight:700;\">🏅 Ekstra: " . e($extraName) . "</div>"
                            : '';

                        $totalPembina = count($list);
                        if ($totalPembina > 1) {
                            $items = collect($list)->values()->map(function (string $name, int $idx) use ($totalPembina) {
                                $border = ($idx < $totalPembina - 1) ? 'border-bottom:1px solid #e2e8f0;' : '';
                                return "<div style=\"line-height:1.4; padding:2px 0; color:#047857; font-weight:700; {$border}\">" . ($idx + 1) . ". " . e($name) . "</div>";
                            })->implode('');
                            return "<div>{$items}{$extraBadge}</div>";
                        }

                        if ($totalPembina === 1) {
                            return "<div><span style=\"color:#047857; font-weight:700;\">👨‍🏫 " . e($list[0]) . "</span>{$extraBadge}</div>";
                        }

                        return "<span style=\"color:#64748b;\">—</span>";
                    }),

                TextColumn::make('achievement_date')
                    ->label('Tanggal')
                    ->extraCellAttributes(['style' => 'vertical-align: top;'])
                    ->formatStateUsing(fn ($state) => $state ? \Carbon\Carbon::parse($state)->format('d/m/Y') : '—')
                    ->description(fn ($state) => $state ? \Carbon\Carbon::parse($state)->translatedFormat('F Y') : null)
                    ->sortable(),
            ])
            ->actions([
                Action::make('edit_pembina')
                    ->label('Pembina')
                    ->tooltip('Pilih / Ganti Pembina Ekstra & Ekstrakurikuler')
                    ->icon('heroicon-o-user-plus')
                    ->color('success')
                    ->iconButton()
                    ->modalHeading('Pilih / Ganti Pembina Ekstra')
                    ->modalDescription('Kaitkan prestasi ini dengan Ekstrakurikuler dan Guru Pembina yang sesuai.')
                    ->fillForm(fn (StudentAchievement $record): array => [
                        'extracurricular_id' => $record->extracurricular_id,
                        'pembina_id'         => $record->pembina_id,
                    ])
                    ->form([
                        Select::make('extracurricular_id')
                            ->label('Ekstrakurikuler Terkait')
                            ->options(fn () => Extracurricular::with(['pembina', 'teachers'])->orderBy('name')->get()->mapWithKeys(fn (Extracurricular $e) => [
                                $e->id => $e->name . ($e->pembina_names !== '—' ? " (Pembina: {$e->pembina_names})" : ''),
                            ])->toArray())
                            ->searchable()
                            ->preload()
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set): void {
                                if ($state) {
                                    $extra = Extracurricular::with(['pembina', 'teachers'])->find($state);
                                    $pembinaId = AchievementPembinaMatcher::resolvePembinaFromExtra($extra);
                                    if ($pembinaId) {
                                        $set('pembina_id', $pembinaId);
                                    }
                                }
                            })
                            ->placeholder('— Pilih Ekstrakurikuler —'),

                        Select::make('pembina_id')
                            ->label('Guru Pembina / Pendamping')
                            ->options(fn () => User::where('role', 'guru')->with('extracurricularsAsTeacher')->orderBy('name')->get()->mapWithKeys(function (User $g) {
                                $ekstra = $g->extracurricularsAsTeacher?->pluck('name')->implode(', ');
                                return [$g->id => $g->name . ($ekstra ? " — Pembina {$ekstra}" : ($g->subject ? " ({$g->subject})" : ''))];
                            })->toArray())
                            ->searchable()
                            ->preload()
                            ->required()
                            ->placeholder('— Pilih Nama Guru Pembina —'),
                    ])
                    ->action(function (StudentAchievement $record, array $data): void {
                        $updatePayload = [
                            'extracurricular_id' => $data['extracurricular_id'] ?? null,
                            'pembina_id'         => $data['pembina_id'] ?? null,
                        ];
                        $memberIds = $record->team_members->pluck('id')->push($record->id)->unique()->all();
                        StudentAchievement::whereIn('id', $memberIds)->update($updatePayload);

                        Notification::make()
                            ->title('Pembina Ekstra berhasil diperbarui')
                            ->success()
                            ->send();
                    }),

                Action::make('return_to_student')
                    ->label('Kembalikan')
                    ->tooltip('Kembalikan ke Siswa untuk Revisi Foto Kegiatan / Berkas')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('warning')
                    ->iconButton()
                    ->modalHeading('Kembalikan Ajuan Prestasi ke Siswa')
                    ->modalDescription('Status prestasi akan dikembalikan ke Perlu Revisi agar siswa dapat mengganti foto kegiatan atau melengkapi berkas di aplikasi SIMAK.')
                    ->modalSubmitActionLabel('Kembalikan ke Siswa')
                    ->form([
                        Textarea::make('curation_note')
                            ->label('Catatan Masukan / Alasan Revisi untuk Siswa')
                            ->placeholder('Contoh: Mohon unggah ulang foto kegiatan/penyerahan piala yang lebih jelas dan sesuai (bukan foto sertifikat).')
                            ->required()
                            ->rows(3),
                    ])
                    ->action(function (StudentAchievement $record, array $data): void {
                        $memberIds = $record->team_members->pluck('id')->push($record->id)->unique()->all();
                        $affected = StudentAchievement::whereIn('id', $memberIds)->update([
                            'status'          => 'pending',
                            'curation_status' => 'revision',
                            'curation_note'   => trim((string) $data['curation_note']),
                            'verified_by'     => auth()->id(),
                            'verified_at'     => now(),
                        ]);

                        Notification::make()
                            ->title("Ajuan dikembalikan ke siswa untuk revisi ({$affected} siswa)")
                            ->warning()
                            ->send();

                        $this->redirect(static::getUrl(), navigate: true);
                    }),

                Action::make('view_detail')
                    ->label('Periksa')
                    ->tooltip('Periksa Berkas & Detail Prestasi')
                    ->icon('heroicon-o-eye')
                    ->color('info')
                    ->iconButton()
                    ->url(fn (StudentAchievement $record): string => StudentAchievementResource::getUrl('view', ['record' => $record])),
            ])
            ->defaultSort('achievement_date', 'desc')
            ->filters([
                Filter::make('date_range')
                    ->label('📅 Rentang Tanggal Perolehan Prestasi')
                    ->form([
                        DatePicker::make('from')
                            ->label('Dari Tanggal Perolehan')
                            ->placeholder('dd/mm/yyyy')
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                        DatePicker::make('until')
                            ->label('Sampai Tanggal Perolehan')
                            ->placeholder('dd/mm/yyyy')
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['from'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('achievement_date', '>=', $date),
                            )
                            ->when(
                                $data['until'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('achievement_date', '<=', $date),
                            );
                    })
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];
                        if ($data['from'] ?? null) {
                            $indicators[] = 'Perolehan Dari: ' . \Carbon\Carbon::parse($data['from'])->translatedFormat('d F Y');
                        }
                        if ($data['until'] ?? null) {
                            $indicators[] = 'Perolehan Sampai: ' . \Carbon\Carbon::parse($data['until'])->translatedFormat('d F Y');
                        }
                        return $indicators;
                    }),

                SelectFilter::make('month')
                    ->label('Bulan Perolehan')
                    ->options([
                        '1'  => 'Januari',
                        '2'  => 'Februari',
                        '3'  => 'Maret',
                        '4'  => 'April',
                        '5'  => 'Mei',
                        '6'  => 'Juni',
                        '7'  => 'Juli',
                        '8'  => 'Agustus',
                        '9'  => 'September',
                        '10' => 'Oktober',
                        '11' => 'November',
                        '12' => 'Desember',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        if (blank($data['value'])) return $query;
                        return $query->whereMonth('achievement_date', $data['value']);
                    }),

                SelectFilter::make('curation_status')
                    ->label('Status Kurasi')
                    ->options([
                        'curated'       => 'Hanya Lolos Kurasi Resmi',
                        'not_curatable' => 'Hanya Prestasi Internal (Tidak Dikurasi)',
                    ]),

                SelectFilter::make('participation_type')
                    ->label('Jenis Partisipasi')
                    ->options([
                        'individu' => 'Perorangan (Individu)',
                        'beregu'   => 'Beregu (Kelompok)',
                    ]),

                SelectFilter::make('level')
                    ->label('Tingkat Kejuaraan')
                    ->options([
                        'sekolah'       => 'Sekolah',
                        'kabupaten'     => 'Kabupaten/Kota',
                        'provinsi'      => 'Provinsi',
                        'nasional'      => 'Nasional',
                        'internasional' => 'Internasional',
                    ]),

                SelectFilter::make('field_category')
                    ->label('Rumpun Bidang')
                    ->options([
                        'sains_riset'  => 'Sains & Riset',
                        'olahraga'     => 'Olahraga',
                        'seni_budaya'  => 'Seni & Budaya',
                        'bahasa_debat' => 'Bahasa & Debat',
                        'keagamaan'    => 'Keagamaan',
                        'akademik'     => 'Akademik',
                        'lainnya'      => 'Lainnya',
                    ]),

                SelectFilter::make('extracurricular_id')
                    ->label('Ekstrakurikuler')
                    ->options(fn () => Extracurricular::orderBy('name')->pluck('name', 'id')->toArray()),

                SelectFilter::make('pembina_id')
                    ->label('Guru Pembina')
                    ->options(fn () => User::where('role', 'guru')->orderBy('name')->pluck('name', 'id')->toArray()),

                SelectFilter::make('class_id')
                    ->label('Kelas Siswa')
                    ->options(fn () => SchoolClass::orderBy('name')->pluck('name', 'id')->toArray())
                    ->query(function (Builder $query, array $data): Builder {
                        if (blank($data['value'])) return $query;
                        return $query->whereHas('student', fn ($q) => $q->where('class_id', $data['value']));
                    }),

                SelectFilter::make('year')
                    ->label('Tahun Prestasi')
                    ->options(function () {
                        $years = StudentAchievement::where('status', 'approved')
                            ->whereNotNull('achievement_date')
                            ->pluck('achievement_date')
                            ->map(fn ($d) => \Carbon\Carbon::parse($d)->format('Y'))
                            ->unique()
                            ->sortDesc()
                            ->mapWithKeys(fn ($y) => [$y => $y])
                            ->toArray();
                        return $years ?: [date('Y') => date('Y')];
                    })
                    ->query(function (Builder $query, array $data): Builder {
                        if (blank($data['value'])) return $query;
                        return $query->whereYear('achievement_date', $data['value']);
                    }),
            ]);
    }
}
