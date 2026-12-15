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
        Schema::table('event_location_items', function (Blueprint $table) {
            $table->unsignedInteger('quantity')->default(1)->after('item_name');
            $table->text('description')->nullable()->after('unit');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('event_location_items', function (Blueprint $table) {
            $table->dropColumn(['quantity', 'description']);
        });
    }
};
