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
        Schema::create('experience_revisions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('experience_id')
                ->constrained('experiences')
                ->restrictOnDelete();

            $table->unsignedInteger('version_number');

            $table->foreignId('material_id')
                ->constrained('materials')
                ->restrictOnDelete();

            $table->string('material_color')->nullable();
            $table->string('material_variant')->nullable();

            $table->decimal('material_thickness', 10, 3)->nullable();

            $table->string('material_thickness_unit', 30)->nullable();

            $table->foreignId('work_type_id')
                ->constrained('work_types')
                ->restrictOnDelete();

            $table->foreignId('laser_technology_id')
                ->nullable()
                ->constrained('laser_technologies')
                ->restrictOnDelete();

            $table->foreignId('machine_id')
                ->nullable()
                ->constrained('machines')
                ->restrictOnDelete();

            $table->foreignId('software_id')
                ->nullable()
                ->constrained('software')
                ->restrictOnDelete();

            $table->string('title');

            $table->text('description');

            $table->text('result');

            $table->text('observations')->nullable();

            $table->text('design_characteristics')->nullable();

            $table->timestamps();

            $table->unique([
                'experience_id',
                'version_number',
            ]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('experience_revisions');
    }
};
