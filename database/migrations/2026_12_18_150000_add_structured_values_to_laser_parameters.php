<?php

use App\Support\LaserParameters\ReclassifyLaserParameters;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v1.2: parámetros láser estructurados.
 *
 * Suma a los parámetros técnicos y a los de Hatch el tipo reconocido (potencia, velocidad,
 * frecuencia, pasadas, intervalo de línea) y el valor en su unidad canónica. Las columnas
 * originales (name, value, unit) no cambian: lo que no se puede reconocer queda como estaba,
 * con kind en null, y se sigue mostrando como texto libre.
 */
return new class extends Migration
{
    private const TABLES = ['technical_parameters', 'hatch_parameters'];

    public function up(): void
    {
        foreach (self::TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->string('kind', 30)->nullable()->after('value_type');
                $table->decimal('normalized_value', 16, 6)->nullable()->after('kind');
                $table->string('normalized_unit', 10)->nullable()->after('normalized_value');
                $table->index(['kind', 'normalized_unit', 'normalized_value']);
            });
        }

        // Se recorren los registros existentes (también los de SampleDataSeeder).
        app(ReclassifyLaserParameters::class)->execute();
    }

    public function down(): void
    {
        foreach (self::TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropIndex(['kind', 'normalized_unit', 'normalized_value']);
                $table->dropColumn(['kind', 'normalized_value', 'normalized_unit']);
            });
        }
    }
};
