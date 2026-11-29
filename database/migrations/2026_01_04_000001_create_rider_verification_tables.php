<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Personal and vehicle details of a rider. Kept apart from "users" so that customers and
        // vendors do not carry empty rider columns.
        Schema::create('rider_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->date('date_of_birth');
            $table->string('vehicle_type', 50);
            $table->string('vehicle_brand_model', 100);
            $table->string('plate_number', 20);
            $table->string('vehicle_color', 50);
            $table->boolean('vehicle_in_own_name')->default(true);
            $table->string('profile_photo')->nullable(); // private disk path
            $table->timestamps();
        });

        // One row per document type per rider. Files live on the PRIVATE disk.
        Schema::create('rider_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('file_path');
            $table->string('original_name');
            $table->string('mime_type', 100);
            $table->string('status', 20)->default('pending'); // pending | approved | rejected
            $table->string('review_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rider_documents');
        Schema::dropIfExists('rider_profiles');
    }
};