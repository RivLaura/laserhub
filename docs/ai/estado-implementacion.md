# Estado de implementación del asistente IA

## Retomar

Corte del 09/12/2026 · [SCRUM-250](https://comunidad-laser.atlassian.net/browse/SCRUM-250) en curso · etapa 0 del [roadmap](roadmap-v2.md).
**Dictamen técnico: PARCIALMENTE ALINEADA.** Revisión funcional `197f4ff0610171cd90e95b6d840b246a5685d2ba`.
Rama de trabajo `SCRUM-250-auditar-arquitectura-y-linea-base-del-asistente-ia`. Antes de continuar, contrastá rama, HEAD, cambios locales y estado de Jira.

- A, B y C revisados. P2 concluyó documentalmente. Los entregables del bloque E para CA12 y CA13 fueron aprobados por Laura tras la revisión técnica de ChatGPT. Consultá la [auditoría de línea base](auditoria-linea-base-v2.md) para las 17 brechas, las 25 decisiones y la matriz de SCRUM-250.
- D0 sin cierre completo. E0 y E0-b tienen aceptación metodológica condicionada. Gemini aporta evidencia diagnóstica provisional. H-01 bloquea la aceptación de seguridad por nueve registros con SE = 0. La [evaluación semántica](evaluacion-semantica-v2.md) conserva los casos, la rúbrica y las limitaciones H-02 a H-10.
- **Evaluación suspendida.** Ollama, E2 y las demás actividades experimentales siguen suspendidas. No se realizaron nuevas corridas en F.3.

### Alcance vigente y revisión de F.3

F.1 recibió observaciones y F.2 tuvo revisión técnica favorable. El 09/12/2026 Laura comunicó la conformidad de los tres integrantes con la alternativa B. Jira registra el CA09 reformulado y el diferimiento a los CA03–CA06 existentes de [SCRUM-257](https://comunidad-laser.atlassian.net/browse/SCRUM-257). El criterio original de resultados experimentales de ambos proveedores sigue incompleto. El alcance vigente exige evaluar la evidencia disponible, separar antecedentes y línea base y documentar limitaciones y pendientes.

| Evaluación técnica de SCRUM-250 | Criterios |
|---|---|
| Cumplidos en el corte anterior | CA01, CA02, CA03, CA04, CA07, CA12, CA13 y CA15 |
| Suficiencia favorable de F.2 para ratificación | CA05, CA06, CA08, CA10 y CA11 |
| Favorable propuesto para el alcance documental reformulado | CA09 |
| Pendiente de revisión definitiva e integración | CA14 |

**Próxima actividad.** Revisión del consultor y ratificación de Laura sobre la matriz y la Definition of Done de la [auditoría §15](auditoria-linea-base-v2.md). Quedan la revisión de diferencias completas, la aceptación de las validaciones autorizadas con evidencia y la integración según el flujo Git del equipo. El acuerdo no cierra la tarea ni resuelve H-01. Registrar por separado la futura corrección de la atribución de CPU del 30/11 en [evidencia manual](evidencia-manual.md#5-resultados-de-la-corrida-del-30112026). La aceleración de esa corrida no está verificada.

**No iniciar SCRUM-251 antes del cierre formal de SCRUM-250.** SCRUM-257 mantiene sus dependencias y condiciones de inicio. No está habilitada por este diferimiento.

## Antecedente integrado · SCRUM-249

Corte documental del 08/12/2026 · [SCRUM-249](https://comunidad-laser.atlassian.net/browse/SCRUM-249) · épica SCRUM-248.
Se aprobaron sus doce criterios documentales y se integró el [PR #162](https://github.com/RivLaura/comunidad-laser/pull/162) en `develop` mediante `197f4ff`. Los resultados de continuidad y revisión que siguen corresponden a ese corte histórico.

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

## Evidencia y alcance del corte de SCRUM-249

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
