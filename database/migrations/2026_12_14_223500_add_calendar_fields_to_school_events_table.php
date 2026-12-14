<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('school_events', function (Blueprint $table) {
            if (! Schema::hasColumn('school_events', 'extracurricular_id')) {
                $table->foreignId('extracurricular_id')
                    ->nullable()
                    ->after('created_by')
                    ->constrained('extracurriculars')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('school_events', 'organizer_label')) {
                $table->string('organizer_label', 120)->nullable()->after('extracurricular_id');
            }
            if (! Schema::hasColumn('school_events', 'start_time')) {
                $table->string('start_time', 10)->nullable()->after('end_date');
            }
            if (! Schema::hasColumn('school_events', 'end_time')) {
                $table->string('end_time', 10)->nullable()->after('start_time');
            }
        });
    }

    public function down(): void
    {
        Schema::table('school_events', function (Blueprint $table) {
            if (Schema::hasColumn('school_events', 'extracurricular_id')) {
                $table->dropConstrainedForeignId('extracurricular_id');
            }
            $cols = array_filter(
                ['organizer_label', 'start_time', 'end_time'],
                fn (string $c) => Schema::hasColumn('school_events', $c)
            );
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
