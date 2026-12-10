<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('extracurricular_teachers')) {
            Schema::table('extracurricular_teachers', function (Blueprint $table) {
                if (! Schema::hasColumn('extracurricular_teachers', 'position')) {
                    $table->string('position', 160)->nullable()->after('teacher_id');
                }
                if (! Schema::hasColumn('extracurricular_teachers', 'division')) {
                    $table->string('division', 180)->nullable()->after('position');
                }
                if (! Schema::hasColumn('extracurricular_teachers', 'period')) {
                    $table->string('period', 30)->nullable()->default('2026/2027')->after('division');
                }
                if (! Schema::hasColumn('extracurricular_teachers', 'sk_number')) {
                    $table->string('sk_number', 100)->nullable()->after('period');
                }
            });
        }

        if (Schema::hasTable('extracurricular_members')) {
            Schema::table('extracurricular_members', function (Blueprint $table) {
                if (! Schema::hasColumn('extracurricular_members', 'division')) {
                    $table->string('division', 180)->nullable()->after('position');
                }
                if (! Schema::hasColumn('extracurricular_members', 'period')) {
                    $table->string('period', 30)->nullable()->default('2026/2027')->after('division');
                }
                if (! Schema::hasColumn('extracurricular_members', 'sk_number')) {
                    $table->string('sk_number', 100)->nullable()->after('period');
                }
            });
        }

        if (Schema::hasTable('extracurricular_students')) {
            Schema::table('extracurricular_students', function (Blueprint $table) {
                if (! Schema::hasColumn('extracurricular_students', 'division')) {
                    $table->string('division', 180)->nullable()->after('position');
                }
                if (! Schema::hasColumn('extracurricular_students', 'period')) {
                    $table->string('period', 30)->nullable()->default('2026/2027')->after('division');
                }
                if (! Schema::hasColumn('extracurricular_students', 'sk_number')) {
                    $table->string('sk_number', 100)->nullable()->after('period');
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['extracurricular_teachers', 'extracurricular_members', 'extracurricular_students'] as $tbl) {
            if (! Schema::hasTable($tbl)) {
                continue;
            }
            Schema::table($tbl, function (Blueprint $table) use ($tbl) {
                foreach (['sk_number', 'period', 'division'] as $col) {
                    if (Schema::hasColumn($tbl, $col)) {
                        $table->dropColumn($col);
                    }
                }
                if ($tbl === 'extracurricular_teachers' && Schema::hasColumn($tbl, 'position')) {
                    $table->dropColumn('position');
                }
            });
        }
    }
};
