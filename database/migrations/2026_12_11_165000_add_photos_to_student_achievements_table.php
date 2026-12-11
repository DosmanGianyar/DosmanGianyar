<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('student_achievements', 'photos')) {
            Schema::table('student_achievements', function (Blueprint $table) {
                $table->json('photos')->nullable()->after('photo');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('student_achievements', 'photos')) {
            Schema::table('student_achievements', function (Blueprint $table) {
                $table->dropColumn('photos');
            });
        }
    }
};
