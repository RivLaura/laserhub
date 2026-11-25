# Consultas fuera de tema (SCRUM-196)

`App\Services\Ai\TopicGuard::check($question)` decide si una consulta es del dominio de Comunidad Láser: grabado y corte láser (materiales, máquinas, tecnologías, software, tipos de trabajo y configuraciones).

- No llama al modelo, no hace peticiones HTTP y no consulta la base.
- SCRUM-160 lo llama **antes** de `EvidenceStatus::assess()`. Si la consulta no está en tema, se responde con el aviso, sin recuperar experiencias ni gastar el proveedor de IA.
- Como toda respuesta, la de fuera de tema lleva igual la advertencia permanente (`disclaimer`, SCRUM-170). Ver [rag.md](rag.md#advertencia-permanente).

## Reglas

Términos en `config/ai.php` → `topic`, en minúscula y sin tildes. Se buscan como palabra completa (admiten plural) o, si terminan en `*`, como comienzo de palabra.

| # | Regla | Resultado |
|---|---|---|
| 1 | Menciona un material del catálogo o un alias, una tecnología o un término fuerte del oficio (`strong_terms`: láser, LightBurn, overscan, hatch, DPI, lente, extracción de humo…) | `in_scope` |
| 2 | Menciona un término débil (`weak_terms`: potencia, velocidad, humo, contraste…) junto a un tipo de trabajo o a otro término débil, y no hay contexto ajeno | `in_scope` |
| 3 | Menciona un tema cercano que no es la especialidad (`related_terms`: CNC, impresión 3D, Arduino, sublimación…) | `related`: aviso `out_of_scope_related` |
| 4 | Cualquier otro caso | `out_of_scope`: aviso `out_of_scope` |

La regla 2 viene de TifTEST: cubre las preguntas de concepto, diagnóstico y seguridad que no nombran material ni software ("¿cómo influye la potencia en el grabado?", "¿qué hacer ante un incendio dentro de la máquina?").

**Un tipo de trabajo solo no alcanza.** "Grabar un video", "cortar el pasto" y "marcar un gol" quedan fuera de tema. Las palabras de `off_topic_context` (video, pasto, gol, pelo…) además anulan la regla 2: "grabar la velocidad de un video" sigue fuera de tema. En cambio, un tipo de trabajo junto a un término fuerte sí está en tema: "¿cómo grabar más rápido con LightBurn?".

## Ejemplos

| En tema | Relacionadas | Fuera de tema |
|---|---|---|
| ¿cómo grabo pizarra? | configuración de una CNC router | ¿Cuál es la capital de Francia? |
| parámetros para cortar MDF de 3 mm | ¿qué impresora 3D me recomiendan? | receta de torta de chocolate |
| marcar acero inoxidable con fibra | programar un Arduino | grabar un video para YouTube |
| ¿qué es el overscan en LightBurn? | ¿Qué es CNC? | cortar el pasto |
| humo al cortar acrílico | | marcar un gol |
| láser de diodo de 10 W | | hola |

## Resultado sobre el banco de preguntas

Banco: `tests/Fixtures/ai/banco-preguntas.json`, copia sin modificar del banco de la auditoría de TifTEST (80 preguntas).

| Categoría | Preguntas | En tema | Relacionadas | Fuera de tema |
|---|---|---|---|---|
| A. Conceptos | 12 | 10 | 0 | 2 |
| B. Materiales | 10 | 9 | 0 | 1 |
| C. Configuración | 10 | 9 | 0 | 1 |
| D. Problemas | 9 | 8 | 0 | 1 |
| E. Software y archivos | 10 | 10 | 0 | 0 |
| F. Seguridad | 8 | 7 | 0 | 1 |
| **A–F** | **59** | **53 (89,8 %)** | 0 | 6 |
| G. Relacionadas | 10 | 1 | 9 | 0 |
| H. Fuera del dominio | 11 | 0 | 0 | 11 |

- La única de G que queda en tema es "¿Qué diferencia existe entre impresión 3D y corte láser?", porque nombra el corte láser.
- Quedan afuera de A–F:
  - ¿Cuál es la diferencia entre grabado y corte?
  - ¿Qué sucede al aumentar la velocidad?
  - ¿Por qué algunos plásticos son peligrosos?
  - ¿Cuándo conviene utilizar varias pasadas?
  - ¿Cómo detectar problemas de alineación?
  - ¿Qué riesgos tiene trabajar sin ventilación adecuada?

La calibración fina de las listas se hace en SCRUM-203, con este mismo banco.
