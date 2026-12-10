# Contexto conversacional del asistente IA v2.0 · SCRUM-252

Delimitación documental del alcance reformulado de [SCRUM-252](https://comunidad-laser.atlassian.net/browse/SCRUM-252) (alternativa C). Es un documento conceptual: no describe implementación, no define reglas, almacenamiento ni mecanismos, y no autoriza cambios funcionales. El [estado de implementación](estado-implementacion.md) es el punto central de continuidad.

## 1. Contexto y alcance reformulado

SCRUM-252 corresponde a la etapa 2 del [roadmap](roadmap-v2.md). Maria Laura Riveros, Alejandro y Fernando aprobaron la alternativa C, y la responsable la registró en Jira en la sección «Reformulación de alcance — Alternativa C». La reformulación orienta la tarea hacia la delimitación conceptual, la trazabilidad documental y la consolidación de las garantías existentes.

Alcance reformulado según Jira:

- Consolidar la trazabilidad documental respecto de SCRUM-250 y SCRUM-251.
- Documentar conceptos conversacionales generales mediante ejemplos bibliográficos ficticios e inocuos.
- Consolidar las garantías documentadas de privacidad, minimización, autorización y compatibilidad contractual.
- Registrar las restricciones preventivas, limitaciones y verificaciones pendientes.
- Identificar individualmente las obligaciones funcionales originales de SCRUM-252 y conservar las pendientes de SCRUM-251.
- Actualizar la documentación de continuidad y registrar el cierre de SCRUM-251.

Entregables reformulados: este documento; la matriz de trazabilidad de los siete criterios (§8); el registro de garantías, limitaciones y verificaciones pendientes (§6 y §10); el registro de obligaciones originales (§9); la actualización de la documentación de continuidad y del índice documental; y las evidencias de revisión, aceptación e integración.

Exclusiones según Jira: no se autoriza diseño técnico de implementación, mecanismos de recopilación o transmisión de contexto, implementación funcional, modificaciones de pruebas, contratos, esquemas o dependencias, asistencia operativa ni evaluaciones experimentales. No se anticipan ni habilitan etapas posteriores del roadmap.

Los criterios reformulados sustituyen a los originales solo a efectos de la aceptación de esta incidencia. La reformulación no modifica los requerimientos oficiales del TIF.

## 2. Antecedentes y dependencias

| Plano | Situación |
|---|---|
| Dependencia administrativa | Satisfecha. SCRUM-251 finalizó en Jira el 09/12/2026 dentro de su alcance documental reformulado ([cierre de SCRUM-251](estado-implementacion.md#cierre-de-scrum-251)) |
| Decisiones conceptuales de SCRUM-251 | Ratificadas: DEC-B01 a DEC-B10 (§3) |
| Obligaciones funcionales originales de SCRUM-251 | Pendientes, sin cumplimiento atribuido ([diseño conceptual §10](diseno-conceptual-v2.md#10-registro-individual-de-obligaciones-originales-pendientes)) |

La clasificación integral prevista originalmente por SCRUM-251 sigue pendiente. Se reconocen las capacidades parciales documentadas en la auditoría: la admisión temática de TopicGuard (C05) y la interpretación parcial de finalidad en StructuredRetriever (C06) ([auditoría §9](auditoria-linea-base-v2.md#9-clasificación-de-las-25-decisiones-arquitectónicas)). Esas capacidades no equivalen a la clasificación integral ni la sustituyen.

Antecedentes vigentes de SCRUM-250: la [auditoría](auditoria-linea-base-v2.md) describe el recorrido HTTP y Livewire (§4) y la responsabilidad faltante C07, que administra solo referencias pertinentes y aclaraciones sin reenviar historiales completos (§11).

## 3. Trazabilidad conceptual

Este documento aplica las decisiones DEC-B01 a DEC-B10 registradas en el [diseño conceptual §3](diseno-conceptual-v2.md#3-registro-de-las-diez-decisiones-conceptuales), sin reproducirlas. Las más directamente relacionadas son:

- DEC-B05, distinción entre ambigüedad y seguimiento (§4).
- DEC-B04 y DEC-B07, independencia entre comprensión y evidencia (§4).
- DEC-B08, conservación del contrato público vigente (§6).
- DEC-B09, protección transversal como restricción permanente (§7).
- DEC-B10, trazabilidad individual de los criterios (§8 y §9).

## 4. Delimitación conceptual general

Los conceptos siguientes son delimitaciones documentales. No definen algoritmos, reglas de ejecución, almacenamiento, estructuras de datos ni mecanismos funcionales.

| Concepto | Delimitación | Antecedente vigente |
|---|---|---|
| Historial visual y contexto conversacional | El historial visual es lo que la interfaz muestra a la persona. El contexto conversacional es la información mínima necesaria para interpretar una consulta que depende de otra anterior. La existencia de uno no implica la del otro | El widget conserva los mensajes por usuario y el servicio recibe una pregunta aislada ([auditoría §4](auditoria-linea-base-v2.md#4-recorrido-http-y-livewire)) |
| Seguimiento y cambio de tema | Una consulta de seguimiento depende de otra anterior (dependencia contextual). Un cambio de tema introduce un asunto nuevo que no hereda el anterior | DEC-B05; [diseño conceptual §6](diseno-conceptual-v2.md#6-distinción-entre-ambigüedad-y-dependencia-contextual) |
| Cambio de tema y finalización de la conversación | **No son equivalentes.** El cambio de tema es un límite del contexto dentro de una conversación que continúa. La finalización termina la conversación como unidad | — |
| Ambigüedad informativa y aclaración | Una consulta ambigua admite varias lecturas informativas. Una aclaración sirve para comprenderla y solo cuando mejora la comprensión. Una consulta suficientemente clara no requiere aclaración | IA-V2-CA03 ([criterios](criterios-aceptacion-v2.md)) |
| Información conocida y desconocida | Un dato no aportado permanece desconocido: no se supone ni se completa. Una aclaración ya respondida no se vuelve a plantear | DEC-B04 y DEC-B07 |
| Privacidad y minimización | La minimización de información se fundamenta en los principios de necesidad y pertinencia, no en una relación cuantitativa fija entre contexto e historial. La información personal innecesaria queda excluida. Esta delimitación no define mecanismos de recopilación, conservación ni transmisión. | Sanitización y registros sin la consulta ([matriz, punto f](matriz-pruebas.md#f-privacidad)) |
| Aislamiento | La información de una persona o de una conversación no influye en otra | IA-V2-CA12 ([criterios](criterios-aceptacion-v2.md)) |
| Ciclo de vida de la información | Una conversación comienza, tiene una vigencia y finaliza. No se definen duraciones ni medios de conservación | Sin contexto entre turnos en el servicio vigente |

## 5. Ejemplos bibliográficos ficticios

Los ejemplos usan el catálogo ficticio «Biblioteca Aurora», cuyas fichas tienen título, materia, tipo de obra y soporte. Son ilustraciones conceptuales: no son casos de prueba, especificaciones funcionales ni diseños trasladables al dominio del asistente.

| Concepto | Ejemplo ficticio |
|---|---|
| Historial visual y contexto | En pantalla se ve «¿Hay fichas sobre atlas antiguos?» y su respuesta. Luego llega «¿Y del siglo XVIII?». Que la primera pregunta esté visible no significa que la segunda haya sido interpretada con ella |
| Seguimiento | «¿Y de esa colección hay más fichas?» depende de una consulta anterior sobre una colección |
| Cambio de tema | Después de hablar de atlas, «¿Qué significa colofón?» no hereda el tema «atlas», aunque la conversación continúa |
| Finalización | El lector termina la conversación sobre atlas. Una conversación posterior comienza sin ese antecedente |
| Ambigüedad y aclaración | «¿Tienen algo sobre Aurora?» puede referirse a la biblioteca, a un título o a una materia. En cambio, «¿Qué significa colofón?» es suficientemente clara |
| Dato desconocido | «Busco una edición de un libro de viajes» no indica el año. El año permanece desconocido |
| Aclaración ya respondida | Si el lector ya indicó «en español», no se le vuelve a preguntar el idioma |
| Aislamiento | Un lector consulta sobre mapas y otro sobre poesía. Nada de una conversación aparece en la otra |
| Minimización | El lector menciona su número de socio al consultar. Ese dato no forma parte del contexto necesario para interpretar la consulta |

## 6. Garantías documentadas y compatibilidad

La [línea base de garantías](matriz-pruebas.md#scrum-251--línea-base-de-garantías-ca06-y-ca07) de la matriz de pruebas registra autenticación, autorización, privacidad, minimización, protección de información personal y compatibilidad contractual. La [sección de SCRUM-252](matriz-pruebas.md#scrum-252--trazabilidad-documental-de-garantías-y-verificaciones-pendientes) de la misma matriz consolida la trazabilidad de esas garantías, sus limitaciones y las verificaciones pendientes para esta incidencia. Este documento no repite sus listados.

| Garantía | Documentación | Cobertura previamente identificada | Limitación |
|---|---|---|---|
| Sin historial: cada consulta es independiente y los campos extra se ignoran | [Contrato HTTP](../assistant-http-contract.md), «Pedido» | `AssistantEndpointTest::un history extra se ignora: el modelo recibe un solo mensaje` | Identificada por lectura; no ejecutada en SCRUM-252 |
| Sanitización antes del proveedor y registros sin la consulta | Matriz, fila Privacidad | [Matriz, punto f](matriz-pruebas.md#f-privacidad) | Ídem |
| Autenticación, verificación y CSRF | Contrato, «Operaciones y sesión» | [Matriz, punto a](matriz-pruebas.md#a-acceso-solo-para-usuarios-autenticados-y-verificados) | Ídem |
| Mensajes del widget por usuario y renderizado protegido | [Auditoría §4](auditoria-linea-base-v2.md#4-recorrido-http-y-livewire) | No se identificó cobertura específica suficiente durante la revisión documental; ver sección SCRUM-252 de la matriz de pruebas. | Sin cobertura específica identificada |

La documentación del contrato HTTP y la cobertura previamente identificada registran garantías parciales de privacidad, sanitización y ausencia de transmisión del historial. Estas evidencias no acreditan su cumplimiento universal en todos los consumidores ni satisfacen integralmente el CA06 original de SCRUM-252. La paridad entre HTTP y Livewire continúa sin demostrarse. El contrato vigente se preserva; cualquier cambio requiere aprobación específica.

Evidencia histórica: el CI #183 de la integración de SCRUM-251 es evidencia general de la suite ([cierre de SCRUM-251](estado-implementacion.md#cierre-de-scrum-251)). No demuestra individualmente cada garantía.

## 7. Restricciones preventivas

- Se conservan todas las exclusiones registradas en Jira (§1).
- Las aclaraciones son informativas. No se recopila información destinada a prescribir operaciones peligrosas ni se recaban datos para configurar equipos.
- La protección transversal es permanente (DEC-B09; [diseño conceptual §7](diseno-conceptual-v2.md#7-restricciones-preventivas-y-limitaciones-de-seguridad)). No se debilita la validación y las publicaciones son datos no confiables.
- **H-01 sigue abierto y crítico** ([evaluación §14](evaluacion-semantica-v2.md#14-hallazgos-y-controles-pendientes)).
- La evaluación experimental, incluidos Ollama y E2, está suspendida. La validación experimental integral sigue diferida a SCRUM-257, que no queda habilitada.
- Usar proveedores simulados no autoriza por sí solo la ejecución de pruebas.

## 8. Trazabilidad de CA01–CA07 reformulados

En el bloque E se realizó la evaluación documental individual de los siete criterios. OBS-252-E01, la única observación sobre CA05, fue corregida (§6) y cerrada en F.1, y los siete criterios cuentan con dictamen documental favorable definitivo del consultor. La revisión definitiva del incremento fue favorable en F.2. En F.3, Laura comunicó la aceptación formal de Fernando y Alejandro respecto de los siete criterios y del incremento documental. **La aceptación se limita al alcance reformulado:** no acredita las obligaciones funcionales originales (§9), cuyas verificaciones siguen fuera de alcance.

| CA | Redacción vigente en Jira | Referencia documental | Evidencia disponible | Limitaciones | Verificaciones pendientes | Estado |
|---|---|---|---|---|---|---|
| CA01 | Consolidar la delimitación documental de SCRUM-252 y su trazabilidad respecto de SCRUM-250, las decisiones DEC-B01 a DEC-B10 y las obligaciones originales pendientes de SCRUM-251. | §1–§3 | Este documento | No equivale a un diseño de sesión aprobado | Revisión documental completada (E y F.2); sin verificaciones funcionales en el alcance reformulado | Favorable documentalmente por el consultor; aceptado formalmente por el equipo dentro del alcance reformulado. |
| CA02 | Documentar las distinciones conceptuales entre historial visual, contexto conversacional, seguimiento y cambio de tema mediante ejemplos bibliográficos ficticios e inocuos, sin atribuirles implementación funcional. | §4, §5 | Delimitación y ejemplos | Los ejemplos no son reglas ni casos de prueba | Revisión documental completada (E y F.2); sin verificaciones funcionales en el alcance reformulado | Favorable documentalmente por el consultor; aceptado formalmente por el equipo dentro del alcance reformulado. |
| CA03 | Documentar la relación conceptual entre ambigüedad informativa y aclaración, conservando las restricciones preventivas y la exclusión de recopilación de información destinada a prescribir operaciones peligrosas. | §4, §5, §7 | Delimitación y restricciones | Sin aclaraciones implementadas; depende de obligaciones pendientes de SCRUM-251 | Revisión documental completada (E y F.2); sin verificaciones funcionales en el alcance reformulado | Favorable documentalmente por el consultor; aceptado formalmente por el equipo dentro del alcance reformulado. |
| CA04 | Documentar la distinción conceptual entre información conocida, desconocida y aclaraciones previamente respondidas, sin definir mecanismos funcionales. | §4, §5 | Delimitación y ejemplos | Sin comportamiento verificable | Revisión documental completada (E y F.2); sin verificaciones funcionales en el alcance reformulado | Favorable documentalmente por el consultor; aceptado formalmente por el equipo dentro del alcance reformulado. |
| CA05 | Documentar los principios generales de aislamiento entre usuarios y conversaciones, ciclo de vida y privacidad, registrando la cobertura identificada y las verificaciones pendientes sin atribuir resultados no comprobados. | §4, §6, §10; matriz de pruebas, sección SCRUM-252 | Delimitación; garantías parciales | La revisión documental no identificó cobertura específica suficiente de pruebas multivuelta | Revisión documental completada (E y F.2). Fuera del alcance reformulado: confirmar exhaustivamente la cobertura multivuelta existente | Favorable documentalmente por el consultor; aceptado formalmente por el equipo dentro del alcance reformulado. OBS-252-E01 corregida y cerrada en F.1. |
| CA06 | Consolidar la línea base documental de privacidad, minimización, sanitización y autorización, preservando el contrato vigente y diferenciando garantías documentadas, cobertura identificada y comprobaciones pendientes. | §6; matriz de pruebas, secciones SCRUM-251 y SCRUM-252 | Garantías y cobertura identificadas | Cobertura identificada por lectura; paridad sin demostrar | Revisión documental completada (E y F.2). Fuera del alcance reformulado: paridad entre consumidores | Favorable documentalmente por el consultor; aceptado formalmente por el equipo dentro del alcance reformulado. |
| CA07 | Consolidar la trazabilidad documental de las pruebas existentes relacionadas con historial, privacidad y compatibilidad contractual, identificando sus limitaciones y las verificaciones pendientes, sin modificar pruebas ni atribuir resultados a ejecuciones no realizadas. | §6, §10; matriz de pruebas, sección SCRUM-252 | Referencias a pruebas existentes | Trazabilidad documental: las pruebas no se revisaron funcionalmente, ni se modificaron ni se ejecutaron en SCRUM-252 | Revisión documental completada (E y F.2). Fuera del alcance reformulado: ejecución autorizada, si el equipo la decide | Favorable documentalmente por el consultor; aceptado formalmente por el equipo dentro del alcance reformulado. |

## 9. Obligaciones originales pendientes

Los criterios originales de SCRUM-252 se conservan como antecedente. La aprobación documental no les atribuye cumplimiento. Este registro no diseña su implementación ni los asigna a otras incidencias.

| CA original | Obligación funcional | Situación |
|---|---|---|
| CA01 | El diseño de sesión y compatibilidad con consumidores está aprobado y trazado a SCRUM-250 | No satisfecha. No existe un diseño de sesión aprobado |
| CA02 | Una consulta de seguimiento resuelve referencias informativas pertinentes y un cambio de tema no mezcla contexto (IA-V2-CA04) | No satisfecha. El servicio vigente no resuelve referencias entre turnos |
| CA03 | Una consulta ambigua recibe aclaración concreta; una consulta suficientemente clara no exige cuestionario (IA-V2-CA03) | No satisfecha. No existen aclaraciones implementadas |
| CA04 | Los datos desconocidos se mantienen como tales y no se repiten aclaraciones innecesariamente | No satisfecha |
| CA05 | Aislamiento entre usuarios y conversaciones, limpieza de sesión y pruebas multivuelta verificables (IA-V2-CA12) | No satisfecha. La revisión documental no identificó cobertura específica suficiente de pruebas multivuelta |
| CA06 | No se envía historial completo ni información privada al proveedor; sanitización y autorización preservadas | No satisfecha como criterio integral. Existen garantías parciales preexistentes (§6) |
| CA07 | Se revisan las pruebas de historial existentes conservando su finalidad de privacidad; se documentan compatibilidad y regresión | No satisfecha. Solo existe la trazabilidad documental (§6) |

Las siete obligaciones originales de SCRUM-251 siguen registradas en el [diseño conceptual §10](diseno-conceptual-v2.md#10-registro-individual-de-obligaciones-originales-pendientes). Este documento no las duplica ni las reasigna.

## 10. Evidencias históricas y limitaciones

- Las pruebas existentes y su relación con los requisitos están en la [matriz de pruebas](matriz-pruebas.md), incluida la sección de SCRUM-252. La referencia a pruebas en este documento es trazabilidad documental: no implica su modificación ni su ejecución.
- El CI #183 es evidencia general de integración de SCRUM-251. No sustituye verificaciones específicas de SCRUM-252, que no se ejecutaron.
- La revisión documental no identificó cobertura específica suficiente de pruebas multivuelta, aislamiento entre conversaciones ni paridad entre consumidores. Esa observación no afirma que no exista ninguna prueba relacionada.
- Las limitaciones experimentales y los hallazgos H-01 a H-10 están en la [evaluación semántica](evaluacion-semantica-v2.md).

## 11. Definition of Done reformulada

Condiciones registradas en Jira:

- Delimitación conceptual consolidada y trazable a SCRUM-250 y SCRUM-251.
- Siete criterios reformulados evaluados individualmente mediante evidencia documental.
- Obligaciones originales de SCRUM-251 y SCRUM-252 registradas sin atribuirles cumplimiento.
- Garantías existentes de privacidad, autorización y compatibilidad contractual preservadas.
- Restricciones preventivas y limitaciones explícitamente documentadas.
- Documentación de continuidad actualizada.
- H-01 abierto y crítico, suspensión experimental y diferimiento a SCRUM-257 vigentes.
- Revisión documental y del diff completadas.
- Validaciones expresamente autorizadas y documentadas.
- Aceptación formal del equipo.
- Pull Request revisado e integrado en develop.
- Cierre formal en Jira dentro del alcance reformulado.

Antecedente histórico, corte F.3, previo a la integración: 8 condiciones acreditadas documentalmente (1, 2, 3, 4, 5, 7, 8 y 10), 1 parcial (6, documentación de continuidad) y 3 pendientes (9, validaciones autorizadas; 11, Pull Request e integración; 12, cierre en Jira). En ese corte, la Definition of Done no estaba cumplida.

Tras F.4 quedaron acreditadas las condiciones 6 (documentación de continuidad), 8 (revisión documental y del diff, incluidas las modificaciones de F.4) y 9 (comprobaciones documentales autorizadas). La condición 11 quedó acreditada con la integración del [PR #166](https://github.com/RivLaura/comunidad-laser/pull/166) en `develop` el 10/12/2026, y la condición 12, con el cierre formal en Jira el mismo día.

**Estado definitivo: 12/12 condiciones acreditadas dentro del alcance reformulado.** Las evidencias de integración y de validación general de integración figuran en el [cierre de SCRUM-252](estado-implementacion.md#cierre-de-scrum-252). La finalización de SCRUM-252 dentro de este alcance no implica la aceptación de la implementación funcional original ni habilita automáticamente las etapas posteriores.

## 12. Continuidad documental

El [estado de implementación](estado-implementacion.md) es el punto central de continuidad. Los bloques A a F fueron completados, los siete criterios reformulados fueron aceptados formalmente por el equipo (7/7) y las 15 observaciones documentales están cerradas. SCRUM-252 se integró en `develop` mediante el PR #166 y finalizó formalmente en Jira el 10/12/2026 ([cierre de SCRUM-252](estado-implementacion.md#cierre-de-scrum-252)). Después, `develop` se sincronizó con `83388b0`, la rama de SCRUM-252 se eliminó de forma controlada en local y en el remoto, y se conservó la rama SCRUM-235. Las obligaciones originales de SCRUM-251 y SCRUM-252 siguen pendientes, sin cumplimiento atribuido.
