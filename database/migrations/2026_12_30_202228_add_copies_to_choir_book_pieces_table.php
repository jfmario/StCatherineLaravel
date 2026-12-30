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
        Schema::table('choir_book_pieces', function (Blueprint $table) {
            $table->unsignedInteger('copies')->default(1)->after('toc_name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('choir_book_pieces', function (Blueprint $table) {
            $table->dropColumn('copies');
        });
    }
};
