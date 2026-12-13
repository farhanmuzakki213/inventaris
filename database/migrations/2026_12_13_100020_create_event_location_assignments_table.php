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
        Schema::create('event_location_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_location_id')->constrained('event_locations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('assignment_role', 32);
            $table->timestamps();

            $table->unique(
                ['event_location_id', 'user_id', 'assignment_role'],
                'uq_event_loc_assign_loc_user_role'
            );
            $table->index(['user_id', 'assignment_role'], 'idx_event_loc_assign_user_role');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('event_location_assignments');
    }
};
