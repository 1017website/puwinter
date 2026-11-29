<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('demo_videos', function (Blueprint $table) {
            $table->foreignId('grade_id')->nullable()->constrained('grades')->restrictOnDelete();
        });

        foreach (DB::table('grades')->get(['id', 'code']) as $grade) {
            foreach (['users', 'tryouts'] as $table) {
                DB::table($table)->whereNull('grade_id')->where('grade', $grade->code)
                    ->update(['grade_id' => $grade->id]);
            }
            if ($grade->code !== 'toefl') {
                DB::table('demo_videos')->where('category', $grade->code)->update(['grade_id' => $grade->id]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('demo_videos', fn (Blueprint $table) => $table->dropConstrainedForeignId('grade_id'));
    }
};
