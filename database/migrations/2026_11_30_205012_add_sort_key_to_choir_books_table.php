<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('choir_books', function (Blueprint $table) {
            $table->string('sort_key')->default('')->index()->after('name');
        });

        DB::table('choir_books')->update(['sort_key' => DB::raw('name')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('choir_books', function (Blueprint $table) {
            $table->dropColumn('sort_key');
        });
    }
};
