<?php

namespace App\Filament\Resources\OsisMpkResource\Pages;

use App\Filament\Resources\OsisMpkResource;
use App\Http\Controllers\Admin\OsisCertificateController;
use App\Models\AppSetting;
use App\Models\ExtracurricularMember;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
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
    public bool $certShowTtd = false;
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
