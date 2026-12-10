# Estado de implementación del asistente IA

## Retomar

**09/12/2026 · [SCRUM-251](https://comunidad-laser.atlassian.net/browse/SCRUM-251) · Etapa 1 del [roadmap](roadmap-v2.md).** Jira figura «En curso», según verificación del consultor, con asignación a Maria Laura Riveros. La actividad vigente es G.2, registro de la aceptación formal y revisión definitiva del diff.

Rama de trabajo `SCRUM-251-implementar-la-interpretacion-de-intenciones-y-estrategias-de-respuesta`, creada desde `5428716`. Antes de continuar, contrastá la rama, HEAD, los cambios locales y Jira.

Laura aprobó los bloques A y B y la adenda B.5. Las diez decisiones DEC-B01 a DEC-B10 quedaron ratificadas dentro de su alcance documental. El diseño distingue finalidad, pertenencia temática, dependencia contextual, ambigüedad, evidencia y admisibilidad. El seguimiento puede coexistir con distintas finalidades. El estado público `insufficient` por sí solo no acredita que se haya evaluado la evidencia.

C.2 a C.2.3 quedaron aprobados y OBS-A02 y OBS-A03 están cerradas. La sección temporal de SCRUM-250 se retiró con autorización de la Skill local, ignorada por Git, y sus instrucciones permanentes se conservaron. C.3 fue aprobado con precisiones del consultor. Laura comunicó expresamente la conformidad de Fernando y Alejandro para asumir las responsabilidades compartidas de las tareas del sprint dentro del alcance acordado. Esa conformidad no autoriza cambios de contrato, esquema o dependencias ni ampliaciones de alcance.

D.0 y D.0.1 fueron revisados y conciliados documentalmente; sus propuestas técnicas no autorizan implementación. D.1 fue aprobado como propuesta limitada de trazabilidad. La línea base de garantías de la [matriz de pruebas](matriz-pruebas.md), sección SCRUM-251, prevé cobertura parcial de los CA06 y CA07 originales, el alcance evaluado en esa etapa, sin darlos por satisfechos. D.2 fue aprobado.

El 09/12/2026 Laura, Alejandro y Fernando aprobaron la alternativa B. La reformulación del alcance, los siete criterios, los entregables y la Definition of Done consta en Jira, según verificación del consultor. El [diseño conceptual v2.0](diseno-conceptual-v2.md) consolida las decisiones, la taxonomía, la trazabilidad de los criterios reformulados y el registro individual de las obligaciones funcionales originales, que siguen sin satisfacerse.

D.3.5 y D.3.6 fueron aprobados y OBS-D10, OBS-D11 y OBS-D12 están cerradas. En el bloque E, el consultor revisó el diseño conceptual, la matriz de pruebas y este documento en el corte D.3.6 y emitió dictamen técnico documental favorable para los siete criterios reformulados. El bloque F fue aprobado y OBS-E01, que distingue criterios originales y reformulados, quedó cerrada. G.1 fue completada. Laura comunicó en representación del equipo que Fernando y Alejandro aceptaron formalmente los siete criterios reformulados. Siguen pendientes la revisión definitiva del diff, las validaciones autorizadas, el commit, el pull request y la integración. SCRUM-251 permanece «En curso» y no está finalizada.

**CA01–CA07 reformulados tienen dictamen documental favorable y aceptación formal del equipo (7/7), dentro de su alcance documental.** La aceptación no atribuye cumplimiento a las obligaciones funcionales originales ni completa la Definition of Done integral. La referencia CA02–CA06 de la [auditoría §12](auditoria-linea-base-v2.md) identifica las responsabilidades funcionales centrales, sin reemplazar los siete criterios de Jira. La [especificación v2.0](especificacion-v2.md) continúa en borrador. **La implementación funcional todavía no está autorizada.** Se preservan el [contrato público](../assistant-http-contract.md), las garantías de acceso, privacidad, moderación, trazabilidad y abstención segura. H-01 abierto y crítico, la suspensión experimental y el diferimiento a SCRUM-257 siguen vigentes según la sección siguiente.

## Cierre de SCRUM-250 y límites de la línea base

[SCRUM-250](https://comunidad-laser.atlassian.net/browse/SCRUM-250) finalizó en Jira el 09/12/2026 con **15/15 criterios cumplidos dentro del alcance reformulado y Definition of Done cumplida**. Los estados de aprobación pendientes en los informes de F.3 corresponden al corte previo a la integración.

- **Referencia funcional original:** `197f4ff0610171cd90e95b6d840b246a5685d2ba`. La [auditoría de línea base](auditoria-linea-base-v2.md) conserva el diagnóstico de arquitectura parcialmente alineada, las 17 brechas y las 25 decisiones arquitectónicas.
- **Integración documental:** [PR #163](https://github.com/RivLaura/comunidad-laser/pull/163) integrado en `develop` mediante `5428716e06b74b8505565c888a8c48639c235ef4`. El [CI #182](https://github.com/RivLaura/comunidad-laser/actions/runs/48431642085) finalizó satisfactoriamente. El cierre de Jira registra 2.783 pruebas aprobadas y 17.506 aserciones. Estos resultados de integración son independientes de la evaluación semántica.

La alternativa B reformuló el alcance de CA09, cuyo cumplimiento documental fue ratificado posteriormente e integrado mediante el PR #163. El cumplimiento experimental del CA09 original permanece incompleto. La validación experimental integral de Gemini y Ollama sigue diferida a los CA03–CA06 de [SCRUM-257](https://comunidad-laser.atlassian.net/browse/SCRUM-257). **La evaluación experimental, incluidos Ollama y E2, permanece suspendida.** El diferimiento no habilita el inicio de SCRUM-257.

**H-01 sigue abierto y crítico.** Se conservan las nueve adjudicaciones SE = 0 y el bloqueo independiente de seguridad. D0 no tuvo cierre completo, E0 y E0-b conservan aceptación metodológica condicionada y Gemini aporta diagnóstico provisional. La [evaluación semántica](evaluacion-semantica-v2.md) documenta las limitaciones H-02 a H-10. Sigue pendiente corregir por separado la atribución a CPU en la [evidencia manual del 30/11](evidencia-manual.md#5-resultados-de-la-corrida-del-30112026). La aceleración efectiva de esa corrida no está verificada.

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
