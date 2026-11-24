# Contexto técnico controlado (SCRUM-161)

`App\Services\Ai\Knowledge\RevisionTechnicalText` arma el texto técnico de una revisión. Es lo único de una experiencia que sale hacia el modelo.

## Qué se envía y qué no

**Se envía**, una línea por dato y omitiendo los vacíos, en este orden:

1. título y descripción;
2. material (base, variante, color y espesor), tipo de trabajo, tecnología, máquina y software;
3. características del diseño;
4. parámetros y bloques Hatch, por `display_order`;
5. resultado y observaciones.

**Nunca se envía:**
- datos del autor (usuario, nombre, apellido, correo);
- fotos (ruta, nombre de archivo, texto alternativo);
- moderaciones (motivo, observación, moderador);
- estados y fechas;
- IDs internos.

Las referencias `experience_id` y `revision_id` las agrega quien arma la respuesta (SCRUM-160/168), fuera del texto.

La clase no sanitiza: `AiManager` pasa todo lo que sale hacia cualquier proveedor por `PrivacySanitizer` (SCRUM-173). Así también queda cubierto un dato personal que el autor haya escrito en un texto libre.

## Por qué se lee de la revisión

Cada versión de una experiencia es una revisión distinta. Leer de la revisión vigente y aprobada (la elige SCRUM-159) permite rastrear cada respuesta hasta la versión exacta que se aprobó. Si la experiencia se corrige o se modifica, el texto cambia solo cuando se aprueba la versión nueva.

## Regla máquina / tecnología

- Con máquina, la tecnología se toma de la máquina; la revisión guarda `laser_technology_id` en `null`.
- Sin máquina, se usa la tecnología de la revisión.

En la línea `Máquina`, la marca no se repite si el nombre ya empieza con ella, y la potencia nominal no se repite si ya figura en el nombre.

## Uso

```php
$revisions = ExperienceRevision::with(RevisionTechnicalText::eagerLoads())->...->get();

$text = app(RevisionTechnicalText::class)->technical($revision);   // para el modelo y los embeddings
$summary = app(RevisionTechnicalText::class)->summary($revision);  // para las fuentes (168) y la validación (199)
```

Quien recupere revisiones tiene que precargar `eagerLoads()`. Con eso, `technical()` y `summary()` no hacen ninguna consulta.

Formato de los parámetros:
- `Nombre: valor unidad (observación)`;
- los booleanos salen como `sí` o `no`;
- los grados van sin espacio (`45°`);
- cada bloque Hatch va en su propia línea, `Hatch <nombre o "Bloque N"> (observación): …`.

## Ejemplo (datos demo de `AiExperienceSeeder`)

`technical()` del acero inoxidable, con máquina de fibra y dos bloques Hatch:

```
Título: Marcado láser en acero inoxidable 304 - Códigos QR industriales
Descripción: Marcado negro (annealing) de códigos QR sobre placas de acero inoxidable.
Material: Metal (Acero inoxidable AISI 304, 1.5 mm)
Tipo de trabajo: Marcado
Tecnología: Fibra
Máquina: Raycus 20W Fibra (JPT MOPA)
Software: EzCad2
Características del diseño: Código QR de 20 × 20 mm
Parámetros: Potencia: 60 %; Velocidad: 800 mm/s; Frecuencia: 30 kHz; Ancho de pulso: 100 ns; Pasadas: 1; Enfoque: Superficie; Aire asistido: no
Hatch Relleno principal (Define el contraste del QR.): Ángulo: 45°; Intervalo: 0.03 mm; Patrón: Bidireccional
Hatch Pasada cruzada: Ángulo: 135°; Intervalo: 0.03 mm; Patrón: Bidireccional
Resultado: Marcado negro de alto contraste (annealing), sin relieve, resistente a la corrosión. QR legible con un teléfono.
Observaciones: Solo con láser de fibra o MOPA: el CO2 no marca acero sin recubrimiento. La frecuencia y el ancho de pulso son críticos. Desengrasar con alcohol antes.
```

`summary()` de la misma revisión:

```json
{
  "title": "Marcado láser en acero inoxidable 304 - Códigos QR industriales",
  "material": "Metal (Acero inoxidable AISI 304, 1.5 mm)",
  "work_type": "Marcado",
  "technology": "Fibra",
  "machine": "Raycus 20W Fibra (JPT MOPA)",
  "software": "EzCad2",
  "parameters": [
    "Parámetros: Potencia: 60 %; Velocidad: 800 mm/s; Frecuencia: 30 kHz; Ancho de pulso: 100 ns; Pasadas: 1; Enfoque: Superficie; Aire asistido: no",
    "Hatch Relleno principal (Define el contraste del QR.): Ángulo: 45°; Intervalo: 0.03 mm; Patrón: Bidireccional",
    "Hatch Pasada cruzada: Ángulo: 135°; Intervalo: 0.03 mm; Patrón: Bidireccional"
  ]
}
```

Los parámetros de los datos demo son ilustrativos y no son configuraciones recomendadas.
