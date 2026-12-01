<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('training_materials', function (Blueprint $table): void {
            $table->enum('tipe_media', ['text', 'image', 'video_gdrive', 'video_youtube', 'pdf', 'pptx'])->default('text')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('training_materials', function (Blueprint $table): void {
            $table->enum('tipe_media', ['text', 'image', 'video_gdrive', 'video_youtube', 'pdf'])->default('text')->change();
        });
    }
};
