<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('extracurricular_members') && ! Schema::hasColumn('extracurricular_members', 'position')) {
            Schema::table('extracurricular_members', function (Blueprint $table) {
                $table->string('position', 120)->nullable()->after('role');
            });
        }

        if (Schema::hasTable('extracurricular_students') && ! Schema::hasColumn('extracurricular_students', 'position')) {
            Schema::table('extracurricular_students', function (Blueprint $table) {
                $table->string('position', 120)->nullable()->after('role');
            });
        }

        if (Schema::hasTable('extracurriculars')) {
            $now = now();

            foreach ([
                'OSIS' => 'Organisasi Siswa Intra Sekolah SMA Negeri 1 Gianyar',
                'MPK'  => 'Majelis Perwakilan Kelas SMA Negeri 1 Gianyar',
            ] as $unitName => $defaultDescription) {
                $existing = DB::table('extracurriculars')
                    ->whereRaw('LOWER(TRIM(name)) = ?', [strtolower($unitName)])
                    ->first();

                if ($existing) {
                    DB::table('extracurriculars')
                        ->where('id', $existing->id)
                        ->update([
                            'unit_type'  => 'organisasi',
                            'is_active'  => true,
                            'updated_at' => $now,
                        ]);
                } else {
                    DB::table('extracurriculars')->insert([
                        'name'        => $unitName,
                        'unit_type'   => 'organisasi',
                        'description' => $defaultDescription,
                        'max_members' => 100,
                        'is_active'   => true,
                        'created_at'  => $now,
                        'updated_at'  => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('extracurricular_students') && Schema::hasColumn('extracurricular_students', 'position')) {
            Schema::table('extracurricular_students', function (Blueprint $table) {
                $table->dropColumn('position');
            });
        }

        if (Schema::hasTable('extracurricular_members') && Schema::hasColumn('extracurricular_members', 'position')) {
            Schema::table('extracurricular_members', function (Blueprint $table) {
                $table->dropColumn('position');
            });
        }
    }
};
