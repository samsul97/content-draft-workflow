<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_draft_revisions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('content_draft_id');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('event');
            $table->json('snapshot');
            $table->timestamps();

            $table->foreign('content_draft_id')
                ->references('id')
                ->on('content_drafts')
                ->cascadeOnDelete();

            $table->foreign('created_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->index(['content_draft_id', 'event']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_draft_revisions');
    }
};
