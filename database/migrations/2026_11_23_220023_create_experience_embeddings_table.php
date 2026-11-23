<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('experience_embeddings', function (Blueprint $table) {
            $table->id();

            $table->foreignId('experience_revision_id')
                ->constrained('experience_revisions')
                ->restrictOnDelete();

            $table->string('provider', 50);
            $table->string('model', 150);

            $table->unsignedInteger('dimensions');

            $table->json('vector');

            $table->char('content_hash', 64);

            $table->json('metadata')->nullable();

            $table->timestamps();

            $table->unique(
                ['experience_revision_id', 'provider', 'model'],
                'experience_embeddings_revision_provider_model_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('experience_embeddings');
    }
};
