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
        Schema::create('moderations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('experience_revision_id')
                ->constrained('experience_revisions')
                ->restrictOnDelete();

            $table->foreignId('moderator_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->enum('decision', [
                'approved',
                'rejected',
            ]);

            $table->text('reason')->nullable();
            $table->text('observation')->nullable();
            $table->timestamp('reviewed_at');
            $table->string('review_type')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('moderations');
    }
};
