<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kode training cukup unik di dalam satu plant, sehingga plant berbeda boleh memakai kode yang sama.
     * Kode training yang sudah dihapus diarsipkan dengan akhiran unik, jadi indeks gabungan tetap aman.
     */
    public function up(): void
    {
        Schema::table('trainings', function (Blueprint $table): void {
            $table->dropUnique(['kode_training']);
            $table->unique(['plant', 'kode_training'], 'trainings_plant_kode_training_unique');
        });
    }

    public function down(): void
    {
        Schema::table('trainings', function (Blueprint $table): void {
            $table->dropUnique('trainings_plant_kode_training_unique');
            $table->unique('kode_training');
        });
    }
};
