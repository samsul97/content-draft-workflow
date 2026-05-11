<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('open_claw_publish_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('open_claw_media_profile_id')
                ->constrained('open_claw_media_profiles')
                ->cascadeOnDelete();
            $table->foreignId('open_claw_media_asset_id')
                ->nullable()
                ->constrained('open_claw_media_assets')
                ->nullOnDelete();
            $table->string('batch_key')->nullable()->index();
            $table->string('platform', 50)->index();
            $table->string('status', 50)->index();
            $table->string('external_post_id')->nullable()->index();
            $table->text('external_url')->nullable();
            $table->text('message')->nullable();
            $table->json('payload')->nullable();
            $table->json('response')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('open_claw_publish_logs');
    }
};
