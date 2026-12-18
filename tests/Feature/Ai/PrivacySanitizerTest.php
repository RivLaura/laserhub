<?php

use App\Models\ExperienceRevision;
use App\Services\Ai\PrivacySanitizer;
use Database\Seeders\AiExperienceSeeder;
use Illuminate\Support\Facades\Storage;

function privacySanitizer(): PrivacySanitizer
{
    return new PrivacySanitizer;
}

test('reemplaza cada dato personal por su marcador', function (string $text, string $expected) {
    expect(privacySanitizer()->clean($text))->toBe($expected)
        ->and(privacySanitizer()->clean($expected))->toBe($expected);
})->with([
    'correo' => ['Escribime a juan.perez@mail.com', 'Escribime a [correo omitido]'],
    'correo con subdominio' => ['ventas@taller.com.ar', '[correo omitido]'],
    'URL https' => ['Mirá https://mitaller.com/trabajos?id=3', 'Mirá [enlace omitido]'],
    'URL http con punto final' => ['Está en http://mitaller.com.', 'Está en [enlace omitido].'],
    'URL con www' => ['Visitá www.mitaller.com.ar', 'Visitá [enlace omitido]'],
    'URL con credenciales' => ['https://usuario:clave@host.com/a', '[enlace omitido]'],
    'usuario de red' => ['Seguime en @mitaller_laser', 'Seguime en [usuario omitido]'],
    'teléfono con prefijo' => ['Llamame al +54 9 11 1234-5678', 'Llamame al [número omitido]'],
    'teléfono con espacios' => ['11 4567 8901', '[número omitido]'],
    'teléfono con guion' => ['Celular 11 4567-8901', 'Celular [número omitido]'],
    'CUIT' => ['CUIT 20-12345678-9', 'CUIT [número omitido]'],
    'DNI con puntos' => ['DNI 12.345.678', 'DNI [número omitido]'],
    'DNI con puntos de 7 dígitos' => ['DNI 1.234.567', 'DNI [número omitido]'],
    'DNI sin separadores' => ['DNI 12345678', 'DNI [número omitido]'],
    'nombre identificado' => ['Mi nombre es Alba Ejemplo, escribí sobre la muestra.', 'Mi nombre es [nombre omitido], escribí sobre la muestra.'],
    'dirección identificada' => ['Domicilio: Calle Imaginaria 731, piso 2.', 'Domicilio: [dirección omitida].'],
    'pasaporte alfanumérico' => ['Pasaporte: ZZ123456', 'Pasaporte: [número omitido]'],
    'teléfono con código entre paréntesis' => ['Teléfono: (00) 0000-0000', 'Teléfono: [número omitido]'],
    'correo con arroba codificada' => ['muestra&#64;example.test', '[correo omitido]'],
]);

test('un error de codificación omite el contenido completo', function () {
    $sanitizer = privacySanitizer();
    $invalid = "Dato privado ficticio muestra@example.test\xFF";

    expect($sanitizer->clean($invalid))->toBe(PrivacySanitizer::OMITTED)
        ->and($sanitizer->clean(PrivacySanitizer::OMITTED))->toBe(PrivacySanitizer::OMITTED)
        ->and($sanitizer->cleanEvidenceField($invalid))->toBeNull();
});

test('no altera los valores técnicos', function (string $text) {
    expect(privacySanitizer()->clean($text))->toBe($text);
})->with([
    'porcentaje' => 'Potencia 70 %',
    'velocidad' => '1200 mm/s',
    'velocidad con punto de miles' => '1.200 mm/s',
    'velocidad por minuto' => '2000 mm/min',
    'frecuencia' => '30 kHz',
    'decimal con coma' => 'Intervalo 0,05 mm',
    'decimal con punto' => 'Intervalo 0.08 mm',
    'longitud de onda' => '1064 nm',
    'resolución' => '300 DPI',
    'aleación' => 'acero 304',
    'pasadas' => '2 pasadas',
    'potencia nominal' => 'Láser de 20 W',
    'micrones' => '10.6 µm',
    'ángulo' => 'Ángulo 45°',
    'dimensiones' => 'Pieza de 100 x 50 mm',
    'año' => 'Probado en 2026',
    'versión de software' => 'LightBurn 1.1.4',
    'año y velocidad juntos' => 'En 2026 1200 mm/s',
    'número grande con unidad' => '1.200.000 mm',
    'nombres de catálogo sin señal personal' => 'Modelo Alfa Beta con Sustrato Gamma y Programa Delta',
    'identificador técnico alfanumérico' => 'Serie AX12345678 y referencia 2.1.3',
]);

test('en un texto mixto enmascara los datos personales y conserva los técnicos', function () {
    expect(privacySanitizer()->clean('Contactame a juan@mail.com o al 11 4567-8901; usé 70 % y 1200 mm/s'))
        ->toBe('Contactame a [correo omitido] o al [número omitido]; usé 70 % y 1200 mm/s');
});

test('un texto sin datos personales queda idéntico', function () {
    $text = "Grabado en cuero vegetal: 25 %, 200 mm/s, 318 DPI, 2 pasadas.\nDesenfocar 1 mm y sellar con cera.";

    expect(privacySanitizer()->clean($text))->toBe($text)
        ->and(privacySanitizer()->clean(''))->toBe('');
});

test('no hay falsos positivos en los textos de las experiencias demo', function () {
    Storage::fake('experience_photos');
    $this->seed(AiExperienceSeeder::class);

    $revisions = ExperienceRevision::with(['technicalParameters', 'hatchConfigurations.hatchParameters'])->get();
    $texts = [];

    foreach ($revisions as $revision) {
        $texts[] = [$revision->title, $revision->description, $revision->result, $revision->observations,
            $revision->design_characteristics, $revision->material_variant, $revision->material_color];

        foreach ($revision->technicalParameters as $parameter) {
            $texts[] = [$parameter->name, $parameter->value, $parameter->unit, $parameter->observation,
                trim($parameter->value.' '.$parameter->unit)];
        }

        foreach ($revision->hatchConfigurations as $configuration) {
            $texts[] = [$configuration->name, $configuration->observation];

            foreach ($configuration->hatchParameters as $parameter) {
                $texts[] = [$parameter->name, $parameter->value, $parameter->unit, trim($parameter->value.' '.$parameter->unit)];
            }
        }
    }

    $texts = array_values(array_filter(array_merge(...$texts), fn (mixed $text): bool => is_string($text) && $text !== ''));
    $changed = array_values(array_filter($texts, fn (string $text): bool => privacySanitizer()->clean($text) !== $text));

    expect($revisions->count())->toBeGreaterThan(15)
        ->and(count($texts))->toBeGreaterThan(200)
        ->and($changed)->toBe([]);
});
