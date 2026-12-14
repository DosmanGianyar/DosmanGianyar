<?php

namespace App\Filament\Resources\OsisMpkResource\Pages;

use App\Filament\Resources\OsisMpkResource;
use App\Http\Controllers\Admin\OsisCertificateController;
use App\Models\AppSetting;
use App\Models\Extracurricular;
use App\Models\ExtracurricularMember;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ListOsisMpkMembers extends ListRecords
{
    protected static string $resource = OsisMpkResource::class;

    public string $certNumber = OsisCertificateController::DEFAULTS['number'];
    public string $certPeriod = OsisCertificateController::DEFAULTS['period'];
    public string $certCity = OsisCertificateController::DEFAULTS['city'];
    public string $certDate = OsisCertificateController::DEFAULTS['date'];
    public string $headmasterName = OsisCertificateController::DEFAULTS['headmaster_name'];
    public string $headmasterNip = OsisCertificateController::DEFAULTS['headmaster_nip'];
    public bool $certShowTtd = true;
    public ?int $previewMemberId = null;
    public string $previewName = '';
    public string $previewPosition = '';

    public function mount(): void
    {
        parent::mount();

        $saved = OsisCertificateController::getSettings();
        $this->certNumber     = $saved['number'];
        $this->certPeriod     = $saved['period'];
        $this->certCity       = $saved['city'];
        $this->certDate       = $saved['date'];
        $this->headmasterName = $saved['headmaster_name'];
        $this->headmasterNip  = $saved['headmaster_nip'];
        $this->certShowTtd    = $saved['show_ttd'];

        if (! $this->previewMemberId) {
            $firstMember = ExtracurricularMember::query()
                ->where('status', 'active')
                ->whereHas('extracurricular', fn (Builder $q) => $q->whereRaw("LOWER(TRIM(name)) = 'osis'"))
                ->with(['user:id,name', 'extracurricular:id,name'])
                ->orderByRaw("CASE WHEN role = 'ketua' THEN 0 ELSE 1 END")
                ->orderBy('id')
                ->first();

            if ($firstMember) {
                $this->previewMemberId = $firstMember->id;
                $this->syncPreviewMemberFields($firstMember);
            }
        }
    }

    public function updatedPreviewMemberId($value): void
    {
        $member = ExtracurricularMember::with(['user:id,name', 'extracurricular:id,name'])
            ->find((int) $value);

        if ($member) {
            $this->syncPreviewMemberFields($member);
        }
    }

    protected function syncPreviewMemberFields(ExtracurricularMember $member): void
    {
        $this->previewName     = OsisCertificateController::formatRecipientName($member->user?->name);
        $this->previewPosition = OsisCertificateController::formatCertificatePosition($member);
    }

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getTabsContentComponent(),
                View::make('filament.components.osis-piagam-studio')
                    ->visible(fn (): bool => $this->activeTab === 'piagam_osis'),
                RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
                EmbeddedTable::make()
                    ->visible(fn (): bool => $this->activeTab !== 'piagam_osis'),
                RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
            ]);
    }

    public function saveCertificateSettings(): void
    {
        AppSetting::set('osis_cert_number', trim($this->certNumber) ?: OsisCertificateController::DEFAULTS['number']);
        AppSetting::set('osis_cert_period', trim($this->certPeriod) ?: OsisCertificateController::DEFAULTS['period']);
        AppSetting::set('osis_cert_city', trim($this->certCity) ?: OsisCertificateController::DEFAULTS['city']);
        AppSetting::set('osis_cert_date', trim($this->certDate) ?: OsisCertificateController::DEFAULTS['date']);
        AppSetting::set('osis_cert_headmaster_name', trim($this->headmasterName) ?: OsisCertificateController::DEFAULTS['headmaster_name']);
        AppSetting::set('osis_cert_headmaster_nip', trim($this->headmasterNip) ?: OsisCertificateController::DEFAULTS['headmaster_nip']);
        AppSetting::set('osis_cert_show_ttd', $this->certShowTtd ? '1' : '0');

        Notification::make()
            ->title('Pengaturan Piagam OSIS berhasil disimpan.')
            ->success()
            ->send();
    }

    public function getOsisPreviewData(): array
    {
        $osisMembers = ExtracurricularMember::query()
            ->where('status', 'active')
            ->whereHas('extracurricular', fn (Builder $q) => $q->whereRaw("LOWER(TRIM(name)) = 'osis'"))
            ->with(['user:id,name,nis,class_id', 'user.schoolClass:id,name', 'extracurricular:id,name'])
            ->orderByRaw("CASE WHEN role = 'ketua' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->get();

        $previewMember = $osisMembers->firstWhere('id', (int) $this->previewMemberId)
            ?? $osisMembers->first();

        $settings = [
            'number'          => trim($this->certNumber) ?: OsisCertificateController::DEFAULTS['number'],
            'period'          => trim($this->certPeriod) ?: OsisCertificateController::DEFAULTS['period'],
            'city'            => trim($this->certCity) ?: OsisCertificateController::DEFAULTS['city'],
            'date'            => trim($this->certDate) ?: OsisCertificateController::DEFAULTS['date'],
            'headmaster_name' => trim($this->headmasterName) ?: OsisCertificateController::DEFAULTS['headmaster_name'],
            'headmaster_nip'  => trim($this->headmasterNip) ?: OsisCertificateController::DEFAULTS['headmaster_nip'],
            'show_ttd'        => $this->certShowTtd,
        ];

        $effectiveName = trim($this->previewName) !== ''
            ? trim($this->previewName)
            : ($previewMember ? OsisCertificateController::formatRecipientName($previewMember->user?->name) : 'Nama Siswa');

        $effectivePosition = trim($this->previewPosition) !== ''
            ? trim($this->previewPosition)
            : ($previewMember ? OsisCertificateController::formatCertificatePosition($previewMember) : 'Ketua Umum OSIS');

        $positionPresets = $osisMembers
            ->map(fn (ExtracurricularMember $m) => OsisCertificateController::formatCertificatePosition($m))
            ->merge([
                'Ketua Umum OSIS',
                'Wakil Ketua OSIS',
                'Sekretaris OSIS',
                'Wakil Sekretaris OSIS',
                'Bendahara OSIS',
                'Wakil Bendahara OSIS',
            ])
            ->unique()
            ->values()
            ->all();

        $baseQuery = [
            'number'          => $settings['number'],
            'period'          => $settings['period'],
            'city'            => $settings['city'],
            'date'            => $settings['date'],
            'headmaster_name' => $settings['headmaster_name'],
            'headmaster_nip'  => $settings['headmaster_nip'],
            'show_ttd'        => $settings['show_ttd'] ? '1' : '0',
        ];

        $singleQuery = http_build_query(array_merge($baseQuery, [
            'custom_name'     => $effectiveName,
            'custom_position' => $effectivePosition,
        ]));

        $batchQuery = http_build_query($baseQuery);

        return [
            'osisMembers'       => $osisMembers,
            'previewMember'     => $previewMember,
            'effectiveName'     => $effectiveName,
            'effectivePosition' => $effectivePosition,
            'positionPresets'   => $positionPresets,
            'settings'          => $settings,
            'assets'            => OsisCertificateController::getStaticAssets(),
            'singlePdfUrl'      => $previewMember
                ? route('admin.osis-mpk.piagam-osis.single-pdf', $previewMember) . '?' . $singleQuery
                : '#',
            'batchPdfUrl'       => route('admin.osis-mpk.piagam-osis.all-pdf') . '?' . $batchQuery,
        ];
    }

    protected function getHeaderActions(): array
    {
        $pembinaCount = DB::table('extracurricular_teachers')
            ->join('extracurriculars', 'extracurriculars.id', '=', 'extracurricular_teachers.extracurricular_id')
            ->where(function ($q) {
                $q->where('extracurriculars.unit_type', 'organisasi')
                    ->orWhereRaw("LOWER(TRIM(extracurriculars.name)) IN ('osis', 'mpk')");
            })
            ->count();

        return [
            Action::make('lihat_pembina')
                ->label("Susunan Pembina OSIS ({$pembinaCount})")
                ->icon('heroicon-o-shield-check')
                ->color('warning')
                ->modalHeading('Susunan Pembina OSIS/Sekbid Masa Bakti 2026/2027')
                ->modalDescription('SK Kepala SMA Negeri 1 Gianyar No: B.10.000/5456-5458/SMAN 1 GIANYAR/DIKPORA')
                ->modalWidth('5xl')
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Tutup')
                ->modalContent(function () {
                    $pembinas = DB::table('extracurricular_teachers as et')
                        ->join('extracurriculars as e', 'e.id', '=', 'et.extracurricular_id')
                        ->join('users as u', 'u.id', '=', 'et.teacher_id')
                        ->where(function ($q) {
                            $q->where('e.unit_type', 'organisasi')
                                ->orWhereRaw("LOWER(TRIM(e.name)) IN ('osis', 'mpk')");
                        })
                        ->orderBy('et.id')
                        ->get([
                            'e.name as org_name',
                            'u.name as teacher_name',
                            'u.nip',
                            'et.position',
                            'et.division',
                            'et.period',
                        ]);

                    return view('filament.modals.osis-pembina-list', [
                        'pembinas' => $pembinas,
                    ]);
                }),

            Action::make('atur_organisasi')
                ->label('Atur Pembina & Pengelola Web')
                ->icon('heroicon-o-cog-6-tooth')
                ->color('gray')
                ->modalHeading('Pengaturan Unit Organisasi (OSIS / MPK)')
                ->modalDescription('Kelola guru pembina, pengelola konten web, dan deskripsi OSIS atau MPK tanpa bercampur dengan data ekstrakurikuler.')
                ->modalWidth('2xl')
                ->fillForm(function (): array {
                    $preferred = $this->activeTab === 'mpk' ? 'mpk' : 'osis';
                    $unit = Extracurricular::query()
                        ->whereRaw('LOWER(TRIM(name)) = ?', [$preferred])
                        ->first()
                        ?? Extracurricular::query()
                            ->where('unit_type', 'organisasi')
                            ->orderBy('name')
                            ->first();

                    if (! $unit) {
                        return [];
                    }

                    return [
                        'unit_id'             => $unit->id,
                        'teacher_ids'         => $unit->teachers()->pluck('users.id')->all(),
                        'content_manager_ids' => $unit->content_manager_ids,
                        'description'         => $unit->description,
                    ];
                })
                ->form([
                    Select::make('unit_id')
                        ->label('Unit Organisasi')
                        ->required()
                        ->live()
                        ->options(fn (): array => Extracurricular::query()
                            ->where(function (Builder $q) {
                                $q->where('unit_type', 'organisasi')
                                    ->orWhereRaw("LOWER(TRIM(name)) IN ('osis', 'mpk')");
                            })
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all())
                        ->afterStateUpdated(function ($state, callable $set): void {
                            $unit = $state ? Extracurricular::find((int) $state) : null;
                            if (! $unit) {
                                return;
                            }
                            $set('teacher_ids', $unit->teachers()->pluck('users.id')->all());
                            $set('content_manager_ids', $unit->content_manager_ids);
                            $set('description', $unit->description);
                        }),

                    Select::make('teacher_ids')
                        ->label('Guru Pembina (Bisa lebih dari 1)')
                        ->multiple()
                        ->searchable()
                        ->preload()
                        ->options(fn (): array => User::query()
                            ->where('role', 'guru')
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all()),

                    Select::make('content_manager_ids')
                        ->label('Pengelola Konten Web (Maks. 3 Siswa termasuk Ketua)')
                        ->multiple()
                        ->maxItems(Extracurricular::MAX_CONTENT_MANAGERS)
                        ->searchable()
                        ->options(function (callable $get): array {
                            $unitId = $get('unit_id');
                            $unit = $unitId ? Extracurricular::find((int) $unitId) : null;
                            if (! $unit) {
                                return [];
                            }
                            return $unit->activeMembers()
                                ->with('user.schoolClass')
                                ->get()
                                ->filter(fn ($m) => $m->user)
                                ->mapWithKeys(fn ($m) => [
                                    $m->user->id => $m->user->name . ' (' . ($m->user->schoolClass?->name ?? $m->user->nis ?? $m->user->id) . ')',
                                ])
                                ->all();
                        })
                        ->getSearchResultsUsing(fn (string $search): array => User::query()
                            ->with('schoolClass:id,name')
                            ->whereIn('role', ['siswa', 'pengelola'])
                            ->where(function ($q) use ($search) {
                                $q->where('name', 'like', "%{$search}%")
                                    ->orWhere('nis', 'like', "%{$search}%")
                                    ->orWhere('nisn', 'like', "%{$search}%");
                            })
                            ->orderBy('name')
                            ->limit(30)
                            ->get()
                            ->mapWithKeys(fn (User $u) => [
                                $u->id => $u->name . ' (' . ($u->schoolClass?->name ?? $u->nisn ?? $u->nis ?? $u->id) . ')',
                            ])
                            ->all())
                        ->getOptionLabelsUsing(fn (array $values): array => empty($values) ? [] : User::query()
                            ->with('schoolClass:id,name')
                            ->whereIn('id', $values)
                            ->get()
                            ->mapWithKeys(fn (User $u) => [
                                $u->id => $u->name . ' (' . ($u->schoolClass?->name ?? $u->nisn ?? $u->nis ?? $u->id) . ')',
                            ])
                            ->all()),

                    Textarea::make('description')
                        ->label('Deskripsi Singkat')
                        ->rows(3)
                        ->nullable(),
                ])
                ->action(function (array $data): void {
                    $unit = Extracurricular::findOrFail((int) $data['unit_id']);
                    $teacherIds = array_values(array_unique(array_map('intval', $data['teacher_ids'] ?? [])));

                    // Jaga metadata pivot (position/division/period) guru pembina yang sudah ada
                    $existingTeacherIds = $unit->teachers()->pluck('users.id')->map(fn ($id) => (int) $id)->all();
                    $toDetach = array_diff($existingTeacherIds, $teacherIds);
                    $toAttach = array_diff($teacherIds, $existingTeacherIds);
                    if (! empty($toDetach)) {
                        $unit->teachers()->detach($toDetach);
                    }
                    if (! empty($toAttach)) {
                        $unit->teachers()->attach($toAttach);
                    }

                    $unit->update([
                        'unit_type'   => 'organisasi',
                        'pembina_id'  => $teacherIds[0] ?? null,
                        'description' => $data['description'] ?? $unit->description,
                    ]);

                    $managerIds = is_array($data['content_manager_ids'] ?? null) ? $data['content_manager_ids'] : [];
                    $unit->syncLeadershipAndContentManagers($unit->ketua_user_id, $managerIds, Auth::id());

                    Notification::make()
                        ->title("Pengaturan unit {$unit->name} berhasil diperbarui.")
                        ->success()
                        ->send();
                }),

            CreateAction::make()
                ->label('Tambah Pengurus OSIS / MPK')
                ->icon('heroicon-o-plus'),
        ];
    }

    public function getTabs(): array
    {
        $baseQuery = OsisMpkResource::getEloquentQuery()->where('status', 'active');

        $allCount = (clone $baseQuery)->count();
        $osisCount = (clone $baseQuery)
            ->whereHas('extracurricular', fn (Builder $q) => $q->whereRaw("LOWER(TRIM(name)) = 'osis'"))
            ->count();
        $mpkCount = (clone $baseQuery)
            ->whereHas('extracurricular', fn (Builder $q) => $q->whereRaw("LOWER(TRIM(name)) = 'mpk'"))
            ->count();

        return [
            'all' => Tab::make('Semua (OSIS & MPK)')
                ->icon('heroicon-o-users')
                ->badge($allCount > 0 ? (string) $allCount : null),

            'osis' => Tab::make('OSIS')
                ->icon('heroicon-o-academic-cap')
                ->badge($osisCount > 0 ? (string) $osisCount : null)
                ->badgeColor('primary')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereHas(
                    'extracurricular',
                    fn (Builder $q) => $q->whereRaw("LOWER(TRIM(name)) = 'osis'")
                )),

            'mpk' => Tab::make('MPK')
                ->icon('heroicon-o-scale')
                ->badge($mpkCount > 0 ? (string) $mpkCount : null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereHas(
                    'extracurricular',
                    fn (Builder $q) => $q->whereRaw("LOWER(TRIM(name)) = 'mpk'")
                )),

            'piagam_osis' => Tab::make('Piagam OSIS')
                ->icon('heroicon-o-document-check')
                ->badge($osisCount > 0 ? (string) $osisCount : null)
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query
                    ->where('status', 'active')
                    ->whereHas(
                        'extracurricular',
                        fn (Builder $q) => $q->whereRaw("LOWER(TRIM(name)) = 'osis'")
                    )),
        ];
    }
}
