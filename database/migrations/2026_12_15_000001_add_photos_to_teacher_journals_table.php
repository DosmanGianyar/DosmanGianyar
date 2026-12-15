<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('teacher_journals', 'photos')) {
            Schema::table('teacher_journals', function (Blueprint $table) {
                $table->json('photos')->nullable()->after('notes');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('teacher_journals', 'photos')) {
            Schema::table('teacher_journals', function (Blueprint $table) {
                $table->dropColumn('photos');
            });
        }
    }
};
