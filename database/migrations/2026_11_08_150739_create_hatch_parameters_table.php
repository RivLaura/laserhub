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
        Schema::create('hatch_parameters', function (Blueprint $table) {
            $table->id();

            $table->foreignId('hatch_configuration_id')
                ->constrained('hatch_configurations')
                ->restrictOnDelete();

            $table->string('name');
            $table->string('value');
            $table->string('unit')->nullable();
            $table->string('value_type');
            $table->unsignedInteger('display_order')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('hatch_parameters');
    }
};
