<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('open_claw_media_assets', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('open_claw_media_profile_id')
                ->constrained('open_claw_media_profiles')
                ->cascadeOnDelete();
            $table->string('batch_key')->nullable()->index();
            $table->string('source_driver', 50)->default('openclaw');
            $table->string('asset_type', 50)->index();
            $table->string('status', 50)->default('stored')->index();
            $table->string('filename');
            $table->string('original_name')->nullable();
            $table->string('disk', 50)->default('local');
            $table->string('path');
            $table->string('mime_type')->nullable();
            $table->string('extension', 20)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('checksum')->nullable()->index();
            $table->text('remote_url')->nullable();
            $table->text('public_url')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('open_claw_media_assets');
    }
};
