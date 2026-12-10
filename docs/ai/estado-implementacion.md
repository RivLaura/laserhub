# Estado de implementación del asistente IA

## Retomar

**10/12/2026 · [SCRUM-253](https://comunidad-laser.atlassian.net/browse/SCRUM-253) · Etapa 3 del [roadmap](roadmap-v2.md).** Jira figura «En curso», con asignación a Maria Laura Riveros. La actividad vigente es F.4, registro definitivo de la aceptación y comprobaciones documentales finales, pendiente de revisión del consultor.

Rama de trabajo `SCRUM-253-optimizar-la-recuperacion-y-pertinencia-de-experiencias-comunitarias`, creada desde `83388b0`. Antes de continuar, contrastá la rama, HEAD, los cambios locales y Jira.

El equipo aprobó la alternativa B y Laura la registró en Jira. SCRUM-253 se reformula hacia la delimitación conceptual, la consolidación documental de antecedentes y garantías existentes y el registro de restricciones, limitaciones y obligaciones pendientes; **el alcance es exclusivamente documental**. Se ratificaron ocho decisiones (DEC-253-B01 a B08), entre ellas no evaluar la recuperación híbrida en esta incidencia y conservar la recomendación de C10 sin reasignaciones automáticas. Los bloques A a E fueron completados, incluidas C.1 a C.3 y D.1 a D.5; F.1 y F.2 fueron aprobadas y F.3 se completó con la aceptación formal del equipo. Los cinco entregables fueron aceptados: el documento de [pertinencia y recuperación v2.0](pertinencia-recuperacion-v2.md), la [sección de SCRUM-253](matriz-pruebas.md#scrum-253--trazabilidad-documental-de-garantías-y-verificaciones-pendientes) de la matriz de pruebas, el índice documental, la actualización del contexto conversacional y esta continuidad. Las quince observaciones documentales están cerradas (OBS-253-A01 a A06, B01 a B04, D01 a D04 y E01). Después de F.4 siguen F.5, F.6 y F.7.

**CA01–CA07 reformulados tienen dictamen documental favorable del consultor y aceptación formal del equipo (7/7), dentro del alcance reformulado.** Balance de la Definition of Done al corte F.3: 8 condiciones acreditadas (1, 2, 3, 4, 5, 7, 8 y 10), 2 parciales (6 y 9) y 2 pendientes (11 y 12); no está cumplida. Los criterios originales de SCRUM-253 no reciben acreditación de cumplimiento integral. No se autorizan diseño técnico, algoritmos de recuperación, estrategias de ranking, mecanismos de selección o construcción de contexto, configuraciones operativas, implementación, cambios de pruebas, contrato, esquema o dependencias, activación de embeddings o índices, benchmarks, asistencia operativa ni evaluaciones experimentales. La [especificación v2.0](especificacion-v2.md) y el roadmap continúan en borrador. Se preservan el [contrato público](../assistant-http-contract.md) y las garantías de acceso, privacidad, moderación, trazabilidad y abstención segura. H-01 abierto y crítico, la suspensión experimental y el diferimiento a SCRUM-257 siguen vigentes según «Cierre de SCRUM-250 y límites de la línea base».

### Dependencias de SCRUM-253

- **Administrativa:** satisfecha. SCRUM-252 finalizó el 10/12/2026 ([cierre de SCRUM-252](#cierre-de-scrum-252)).
- **Conclusiones de SCRUM-250:** disponibles en la [auditoría](auditoria-linea-base-v2.md) y la [evaluación semántica](evaluacion-semantica-v2.md).
- **Capacidades parciales preexistentes:** se reconocen la admisión temática (C05) y la interpretación parcial de finalidad (C06). No equivalen a la clasificación integral de SCRUM-251.
- **Obligaciones funcionales originales:** las de SCRUM-251 ([diseño conceptual §10](diseno-conceptual-v2.md#10-registro-individual-de-obligaciones-originales-pendientes)) y las de SCRUM-252 ([contexto conversacional §9](contexto-conversacional-v2.md#9-obligaciones-originales-pendientes)) siguen pendientes.
- **Roadmap:** la etapa 3 prevé como dependencia «referencias de conversación resueltas», que no está acreditada funcionalmente. El roadmap sigue en borrador y esta diferencia no se presenta como resuelta.

## Cierre de SCRUM-252

[SCRUM-252](https://comunidad-laser.atlassian.net/browse/SCRUM-252) finalizó en Jira el 10/12/2026 a las 01:23:32, hora argentina, dentro del alcance documental reformulado por la alternativa C; el comentario de cierre se registró a las 01:23:28. El [contexto conversacional v2.0](contexto-conversacional-v2.md) conserva la delimitación, los criterios y el registro de obligaciones originales.

- **Aceptación documental:** CA01–CA07 reformulados evaluados individualmente y aceptados formalmente por el equipo (7/7). 15/15 observaciones documentales resueltas. 12/12 condiciones de la Definition of Done reformulada acreditadas.
- **Integración:** [PR #166](https://github.com/RivLaura/comunidad-laser/pull/166) integrado en `develop` el 10/12/2026 a las 01:21:56 mediante `83388b0c15982a65acbc908de40f209634ef7419`, desde la base `59214c0d42a461fe5242ce620b6e74f0c3d1bdc5`. El commit documental `d9ec6813569a967bb099d13de44ade7e24320f88` modificó cinco documentos, con 221 inserciones y 13 eliminaciones. La comparación posterior al merge no mostró diferencias de contenido entre ese commit y `develop` en ese corte.
- **Validación general de integración:** el [CI #184](https://github.com/RivLaura/comunidad-laser/actions/runs/48470082890) y el [CI #185](https://github.com/RivLaura/comunidad-laser/actions/runs/48470242128/job/148892344971) terminaron satisfactoriamente. El CI #185 registró 9/9 pasos exitosos, 2.783 pruebas aprobadas, 17.506 aserciones y análisis estático sin errores. Es evidencia general de integración: no acredita las obligaciones funcionales originales ni incluye pruebas específicas, evaluaciones semánticas ni validaciones experimentales de SCRUM-252.
- **Cierre administrativo:** la transición a «Finalizado» en Jira acreditó la condición 12 de la Definition of Done.
- **Obligaciones originales:** las siete de SCRUM-252 y las siete de SCRUM-251 siguen pendientes.
- **Restricciones:** H-01 sigue abierto y crítico; la suspensión experimental y el diferimiento a SCRUM-257 siguen vigentes; la especificación continúa en borrador; no hubo cambios de código, pruebas, contratos, esquemas ni dependencias.

Trayectoria: A y B revisados; C.1 a C.3 completadas; D.1 a D.5 consolidaron la continuidad, el contexto conversacional, la sección de la matriz de pruebas y el índice documental; E evaluó individualmente los siete criterios; F.1 a F.4 cerraron OBS-252-E01, revisaron el diff y registraron la aceptación formal. Antes del commit, Laura comprobó manualmente los SHA-256 de los cinco documentos sobre el índice de Git (F.5.1). Después vinieron la integración, el cierre en Jira, la sincronización de `develop` y la eliminación controlada de la rama de SCRUM-252.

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
