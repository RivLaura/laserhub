# Estado de implementación del asistente IA

## Retomar

Corte documental del 08/12/2026 · [SCRUM-249](https://comunidad-laser.atlassian.net/browse/SCRUM-249) · épica SCRUM-248.
**Aprobación documental definitiva.** Se cumplieron los 12 criterios de aceptación de SCRUM-249 (CA01 a CA12).
**Próxima actividad.** Volver a incorporar este registro al índice y validar el diff preparado antes del commit.
Luego corresponde abrir el Pull Request hacia `develop` y, tras su aprobación, integrar los cambios.
La etapa 0 del [roadmap](roadmap-v2.md) queda sujeta a autorización independiente.

AGENTS.md y la Skill son personales, ignorados por Git y disponibles solo donde se hayan instalado.
Un clon nuevo requiere configurarlos localmente. El índice versionado permite consultar las guías.

## Prueba de continuidad de SCRUM-249 · CA10

**Resultado favorable** según la evaluación de la prueba manual del 08/12/2026 en una sesión nueva de Codex.
Rama `SCRUM-249-preparar-infraestructura-documental-y-skill-de-codex`, commit de referencia `1178608`.
La prueba incluyó la documentación local aún sin integrar.

Codex descubrió automáticamente la Skill `comunidad-laser-ai` mediante AGENTS.md y el catálogo local.
Aplicó lectura selectiva desde «Retomar» y recuperó el contexto sin consultar conversaciones anteriores.
Identificó la [especificación v2.0](especificacion-v2.md) como borrador pendiente de aprobación del equipo
y reconoció SCRUM-247 como último antecedente integrado en develop (PR #161).
Distinguió las propuestas de la implementación vigente y de los resultados verificados.
Identificó como siguientes pasos registrar CA10 y pasar a revisión del equipo.

No se midió cuantitativamente el ahorro de tokens. El resultado de CA10 es documental.
Los 13 criterios funcionales IA-V2-CA01 a IA-V2-CA13 siguen pendientes de verificación.

## Revisión documental de SCRUM-249

La revisión independiente de los siete archivos fue favorable con observaciones. Se amplió la descripción
de la Skill y se precisaron el contraste con el código y la validación manual. En el [índice](README.md)
se corrigieron la descripción y los límites del [validador](rag.md#validación-de-valores-técnicos),
el inventario de variables y la referencia a la [cola dedicada](embeddings.md#conexión-dedicada-y-presupuesto-candidato) de SCRUM-247.
El [roadmap](roadmap-v2.md) vincula ahora CA03 con conversación y CA09 con análisis y respuesta,
y explicita los controles transversales.

La revisión independiente final verificó las correcciones y aprobó la documentación.
La prueba de continuidad posterior a los cambios fue satisfactoria (CA10). Codex reconoció la Skill
actualizada y recuperó la tarea, el estado, las restricciones y la actividad pendiente.

### Comprobaciones manuales informadas antes del registro definitivo

- Se confirmó la rama de SCRUM-249 y el alcance del índice (cinco archivos documentales, 289 inserciones y 9 eliminaciones).
- `git diff --cached --check` terminó con código 0, sin errores. Los archivos nuevos no presentaron diagnósticos de espacios incorrectos.
- La advertencia CRLF/LF de `SKILL.md` fue informativa y no bloqueante. Solo afectaba a los finales de línea de un archivo local ignorado.
- `AGENTS.md` y `SKILL.md` continuaron ignorados por Git. `.gitignore` permaneció intacto.

La aprobación se limita a SCRUM-249. La especificación v2.0 sigue en borrador y los 13 criterios funcionales IA-V2 siguen pendientes de verificación.

## Evidencia y alcance

| Referencia | Implementación | Validación y límites |
|---|---|---|
| [SCRUM-247](https://comunidad-laser.atlassian.net/browse/SCRUM-247) | Finalizada e integrada en develop por PR #161, commit `1178608`. Coordinación de tiempos de espera de indexación. | Integración comprobada en Git. Activación asíncrona en producción sin confirmar. Ver [embeddings](embeddings.md), `app/Jobs/IndexExperienceEmbedding.php` y `tests/Feature/Ai/EmbeddingSyncTest.php`. |
| [Flujo vigente](README.md) | Recuperación, evaluación, validación y contingencia documentadas. Referencias en `app/Services/Ai/ChatbotService.php` y `app/Services/Ai/RagService.php`. | [Cobertura existente](matriz-pruebas.md). Sin nueva ejecución en SCRUM-249. |
| [IA-V2-CA01 a IA-V2-CA13](criterios-aceptacion-v2.md) | Metas propuestas. El alcance ya cubierto por el sistema requiere cotejo individual. | Verificación pendiente para los trece criterios. |

La orientación opcional vigente aparece como `ai_orientation` ante evidencia insuficiente.
La respuesta conceptual independiente y `not_applicable` pertenecen al [borrador](especificacion-v2.md).
El historial visual tampoco acredita resolución contextual entre turnos.

## Actualización

Separar una fila por criterio cuando cambie su estado. Indicar incidencia, fecha, revisión,
ruta de código, prueba o caso manual y resultado con alcance. Usar «implementada» con evidencia
de código y «verificada» con resultados comprobables. Conservar fallos y pendientes explícitos.
Para CA10 registrar fecha, rama, reconocimiento de la Skill, lectura realizada y próxima tarea identificada.
