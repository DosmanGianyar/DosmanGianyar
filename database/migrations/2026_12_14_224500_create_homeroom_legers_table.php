<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('homeroom_legers')) {
            return;
        }

        Schema::create('homeroom_legers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('school_class_id')->nullable()->constrained('school_classes')->nullOnDelete();
            $table->string('class_name', 80);
            $table->string('academic_year', 40)->nullable();
            $table->string('semester', 30)->nullable();
            $table->string('title', 255);
            $table->string('source_filename', 255)->nullable();
            $table->longText('subjects_json');
            $table->longText('rankings_json');
            $table->unsignedInteger('total_students')->default(0);
            $table->unsignedInteger('tied_groups_count')->default(0);
            $table->timestamps();

            $table->index(['teacher_id', 'created_at']);
            $table->index(['school_class_id', 'academic_year', 'semester']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('homeroom_legers');
    }
};
