<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Training umum tidak lagi memerlukan OJT, sehingga peserta yang sudah lulus post-test dianggap selesai. */
    public function up(): void
    {
        DB::table('training_enrollments')
            ->whereNotNull('post_test_completed_at')
            ->whereIn('training_id', DB::table('trainings')->where('is_general', true)->select('id'))
            ->update(['status' => 'passed', 'ojt_status' => 'approved']);
    }

    public function down(): void
    {
        // Status sebelumnya tidak disimpan, sehingga tidak dapat dikembalikan.
    }
};
