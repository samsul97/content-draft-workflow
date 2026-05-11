<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('open_claw_media_profiles', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('channel_group', 50);
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->json('platforms')->nullable();
            $table->string('storage_root')->default('uploads/fal_ai');
            $table->boolean('is_active')->default(true);
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('open_claw_media_profiles');
    }
};
