<?php

namespace App\Filament\Pages;

use App\Filament\Resources\UserResource;
use App\Filament\Support\AdminAccess;
use App\Models\SchoolClass;
use App\Models\StudentAchievement;
use App\Models\User;
use App\Services\AchievementNarrativeService;
use App\Services\NotificationService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class OneStudentOneCompetitionPage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon  = 'heroicon-o-flag';
    protected static string|\UnitEnum|null   $navigationGroup = 'Prestasi & Ekstrakurikuler';
    protected static ?string                 $navigationLabel = '1 Siswa 1 Kompetisi';
    protected static ?string                 $title           = 'Dashboard Program Satu Siswa Satu Kompetisi';
    protected static ?string                 $slug            = 'one-student-one-competition';
    protected static ?int                    $navigationSort  = 2;

    protected string $view = 'filament.pages.one-student-one-competition';

    public function getMaxContentWidth(): Width | string | null
    {
        return Width::Full;
    }

    public static function canAccess(): bool
    {
        return AdminAccess::can('Prestasi & Ekskul');
    }

    public function getSummary(): array
    {
        $totalStudents = User::whereIn('role', ['siswa', 'pengelola'])->count();

        $activeStudentIds = StudentAchievement::query()
            ->where('status', '!=', 'rejected')
            ->distinct()
            ->pluck('student_id')
            ->filter();

        $achievedCount = User::whereIn('role', ['siswa', 'pengelola'])
            ->whereIn('id', $activeStudentIds)
            ->count();

        $pendingCount = max(0, $totalStudents - $achievedCount);
        $percentage = $totalStudents > 0 ? round(($achievedCount / $totalStudents) * 100, 1) : 0.0;

        $juaraCount = StudentAchievement::query()
            ->where('status', '!=', 'rejected')
            ->where(fn ($q) => $q->where('report_type', 'juara')->orWhereNull('report_type'))
            ->count();

        $partisipasiCount = StudentAchievement::query()
            ->where('status', '!=', 'rejected')
            ->where('report_type', 'partisipasi')
            ->count();

        return [
            'total_students'    => $totalStudents,
            'achieved_count'    => $achievedCount,
            'not_achieved_count'=> $pendingCount,
            'percentage'        => $percentage,
            'juara_count'       => $juaraCount,
            'partisipasi_count' => $partisipasiCount,
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                User::query()
                    ->whereIn('role', ['siswa', 'pengelola'])
                    ->with(['schoolClass'])
                    ->withCount([
                        'achievements as total_competitions_count' => fn (Builder $q) => $q->where('status', '!=', 'rejected'),
                        'achievements as approved_competitions_count' => fn (Builder $q) => $q->where('status', 'approved'),
                        'achievements as juara_count' => fn (Builder $q) => $q->where('status', '!=', 'rejected')->where(fn ($s) => $s->where('report_type', 'juara')->orWhereNull('report_type')),
                        'achievements as partisipasi_count' => fn (Builder $q) => $q->where('status', '!=', 'rejected')->where('report_type', 'partisipasi'),
                    ])
            )
            ->defaultPaginationPageOption(50)
            ->paginationPageOptions([25, 50, 100])
            ->columns([
                TextColumn::make('index')
                    ->label('No.')
                    ->rowIndex()
                    ->alignCenter()
                    ->width('40px'),

                TextColumn::make('name')
                    ->label('Nama Siswa')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->description(fn (User $record): string => 'NISN: ' . ($record->nisn ?: '—'))
                    ->url(fn (User $record): string => UserResource::getUrl('view', ['record' => $record]))
                    ->openUrlInNewTab(),

                TextColumn::make('schoolClass.name')
                    ->label('Kelas')
                    ->sortable()
                    ->badge()
                    ->color('gray')
                    ->placeholder('—'),

                TextColumn::make('phone')
                    ->label('No. HP / WA')
                    ->searchable()
                    ->icon('heroicon-o-chat-bubble-left-ellipsis')
                    ->color(fn (User $record): string => filled($record->phone ?: $record->parent_phone) ? 'success' : 'gray')
                    ->formatStateUsing(function (User $record): string {
                        if (filled($record->phone)) {
                            return $record->phone;
                        }
                        if (filled($record->parent_phone)) {
                            return $record->parent_phone . ' (Ortu)';
                        }
                        return 'Belum diisi';
                    })
                    ->url(function (User $record): ?string {
                        $phone = $record->phone ?: $record->parent_phone;
                        return AchievementNarrativeService::buildWhatsappUrl(
                            $phone,
                            "Halo {$record->name}, kami mengingatkan program Satu Siswa Satu Kompetisi SMAN 1 Gianyar. Jika sudah mengikuti atau meraih prestasi lomba, silakan laporkan melalui aplikasi SIMAK DOSMAN. Terima kasih."
                        );
                    })
                    ->openUrlInNewTab(),

                TextColumn::make('total_competitions_count')
                    ->label('Status Program')
                    ->badge()
                    ->color(fn (User $record): string => $record->total_competitions_count > 0 ? 'success' : 'warning')
                    ->formatStateUsing(fn (User $record): string => $record->total_competitions_count > 0
                        ? "✅ Sudah Ikut ({$record->total_competitions_count})"
                        : '⏳ Belum Ikut')
                    ->sortable(),

                TextColumn::make('ringkasan_kompetisi')
                    ->label('Rincian Laporan')
                    ->state(function (User $record): string {
                        if ($record->total_competitions_count === 0) {
                            return '—';
                        }
                        $parts = [];
                        if ($record->juara_count > 0) {
                            $parts[] = "🏆 {$record->juara_count} Juara";
                        }
                        if ($record->partisipasi_count > 0) {
                            $parts[] = "🎯 {$record->partisipasi_count} Partisipasi";
                        }
                        return implode(' • ', $parts);
                    }),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('status_kompetisi')
                    ->label('Status 1 Siswa 1 Kompetisi')
                    ->options([
                        'belum' => '⏳ Belum Mengikuti Kompetisi',
                        'sudah' => '✅ Sudah Mengikuti Kompetisi',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $val = $data['value'] ?? null;
                        if ($val === 'sudah') {
                            return $query->whereHas('achievements', fn (Builder $q) => $q->where('status', '!=', 'rejected'));
                        }
                        if ($val === 'belum') {
                            return $query->whereDoesntHave('achievements', fn (Builder $q) => $q->where('status', '!=', 'rejected'));
                        }
                        return $query;
                    }),

                SelectFilter::make('grade')
                    ->label('Tingkat Kelas')
                    ->options([
                        'X'   => 'Kelas X',
                        'XI'  => 'Kelas XI',
                        'XII' => 'Kelas XII',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        if (blank($data['value'])) {
                            return $query;
                        }
                        return $query->whereHas('schoolClass', fn (Builder $q) => $q->where('grade', (string) $data['value']));
                    }),

                SelectFilter::make('class_id')
                    ->label('Kelas')
                    ->options(fn () => SchoolClass::orderBy('name')->pluck('name', 'id')->toArray())
                    ->searchable(),
            ])
            ->actions([
                Action::make('remind_student')
                    ->label('Kirim Pengingat')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('warning')
                    ->size('xs')
                    ->outlined()
                    ->modalHeading(fn (User $record) => "Kirim Pengingat ke {$record->name}")
                    ->fillForm(fn (User $record): array => [
                        'message'   => "Halo {$record->name}, kami mengingatkan program Satu Siswa Satu Kompetisi SMAN 1 Gianyar. Jika sudah mengikuti lomba atau memiliki prestasi, silakan segera laporkan melalui menu Prestasi di aplikasi SIMAK DOSMAN. Terima kasih.",
                        'send_push' => true,
                    ])
                    ->form([
                        Textarea::make('message')
                            ->label('Isi Pesan Pengingat')
                            ->required()
                            ->rows(4),
                        Toggle::make('send_push')
                            ->label('Kirim Notifikasi Push ke HP Siswa (SIMAK)')
                            ->default(true),
                    ])
                    ->action(function (User $record, array $data): void {
                        $msg = trim((string) $data['message']);
                        if (! empty($data['send_push'])) {
                            NotificationService::send(
                                $record->id,
                                'Program 1 Siswa 1 Kompetisi',
                                $msg,
                                'warning',
                                '/siswa/prestasi'
                            );
                        }

                        $waUrl = AchievementNarrativeService::buildWhatsappUrl(
                            $record->phone ?: $record->parent_phone,
                            $msg
                        );

                        $notif = Notification::make()
                            ->title('Pengingat berhasil dikirim')
                            ->body(! empty($data['send_push']) ? "Notifikasi dikirim ke aplikasi {$record->name}." : 'Pesan WhatsApp siap dibuka.')
                            ->success();

                        if ($waUrl) {
                            $notif->actions([
                                Action::make('open_wa')
                                    ->label('Buka WhatsApp ↗')
                                    ->url($waUrl)
                                    ->openUrlInNewTab(),
                            ]);
                        }

                        $notif->send();
                    }),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    BulkAction::make('bulk_remind')
                        ->label('Kirim Pengingat Push Massal')
                        ->icon('heroicon-o-bell-alert')
                        ->color('warning')
                        ->modalHeading('Kirim Notifikasi Pengingat ke Siswa Terpilih')
                        ->fillForm([
                            'message' => 'Pengingat Program Satu Siswa Satu Kompetisi SMAN 1 Gianyar: bagi siswa yang sudah mengikuti lomba (peserta maupun juara), silakan segera melapor melalui menu Pelaporan Prestasi di aplikasi SIMAK DOSMAN. Terima kasih.',
                        ])
                        ->form([
                            Textarea::make('message')
                                ->label('Isi Pesan Notifikasi')
                                ->required()
                                ->rows(4),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            $ids = $records->pluck('id')->filter()->values()->all();
                            NotificationService::sendToMany(
                                $ids,
                                'Program 1 Siswa 1 Kompetisi',
                                trim((string) $data['message']),
                                'warning',
                                '/siswa/prestasi'
                            );
                            Notification::make()
                                ->title('Notifikasi pengingat terkirim ke ' . count($ids) . ' siswa')
                                ->success()
                                ->send();
                        }),
                ]),
            ]);
    }
}
