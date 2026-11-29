<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $userColumns = [
            'dapodik_id'            => fn (Blueprint $t) => $t->string('dapodik_id', 64)->nullable()->index(),
            'dapodik_registrasi_id' => fn (Blueprint $t) => $t->string('dapodik_registrasi_id', 64)->nullable(),
            'no_kk'                 => fn (Blueprint $t) => $t->string('no_kk', 32)->nullable(),
            'birth_certificate_no'  => fn (Blueprint $t) => $t->string('birth_certificate_no', 64)->nullable(),
            'postal_code'           => fn (Blueprint $t) => $t->string('postal_code', 12)->nullable(),
            'home_latitude'         => fn (Blueprint $t) => $t->decimal('home_latitude', 10, 7)->nullable(),
            'home_longitude'        => fn (Blueprint $t) => $t->decimal('home_longitude', 10, 7)->nullable(),
            'special_needs'         => fn (Blueprint $t) => $t->string('special_needs', 150)->nullable(),
            'registration_type'     => fn (Blueprint $t) => $t->string('registration_type', 80)->nullable(),
            'curriculum'            => fn (Blueprint $t) => $t->string('curriculum', 150)->nullable(),
            'prev_exam_no'          => fn (Blueprint $t) => $t->string('prev_exam_no', 64)->nullable(),
            'is_kip_recipient'      => fn (Blueprint $t) => $t->boolean('is_kip_recipient')->default(false),
            'kip_number'            => fn (Blueprint $t) => $t->string('kip_number', 64)->nullable(),
            'kip_name'              => fn (Blueprint $t) => $t->string('kip_name', 120)->nullable(),
            'is_kps_recipient'      => fn (Blueprint $t) => $t->boolean('is_kps_recipient')->default(false),
            'kps_number'            => fn (Blueprint $t) => $t->string('kps_number', 64)->nullable(),
            'is_pip_eligible'       => fn (Blueprint $t) => $t->boolean('is_pip_eligible')->default(false),
            'pip_eligible_reason'   => fn (Blueprint $t) => $t->string('pip_eligible_reason', 150)->nullable(),
            'father_nik'            => fn (Blueprint $t) => $t->string('father_nik', 32)->nullable(),
            'mother_nik'            => fn (Blueprint $t) => $t->string('mother_nik', 32)->nullable(),
            'guardian_nik'          => fn (Blueprint $t) => $t->string('guardian_nik', 32)->nullable(),
            'ptk_type'              => fn (Blueprint $t) => $t->string('ptk_type', 100)->nullable(),
            'study_field'           => fn (Blueprint $t) => $t->string('study_field', 150)->nullable(),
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
