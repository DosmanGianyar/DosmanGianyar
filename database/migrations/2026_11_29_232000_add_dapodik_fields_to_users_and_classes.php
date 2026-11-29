<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $textUserColumns = [
            'dapodik_registrasi_id',
            'no_kk',
            'birth_certificate_no',
            'postal_code',
            'special_needs',
            'registration_type',
            'curriculum',
            'prev_exam_no',
            'kip_number',
            'kip_name',
            'kps_number',
            'pip_eligible_reason',
            'father_nik',
            'mother_nik',
            'guardian_nik',
            'ptk_type',
            'study_field',
        ];

        // Bebaskan kapasitas row-size VARCHAR pada MySQL bila migrasi sempat berjalan sebagian
        if (DB::getDriverName() === 'mysql') {
            $existingToText = array_values(array_filter(
                $textUserColumns,
                fn (string $col) => Schema::hasColumn('users', $col)
            ));

            if (! empty($existingToText)) {
                $modifyClauses = array_map(fn (string $c) => "MODIFY `{$c}` TEXT NULL", $existingToText);
                DB::statement('ALTER TABLE `users` ' . implode(', ', $modifyClauses));
            }
        }

        $userColumns = [
            'dapodik_id'            => fn (Blueprint $t) => $t->string('dapodik_id', 64)->nullable()->index(),
            'dapodik_registrasi_id' => fn (Blueprint $t) => $t->text('dapodik_registrasi_id')->nullable(),
            'no_kk'                 => fn (Blueprint $t) => $t->text('no_kk')->nullable(),
            'birth_certificate_no'  => fn (Blueprint $t) => $t->text('birth_certificate_no')->nullable(),
            'postal_code'           => fn (Blueprint $t) => $t->text('postal_code')->nullable(),
            'home_latitude'         => fn (Blueprint $t) => $t->decimal('home_latitude', 10, 7)->nullable(),
            'home_longitude'        => fn (Blueprint $t) => $t->decimal('home_longitude', 10, 7)->nullable(),
            'special_needs'         => fn (Blueprint $t) => $t->text('special_needs')->nullable(),
            'registration_type'     => fn (Blueprint $t) => $t->text('registration_type')->nullable(),
            'curriculum'            => fn (Blueprint $t) => $t->text('curriculum')->nullable(),
            'prev_exam_no'          => fn (Blueprint $t) => $t->text('prev_exam_no')->nullable(),
            'is_kip_recipient'      => fn (Blueprint $t) => $t->boolean('is_kip_recipient')->default(false),
            'kip_number'            => fn (Blueprint $t) => $t->text('kip_number')->nullable(),
            'kip_name'              => fn (Blueprint $t) => $t->text('kip_name')->nullable(),
            'is_kps_recipient'      => fn (Blueprint $t) => $t->boolean('is_kps_recipient')->default(false),
            'kps_number'            => fn (Blueprint $t) => $t->text('kps_number')->nullable(),
            'is_pip_eligible'       => fn (Blueprint $t) => $t->boolean('is_pip_eligible')->default(false),
            'pip_eligible_reason'   => fn (Blueprint $t) => $t->text('pip_eligible_reason')->nullable(),
            'father_nik'            => fn (Blueprint $t) => $t->text('father_nik')->nullable(),
            'mother_nik'            => fn (Blueprint $t) => $t->text('mother_nik')->nullable(),
            'guardian_nik'          => fn (Blueprint $t) => $t->text('guardian_nik')->nullable(),
            'ptk_type'              => fn (Blueprint $t) => $t->text('ptk_type')->nullable(),
            'study_field'           => fn (Blueprint $t) => $t->text('study_field')->nullable(),
        ];

        $missingUserCols = [];
        foreach ($userColumns as $col => $def) {
            if (! Schema::hasColumn('users', $col)) {
                $missingUserCols[$col] = $def;
            }
        }

        if (! empty($missingUserCols)) {
            Schema::table('users', function (Blueprint $table) use ($missingUserCols) {
                foreach ($missingUserCols as $def) {
                    $def($table);
                }
            });
        }

        $classColumns = [
            'dapodik_id'  => fn (Blueprint $t) => $t->string('dapodik_id', 64)->nullable()->index(),
            'curriculum'  => fn (Blueprint $t) => $t->string('curriculum', 150)->nullable(),
            'semester_id' => fn (Blueprint $t) => $t->string('semester_id', 16)->nullable(),
            'room_name'   => fn (Blueprint $t) => $t->string('room_name', 100)->nullable(),
        ];

        $missingClassCols = [];
        foreach ($classColumns as $col => $def) {
            if (! Schema::hasColumn('classes', $col)) {
                $missingClassCols[$col] = $def;
            }
        }

        if (! empty($missingClassCols)) {
            Schema::table('classes', function (Blueprint $table) use ($missingClassCols) {
                foreach ($missingClassCols as $def) {
                    $def($table);
                }
            });
        }
    }

    public function down(): void
    {
        $userCols = [
            'dapodik_id', 'dapodik_registrasi_id', 'no_kk', 'birth_certificate_no',
            'postal_code', 'home_latitude', 'home_longitude', 'special_needs',
            'registration_type', 'curriculum', 'prev_exam_no', 'is_kip_recipient',
            'kip_number', 'kip_name', 'is_kps_recipient', 'kps_number',
            'is_pip_eligible', 'pip_eligible_reason', 'father_nik', 'mother_nik',
            'guardian_nik', 'ptk_type', 'study_field',
        ];

        $dropUser = array_values(array_filter($userCols, fn ($c) => Schema::hasColumn('users', $c)));
        if (! empty($dropUser)) {
            Schema::table('users', function (Blueprint $table) use ($dropUser) {
                $table->dropColumn($dropUser);
            });
        }

        $classCols = ['dapodik_id', 'curriculum', 'semester_id', 'room_name'];
        $dropClass = array_values(array_filter($classCols, fn ($c) => Schema::hasColumn('classes', $c)));
        if (! empty($dropClass)) {
            Schema::table('classes', function (Blueprint $table) use ($dropClass) {
                $table->dropColumn($dropClass);
            });
        }
    }
};
