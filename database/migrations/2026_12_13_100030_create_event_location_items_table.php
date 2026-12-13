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
        Schema::create('event_location_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_location_id')->constrained('event_locations')->cascadeOnDelete();
            $table->string('item_code', 64);
            $table->string('item_name');
            $table->string('unit', 32)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['event_location_id', 'item_code'], 'uq_event_loc_items_loc_code');
            $table->index(['event_location_id', 'sort_order'], 'idx_event_loc_items_sort');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('event_location_items');
    }
};
