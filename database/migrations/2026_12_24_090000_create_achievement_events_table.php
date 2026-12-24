<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('achievement_events', function (Blueprint $table) {
            $table->id();
            $table->string('name', 200);
            $table->string('organizer', 200)->nullable();
            $table->string('field_category', 50)->nullable();
            $table->string('level', 30)->default('kabupaten');
            $table->string('curation_eligibility', 30)->default('candidate'); // curated_simt | candidate | not_curatable
            $table->string('event_url', 500)->nullable();
            $table->string('juknis_file')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('achievement_events');
    }
};
