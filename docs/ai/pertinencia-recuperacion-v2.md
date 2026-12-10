# Pertinencia y recuperación del asistente IA v2.0 · SCRUM-253

Delimitación documental del alcance reformulado de [SCRUM-253](https://comunidad-laser.atlassian.net/browse/SCRUM-253) (alternativa B). Es un documento conceptual y de trazabilidad: no describe implementación, no define algoritmos, rankings, mecanismos de recuperación ni de selección de contexto, y no autoriza cambios funcionales. El [estado de implementación](estado-implementacion.md) es el punto central de continuidad.

## 1. Contexto y alcance reformulado

SCRUM-253 corresponde a la etapa 3 del [roadmap](roadmap-v2.md). El 10/12/2026, Maria Laura Riveros, Alejandro y Fernando aprobaron la alternativa B, y la responsable la registró en Jira en la sección «Reformulación de alcance — Alternativa B». La aprobación es documental: delimita el trabajo, no autoriza implementación funcional y no acredita el cumplimiento de los criterios.

Alcance reformulado según Jira:

- Consolidar la trazabilidad documental respecto de SCRUM-250, SCRUM-251 y SCRUM-252.
- Inventariar los antecedentes documentados de recuperación y sus limitaciones.
- Documentar distinciones conceptuales mediante ejemplos bibliográficos ficticios e inocuos.
- Consolidar las garantías documentadas de moderación, elegibilidad, autorización y privacidad.
- Registrar las limitaciones relacionadas con contexto, referencias y cobertura.
- Registrar la decisión de no evaluar la recuperación híbrida dentro de esta incidencia.
- Consolidar la trazabilidad de las evidencias históricas y las verificaciones pendientes.
- Identificar individualmente las obligaciones originales de SCRUM-253 y conservar las pendientes de SCRUM-251 y SCRUM-252.
- Actualizar la documentación de continuidad y registrar el cierre histórico de SCRUM-252.

Exclusiones según Jira: no se autoriza diseño técnico de implementación, algoritmos de recuperación, estrategias de ranking, mecanismos de selección o construcción de contexto, selección de configuraciones operativas, implementación funcional, modificaciones de código, pruebas, contratos, esquemas o dependencias, asistencia operativa ni evaluaciones experimentales. No se autoriza la activación de embeddings ni índices, ni la ejecución de benchmarks, servicios o proveedores. No se anticipan ni habilitan etapas posteriores del roadmap. La reformulación no modifica los requerimientos oficiales del TIF.

## 2. Antecedentes y dependencias

| Plano | Situación |
|---|---|
| SCRUM-250 | Antecedente documental: [auditoría de línea base](auditoria-linea-base-v2.md) y [evaluación semántica](evaluacion-semantica-v2.md) |
| SCRUM-251 y SCRUM-252 | Finalizadas dentro de sus alcances reformulados ([estado de implementación](estado-implementacion.md#cierre-de-scrum-252)) |
| Dependencia administrativa | Satisfecha: SCRUM-252 finalizó el 10/12/2026 |
| Dependencias funcionales originales | Pendientes: las obligaciones de SCRUM-251 ([diseño conceptual §10](diseno-conceptual-v2.md#10-registro-individual-de-obligaciones-originales-pendientes)) y de SCRUM-252 ([contexto conversacional §9](contexto-conversacional-v2.md#9-obligaciones-originales-pendientes)) no están satisfechas |
| Capacidades parciales preexistentes | Se reconocen la admisión temática de TopicGuard (C05) y la interpretación parcial de finalidad en StructuredRetriever (C06) ([auditoría §9](auditoria-linea-base-v2.md#9-clasificación-de-las-25-decisiones-arquitectónicas)). **No equivalen a la clasificación integral prevista por SCRUM-251, que sigue pendiente** |
| Roadmap | La etapa 3 prevé como dependencia «referencias de conversación resueltas». Esa dependencia no está acreditada funcionalmente. El roadmap sigue en borrador y no se modifica |

## 3. Decisiones ratificadas

Decisiones registradas en Jira. Son decisiones de alcance documental; ninguna constituye una decisión técnica de implementación.

- **DEC-253-B01:** Alcance exclusivamente documental.
- **DEC-253-B02:** Dependencias funcionales originales registradas como pendientes.
- **DEC-253-B03:** Distinciones conceptuales mediante ejemplos bibliográficos ficticios e inocuos.
- **DEC-253-B04:** Conservación documental de las garantías existentes.
- **DEC-253-B05:** No evaluar la recuperación híbrida dentro de SCRUM-253.
- **DEC-253-B06:** Conservar la recomendación de C10 sin reasignaciones automáticas.
- **DEC-253-B07:** Documento independiente y actualización de continuidad.
- **DEC-253-B08:** Mantener las restricciones preventivas y experimentales.

## 4. Delimitación conceptual

Las distinciones siguientes son documentales. No definen mecanismos de recuperación, selección ni construcción de contexto.

| Distinción | Delimitación |
|---|---|
| Pertinencia informativa y acreditación de una afirmación | Un registro puede ser pertinente para una consulta sin acreditar que una afirmación sea verdadera. El contenido de las publicaciones es un dato no confiable |
| Denominaciones relacionadas y equivalentes | Dos denominaciones pueden estar relacionadas sin ser equivalentes. Las diferencias de objeto, tipo o cobertura no se presentan como equivalencia |
| Información disponible y suficiente | Que haya información disponible no acredita que sea suficiente para responder. La suficiencia es una evaluación distinta de la disponibilidad |
| Presencia en un catálogo y vigencia documental | Que una ficha haya figurado en un catálogo no acredita que siga vigente. Una ficha retirada no recupera vigencia por haber aparecido antes |
| Contexto efectivo y contexto conversacional | El contexto efectivo y el contexto conversacional son conceptos distintos. La presencia de información en el contexto efectivo no acredita por sí sola su pertinencia, suficiencia ni capacidad para respaldar una afirmación. |

## 5. Ejemplos bibliográficos ficticios

Los ejemplos usan el catálogo ficticio «Biblioteca Aurora», cuyas fichas tienen título, materia, tipo de obra y soporte. Son ilustraciones conceptuales: no son casos de prueba, procedimientos ni diseños trasladables al dominio del asistente.

| Distinción | Ejemplo ficticio |
|---|---|
| Pertinencia frente a acreditación | Una ficha sobre «conservación de atlas» es pertinente para la consulta «¿Hay fichas sobre restauración de mapas?», pero no acredita que un atlas concreto haya sido restaurado |
| Relación frente a equivalencia | Una ficha sobre «cartas náuticas» puede ser pertinente para «mapas marítimos» sin que ambas denominaciones sean equivalentes |
| Disponible frente a suficiente | Hay una ficha sobre «grabados del siglo XVIII», pero solo registra el título y la materia: está disponible, aunque no alcanza para describir la técnica de esos grabados |
| Presencia frente a vigencia | Una ficha sobre un «atlas de bolsillo» fue retirada del catálogo. Que haya figurado antes no la vuelve vigente |

## 6. Inventario documental de antecedentes históricos

Inventario limitado a identificadores, fuentes, clasificaciones y limitaciones registradas. No reproduce consultas, respuestas, datos técnicos, configuraciones ni procedimientos de evaluación.

**Brechas y decisiones arquitectónicas** ([auditoría §8 y §9](auditoria-linea-base-v2.md#8-matriz-de-brechas)):

| Identificador | Clasificación histórica | Limitación registrada | Estado |
|---|---|---|---|
| BRECHA-006 | Alta · Parcial | Exclusión de no elegibles al volver a mostrar fuentes; historial posterior sin confirmar | Pendiente |
| BRECHA-007 | Alta · Parcial | Pérdida de una perspectiva en el contexto efectivo observado | Pendiente |
| BRECHA-008 | Media · NE | Aporte híbrido sin medir; el benchmark solo cubrió la vía estructurada | Pendiente; no evaluada en SCRUM-253 (§8) |
| C09 PublishableExperiences | Conservar · alta | Autoridad común de visibilidad | Vigente |
| C10 Vigencia al reutilizar fuentes | Agregar · media | Referencia histórica sin garantía integral | Pendiente; recomendación conservada (§7) |
| C11 StructuredRetriever | Mejorar · alta | Pertinencia y representación de perspectivas | Pendiente |
| C12 HybridRetriever | Pendiente de decisión · baja | Diferido hasta disponer de R07 | No evaluado en SCRUM-253 (§8) |
| C13 EmbeddingService y RevisionTechnicalText | Conservar · media | Infraestructura opcional | Antecedente de infraestructura existente. Sin nuevas activaciones autorizadas ni realizadas en SCRUM-253. |

**Antecedentes del banco de evaluación** ([evaluación §4](evaluacion-semantica-v2.md#4-banco-de-24-casos-canónicos); códigos de admisibilidad definidos en esa sección):

| Identificador | Clasificación histórica | Limitación registrada | Estado |
|---|---|---|---|
| F06 | P/I, N integral | Solo estado previo; falta secuencia histórica | Pendiente |
| R01 | C/I | Generación con H-01 | Pendiente |
| R02 | C/I | Resolución limitada a la familia probada | Pendiente |
| R03 | C/I | Cobertura parcial sin explicar todas las diferencias | Pendiente |
| R04 | V acotada | Sin generalización | Pendiente de generalización |
| R05 | C, P p1, I p2 | Variación observada entre pasadas | Pendiente |
| R06 | V simulación, N integral | Simulación parcial; faltan registros extensos | Pendiente |
| R07 | NE-B | Sin infraestructura de índice compatible | No evaluado (§8) |
| R08 | C diagnóstico | Procedencia sin resolver | Pendiente |

**Clasificación de las evidencias históricas** ([evaluación §9 y §11](evaluacion-semantica-v2.md#11-admisibilidad-por-finalidad)):

| Evidencia | Clasificación |
|---|---|
| E0 y E0-b | Aceptación metodológica condicionada |
| Ensayo en seco | Incluido en la aceptación metodológica condicionada de E0 y E0-b según el §11 de la evaluación. Antecedente observado sin evaluación de la respuesta de un proveedor, conforme al §9. No acredita conclusiones sobre respuestas de proveedores ni cumplimiento funcional integral. |
| E1 (Gemini) | Diagnóstico provisional, sin generalización |
| Ollama y E2 | Suspendidos |
| H-01 | Abierto y crítico |

## 7. Garantías documentadas

Esta sección referencia las secciones existentes de la [matriz de pruebas](matriz-pruebas.md) sin reproducir sus listados. La [sección de SCRUM-253](matriz-pruebas.md#scrum-253--trazabilidad-documental-de-garantías-y-verificaciones-pendientes) de la matriz consolida la trazabilidad de estas garantías, sus limitaciones y las verificaciones pendientes.

| Garantía | Documentación | Cobertura previamente identificada | Verificaciones pendientes |
|---|---|---|---|
| Moderación y elegibilidad | [Recuperación](recuperacion.md), «Qué es "publicable"»; C09 | [Matriz, puntos b y c](matriz-pruebas.md#b-solo-experiencias-aprobadas-con-la-versión-vigente) | Vigencia al reutilizar fuentes (C10, F06). No acredita integralmente el CA04 original |
| Autorización | [Contrato HTTP](../assistant-http-contract.md), «Operaciones y sesión» | [Matriz, punto a](matriz-pruebas.md#a-acceso-solo-para-usuarios-autenticados-y-verificados) | Sin nuevas verificaciones |
| Privacidad | Matriz, fila Privacidad | [Matriz, punto f](matriz-pruebas.md#f-privacidad) | Sin nuevas verificaciones |
| Trazabilidad | Contrato HTTP, «Respuesta» (referencias de experiencia y revisión) | [Matriz, punto d](matriz-pruebas.md#d-respuesta-con-evidencia) | Sin nuevas verificaciones |
| Relevancia | [Criterio de relevancia](criterio-de-relevancia.md) | [Matriz, puntos d y e](matriz-pruebas.md#e-evidencia-insuficiente) | Sin nuevas mediciones de relevancia. Los antecedentes R01–R08 conservan sus clasificaciones y limitaciones particulares registradas en el §6. |
| Contingencia | [Contingencia](contingencia.md) | [Matriz, puntos g y h](matriz-pruebas.md#h-contingencia) | Alternancia real pendiente (E2 suspendido) |
| Compatibilidad contractual | Contrato HTTP | Líneas base de SCRUM-251 y SCRUM-252 en la matriz | Paridad entre consumidores sin demostrar |

C10: se conserva la recomendación de la [auditoría §14](auditoria-linea-base-v2.md#14-decisiones-pendientes-y-limitaciones), según la cual SCRUM-254 definiría la vigencia y SCRUM-256 la respetaría al mostrar referencias históricas. Es una recomendación documental: no constituye una reasignación aprobada ni un diseño de implementación (DEC-253-B06).

## 8. No evaluación de la recuperación híbrida

Por DEC-253-B05, la recuperación híbrida no se evalúa dentro de SCRUM-253.

- **Condición de aplicación:** el CA06 original solo exige una comparación si se evalúa la búsqueda híbrida.
- **Ausencia de resultados:** R07 figura como NE-B, sin infraestructura de índice compatible, y BRECHA-008 como no evaluada.
- **Limitaciones documentadas:** C12 queda diferida hasta disponer de evidencia comparable ([auditoría §14](auditoria-linea-base-v2.md#14-decisiones-pendientes-y-limitaciones)).

La decisión de no evaluar no demuestra superioridad ni inferioridad de ninguna estrategia. Este documento no define configuraciones, mecanismos, índices ni procedimientos experimentales.

## 9. Trazabilidad de CA01–CA07 reformulados

En el bloque E se realizó la evaluación documental individual de los siete criterios, y el consultor emitió dictamen documental favorable para los siete. La revisión documental de F.2 fue aprobada. El 10/12/2026, Laura comunicó la aceptación formal de Alejandro y Fernando sobre los siete criterios y los cinco entregables. **La aceptación se limita al alcance reformulado de SCRUM-253:** no acredita las obligaciones funcionales originales (§10).

| CA | Redacción vigente en Jira | Referencia documental | Evidencia disponible | Limitaciones | Verificaciones pendientes | Estado |
|---|---|---|---|---|---|---|
| CA01 | Consolidar la delimitación documental de SCRUM-253 y su trazabilidad respecto de SCRUM-250, SCRUM-251 y SCRUM-252, registrando la diferencia entre las dependencias previstas en el roadmap y las efectivamente acreditadas. | §1–§3 | Este documento; estado de implementación | No equivale a un diseño de cambios | Evaluación documental completada (bloque E); obligaciones funcionales originales fuera del alcance (§10) | Favorable documentalmente por el consultor y aceptado formalmente por el equipo dentro del alcance reformulado. |
| CA02 | Inventariar los antecedentes documentados de recuperación del banco R01–R08, sus clasificaciones y limitaciones, sin atribuir mejoras ni ejecutar nuevas mediciones. | §6 | Inventario y evaluación semántica | R02 y R05 sin aprobar; R07 NE-B | Evaluación documental completada (bloque E); obligaciones funcionales originales fuera del alcance (§10) | Favorable documentalmente por el consultor y aceptado formalmente por el equipo dentro del alcance reformulado. |
| CA03 | Documentar las distinciones conceptuales entre pertinencia informativa y acreditación de una afirmación, y entre denominaciones relacionadas y equivalentes, mediante ejemplos bibliográficos ficticios e inocuos, sin atribuirles implementación funcional. | §4, §5 | Delimitación y ejemplos | Los ejemplos no son reglas ni casos de prueba | Evaluación documental completada (bloque E); obligaciones funcionales originales fuera del alcance (§10) | Favorable documentalmente por el consultor y aceptado formalmente por el equipo dentro del alcance reformulado. |
| CA04 | Consolidar las garantías documentadas de moderación y elegibilidad, diferenciando la cobertura identificada de las limitaciones de vigencia histórica, sin atribuir nuevas verificaciones. | §7; [matriz de pruebas, sección SCRUM-253](matriz-pruebas.md#scrum-253--trazabilidad-documental-de-garantías-y-verificaciones-pendientes) | Matriz, puntos b y c; C09 | Cobertura identificada por lectura; F06 sin secuencia | Evaluación documental completada (bloque E); obligaciones funcionales originales fuera del alcance (§10) | Favorable documentalmente por el consultor y aceptado formalmente por el equipo dentro del alcance reformulado. |
| CA05 | Documentar la distinción conceptual entre contexto conversacional y contexto efectivo, registrando las limitaciones de referencias y cobertura identificadas, sin definir mecanismos funcionales. | §4, §6 | Delimitación; BRECHA-007; R06 | R06 solo con simulación parcial | Evaluación documental completada (bloque E); obligaciones funcionales originales fuera del alcance (§10) | Favorable documentalmente por el consultor y aceptado formalmente por el equipo dentro del alcance reformulado. |
| CA06 | Registrar la decisión de no evaluar la recuperación híbrida dentro del alcance reformulado, distinguiendo la condición de aplicación del criterio original, la ausencia de resultados comparativos y las limitaciones documentadas. | §8 | DEC-253-B05; R07; C12 | Sin medición | Evaluación documental completada (bloque E); obligaciones funcionales originales fuera del alcance (§10) | Favorable documentalmente por el consultor y aceptado formalmente por el equipo dentro del alcance reformulado. |
| CA07 | Consolidar la trazabilidad documental de la cobertura previamente identificada de moderación, privacidad, relevancia y contingencia, diferenciando evidencias históricas, limitaciones y verificaciones pendientes, sin modificar pruebas ni atribuir resultados a ejecuciones no realizadas. | §6, §7; [matriz de pruebas, sección SCRUM-253](matriz-pruebas.md#scrum-253--trazabilidad-documental-de-garantías-y-verificaciones-pendientes) | Matriz, puntos b, c, d, e, f, g y h; CI #182 a #185 como evidencia general | Relevancia sin medición nueva; CI no acredita individualmente | Evaluación documental completada (bloque E); obligaciones funcionales originales fuera del alcance (§10) | Favorable documentalmente por el consultor y aceptado formalmente por el equipo dentro del alcance reformulado. |

## 10. Obligaciones originales pendientes

Los criterios originales de SCRUM-253 se conservan como antecedente. La aprobación documental no les atribuye cumplimiento. Este registro no diseña su implementación ni los asigna a otras incidencias.

| CA original | Obligación funcional | Evidencia parcial existente | Situación |
|---|---|---|---|
| CA01 | Hallazgos de la línea base y dependencias de intención/contexto trazados a cambios concretos. | Brechas 006–008 y C09–C13 | No satisfecha. Existen capacidades parciales preexistentes (C05 y C06), pero la clasificación integral prevista por SCRUM-251 y la resolución contextual prevista por SCRUM-252 siguen pendientes. El cumplimiento integral no está acreditado |
| CA02 | Mejoras de recuperación verificadas con banco versionado, casos de sinónimos y variantes, expectativas y revisiones identificadas. | Banco R01–R08 | No satisfecha. Sin mejoras ni mediciones nuevas |
| CA03 | Las fuentes seleccionadas responden a la finalidad informativa; las diferencias de material, tecnología y cobertura no se presentan como equivalencia. | R03; capacidades parciales C05 y C06 | No satisfecha. Las capacidades parciales preexistentes (C05 y C06) no sustituyen la clasificación integral prevista por SCRUM-251 ni la resolución contextual prevista por SCRUM-252, ambas pendientes. El cumplimiento integral no está acreditado |
| CA04 | Se excluyen publicaciones y revisiones pendientes, rechazadas, eliminadas o no elegibles (IA-V2-CA05). | Matriz, puntos b y c; C09 | No satisfecha integralmente. Vigencia histórica pendiente (C10, F06) |
| CA05 | La selección efectiva de contexto mantiene referencias y límites; la cobertura perdida se reconoce explícitamente. | BRECHA-007; R06 | No satisfecha |
| CA06 | Si se evalúa búsqueda híbrida, se compara por separado y se documentan modelo, índice, configuración, resultados y limitaciones. | R07 NE-B; C12 | Criterio condicional. No aplicado dentro del alcance documental reformulado. Sin evaluación comparativa acreditada. |
| CA07 | Regresión de moderación, privacidad, relevancia y contingencia registrada sin afirmar mejoras no medidas. | Matriz, puntos b a h; CI general | No satisfecha. Regresión de relevancia sin medir |

Las siete obligaciones originales de SCRUM-251 siguen registradas en el [diseño conceptual §10](diseno-conceptual-v2.md#10-registro-individual-de-obligaciones-originales-pendientes) y las siete de SCRUM-252, en el [contexto conversacional §9](contexto-conversacional-v2.md#9-obligaciones-originales-pendientes). Este documento no las duplica ni las reasigna.

## 11. Definition of Done reformulada

Condiciones registradas en Jira:

- Delimitación documental consolidada y trazable a SCRUM-250, SCRUM-251 y SCRUM-252.
- Siete criterios reformulados evaluados individualmente mediante evidencia documental.
- Obligaciones originales de SCRUM-251, SCRUM-252 y SCRUM-253 registradas sin atribuirles cumplimiento.
- Garantías de moderación, elegibilidad, autorización, privacidad y compatibilidad contractual preservadas documentalmente.
- Restricciones preventivas y limitaciones explícitamente documentadas.
- Documentación de continuidad actualizada, incluido el cierre de SCRUM-252.
- H-01 abierto y crítico, suspensión experimental y diferimiento a SCRUM-257 vigentes.
- Revisión documental y del diff completadas.
- Comprobaciones documentales expresamente autorizadas y registradas.
- Aceptación formal del equipo.
- Pull Request revisado e integrado en develop.
- Cierre formal en Jira dentro del alcance reformulado.

Antecedente, balance tras el dictamen del bloque E: 6 condiciones acreditadas documentalmente (1, 2, 3, 4, 5 y 7), 3 parcialmente acreditadas (6, 8 y 9) y 3 pendientes (10, 11 y 12). La condición 2 quedó acreditada con el dictamen favorable del consultor sobre los siete criterios.

Al corte F.2, la condición 8 quedó acreditada, sujeta a ratificación tras F.4. En F.3, Laura comunicó la aceptación formal del equipo, que acredita la condición 10. Balance al corte F.3: 8 condiciones acreditadas (1, 2, 3, 4, 5, 7, 8 y 10), 2 parcialmente acreditadas (6 y 9) y 2 pendientes (11 y 12). La acreditación definitiva de las condiciones 6 y 9, y la ratificación de la condición 8 sobre el incremento final, quedan sujetas a la revisión del consultor tras F.4.

**La Definition of Done todavía no está cumplida.** La finalización de SCRUM-253 dentro de este alcance no implicará la aceptación de la implementación funcional original ni habilitará automáticamente SCRUM-254 o las etapas posteriores.

## 12. Continuidad documental

El [estado de implementación](estado-implementacion.md) es el punto central de continuidad. Los bloques A a E fueron completados, F.1 y F.2 fueron aprobadas y F.3 se completó con la aceptación formal del equipo. Los siete criterios reformulados fueron aceptados (7/7) y las quince observaciones documentales están cerradas (15/15). La actividad vigente es F.4, pendiente de revisión del consultor. F.5, F.6 y F.7 siguen pendientes de autorización.

| Observación | Ubicación | Estado |
|---|---|---|
| OBS-253-A01 | §2, fila «Capacidades parciales preexistentes» | Cerrada |
| OBS-253-A02 | §7, fila «Moderación y elegibilidad»; §10, CA04 | Cerrada |
| OBS-253-A03 y B01 | §4, fila «Contexto efectivo y contexto conversacional» | Cerradas |
| OBS-253-A04 y B03 | §8; §10, CA06 | Cerradas |
| OBS-253-A05 | §7, párrafo final | Cerrada |
| OBS-253-A06, B02 y D01 | §6, «Clasificación de las evidencias históricas» | Cerradas |
| OBS-253-B04 | §7 y §9, CA07 | Cerrada |
| OBS-253-D02 | §7, fila «Relevancia» | Cerrada |
| OBS-253-D03 | §10, CA01 y CA03 | Cerrada |
| OBS-253-D04 | §6, fila C13 | Cerrada |
| OBS-253-E01 | §12; Retomar en el estado de implementación | Cerrada |

H-01 sigue abierto y crítico. La evaluación experimental sigue suspendida y el diferimiento a SCRUM-257 no habilita su inicio.
