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
        if (! Schema::hasTable('files')) {
            Schema::create('files', function (Blueprint $table) {
                $table->id();
                $table->morphs('attachable');
                $table->string('name');
                $table->string('path');
                $table->string('mime_type');
                $table->unsignedBigInteger('size');
                $table->string('type');
                $table->string('disk')->default('public_s3');
                $table->timestamps();
            });
        }

        // Add index separately to avoid duplicate index error
        if (Schema::hasTable('files') && ! $this->indexExists('files', 'files_attachable_type_attachable_id_index')) {
            Schema::table('files', function (Blueprint $table) {
                $table->index(['attachable_type', 'attachable_id'], 'files_attachable_type_attachable_id_index');
            });
        }
    }

    private function indexExists(string $table, string $index): bool
    {
        $connection = Schema::getConnection();
        $schemaManager = $connection->getDoctrineSchemaManager();
        $indexes = $schemaManager->listTableIndexes($table);

        return isset($indexes[$index]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('files');
    }
};
