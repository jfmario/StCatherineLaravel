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
        Schema::table('choir_books', function (Blueprint $table) {
            $table->string('subtitle')->nullable()->after('name');
            $table->text('instructions')->nullable()->after('target_copies');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('choir_books', function (Blueprint $table) {
            $table->dropColumn(['subtitle', 'instructions']);
        });
    }
};
