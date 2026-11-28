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
        Schema::create('choir_book_pieces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('choir_book_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('type');
            $table->json('data');
            $table->string('page_preference')->nullable();
            $table->timestamps();

            $table->index(['choir_book_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('choir_book_pieces');
    }
};
