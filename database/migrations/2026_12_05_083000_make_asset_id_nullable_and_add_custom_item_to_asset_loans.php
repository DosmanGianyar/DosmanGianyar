<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asset_loans', function (Blueprint $table) {
            $table->dropForeign(['asset_id']);
            $table->unsignedBigInteger('asset_id')->nullable()->change();
            $table->foreign('asset_id')->references('id')->on('assets')->nullOnDelete();
            $table->string('custom_item_name', 255)->nullable()->after('asset_id');
        });
    }

    public function down(): void
    {
        Schema::table('asset_loans', function (Blueprint $table) {
            $table->dropColumn('custom_item_name');
            $table->dropForeign(['asset_id']);
            $table->unsignedBigInteger('asset_id')->nullable(false)->change();
            $table->foreign('asset_id')->references('id')->on('assets')->cascadeOnDelete();
        });
    }
};
