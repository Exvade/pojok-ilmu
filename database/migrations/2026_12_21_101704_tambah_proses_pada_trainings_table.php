<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tahap proses training (misalnya Receiving, Production, Finish Goods). Kosong untuk training tanpa tahapan.
     */
    public function up(): void
    {
        Schema::table('trainings', function (Blueprint $table): void {
            $table->string('proses', 30)->nullable()->after('level')->index();
        });
    }

    public function down(): void
    {
        Schema::table('trainings', function (Blueprint $table): void {
            $table->dropIndex(['proses']);
            $table->dropColumn('proses');
        });
    }
};
