<?php

namespace Tests\Feature;

use App\Filament\Widgets\AttendanceChartWidget;
use App\Filament\Widgets\ConductChartWidget;
use App\Filament\Widgets\ExecutiveOverviewWidget;
use App\Filament\Widgets\ExtracurricularChartWidget;
use App\Filament\Widgets\StudentGenderStatsWidget;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ExecutiveDashboardAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_render_executive_overview_widget(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin);

        Livewire::test(ExecutiveOverviewWidget::class)
            ->assertSee('Tingkat Kehadiran Hari Ini')
            ->assertSee('Total Siswa & Pengelola');
    }

    public function test_admin_can_render_analytics_chart_widgets(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin);

        Livewire::test(AttendanceChartWidget::class)->assertStatus(200);
        Livewire::test(ConductChartWidget::class)->assertStatus(200);
        Livewire::test(ExtracurricularChartWidget::class)->assertStatus(200);
    }

    public function test_gender_stats_widget_counts_and_lists_unknown_accounts_with_grade_filter(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $kelas10 = SchoolClass::create(['name' => 'X-01', 'grade' => '10']);
        $kelas11 = SchoolClass::create(['name' => 'XI-A', 'grade' => '11']);
        $kelas12 = SchoolClass::create(['name' => 'XII-A', 'grade' => 'XII']);

        // Kelas 10: 1 L, 1 P, 1 unknown (null)
        User::factory()->create(['role' => 'siswa', 'gender' => 'L', 'class_id' => $kelas10->id, 'name' => 'Putra Sepuluh']);
        User::factory()->create(['role' => 'pengelola', 'gender' => 'P', 'class_id' => $kelas10->id, 'name' => 'Putri Sepuluh']);
        User::factory()->create(['role' => 'siswa', 'gender' => null, 'class_id' => $kelas10->id, 'name' => 'Siswa Misteri Sepuluh']);

        // Kelas 11: 1 L, 1 P, 1 unknown (empty string)
        User::factory()->create(['role' => 'siswa', 'gender' => 'L', 'class_id' => $kelas11->id, 'name' => 'Putra Sebelas']);
        User::factory()->create(['role' => 'siswa', 'gender' => 'P', 'class_id' => $kelas11->id, 'name' => 'Putri Sebelas']);
        User::factory()->create(['role' => 'siswa', 'gender' => '', 'class_id' => $kelas11->id, 'name' => 'Siswa Misteri Sebelas']);

        // Kelas 12: 1 L, 1 P (lengkap semua)
        User::factory()->create(['role' => 'siswa', 'gender' => 'L', 'class_id' => $kelas12->id, 'name' => 'Putra Duabelas']);
        User::factory()->create(['role' => 'siswa', 'gender' => 'P', 'class_id' => $kelas12->id, 'name' => 'Putri Duabelas']);

        $this->actingAs($admin);

        // 1. Filter semua: 3 L, 3 P, 2 Tidak Diketahui (total 8) + kedua nama unknown tampil
        Livewire::test(StudentGenderStatsWidget::class, ['pageFilters' => ['grade' => 'all']])
            ->assertStatus(200)
            ->assertSee('Total: 8 Siswa')
            ->assertSee('Akun Siswa Tanpa Data Jenis Kelamin (2 akun)')
            ->assertSee('Siswa Misteri Sepuluh')
            ->assertSee('Siswa Misteri Sebelas');

        // 2. Filter kelas 10: 1 L, 1 P, 1 Tidak Diketahui (total 3) + hanya akun unknown kelas 10
        Livewire::test(StudentGenderStatsWidget::class, ['pageFilters' => ['grade' => '10']])
            ->assertStatus(200)
            ->assertSee('Total: 3 Siswa')
            ->assertSee('Akun Siswa Tanpa Data Jenis Kelamin (1 akun)')
            ->assertSee('Siswa Misteri Sepuluh')
            ->assertDontSee('Siswa Misteri Sebelas');

        // 3. Filter kelas 12 (lengkap, grade stored as 'XII'): 0 Tidak Diketahui & pesan lengkap
        Livewire::test(StudentGenderStatsWidget::class, ['pageFilters' => ['grade' => '12']])
            ->assertStatus(200)
            ->assertSee('Total: 2 Siswa')
            ->assertSee('Semua akun siswa pada filter')
            ->assertDontSee('Akun Siswa Tanpa Data Jenis Kelamin');

        // 4. Dashboard /admin merespons 200
        $this->get('/admin')->assertOk()->assertSee('Komposisi Jenis Kelamin Siswa');
    }
}
