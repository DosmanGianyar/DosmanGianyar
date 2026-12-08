<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('holidays', function (Blueprint $table) {
            $table->date('end_date')->nullable()->after('date');
            $table->index(['date', 'end_date']);
        });

        // Gabungkan otomatis baris hari libur berurutan yang memiliki deskripsi, jenis, dan cakupan sama
        $rows = DB::table('holidays')
            ->orderBy('description')
            ->orderBy('type')
            ->orderBy('applies_to')
            ->orderBy('date')
            ->get();

        $groups = [];
        foreach ($rows as $row) {
            $classIds = DB::table('holiday_class')
                ->where('holiday_id', $row->id)
                ->orderBy('school_class_id')
                ->pluck('school_class_id')
                ->implode(',');

            $key = implode('|', [$row->description, $row->type, $row->applies_to, $classIds]);
            $groups[$key][] = $row;
        }

        foreach ($groups as $items) {
            if (count($items) <= 1) {
                continue;
            }

            $runStart = $items[0];
            $prevDate = Carbon::parse($items[0]->date);
            $toDelete = [];

            for ($i = 1; $i < count($items); $i++) {
                $curr = $items[$i];
                $currDate = Carbon::parse($curr->date);

                if ($currDate->equalTo($prevDate) || $currDate->equalTo($prevDate->copy()->addDay())) {
                    $prevDate = $currDate;
                    $toDelete[] = $curr->id;
                } else {
                    if ($prevDate->gt(Carbon::parse($runStart->date))) {
                        DB::table('holidays')->where('id', $runStart->id)->update([
                            'end_date' => $prevDate->toDateString(),
                        ]);
                    }
                    $runStart = $curr;
                    $prevDate = $currDate;
                }
            }

            if ($prevDate->gt(Carbon::parse($runStart->date))) {
                DB::table('holidays')->where('id', $runStart->id)->update([
                    'end_date' => $prevDate->toDateString(),
                ]);
            }

            if (! empty($toDelete)) {
                DB::table('holidays')->whereIn('id', $toDelete)->delete();
            }
        }
    }

    public function down(): void
    {
        Schema::table('holidays', function (Blueprint $table) {
            $table->dropIndex(['date', 'end_date']);
            $table->dropColumn('end_date');
        });
    }
};
