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
        Schema::create('item_documentation_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_item_documentation_id')
                ->constrained('activity_item_documentations', 'id', 'fk_item_doc_media_doc_id')
                ->cascadeOnDelete();
            $table->string('media_type', 20);
            $table->string('file_path');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size_bytes');
            $table->timestamps();

            $table->index(['activity_item_documentation_id', 'media_type'], 'idx_item_doc_media_type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('item_documentation_media');
    }
};
