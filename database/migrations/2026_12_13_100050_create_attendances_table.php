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
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_location_id')->constrained('event_locations')->cascadeOnDelete();
            $table->date('attendance_date');
            $table->string('subject_type', 32);
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('field_member_id')->nullable()->constrained('field_members')->restrictOnDelete();
            $table->foreignId('recorded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 32);
            $table->text('notes')->nullable();
            $table->string('photo_path');
            $table->decimal('latitude', 10, 8);
            $table->decimal('longitude', 11, 8);
            $table->double('accuracy_m')->nullable();
            $table->timestamp('captured_at');
            $table->timestamps();

            $table->index(['event_location_id', 'attendance_date', 'subject_type'], 'idx_attendances_loc_date_subject');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
