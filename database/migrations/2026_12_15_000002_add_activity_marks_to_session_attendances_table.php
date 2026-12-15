<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('session_attendances', function (Blueprint $table) {
            if (! Schema::hasColumn('session_attendances', 'active_marks')) {
                $table->unsignedSmallInteger('active_marks')->default(0)->after('note');
            }
            if (! Schema::hasColumn('session_attendances', 'disruptive_marks')) {
                $table->unsignedSmallInteger('disruptive_marks')->default(0)->after('active_marks');
            }
        });
    }

    public function down(): void
    {
        Schema::table('session_attendances', function (Blueprint $table) {
            if (Schema::hasColumn('session_attendances', 'disruptive_marks')) {
                $table->dropColumn('disruptive_marks');
            }
            if (Schema::hasColumn('session_attendances', 'active_marks')) {
                $table->dropColumn('active_marks');
            }
        });
    }
};
