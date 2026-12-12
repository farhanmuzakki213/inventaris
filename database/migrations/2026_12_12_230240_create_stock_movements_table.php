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
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->string('reference_number', 64)->unique();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('type', 10);
            $table->decimal('quantity', 15, 2);
            $table->text('notes')->nullable();
            $table->decimal('captured_latitude', 10, 8);
            $table->decimal('captured_longitude', 11, 8);
            $table->double('location_accuracy_m')->nullable();
            $table->timestamp('captured_at');
            $table->timestamps();

            $table->index(['location_id', 'type', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
