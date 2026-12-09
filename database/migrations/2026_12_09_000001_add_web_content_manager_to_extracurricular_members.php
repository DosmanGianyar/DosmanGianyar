<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('extracurricular_members')) {
            Schema::table('extracurricular_members', function (Blueprint $table) {
                if (! Schema::hasColumn('extracurricular_members', 'can_manage_content')) {
                    $table->boolean('can_manage_content')->default(false)->after('role');
                }
                if (! Schema::hasColumn('extracurricular_members', 'content_managed_at')) {
                    $table->timestamp('content_managed_at')->nullable()->after('can_manage_content');
                }
                if (! Schema::hasColumn('extracurricular_members', 'content_managed_by')) {
                    $table->foreignId('content_managed_by')->nullable()->after('content_managed_at')
                        ->constrained('users')->nullOnDelete();
                }
            });
        }

        if (Schema::hasTable('extracurricular_students')) {
            Schema::table('extracurricular_students', function (Blueprint $table) {
                if (! Schema::hasColumn('extracurricular_students', 'can_manage_content')) {
                    $table->boolean('can_manage_content')->default(false)->after('role');
                }
                if (! Schema::hasColumn('extracurricular_students', 'content_managed_at')) {
                    $table->timestamp('content_managed_at')->nullable()->after('can_manage_content');
                }
                if (! Schema::hasColumn('extracurricular_students', 'content_managed_by')) {
                    $table->foreignId('content_managed_by')->nullable()->after('content_managed_at')
                        ->constrained('users')->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('extracurricular_students')) {
            Schema::table('extracurricular_students', function (Blueprint $table) {
                if (Schema::hasColumn('extracurricular_students', 'content_managed_by')) {
                    $table->dropConstrainedForeignId('content_managed_by');
                }
                $columns = collect(['content_managed_at', 'can_manage_content'])
                    ->filter(fn (string $column) => Schema::hasColumn('extracurricular_students', $column))
                    ->all();
                if ($columns) {
                    $table->dropColumn($columns);
                }
            });
        }

        if (Schema::hasTable('extracurricular_members')) {
            Schema::table('extracurricular_members', function (Blueprint $table) {
                if (Schema::hasColumn('extracurricular_members', 'content_managed_by')) {
                    $table->dropConstrainedForeignId('content_managed_by');
                }
                $columns = collect(['content_managed_at', 'can_manage_content'])
                    ->filter(fn (string $column) => Schema::hasColumn('extracurricular_members', $column))
                    ->all();
                if ($columns) {
                    $table->dropColumn($columns);
                }
            });
        }
    }
};
