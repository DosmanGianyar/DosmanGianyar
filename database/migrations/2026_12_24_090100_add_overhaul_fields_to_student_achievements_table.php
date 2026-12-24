<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_achievements', function (Blueprint $table) {
            $table->foreignId('achievement_event_id')
                ->nullable()
                ->after('category_id')
                ->constrained('achievement_events')
                ->nullOnDelete();

            $table->string('student_phone', 30)->nullable()->after('student_id');
            $table->string('report_type', 20)->default('juara')->after('is_curation'); // juara | partisipasi
            $table->boolean('certificate_pending')->default(false)->after('certificate');
            $table->boolean('publish_to_web')->default(true)->after('status');
            $table->text('web_description')->nullable()->after('description');
            $table->string('story_branch', 200)->nullable()->after('web_description');
            $table->string('story_scale', 200)->nullable()->after('story_branch');
            $table->text('story_quote')->nullable()->after('story_scale');
            $table->timestamp('last_reminded_at')->nullable()->after('curation_note');
            $table->text('last_reminded_note')->nullable()->after('last_reminded_at');

            $table->index(['report_type', 'status']);
            $table->index(['certificate_pending', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('student_achievements', function (Blueprint $table) {
            $table->dropIndex(['report_type', 'status']);
            $table->dropIndex(['certificate_pending', 'status']);
            $table->dropConstrainedForeignId('achievement_event_id');
            $table->dropColumn([
                'student_phone',
                'report_type',
                'certificate_pending',
                'publish_to_web',
                'web_description',
                'story_branch',
                'story_scale',
                'story_quote',
                'last_reminded_at',
                'last_reminded_note',
            ]);
        });
    }
};
