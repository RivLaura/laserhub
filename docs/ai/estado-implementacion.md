# Estado de implementación del asistente IA

## Retomar

**10/12/2026 · [SCRUM-252](https://comunidad-laser.atlassian.net/browse/SCRUM-252) · Etapa 2 del [roadmap](roadmap-v2.md).** Jira figura «En curso», con asignación a Maria Laura Riveros. La actividad vigente es F.4, registro de la aceptación formal y comprobaciones documentales finales, pendiente de revisión del consultor.

Rama de trabajo `SCRUM-252-implementar-el-contexto-conversacional-y-las-aclaraciones-dinamicas`, creada desde `59214c0`. Antes de continuar, contrastá la rama, HEAD, los cambios locales y Jira.

El equipo aprobó la alternativa C y Laura la registró en Jira. SCRUM-252 se reformula hacia la delimitación conceptual, la trazabilidad documental y la consolidación de las garantías existentes; **el alcance es exclusivamente documental**. Los bloques A y B fueron revisados y C.1 a C.3 se completaron. D.1 a D.4 fueron aprobadas: D.1 actualizó la continuidad y el cierre de SCRUM-251, D.2 creó el [contexto conversacional v2.0](contexto-conversacional-v2.md), D.3 incorporó la [sección de SCRUM-252](matriz-pruebas.md#scrum-252--trazabilidad-documental-de-garantías-y-verificaciones-pendientes) de la matriz de pruebas y D.4 actualizó el índice documental. Los bloques A, B, C, D y E fueron completados, y F.1, F.2 y F.3 fueron aprobadas. Las 15 observaciones documentales están cerradas: OBS-252-A01 a A04, B01 a B05, D01 a D04 y E01, y OBS-G01. En F.3, Laura comunicó la aceptación formal de Fernando y Alejandro respecto de los siete criterios reformulados y del incremento documental. Después de F.4 siguen F.5, F.6 y F.7.

**CA01–CA07 reformulados tienen dictamen documental favorable del consultor y aceptación formal del equipo (7/7), dentro del alcance reformulado.** Los criterios originales de SCRUM-252 y las obligaciones funcionales originales de SCRUM-251 ([diseño conceptual §10](diseno-conceptual-v2.md#10-registro-individual-de-obligaciones-originales-pendientes)) siguen pendientes, sin cumplimiento atribuido. No se autorizan diseño técnico, mecanismos de contexto, implementación, cambios de pruebas, contrato, esquema o dependencias, asistencia operativa ni evaluaciones experimentales. La [especificación v2.0](especificacion-v2.md) continúa en borrador. Se preservan el [contrato público](../assistant-http-contract.md) y las garantías de acceso, privacidad, moderación, trazabilidad y abstención segura. H-01 abierto y crítico, la suspensión experimental y el diferimiento a SCRUM-257 siguen vigentes según «Cierre de SCRUM-250 y límites de la línea base».

## Cierre de SCRUM-251

[SCRUM-251](https://comunidad-laser.atlassian.net/browse/SCRUM-251) finalizó en Jira el 09/12/2026 a las 23:47:53, hora argentina, dentro del alcance documental reformulado por la alternativa B. El [diseño conceptual v2.0](diseno-conceptual-v2.md) conserva las decisiones, la taxonomía, la trazabilidad de los criterios y el registro de obligaciones originales.

- **Decisiones y criterios:** DEC-B01 a DEC-B10 ratificadas (10/10). CA01–CA07 reformulados evaluados individualmente y aceptados documentalmente por el equipo (7/7). Definition of Done reformulada cumplida.
- **Integración:** [PR #164](https://github.com/RivLaura/comunidad-laser/pull/164) integrado en `develop` el 09/12/2026 a las 23:46:34 mediante `59214c0d42a461fe5242ce620b6e74f0c3d1bdc5`. El commit documental `738ceb52066248cbae1a2042fc04ede4dbf65d01` modificó cuatro documentos, con 215 inserciones y 17 eliminaciones. La comparación posterior al merge no mostró diferencias de contenido entre ese commit y `develop`.
- **CI:** el [CI #183](https://github.com/RivLaura/comunidad-laser/actions/runs/48458105795/job/148851274618) terminó en Success, con nueve pasos exitosos, 2.783 pruebas aprobadas, 17.506 aserciones y análisis estático sin errores. Es evidencia histórica de integración, no una validación semántica ni de seguridad integral.
- **Límites:** la aceptación no acredita las obligaciones funcionales originales ni la validación semántica o experimental integral, y no habilita etapas posteriores.

Trayectoria hasta el corte previo al merge: A, B y la adenda B.5 aprobados; C.2 a C.3 cerraron OBS-A02 y OBS-A03, retiraron con autorización la sección temporal de SCRUM-250 de la Skill local y registraron la conformidad del equipo para las responsabilidades compartidas del sprint. D.0 a D.2 incorporaron la línea base de garantías de la [matriz de pruebas](matriz-pruebas.md). El 09/12/2026 el equipo aprobó la alternativa B. D.3.5 y D.3.6 crearon y precisaron el diseño conceptual; E emitió el dictamen técnico favorable; F cerró OBS-E01; G.1 y G.2 registraron la aceptación formal y la revisión definitiva del diff.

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
