<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('homeroom_legers')) {
            return;
        }

        Schema::table('homeroom_legers', function (Blueprint $table) {
            if (! Schema::hasColumn('homeroom_legers', 'source_type')) {
                $table->string('source_type', 20)->default('excel')->after('source_filename');
            }
            if (! Schema::hasColumn('homeroom_legers', 'semester_id')) {
                $table->string('semester_id', 10)->nullable()->index()->after('semester');
            }
            if (! Schema::hasColumn('homeroom_legers', 'erapor_rombel_id')) {
                $table->string('erapor_rombel_id', 64)->nullable()->after('school_class_id');
            }
            if (! Schema::hasColumn('homeroom_legers', 'homeroom_teacher_name')) {
                $table->string('homeroom_teacher_name', 120)->nullable()->after('teacher_id');
            }
            if (! Schema::hasColumn('homeroom_legers', 'synced_at')) {
                $table->timestamp('synced_at')->nullable()->after('tied_groups_count');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('homeroom_legers')) {
            return;
        }

        Schema::table('homeroom_legers', function (Blueprint $table) {
            foreach (['synced_at', 'homeroom_teacher_name', 'erapor_rombel_id', 'semester_id', 'source_type'] as $col) {
                if (Schema::hasColumn('homeroom_legers', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
