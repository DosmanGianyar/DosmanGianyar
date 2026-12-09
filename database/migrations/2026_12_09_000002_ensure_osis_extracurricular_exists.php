<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('extracurriculars')) {
            return;
        }

        if (! Schema::hasColumn('extracurriculars', 'unit_type')) {
            Schema::table('extracurriculars', function (Blueprint $table) {
                $table->string('unit_type', 30)->default('ekstrakurikuler')->after('name');
            });
        }

        $osis = DB::table('extracurriculars')
            ->whereRaw('LOWER(TRIM(name)) = ?', ['osis'])
            ->first();

        if ($osis) {
            DB::table('extracurriculars')
                ->where('id', $osis->id)
                ->update([
                    'unit_type' => 'organisasi',
                    'is_active' => true,
                    'updated_at' => now(),
                ]);
        } else {
            DB::table('extracurriculars')->insert([
                'name' => 'OSIS',
                'unit_type' => 'organisasi',
                'description' => 'Organisasi Siswa Intra Sekolah (OSIS) SMA Negeri 1 Gianyar',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('extracurriculars') && Schema::hasColumn('extracurriculars', 'unit_type')) {
            Schema::table('extracurriculars', function (Blueprint $table) {
                $table->dropColumn('unit_type');
            });
        }
    }
};
