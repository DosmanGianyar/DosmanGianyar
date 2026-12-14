<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asset_loans', function (Blueprint $table) {
            if (! Schema::hasColumn('asset_loans', 'borrow_photo')) {
                $table->string('borrow_photo')->nullable()->after('purpose');
            }
            if (! Schema::hasColumn('asset_loans', 'return_photo')) {
                $table->string('return_photo')->nullable()->after('borrow_photo');
            }
            if (! Schema::hasColumn('asset_loans', 'returned_at')) {
                $table->timestamp('returned_at')->nullable()->after('return_photo');
            }
            if (! Schema::hasColumn('asset_loans', 'qr_code')) {
                $table->string('qr_code', 191)->nullable()->after('custom_item_name');
            }
        });
    }

    public function down(): void
    {
        Schema::table('asset_loans', function (Blueprint $table) {
            $cols = array_filter(
                ['borrow_photo', 'return_photo', 'returned_at', 'qr_code'],
                fn (string $c) => Schema::hasColumn('asset_loans', $c)
            );
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
