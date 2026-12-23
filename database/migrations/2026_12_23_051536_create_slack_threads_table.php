<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('slack_threads', function (Blueprint $table) {
            $table->id();
            $table->string('channel_id');
            $table->string('thread_ts');
            $table->string('conversation_id', 36)->nullable();
            $table->timestamps();

            $table->unique(['channel_id', 'thread_ts']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('slack_threads');
    }
};
