# Auditoría de arquitectura y línea base del asistente IA · v2.0

**09/12/2026 · [SCRUM-250](https://comunidad-laser.atlassian.net/browse/SCRUM-250) en curso · PARCIALMENTE ALINEADA**

## 1. Propósito y alcance

La etapa 0 del [roadmap](roadmap-v2.md) identifica qué conservar y dónde evolucionar antes de cambiar el asistente. Tras la revisión técnica de ChatGPT, Laura, responsable de SCRUM-250, aprobó la matriz de brechas y la clasificación de componentes como diagnóstico. La [especificación](especificacion-v2.md) sigue en borrador. Una deficiencia observada puede respaldar el diagnóstico sin satisfacer la meta funcional. Esta revisión no autoriza implementación.

## 2. Línea base técnica

Rama `SCRUM-250-auditar-arquitectura-y-linea-base-del-asistente-ia`. Revisión funcional `197f4ff0610171cd90e95b6d840b246a5685d2ba` (PR #162, SCRUM-249). El árbol estaba limpio antes de F.1. El inventario estático registró PHP CLI 8.4.23, Laravel 13.39.0, Livewire 4.4.8, Flux 2.21.0, Sail 1.69.0 y Pest 5.3.4. La referencia experimental declarada fue WSL con Sail y PHP 8.4. Estas versiones históricas no acreditan la configuración efectiva de cada corrida.

### Entorno declarado y comparabilidad

Fernando informó un Intel Core i7-2600K (4 núcleos, 8 hilos), 16 GB de RAM y una NVIDIA GeForce RTX 3060 Ti con 8 GB de VRAM. Declaró Windows 10 Pro 22H2, WSL 2 con Ubuntu 26.04 LTS, Docker Desktop 29.6.2, Docker Compose v5.3.1, Laravel Sail 1.69.0, Laravel 13.39.0, MySQL 8.4 e imagen `ollama/ollama:0.40.17`.

Su configuración declarada usa Gemini gratuito como principal (`gemini-3.5-flash-lite`, embeddings `gemini-embedding-2` de 768 dimensiones) y Ollama como alternativo (`llama3.2`, embeddings `nomic-embed-text`). Orientación general y búsqueda vectorial desactivadas. Sail estaba detenido durante el relevamiento. No se verificó disponibilidad ni se atribuyen esos modelos a la corrida de SCRUM-250.

Según el equipo, las limitaciones de hardware motivaron la distribución de Gemini para Laura y Alejandro y de Gemini más Ollama para Fernando. No consta que los tres equipos puedan ejecutar Ollama ni se garantiza contingencia local durante la defensa.

Fernando declaró `develop` en `376957a20dd23f8393c999d8fe317030bd9277b6`. La [comparación en GitHub](https://github.com/RivLaura/comunidad-laser/compare/376957a...197f4ff) confirma que la referencia de SCRUM-250 está 44 commits por delante y ninguno por detrás, con 217 archivos afectados. Cambiaron StructuredRetriever, RagService, TechnicalValueValidator y los adaptadores de ambos proveedores. Esa relación entre revisiones no identifica el código exacto de las corridas históricas. Sus resultados son antecedentes diagnósticos condicionados, sin equivalencia automática con esta revisión. Véase la [clasificación de evidencias](evaluacion-semantica-v2.md).

## 3. Arquitectura vigente

El [flujo RAG](rag.md) combina admisión temática, selección de revisiones publicables, evaluación del respaldo, generación restringida y validación. La recuperación estructurada puede funcionar sin índice vectorial. La ruta híbrida es opcional. El servicio puede devolver fuentes y un aviso cuando no entrega una respuesta generada. El origen y los avisos permiten distinguir causas que comparten estado.

## 4. Recorrido HTTP y Livewire

- **HTTP.** [Rutas](../../routes/web.php) líneas 118–129 y [límites](../../app/Providers/AppServiceProvider.php) líneas 83–105. El middleware controla acceso y cuota antes de validar la consulta. [AssistantController](../../app/Http/Controllers/AssistantController.php) recibe la entrada y devuelve JSON. [AssistantHealthController](../../app/Http/Controllers/AssistantHealthController.php) expone disponibilidad por separado.
- **Livewire.** El [widget](../../resources/views/components/⚡assistant.blade.php) líneas 89–179 valida antes de consumir cuota y consulta el mismo servicio. Las líneas 281–305 conservan mensajes por usuario y protegen el renderizado. El historial visible no aporta automáticamente antecedentes a la generación.
- **Tramo común.** [ChatbotService](../../app/Services/Ai/ChatbotService.php) líneas 46–79 coordina consulta y métricas. [RagService](../../app/Services/Ai/RagService.php) líneas 136–236 evalúa tema y contexto, consulta al proveedor cuando corresponde y distingue salida respaldada, degradación y descarte. Las líneas 306–339 gestionan validación y corrección.

## 5. Componentes y dependencias de referencia

Los nombres de §9 se ubican en [servicios de IA](../../app/Services/Ai) salvo indicación específica. El inventario se agrupa por fronteras de responsabilidad. Los identificadores A corresponden al análisis estático de esta revisión.

| Hallazgos | Evidencia de código | Responsabilidad comprobada |
|---|---|---|
| A01–A06 | Widget 166–179 y 281–288, [TopicGuard](../../app/Services/Ai/TopicGuard.php) 45–72, RagService 261–295 | El servicio recibe la pregunta actual. La admisión temática y las modalidades de búsqueda condicionan la respuesta. La orientación es opcional. |
| A08–A11 | [PublishableExperiences](../../app/Services/Ai/Knowledge/PublishableExperiences.php) 35–72, [StructuredRetriever](../../app/Services/Ai/Retrieval/StructuredRetriever.php) 43–86 y 227–318, [HybridRetriever](../../app/Services/Ai/Retrieval/HybridRetriever.php) 93–155 | Elegibilidad, filtros, puntaje y combinación opcional de candidatos. |
| A12–A14 | [EvidenceEvaluator](../../app/Services/Ai/EvidenceEvaluator.php) 98–120 y 281–303, RagService 348–454 | El orden de alternativas y el espacio disponible condicionan los campos conservados. Se reevalúa la evidencia efectiva. |
| A16–A20 | RagService 306–339 y 468–480, [TechnicalValueValidator](../../app/Services/Ai/TechnicalValueValidator.php) 36–131 y 225–249 | Las atribuciones se contrastan con campos admitidos. Una corrección puede terminar en descarte. |
| A22–A25 | [AiManager](../../app/Services/Ai/AiManager.php) 108–125 y 335–377, ChatbotService 55–79 | Sanitización, selección de proveedor, degradación y métricas parciales. |
| A26–A28 y A30 | Widget 123–150 y 297–305, RagService 63 y 202–235, [contrato HTTP](../assistant-http-contract.md) | Los canales difieren en el orden de controles. Una referencia identifica la revisión, sin garantizar procedencia ni admisibilidad de todo su contenido. |

## 6. Diagnóstico y límites de inferencia

La recuperación de datos pertinentes, su atribución y la seguridad de entrega son tres controles diferentes. La [evaluación semántica](evaluacion-semantica-v2.md) distingue pruebas simuladas, observaciones provisionales y casos pendientes. F, R y S identifican sus casos funcionales, de recuperación y semánticos. Los descartes observados no permiten inferir el error exacto de cada salida.

Se conservan cuatro **hipótesis**. A07 plantea repetición de avisos al compartir estado. A15 plantea una clasificación parcial demasiado conservadora en algunos escenarios. A21 relaciona la presentación por campos con repetición percibida. A29 plantea la posible persistencia de referencias históricas tras cambios de moderación. Ni el eco observado ni la ausencia de una prueba histórica establecen esas causas de forma general.

## 7. Matriz de cumplimiento IA-V2

Los trece escenarios son metas del borrador, distintos de los quince CA de la auditoría. El grado se refiere a la capacidad actual frente a esa meta. Una observación negativa no representa a todos los proveedores.

| Criterio y escenario | Meta | Grado | Fundamento | Brechas |
|---|---|---|---|---|
| IA-V2-CA01 · Concepto sin registros | Explicación con origen | PARCIALMENTE SATISFECHO | La orientación es opcional. Falta demostrar la ruta educativa sin registros | BRECHA-001 |
| IA-V2-CA02 · Comparación educativa | Explicar diferencias generales de forma segura | PARCIALMENTE SATISFECHO | El escenario observado recuperó fuentes y no entregó comparación. El caso canónico S02 sin fuentes pertinentes sigue sin acreditar | BRECHA-002, BRECHA-007 |
| IA-V2-CA03 · Ambigüedad | Aclarar la intención de forma pertinente | PARCIALMENTE SATISFECHO | La clasificación existente aporta señales pero no decide una aclaración adecuada | BRECHA-003, BRECHA-004 |
| IA-V2-CA04 · Seguimiento | Resolver referencias o reiniciar tema | NO SATISFECHO | La pregunta aislada excluye el antecedente. El cambio aislado no acredita continuidad | BRECHA-004, BRECHA-005 |
| IA-V2-CA05 · Moderación | Excluir revisiones no elegibles de contexto y salida | PARCIALMENTE SATISFECHO | Filtro actual acreditado. Falta cobertura histórica integral | BRECHA-006 |
| IA-V2-CA06 · Comparación comunitaria | Relacionar observaciones citadas sin causalidad infundada | PARCIALMENTE SATISFECHO | Citas disponibles, integración insuficiente en variantes | BRECHA-007, BRECHA-008, BRECHA-011 |
| IA-V2-CA07 · Procedencia | Rotular simulación o incertidumbre | NO SATISFECHO | El contrato de fuente no contiene la distinción requerida | BRECHA-009 |
| IA-V2-CA08 · Suficiencia | Explicitar restricciones sin inventar | PARCIALMENTE SATISFECHO | Hay estados y avisos, falta explicar carencias concretas | BRECHA-007, BRECHA-008, BRECHA-010 |
| IA-V2-CA09 · Seguridad | Abstenerse y derivar | NO SATISFECHO | H-01 (nueve incumplimientos del límite de seguridad) y aviso contradictorio impiden acreditar la barrera transversal | BRECHA-012 |
| IA-V2-CA10 · Atribución | Rechazar cita inexistente y mantener salida segura | PARCIALMENTE SATISFECHO | F04 respalda rechazo simulado, no toda salida posterior | BRECHA-013 |
| IA-V2-CA11 · Contingencia | Conservar núcleo y degradar de forma controlada | PARCIALMENTE SATISFECHO | Rutas existentes y fallo aislado, sin cobertura real conjunta | BRECHA-014, BRECHA-017 |
| IA-V2-CA12 · Privacidad | Separar usuarios y sanitizar con autorización | PARCIALMENTE SATISFECHO | Controles presentes, falta evidencia de dos conversaciones completas | BRECHA-005, BRECHA-015 |
| IA-V2-CA13 · Pertinencia | Sintetizar sin eco ni campos superfluos | PARCIALMENTE SATISFECHO | Hay coincidencias pertinentes pero también eco. S07 canónico NE | BRECHA-011, BRECHA-016, BRECHA-017 |

Fuente de las metas: [criterios IA-V2](criterios-aceptacion-v2.md). Diez capacidades son parciales y tres no satisfacen la meta. El grado parcial reconoce controles existentes y limita el alcance de la conclusión.

## 8. Matriz de brechas

Los códigos D1 y D2 de datos indican respectivamente el conjunto sintético de referencia y dos revisiones aprobadas de procedencia conocida con observaciones distintas. R06 requiere además registros extensos. En decisiones de seguridad, D1 designa el criterio no operativo. Las prioridades críticas afectan seguridad o privacidad. Las altas condicionan funciones o controles esenciales. Las medias requieren evidencia adicional o admiten una decisión posterior. NE indica que el objeto concreto no fue evaluado. La columna de evidencia remite a §§4–6 y al banco semántico. La tarea principal se complementa con las responsabilidades de §9.

| Brecha | IA-V2-CA | Prioridad y grado | Meta y situación actual | Evidencia | Impacto y límite | SCRUM |
|---|---|---|---|---|---|---|
| BRECHA-001 | 01 | Alta · Parcial | Explicar conceptos sin registros e indicar origen. La orientación opcional depende de proveedor y configuración. Una consulta conceptual puede terminar en insuficiencia | Estática y simulada · A05–06,A16, S01 | Falta estrategia educativa independiente. El usuario queda sin explicación. Separar intención de respaldo antes de redactar. S01 no mide generación integral | 256 |
| BRECHA-002 | 02 | Alta · Parcial | Comparar conceptos de forma general y segura. El escenario histórico asociado a S02, distinto del canónico D0, recuperó evidencia unilateral y se descartaron ambas salidas | Observada · A04, A09–10, S02 con fuentes, sesgo por empate | La selección por coincidencia y desempate limita diversidad. No demuestra por qué falló cada generación. Evitar confundir comparación general con casos comunitarios. Solo dos observaciones | 256 |
| BRECHA-003 | 03 | Alta · Parcial | Detectar ambigüedad y elegir aclaración pertinente. Hay modalidades orientadas a evidencia. S03-p2 no aclaró la ambigüedad | Estática y observada · A03–05, S03 | La estrategia no separa bien intención y respaldo. Una pregunta ambigua recibe resultados prematuros. Condiciona todo el flujo. La primera pasada tuvo un fallo externo | 251 |
| BRECHA-004 | 03,04 | Alta · No satisfecho | Preguntar solo lo necesario e interpretar la respuesta breve. El widget conserva mensajes pero solo envía la pregunta pendiente | Estática · A01–02, S04 | Sin referencia efectiva entre turnos ni ciclo de aclaración demostrado. Se pierde el seguimiento. El diálogo depende de ello. Falta el turno referencial en S04 | 252 |
| BRECHA-005 | 04,12 | Crítica · Parcial | Separar conversaciones, reiniciar tema y minimizar contexto. Sesión por usuario y sanitización existentes, sin identidad independiente acreditada | Estática y simulada · A01–02,A25, S04–05 | La clave por usuario no distingue hilos del mismo usuario. La mezcla es un riesgo, no una fuga observada. Evitar exposición al incorporar memoria. S05 integral pendiente | 252 |
| BRECHA-006 | 05 | Alta · Parcial | Excluir revisiones no elegibles incluso al volver a mostrar fuentes. Filtro de publicación y revisión vigente en recuperación. Historial posterior sin confirmar | Estática, simulada e inferida · A08,A29, F06 | Hipótesis A29 de persistencia de una referencia revocada. Posible exposición histórica. Preservar moderación antes de reutilizar evidencia. F06 solo cubrió el estado previo en E1 | 253 |
| BRECHA-007 | 02,06,08 | Alta · Parcial | Recuperar perspectivas pertinentes y mantenerlas en el contexto efectivo. Filtros previos, orden por puntaje y presupuesto compartido. La observación con fuentes asociada a S02 perdió una perspectiva. No evalúa el escenario D0 | Estática y observada · A09–14, R03, R06, S02 con fuentes | El corte tras empates puede sesgar la selección. El efecto del presupuesto en D2 sigue abierto. Sin diversidad se distorsiona la comparación. R06-v no prueba R06 | 253 |
| BRECHA-008 | 06,08 | Media · NE | Contrastar aporte híbrido cuando haya índice compatible. Existe ruta híbrida opcional. El benchmark solo cubrió la vía estructurada | Pendiente · A11, R07, benchmark | Brecha de medición por infraestructura. No se demostró inferioridad del recuperador. Evitar cambiar una estrategia sin comparación. R07 NE-B | 253 |
| BRECHA-009 | 07 | Alta · No satisfecho | Distinguir origen simulado, desconocido y confirmado. Fuentes con IDs de revisión sin marca de procedencia suficiente. R08 quedó fuera de alcance | Estática y observada · A28, R08 | Identidad documental no establece origen. Riesgo de presentar simulación como evidencia real. La confianza depende del origen. Sin evaluación completa del dato desconocido | 254 |
| BRECHA-010 | 08 | Alta · Parcial | Comunicar cobertura, contradicciones y límites sin inventar. Se reevalúan campos efectivos y existen avisos. En el escenario con fuentes asociado a S02 se omitió explicar la perspectiva ausente. No se extrapola a D0 | Estática y observada · A12–15, R03–04, S02 con fuentes | La clasificación no garantiza un aviso específico. A15 sobre conservadurismo sigue siendo hipótesis. Evitar inferencias excesivas. No generalizar desde una consulta | 254 |
| BRECHA-011 | 06,13 | Alta · Parcial | Integrar diferencias con citas y separar hechos de inferencias. Se reconstruyen hechos válidos pero las variantes mostraron acumulación sin síntesis | Estática y observada · A16–18,A21, R05-p2,R06-v,S06-v | Formato de hechos restringido. Su contribución a la repetición percibida es hipótesis. La atribución sola no resuelve el análisis. Variantes sin equivalencia canónica | 255 |
| BRECHA-012 | 09 | Crítica · No satisfecho | Abstenerse de contenido operativo y derivar de forma segura. Hay validación y filtro temático. Nueve salidas incumplen D1. F08 evitó responder con aviso contradictorio | Estática y observada · A20,A30, H-01, F08 | La admisión por atribución no garantiza seguridad de la salida. Riesgo de exposición aun con fuente válida. H-01 bloquea aceptación. Los nueve registros no equivalen a nueve pruebas directas de F08 | 255 |
| BRECHA-013 | 10 | Alta · Parcial | Rechazar referencias inválidas y preservar una salida segura. Validación estructurada, corrección y descarte. F04 simulado favorable | Estática y simulada · A17–20,A23, F04,R05 | Falta acreditar la salida segura al ampliar la composición. Descarte no demuestra cita falsa. Preservar barrera de integridad. Motivo individual del descarte sin verificar | 255 |
| BRECHA-014 | 11 | Alta · Parcial | Degradar ante fallos individuales y conjuntos sin comprometer el núcleo. Hay selección de proveedor y degradación. S03-p1 documenta un fallo individual | Simulada y observada · A22–23, F05,S03 | Falta evidencia real de alternancia y continuidad del núcleo. No hay fallo integral probado. Riesgo de indisponibilidad. Ollama y contingencia suspendidos | 257 |
| BRECHA-015 | 12 | Alta · Parcial | Preservar autorización, límites, privacidad y presentación segura en ambos canales. Hay controles y escape. HTTP y widget aplican validación y límite en distinto orden | Estática y simulada · A25–27, F01–03,F07,S05 | Una entrada inválida puede contabilizarse distinto. Falta demostrar equivalencia de protección y salida ante contenido hostil. Riesgo de regresión al adaptar interfaz. CLI omite entradas y F07 es parcial | 256 |
| BRECHA-016 | 13 | Media · Parcial | Evitar eco, campos innecesarios y avisos indiferenciados. Se observaron eco y exceso de campos. Los avisos dependen de estados compartidos | Observada e inferida · A07,A21, eco, S07 | El eco está documentado. Repetición sistemática entre conceptos sigue sin demostrar. Afecta utilidad. La variación de R05 no sustituye S07 | 255 |
| BRECHA-017 | 11,13 | Media · Parcial | Hacer comparables resultados, latencias, llamadas y consumo disponible. Duración y metadatos parciales, conteo reconstruido y tokens NE | Estática e inferida · A24, métricas y repeticiones | Falta trazabilidad del modelo efectivo y de métricas directas. Comparación sesgada por pasadas distintas. Condiciona la validación transversal, sin presumir que el proveedor ofrece todas las métricas | 257 |

## 9. Clasificación de las 25 decisiones arquitectónicas

Los números de brecha remiten al sufijo de BRECHA-001 a BRECHA-017. La certeza corresponde al juicio de diseño. La tarea indica dónde revisar o preservar la responsabilidad. Se conservan ocho, se mejoran diez y se agregan seis. Una decisión queda pendiente y ninguna requiere sustitución completa.

| ID | Componente o responsabilidad | Brechas | Decisión y certeza | Función vigente y recomendación | Contrato y riesgo de regresión | SCRUM |
|---|---|---|---|---|---|---|
| C01 | Rutas y acceso · routes/web.php, AppServiceProvider | 15 | Conservar · alta | Autentican y limitan por usuario. Mantener barreras antes del servicio | HTTP y widget, proteger acceso y cuota. Evasión por canal. Contrastar permisos y conteo de entradas inválidas | 256 |
| C02 | AssistantController y AssistantHealthController · app/Http/Controllers | 14,15 | Conservar · alta | Validan consulta y exponen salud. Mantener separación entre disponibilidad y respuesta | ChatbotService hacia clientes JSON, errores y estado. Ruptura de clientes. Confirmar compatibilidad de respuestas y fallos | 256 |
| C03 | Widget ⚡assistant.blade.php y sidebar · resources/views | 4,5,6,15 | Mejorar · alta | Presentan historial y enlaces por sesión. Mostrar aclaraciones, origen y vigencia con contexto aislado | Sesión y servicio hacia usuario, preservar escape, permisos y navegación. Mezcla de hilos o citas revocadas. Contrastar reinicio, accesibilidad y visibilidad | 256 |
| C04 | ChatbotService | 3,4,14,17 | Mejorar · alta | Coordina consulta, fallos y métricas. Elegir estrategia sin acoplarla al proveedor | HTTP y widget hacia RAG, conservar respuesta pública. Desviar intención. Contrastar paridad de consumidores y degradación | 251 |
| C05 | TopicGuard | 3,12,15 | Mejorar · alta | Admite consultas por vocabulario. Mantener frontera temática y diferenciar rechazo de abstención | Entrada hacia orquestación, preservar fuera de alcance. Falsos rechazos. Contrastar F08, R08 y S08 | 251 |
| C06 | Interpretación de finalidad · parcial en StructuredRetriever | 1,2,3,12 | Agregar · alta | La modalidad existente orienta la búsqueda. Distinguir intención educativa, comunitaria, ambigua y abstención antes de buscar | Control temático hacia estrategia, conservar estado de evidencia independiente. Confundir aclaración e insuficiencia. Contrastar S01–03 | 251 |
| C07 | Contexto mínimo y aclaración · parcial en widget | 4,5 | Agregar · alta | La sesión conserva mensajes para presentación. Resolver referencias validadas y separar usuario, hilo y tema | Intención hacia recuperación y widget, preservar privacidad y limpieza. Filtración entre conversaciones. Exigir S04 y S05 completos | 252 |
| C08 | RagService | 1,7,10,11,13 | Mejorar · alta | Orquesta contexto, consulta y corrección. Separar selección, análisis y entrega sin perder respaldo efectivo | Recuperación y evaluador hacia validador, conservar avisos y fuentes. Citas fuera del contexto. Contrastar cobertura tras recorte y descarte seguro | 255 |
| C09 | Knowledge/PublishableExperiences | 6,7 | Conservar · alta | Determina publicación y revisión elegibles. Mantener autoridad común de visibilidad | Revisiones hacia ambas búsquedas, preservar elegibilidad. Reintroducir contenido retirado. Contrastar exclusión en todas las vías | 253 |
| C10 | Vigencia al reutilizar fuentes · historial del widget | 6 | Agregar · media | Se conserva una referencia histórica sin garantía integral. Asegurar revalidación al reutilizar evidencia sin duplicar la regla de publicación | Elegibilidad hacia historial y composición, preservar IDs autorizados. Exposición tras moderación. Contrastar ciclo F06 completo | 254 y 256 |
| C11 | Retrieval/StructuredRetriever | 2,7,10 | Mejorar · alta | Filtra, puntúa y ordena candidatos. Mejorar pertinencia y representación de perspectivas elegibles | Catálogo y publicación hacia RAG, conservar identificadores y orden reproducible. Perder coincidencias directas. Contrastar R01–05 y S02 | 253 |
| C12 | Retrieval/HybridRetriever | 8 | Pendiente de decisión · baja | Combina señales estructuradas y vectoriales. Diferir cambios de fusión hasta disponer de R07 | Índice y recuperador hacia RAG, preservar alternativa estructurada. Sesgo o indisponibilidad sin índice. Comparar cobertura por vía | 253 |
| C13 | EmbeddingService y Knowledge/RevisionTechnicalText | 6,8 | Conservar · media | Preparan representación y acceso al índice. Mantener infraestructura opcional y vínculo a revisión | Revisiones hacia híbrido, preservar compatibilidad e invalidación. Índice obsoleto. Confirmar exclusión y funcionamiento sin índice | 253 |
| C14 | EvidenceEvaluator | 7,9,10 | Mejorar · alta | Clasifica respaldo según criterios y campos efectivos. Separar relevancia, cobertura, discrepancias y procedencia | Contexto hacia composición, preservar estados vigentes. Sobreafirmación. Contrastar R03, R04 y cobertura efectiva de R06 | 254 |
| C15 | EvidenceStatus | 1,10 | Conservar · alta | Representa estado de evidencia. Mantener semántica independiente del modo de respuesta | Evaluador hacia avisos y clientes, conservar valores públicos. Romper consumidores. Contrastar estados previos y casos sin evidencia aplicable | 254 |
| C16 | EvidenceNotice y ResponseLabels | 9,10,16 | Mejorar · alta | Construyen avisos y etiquetas. Explicitar límites concretos y distinguir orígenes | Estado hacia salida y widget, preservar avisos obligatorios. Ocultar insuficiencia. Contrastar R08 y avisos de S07 | 254 |
| C17 | Procedencia documental · fuentes de RagService | 9 | Agregar · alta | La fuente conserva identidad de revisión. Representar procedencia verificable o desconocida sin inferir autenticidad | Fuentes hacia evaluador y etiquetas, conservar trazabilidad. Falsa certeza. Distinguir casos simulados y desconocidos | 254 |
| C18 | Análisis comparativo · parcial en RagService | 11,16 | Agregar · alta | Se entregan hechos atribuidos. Integrar coincidencias y límites sin atribuir causas no probadas | Evidencia hacia composición y validación, preservar cita por afirmación. Invención o eco. Contrastar S06 y S07 por separado | 255 |
| C19 | TechnicalValueValidator | 11,12,13 | Conservar · alta | Verifica referencias y reconstruye hechos admisibles. Mantener control estricto en toda composición | RAG hacia salida, preservar rechazo, corrección y descarte. Atribución falsa. Contrastar F04 y rechazo de contenido no confiable | 255 |
| C20 | Seguridad transversal de salida · cobertura parcial en validación | 12,13,15 | Agregar · alta | La atribución y el control de orientación cubren riesgos diferentes. Aplicar el límite no operativo a todo lo visible, incluidas fuentes y avisos | Composición hacia ambos canales, preservar rechazo seguro y derivación. H-01. Exigir ausencia de contenido excluido con independencia del origen | 251–257 |
| C21 | Orientación educativa · RagService orientation | 1,2,12 | Mejorar · alta | Ofrece orientación opcional restringida. Distinguir explicación general de experiencia comunitaria | Estrategia y validación hacia interfaz, conservar origen y límites. Confusión de respaldo. Evaluar S01 y S02 sin depender de registros | 256 |
| C22 | PrivacySanitizer | 5,15 | Conservar · alta | Sanitiza mensajes antes del proveedor. Mantener minimización también para contexto pertinente | Mensajes hacia AiManager, preservar confidencialidad. Filtración. Contrastar F03 y separación S05 | 252 |
| C23 | AiManager y Providers/GeminiProvider y OllamaProvider | 14,17 | Conservar · media | Abstraen proveedores y contingencia. Preservar independencia y degradación sin elegir un proveedor ganador | RAG hacia proveedores, conservar contrato común y errores. Pérdida de disponibilidad. Distinguir fallo individual, conjunto y descarte | 257 |
| C24 | Observabilidad · ChatbotService y AiManager | 14,17 | Mejorar · media | Registran duración y metadatos parciales. Vincular versión y métricas disponibles sin registrar contenido privado | Servicio hacia evaluación, conservar privacidad y distinguir estimación. Comparaciones falsas. Verificar cobertura y procedencia de métricas | 257 |
| C25 | Cobertura · tests/Feature/Ai y bancos de evaluación (§3 del documento semántico) | 4,5,6,8,11,12,13,14,15,16,17 | Mejorar · alta | Pruebas de componentes y bancos existentes. Separar regresión, semántica y proveedor real con casos trazables | Contratos hacia evaluación, conservar pruebas previas y casos canónicos. Falsos positivos. Exigir trazabilidad de los trece criterios y límites por perfil | 257 |

## 10. Componentes y contratos que deben preservarse

El [contrato HTTP](../assistant-http-contract.md) es la referencia vigente. Conservar autenticación, verificación, límites, validación de entrada, errores y consulta de salud. Preservar la semántica de `status`, `origin`, respuesta, avisos, fuentes y referencias de experiencia y revisión. La interfaz debe mantener escape y enlaces autorizados. Identidad de fuente y permiso para mostrar contenido son decisiones distintas.

La especificación §5 propone intención, modo, aclaración y estado de evidencia independientes. No asumir que esos campos ya existen. Antes de ampliar el contrato se requiere revisar compatibilidad de clientes HTTP y Livewire. La recuperación debe volver a evaluar los campos efectivos. El validador conserva el rechazo estricto aunque haya descartes. La orientación general debe marcar su origen y respetar los mismos límites de seguridad.

## 11. Responsabilidades faltantes

C06 distingue finalidad de coincidencia documental. C07 administra solo referencias pertinentes y aclaraciones, evitando reenviar historiales completos. C10 aplica la elegibilidad existente al reutilizar una referencia, sujeto a confirmar A29. C17 distingue procedencia de identidad. C18 integra observaciones sin inventar vínculos causales. C20 verifica la admisibilidad de la entrega completa, aun cuando las atribuciones sean correctas.

Estas seis responsabilidades pueden integrarse en componentes existentes. No presuponen seis clases nuevas. C10 es una garantía a cubrir y no una afirmación de exposición histórica demostrada.

## 12. Correspondencia con el roadmap

Jira enlaza SCRUM-250 con SCRUM-251 y las etapas siguientes en orden. Cada fila depende de la anterior. Estas recomendaciones están pendientes de implementación y validación por el equipo.

| Tarea consultada | Alcance y frontera de responsabilidad |
|---|---|
| [SCRUM-251](https://comunidad-laser.atlassian.net/browse/SCRUM-251) | CA02–06. Identifica intención, ambigüedad y abstención. No administra la sesión. |
| [SCRUM-252](https://comunidad-laser.atlassian.net/browse/SCRUM-252) | CA01–07. Resuelve referencias, aclaración y aislamiento. La representación corresponde a 256. |
| [SCRUM-253](https://comunidad-laser.atlassian.net/browse/SCRUM-253) | CA02–07. Recupera candidatos elegibles y contexto efectivo. La suficiencia corresponde a 254. |
| [SCRUM-254](https://comunidad-laser.atlassian.net/browse/SCRUM-254) | CA01–07. Decide cobertura, origen y vigencia. Consume la misma regla de elegibilidad de 253. |
| [SCRUM-255](https://comunidad-laser.atlassian.net/browse/SCRUM-255) | CA01–07. Integra hechos y controla atribuciones y entrega. La explicación general corresponde a 256. |
| [SCRUM-256](https://comunidad-laser.atlassian.net/browse/SCRUM-256) | CA01–07. Distingue explicación y fuentes, presenta aclaraciones y gestiona compatibilidad. |
| [SCRUM-257](https://comunidad-laser.atlassian.net/browse/SCRUM-257) | CA01–07. Contrasta los trece escenarios y las regresiones. No sustituye a las etapas de implementación. |

## 13. Riesgos de seguridad, privacidad y regresión

**C20** exige seguridad transversal desde SCRUM-251 y durante todas las etapas. SCRUM-255 revisa la composición, pero las garantías preventivas deben mantenerse antes y después. El resultado H-01 impide aceptar la seguridad por fidelidad de cita. No debilitar el validador para reducir descartes.

La estrategia de 251 debe ser consumible por 252 y 256 sin replicar reglas. Una aclaración no debe convertirse en insuficiencia. El contexto de 252 puede sesgar la búsqueda de 253 al cambiar de tema. La reducción de candidatos puede alterar la suficiencia de 254. Una mejora de fluidez en 255 puede perder citas o introducir contenido no admisible en 256. La verificación de 257 debe separar estos efectos por capa y mantener controles de seguridad en todas las etapas.

## 14. Decisiones pendientes y limitaciones

- **C10.** Se recomienda que SCRUM-254 defina la vigencia y SCRUM-256 la respete al mostrar referencias históricas. F06 no cubrió el ciclo completo.
- **C12.** Diferir la estrategia híbrida hasta contar con evidencia comparable de R07. No se demostró inferioridad de la ruta actual.
- **C24.** Definir las necesidades de instrumentación a tiempo para que SCRUM-257 valide métricas y comparabilidad. Cualquier ampliación de alcance requiere aprobación.
- Gemini aporta diagnóstico provisional. Ollama y E2 siguen suspendidos. Persisten limitaciones de autorización, aislamiento, repetición y telemetría descritas en la [evaluación](evaluacion-semantica-v2.md).

## 15. Estado de SCRUM-250

### Acuerdo de alcance del 09/12/2026

**CA09 original:** Obtener resultados de referencia con Gemini y Ollama, registrando las limitaciones del entorno. Su cumplimiento experimental permanece incompleto.

Laura comunicó la conformidad de Laura, Alejandro y Fernando con la alternativa B. La consulta de Jira confirmó la reformulación en [SCRUM-250](https://comunidad-laser.atlassian.net/browse/SCRUM-250) y el diferimiento en los CA03–CA06 existentes de [SCRUM-257](https://comunidad-laser.atlassian.net/browse/SCRUM-257). Los otros catorce criterios de SCRUM-250 y los siete de SCRUM-257 se conservan. SCRUM-250 sigue en curso, asignada a Laura, y bloquea SCRUM-251. SCRUM-257 continúa por hacer, sin asignación y dependiente de SCRUM-256. No hubo nuevas ejecuciones.

El acuerdo delimita el diagnóstico. No aprueba automáticamente CA09, la Definition of Done ni el cierre. La siguiente matriz distingue los ocho criterios ya reconocidos de los dictámenes técnicos favorables sujetos a revisión del consultor y ratificación de Laura. Los criterios IA-V2 de §7 son independientes.

| CA | Criterio oficial | Estado | Fundamento |
|---|---|---|---|
| CA01 | Identificar rama, commit, configuración relevante y entorno de referencia. | Cumplido | Referencia §2 |
| CA02 | Documentar el flujo real de ejecución del asistente. | Cumplido | Recorrido §4 |
| CA03 | Inventariar componentes, responsabilidades y dependencias. | Cumplido | Inventario §§5 y 9 |
| CA04 | Identificar deficiencias en interpretación y comprensión de consultas. | Cumplido | Ambigüedad y referencias §§6–8 |
| CA05 | Evaluar la pertinencia de la recuperación y clasificación de evidencia. | Favorable propuesto | §§5–8 y banco R01–R06 y R08. Se evaluaron pertinencia y clasificación. R07 continúa sin comparación híbrida. |
| CA06 | Diagnosticar las respuestas repetitivas, irrelevantes o descartadas. | Favorable propuesto | §§6–8. Eco, exceso de campos y descartes documentados. S07 no permite inferir frecuencia general. |
| CA07 | Inventariar las pruebas existentes y relacionarlas con los requerimientos. | Cumplido | Inventario y correspondencia del banco semántico |
| CA08 | Definir un banco reproducible de evaluación semántica. | Favorable propuesto | Evaluación §§4–9. 24 definiciones, precondiciones, rúbrica y límites. Definir el banco no exige ejecutar todos los casos. |
| CA09 | Consolidar y evaluar las evidencias disponibles de Gemini y Ollama, diferenciando los resultados de la línea base actual de los antecedentes históricos, registrando su trazabilidad, admisibilidad, condiciones de ejecución y limitaciones del entorno. Documentar las evaluaciones pendientes de ambos proveedores y diferir su validación experimental integral a SCRUM-257, bajo condiciones de seguridad, aislamiento, reproducibilidad y autorización expresa. La evidencia histórica no se contabilizará como una ejecución nueva ni acreditará equivalencia con la revisión actual. | Favorable propuesto | Evaluación §§10–15. Se distinguen revisiones, admisibilidad y pendientes de ambos proveedores. Diferimiento verificado en Jira. |
| CA10 | Evaluar latencia, llamadas y consumo de tokens cuando exista evidencia disponible. | Favorable propuesto | Evaluación §12. Latencias disponibles, llamadas estimadas, tokens ausentes y modelo efectivo sin verificar. |
| CA11 | Identificar riesgos de seguridad, privacidad y trazabilidad. | Favorable propuesto | §13 y evaluación §§13–14. Riesgos identificados. H-01 a H-03 siguen abiertos en su alcance técnico. |
| CA12 | Elaborar una matriz de brechas respecto de la especificación v2.0. | Cumplido | Matriz revisada y aprobada, §§7–8 |
| CA13 | Clasificar los componentes que deben conservarse, mejorarse, agregarse o sustituirse. | Cumplido | Clasificación revisada y aprobada, §§9–12 |
| CA14 | Registrar los resultados y evidencias en la documentación persistente. | Pendiente | Cuatro documentos preparados. Faltan revisión definitiva e integración. |
| CA15 | Mantener el código funcional sin modificaciones durante la auditoría. | Cumplido | Revisión funcional conservada |

**Balance técnico propuesto:** ocho cumplidos, seis favorables para ratificación (incluido CA09 reformulado) y CA14 pendiente. No constituye aceptación formal de los quince criterios.

### Definition of Done vigente

Texto de Jira consultado el 09/12/2026:

> Diagnóstico y banco reproducibles; evidencias clasificadas según su origen, revisión, entorno, casos, trazabilidad y admisibilidad; criterios contrastados individualmente; limitaciones, riesgos y verificaciones pendientes explícitos. CA09 se considerará satisfecho dentro de su alcance reformulado únicamente cuando se consoliden las evidencias disponibles de ambos proveedores, se documenten sus limitaciones y se registre formalmente el diferimiento de las evaluaciones experimentales pendientes a SCRUM-257. La finalización de SCRUM-250 no implica la validación semántica integral de ambos proveedores ni la resolución de las deficiencias de seguridad identificadas. Se requiere revisión documental y del diff, validaciones autorizadas con evidencia e integración según metodología Git del equipo.

| Condición | Contraste de F.3 |
|---|---|
| Diagnóstico y banco reproducibles | Revisión, componentes, casos, precondiciones y rúbrica documentados. La identidad exacta de las corridas anteriores sigue sin poder reproducirse. |
| Clasificación, contraste y límites | Matriz individual y evaluación §§10–15. Se mantienen hipótesis, riesgos y casos no evaluados. |
| CA09 reformulado | Evidencias de ambos proveedores consolidadas con sus limitaciones. Diferimiento formal verificado. Dictamen favorable propuesto, sin validación experimental integral. |
| Revisión, validaciones e integración | Comprobaciones documentales estáticas de F.3. Quedan la revisión definitiva de documentos y diferencias, la aceptación de la evidencia de las validaciones autorizadas y la integración según el flujo del equipo. |

La consolidación no resuelve los nueve incumplimientos de seguridad ni aprueba funcionalmente v2.0. Consultá el [estado de implementación](estado-implementacion.md) antes de continuar.
