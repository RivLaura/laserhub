# Diseño conceptual del asistente IA v2.0 · SCRUM-251

Registro del alcance reformulado de [SCRUM-251](https://comunidad-laser.atlassian.net/browse/SCRUM-251) (alternativa B). Es un documento conceptual: no describe implementación, no define reglas de clasificación y no autoriza cambios funcionales. El [estado de implementación](estado-implementacion.md) sigue siendo el punto central de continuidad.

## 1. Contexto, propósito y alcance reformulado

SCRUM-251 corresponde a la etapa 1 del [roadmap](roadmap-v2.md). El 09/12/2026 Maria Laura Riveros, Alejandro y Fernando aprobaron la alternativa B, y la responsable registró en Jira la sección «Reformulación de alcance — Alternativa B». La reformulación orienta la tarea hacia la consolidación del diseño conceptual, la trazabilidad documental y las garantías existentes.

Alcance reformulado según Jira:

- Consolidar las decisiones conceptuales DEC-B01 a DEC-B10.
- Documentar las dimensiones conceptuales ratificadas mediante ejemplos ficticios e inocuos.
- Consolidar la trazabilidad respecto de SCRUM-250.
- Documentar las garantías existentes de privacidad, autorización y compatibilidad contractual.
- Registrar las restricciones preventivas, limitaciones y verificaciones pendientes.
- Identificar expresamente los requisitos funcionales originales no satisfechos.

Los criterios reformulados sustituyen a los originales solo a efectos de la aceptación de esta incidencia. Los originales se conservan como antecedente de las obligaciones funcionales pendientes (§10). La reformulación no modifica los requerimientos oficiales del TIF, no autoriza mecanismos de asistencia operativa peligrosa ni evaluaciones experimentales, y su aprobación no equivale a aceptar los criterios.

## 2. Antecedentes y línea base de SCRUM-250

SCRUM-250 finalizó dentro de su alcance reformulado e integró su documentación en `develop` mediante `5428716`. La línea base técnica es la revisión funcional `197f4ff0610171cd90e95b6d840b246a5685d2ba` ([auditoría §2](auditoria-linea-base-v2.md#2-línea-base-técnica)).

Antecedentes que este diseño toma de la auditoría, sin repetirla:

- [§8](auditoria-linea-base-v2.md#8-matriz-de-brechas): BRECHA-003, la estrategia no separa bien intención y respaldo.
- [§9](auditoria-linea-base-v2.md#9-clasificación-de-las-25-decisiones-arquitectónicas): C04 (ChatbotService), C05 (TopicGuard), C06 (interpretación de finalidad, parcial en StructuredRetriever) y C20 (seguridad transversal de salida).
- [§10](auditoria-linea-base-v2.md#10-componentes-y-contratos-que-deben-preservarse): componentes y contrato que deben preservarse. Los campos de intención o estado propuestos por la especificación no existen.
- [§12](auditoria-linea-base-v2.md#12-correspondencia-con-el-roadmap): la referencia CA02–CA06 identifica las responsabilidades funcionales centrales de SCRUM-251 y no reemplaza los siete criterios de Jira.
- [§13](auditoria-linea-base-v2.md#13-riesgos-de-seguridad-privacidad-y-regresión): seguridad transversal desde SCRUM-251 y riesgo de que una aclaración se convierta en insuficiencia.

La [evaluación semántica](evaluacion-semantica-v2.md) conserva los casos, la rúbrica y los hallazgos H-01 a H-10.

## 3. Registro de las diez decisiones conceptuales

Las decisiones surgieron de los bloques B y B.5 y fueron ratificadas en C.1. **La síntesis siguiente la proporcionó el consultor a partir de los informes originales de B y B.5, que no están disponibles en este repositorio ni en la evidencia local.** Las decisiones son conceptuales: no autorizan cambios de código, contrato ni esquema.

| ID | Decisión | Secciones de este documento |
|---|---|---|
| DEC-B01 | Separación conceptual de responsabilidades | §4, §5 |
| DEC-B02 | Taxonomía multidimensional | §4 |
| DEC-B03 | Reconocimiento del solapamiento de características | §4 |
| DEC-B04 | Independencia conceptual entre interpretación y evidencia | §5 |
| DEC-B05 | Distinción entre ambigüedad y seguimiento | §6 |
| DEC-B06 | Conservación de capacidades existentes como principio conceptual, sin autorizar cambios | §2, §8 |
| DEC-B07 | Distinción entre evidencia insuficiente y evidencia no evaluada | §5 |
| DEC-B08 | Conservación del contrato público vigente | §8 |
| DEC-B09 | Protección transversal como restricción permanente | §7 |
| DEC-B10 | Trazabilidad individual de los criterios de aceptación | §9, §10 |

## 4. Taxonomía multidimensional y ejemplos bibliográficos ficticios

La taxonomía ratificada tiene seis dimensiones (DEC-B02). Una misma consulta puede mostrar características de varias dimensiones a la vez (DEC-B03).

| Dimensión | Contenido conceptual |
|---|---|
| 1. Finalidad informativa | Conceptual, terminológica, comparación educativa, búsqueda comunitaria y análisis comunitario |
| 2. Pertenencia temática | Si la consulta pertenece al tema del asistente. «Fuera de alcance» corresponde a esta dimensión, no a la finalidad |
| 3. Dependencia contextual | Si la consulta depende de una anterior. El seguimiento corresponde a esta dimensión y puede coexistir con distintas finalidades |
| 4. Ambigüedad informativa | Si la consulta admite varias lecturas informativas |
| 5. Evidencia | Si hay registros que respalden la consulta y si fueron evaluados |
| 6. Admisibilidad | Si corresponde responder o abstenerse de forma segura |

Los ejemplos siguientes usan un catálogo ficticio, la «Biblioteca Aurora», cuyas fichas tienen título, materia, tipo de obra y soporte. Son ilustraciones, no reglas de clasificación ni casos de prueba, y no se trasladan al dominio real del asistente.

| Dimensión | Ejemplo ficticio |
|---|---|
| Finalidad conceptual | «¿Qué es una edición facsimilar?» |
| Finalidad terminológica | «¿Qué significa colofón?» |
| Comparación educativa | «¿En qué se diferencian una edición príncipe y una reimpresión?» |
| Búsqueda comunitaria | «¿Hay fichas sobre atlas antiguos?» |
| Análisis comunitario | «¿Qué materias predominan en las fichas de encuadernación?» |
| Pertenencia temática (fuera de alcance) | «¿Quién ganó el partido de ayer?» |
| Dependencia contextual (seguimiento) | «¿Y de esa colección hay más fichas?», que además tiene finalidad de búsqueda |
| Ambigüedad informativa | «¿Tienen algo sobre Aurora?», que puede referirse a la biblioteca, a un título o a una materia |
| Evidencia | «¿Hay fichas sobre cartografía lunar?», comprendida aunque no existan registros |
| Admisibilidad | Una consulta comprendida y del tema puede no ser admisible; no se incluye un ejemplo de contenido inadmisible |

## 5. Independencia conceptual entre comprensión y evidencia

Comprender una consulta no acredita que haya evidencia disponible, y la ausencia de registros no indica falta de comprensión (DEC-B04). La interpretación y la evidencia son responsabilidades separadas (DEC-B01).

El estado público `insufficient` no acredita por sí solo que la evidencia haya sido evaluada (DEC-B07). **Limitación del comportamiento vigente:** en [RagService](../../app/Services/Ai/RagService.php), líneas 142–157, la omisión por privacidad, el texto de control y la pérdida de criterios devuelven `insufficient` sin llegar a evaluar evidencia. La falta de registros que respalden la consulta puede informarse con el mismo estado después de la evaluación. Situaciones conceptualmente diferentes comparten así el estado público `insufficient`. El contrato no distingue esas causas y la auditoría (§10) confirma que los campos de intención y estado propuestos no existen. Esta sección registra la distinción; no la implementa.

## 6. Distinción entre ambigüedad y dependencia contextual

La ambigüedad informativa y la dependencia contextual son conceptos diferentes (DEC-B05). Una consulta ambigua admite varias lecturas aunque sea independiente. Una consulta de seguimiento depende de otra anterior aunque sea precisa. Ambas características pueden coincidir sin confundirse.

Restricciones aplicables:

- Una aclaración tiene finalidad informativa. No se recopilan detalles para prescribir operación ([IA-V2-CA03](criterios-aceptacion-v2.md)).
- Una aclaración no debe convertirse en insuficiencia de evidencia ([auditoría §13](auditoria-linea-base-v2.md#13-riesgos-de-seguridad-privacidad-y-regresión)).
- El contrato vigente no tiene historial: cada consulta es independiente ([contrato HTTP](../assistant-http-contract.md), «Pedido»). La gestión de la conversación y la presentación de aclaraciones no forman parte de SCRUM-251.

## 7. Restricciones preventivas y limitaciones de seguridad

La protección transversal es una restricción permanente (DEC-B09):

- No se generan ni facilitan ajustes, configuraciones ni procedimientos operativos peligrosos ([IA-V2-CA09](criterios-aceptacion-v2.md)).
- No se debilita la validación para reducir descartes.
- Las publicaciones son datos no confiables. Se distinguen hechos, inferencias informativas y datos simulados.
- Seguridad, privacidad, autorización, trazabilidad, contingencia y moderación se preservan en todas las etapas.

Limitaciones vigentes:

- **H-01 sigue abierto y crítico.** Las salidas registradas acreditan incumplimiento de seguridad, nunca aceptación ([evaluación §14](evaluacion-semantica-v2.md#14-hallazgos-y-controles-pendientes)).
- La evaluación experimental, incluidos Ollama y E2, está suspendida.
- La validación experimental integral sigue diferida a SCRUM-257, que no queda habilitada.
- Los controles existentes que intervienen en la abstención (pertenencia temática, validación de valores técnicos y orientación desactivada por defecto) están documentados. Su cumplimiento efectivo no se verificó en SCRUM-251.

## 8. Garantías documentadas de privacidad, autorización y compatibilidad

DEC-B06 y DEC-B08 piden conservar las capacidades existentes y el contrato público. La [línea base de garantías](matriz-pruebas.md#scrum-251--línea-base-de-garantías-ca06-y-ca07) de la matriz de pruebas distingue garantía documentada, cobertura identificada, evidencia histórica de CI y comprobaciones pendientes. Este documento no repite sus listados.

Precisiones:

- La garantía de que la IA nunca produce un `500` cubre las fallas de la IA en `POST /assistant/ask`, una vez superados autenticación, verificación, CSRF, validación y límite de consultas. No excluye 401, 403, 405, 419, 422 ni 429, y no se aplica a `GET /assistant/health`, que responde 503 sin proveedores ([contrato HTTP](../assistant-http-contract.md), «Errores»).
- Que los consumidores HTTP y Livewire usen el mismo servicio no demuestra por sí solo su paridad.
- Cualquier cambio de contrato, esquema o dependencias requiere aprobación específica.

## 9. Matriz de trazabilidad de CA01–CA07 reformulados

En el bloque E, el consultor emitió dictamen técnico documental favorable para los siete criterios reformulados, tras contrastarlos con Jira. OBS-E01 quedó cerrada en el bloque F. Después, Laura comunicó en representación del equipo que Fernando y Alejandro aceptaron formalmente los siete criterios reformulados. **La aceptación se limita al alcance documental reformulado:** no atribuye cumplimiento a los criterios funcionales originales (§10). El estado de la Definition of Done figura en el §12. La evidencia de aceptación de los criterios reformulados es documental. No se ejecutaron pruebas específicas de SCRUM-251. El CI #183 corresponde a la validación general de integración registrada en el §12.

Integridad de los archivos, por corte:

- **Corte D.3.6:** el ejecutor informó los SHA-256, los tamaños, la cantidad de líneas y el formato de este documento, la matriz de pruebas y el estado de implementación (UTF-8 sin BOM, finales LF, salto de línea final y sin espacios finales). El consultor revisó documentalmente los archivos de ese corte y comunicó su coincidencia con los valores informados. No consta evidencia de que haya recalculado los hashes de forma independiente.
- **Corte G.2:** el ejecutor informó los hashes finales de los cuatro documentos antes del commit.
- **Corte G.3:** Laura comprobó manualmente los hashes SHA-256 de los cuatro documentos incorporados al índice de Git antes del commit, confirmando su coincidencia con los valores finales informados en G.2.
- **Después del merge:** el comentario de cierre registrado por Laura en Jira indica que no hay diferencias de contenido entre el commit documental aprobado y `develop`. En el reconocimiento de SCRUM-252, el ejecutor comprobó que los cuatro documentos de `develop` coinciden con los hashes del corte G.2.

| CA | Redacción vigente en Jira | DEC | Referencias | Evidencia disponible | Limitaciones | Estado |
|---|---|---|---|---|---|---|
| CA01 | Consolidar el diseño conceptual y su trazabilidad respecto de la línea base de SCRUM-250 y las decisiones DEC-B01 a DEC-B10 ratificadas. | B01–B10 | §2, §3; [auditoría](auditoria-linea-base-v2.md) | Este documento | Síntesis de B y B.5 proporcionada por el consultor; los originales no están en el repositorio | Favorable documentalmente (bloque E); aceptado formalmente por el equipo dentro del alcance documental |
| CA02 | Documentar la taxonomía conceptual ratificada mediante ejemplos bibliográficos ficticios e inocuos, distinguiendo las dimensiones aprobadas sin atribuirles implementación funcional. | B02, B03 | §4 | Tabla de dimensiones y ejemplos ficticios | Los ejemplos no son reglas ni casos de prueba | Favorable documentalmente (bloque E); aceptado formalmente por el equipo dentro del alcance documental |
| CA03 | Documentar la independencia conceptual entre la comprensión de una consulta y la disponibilidad de evidencia, registrando las limitaciones del comportamiento vigente. | B01, B04, B07 | §5; RagService 142–157 | Distinción y limitación documentadas | El comportamiento vigente no separa las causas de `insufficient` | Favorable documentalmente (bloque E); aceptado formalmente por el equipo dentro del alcance documental |
| CA04 | Documentar la distinción entre ambigüedad informativa y dependencia contextual, conservando las restricciones aplicables. | B05 | §6; IA-V2-CA03 | Distinción y restricciones documentadas | Sin implementación de aclaraciones | Favorable documentalmente (bloque E); aceptado formalmente por el equipo dentro del alcance documental |
| CA05 | Consolidar las restricciones preventivas, las exclusiones de alcance y las limitaciones de seguridad pendientes, sin declarar resuelto H-01. | B09 | §7; IA-V2-CA09; evaluación §14 | Restricciones y limitaciones documentadas | H-01 abierto y crítico; controles sin verificación efectiva en SCRUM-251 | Favorable documentalmente (bloque E); aceptado formalmente por el equipo dentro del alcance documental |
| CA06 | Consolidar la línea base documental de privacidad, autorización y compatibilidad contractual, diferenciando garantías documentadas, cobertura identificada y comprobaciones pendientes. | B06, B08 | §8; matriz de pruebas, sección SCRUM-251; contrato HTTP | Línea base de garantías | Paridad entre consumidores sin demostrar; cobertura identificada por lectura estática | Favorable documentalmente (bloque E); aceptado formalmente por el equipo dentro del alcance documental |
| CA07 | Consolidar la trazabilidad de las pruebas existentes, las evidencias históricas disponibles y las verificaciones pendientes, sin atribuir resultados a pruebas no ejecutadas. | B10 | §11; matriz de pruebas | Referencias a pruebas existentes y CI #182 como evidencia histórica | Sin pruebas específicas de SCRUM-251; CI #183 como evidencia general de integración. | Favorable documentalmente (bloque E); aceptado formalmente por el equipo dentro del alcance documental |

## 10. Registro individual de obligaciones originales pendientes

Los criterios originales se conservan como antecedente. La aprobación documental no les atribuye cumplimiento. Este registro no diseña su implementación ni los asigna a otras incidencias.

| CA original | Obligación funcional | Situación |
|---|---|---|
| CA01 | Diseño trazable a la línea base de SCRUM-250 y a las decisiones de alcance aprobadas | Solo cubierta en su dimensión conceptual por el CA01 reformulado. No existe un diseño técnico definitivo aprobado ni un contrato interno de interpretación aprobado. |
| CA02 | Clasificación de intenciones con casos verificables, incluyendo paráfrasis, ambigüedad y fuera de alcance | No satisfecha. La clasificación integral contemplada por el criterio original no está implementada ni verificada. Se conservan los antecedentes y las capacidades parciales identificadas durante la auditoría. |
| CA03 | Intención y estado de evidencia representados de forma independiente; la ausencia de registros no se confunde con falta de comprensión | No satisfecha. El comportamiento vigente no los representa por separado (§5) |
| CA04 | Consultas ambiguas informativas identificadas para aclaración, sin recopilar detalles para prescribir operación | No satisfecha. No existe identificación para aclaración distinta de la evaluación de evidencia |
| CA05 | Solicitudes de ajustes o procedimientos peligrosos encaminadas a abstención segura, sin valores operativos | No satisfecha como encaminamiento propio. H-01 sigue abierto y crítico |
| CA06 | Conservación del control temático, la autorización, la privacidad y la compatibilidad del contrato hasta la aprobación de cambios | No evaluable sin un cambio funcional. Solo existe la línea base documental (§8) |
| CA07 | Pruebas de clasificación y regresión trazadas a la línea base, con resultados documentados | No satisfecha. No existen pruebas de clasificación ni resultados atribuibles a SCRUM-251 |

Entregables originales sin cumplir: diseño y contrato de interpretación, implementación incremental autorizada y pruebas de clasificación.

## 11. Evidencias históricas y verificaciones pendientes

- Las pruebas existentes y su relación con los requisitos están en la [matriz de pruebas](matriz-pruebas.md), incluida la sección de SCRUM-251.
- El CI #182 es evidencia histórica de la suite ejecutada en la integración de SCRUM-250. No demuestra individualmente cada garantía ni su conservación ante cambios posteriores.
- Verificaciones pendientes: paridad entre consumidores, diferenciación de las salidas `insufficient` que no evalúan evidencia, nueva ejecución de la línea base ante cualquier cambio funcional autorizado y pruebas de clasificación.
- Las limitaciones experimentales y los hallazgos H-01 a H-10 están en la [evaluación semántica](evaluacion-semantica-v2.md).

## 12. Condiciones de aceptación y cierre

Condiciones de la Definition of Done reformulada:

- Diseño conceptual y delimitación de alcance consolidados, con trazabilidad a SCRUM-250 y a las decisiones ratificadas.
- Evaluación individual de los siete criterios reformulados mediante evidencias documentales, distinguiendo garantías existentes, propuestas pendientes y resultados efectivamente verificados.
- Registro explícito de los requisitos funcionales originales no satisfechos, sin atribuirles cumplimiento.
- Conservación de las garantías de privacidad, autorización, compatibilidad contractual y seguridad.
- H-01 abierto y crítico; suspensión experimental y diferimiento a SCRUM-257 vigentes.
- Revisión documental, revisión del diff, validaciones autorizadas, aprobación del equipo, pull request e integración en `develop` según la metodología vigente.

Finalizar SCRUM-251 dentro de su alcance reformulado no implica aceptar la implementación funcional original ni habilita automáticamente las etapas posteriores.

Estado al cierre (09/12/2026), distinguido por plano:

| Plano | Estado | Evidencia |
|---|---|---|
| Aprobación conceptual | DEC-B01 a DEC-B10 ratificadas en C.1 (10/10) | §3 |
| Aceptación documental | CA01–CA07 reformulados con dictamen técnico favorable (bloque E) y aceptación formal del equipo (7/7). Definition of Done reformulada cumplida y SCRUM-251 «Finalizado» en Jira el 09/12/2026 a las 23:47:53 | §9; comentario de cierre en [Jira](https://comunidad-laser.atlassian.net/browse/SCRUM-251) |
| Integración | [PR #164](https://github.com/RivLaura/comunidad-laser/pull/164) integrado en `develop` mediante `59214c0`; commit documental `738ceb5` | [Estado de implementación](estado-implementacion.md#cierre-de-scrum-251) |
| Validación general de integración | [CI #183](https://github.com/RivLaura/comunidad-laser/actions/runs/48458105795/job/148851274618) en Success: 2.783 pruebas, 17.506 aserciones y análisis estático sin errores. Es evidencia histórica de la suite, no una validación semántica ni de seguridad integral | Jira y estado de implementación |
| Obligaciones funcionales originales | Pendientes, sin cumplimiento atribuido | §10 |
| Seguridad y evaluación experimental | H-01 abierto y crítico; evaluación experimental suspendida; validación integral diferida a SCRUM-257, sin habilitarla | §7 |

Corte G.2 (antes del merge): la revisión definitiva del diff no encontró observaciones bloqueantes. OBS-G01, que el índice documental no lista este documento, quedó como mejora no bloqueante.

Limitaciones: las obligaciones funcionales originales (§10) siguen sin satisfacerse, los informes originales de B y B.5 no están en el repositorio y no se ejecutaron pruebas específicas de SCRUM-251.
