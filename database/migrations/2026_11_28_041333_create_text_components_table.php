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
        Schema::create('text_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('text_library_entry_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('type');
            $table->text('text');
            $table->string('speaker')->nullable();
            $table->string('response_speaker')->nullable();
            $table->text('response_text')->nullable();
            $table->timestamps();

            $table->index(['text_library_entry_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('text_components');
    }
};
