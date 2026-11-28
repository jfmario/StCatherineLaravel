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
        Schema::create('text_library_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('music_library_chapter_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('sort_key')->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('text_library_entries');
    }
};
