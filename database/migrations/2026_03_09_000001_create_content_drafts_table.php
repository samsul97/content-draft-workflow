<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_drafts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('article_id')->nullable();
            $table->unsignedBigInteger('author_id')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->string('source')->default('manual');
            $table->string('status')->default('draft');
            $table->string('title');
            $table->string('slug')->nullable();
            $table->text('excerpt')->nullable();
            $table->longText('content')->nullable();
            $table->string('thumbnail')->nullable();
            $table->string('layout')->nullable();
            $table->json('images')->nullable();
            $table->integer('reading_time')->nullable();
            $table->json('toc')->nullable();
            $table->json('structured_data')->nullable();
            $table->string('canonical_url')->nullable();
            $table->longText('bibliography')->nullable();
            $table->json('tags')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            // Replace 'articles' and 'users' with your own table names
            $table->foreign('article_id')->references('id')->on('articles')->nullOnDelete();
            $table->foreign('author_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();

            $table->index(['status', 'source']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_drafts');
    }
};
