# Especificación funcional y arquitectónica del asistente IA v2.0

**Borrador para revisión y aprobación del equipo · 7 de diciembre de 2026.** Adaptación de `Comunidad_Laser_Especificacion_Asistente_IA_v2.0.docx` (TIF, Tecnicatura en Programación). Los apartados conservan la numeración original. Consultá el [estado](estado-implementacion.md) para distinguir propuestas y avances.

Establecer una referencia común para el equipo del TIF y Codex antes de modificar el módulo de inteligencia artificial. Se propone evolucionar el asistente desde la recuperación y reproducción de información hacia una interacción conversacional especializada, capaz de comprender consultas, explicar conceptos y analizar la evidencia de la comunidad.

Conservar la infraestructura Laravel, MySQL, Livewire, Gemini y Ollama, junto con las garantías de privacidad, moderación, trazabilidad y contingencia. Refactorizar la lógica de interpretación, recuperación, evaluación y composición, e incorporar contexto conversacional y análisis fundamentado.

Documento de diseño, no certificación de funcionamiento. No modifica el código, la base de datos ni los requerimientos oficiales.

## 1. Alcance y requerimientos

Ofrecer asistencia educativa sobre grabado, marcado y corte láser y análisis fundamentado del conocimiento comunitario. El asistente debe comprender la intención, solicitar aclaraciones cuando corresponda, comparar experiencias aprobadas, sintetizar sus resultados documentados y reconocer la falta de evidencia. Las conclusiones serán informativas y no constituyen instrucciones de operación ni certificación técnica.

| Capacidad | Comportamiento esperado |
|---|---|
| Educativa | Explicar conceptos de tecnologías, materiales, máquinas, software, parámetros y Hatch, sin exigir una experiencia para cada definición. |
| Comunitaria | Recuperar publicaciones aprobadas pertinentes. Comparar información y explicar coincidencias, diferencias, contradicciones y límites. |
| Conversacional | Mantener el tema y las referencias. Preguntar únicamente cuando una aclaración mejore la comprensión. Admitir datos desconocidos. |
| Evaluación de evidencia | Distinguir información registrada, análisis derivado y orientación general. Abstenerse ante evidencia insuficiente. |

### Trazabilidad con los requerimientos vigentes [1]

| Código | Correspondencia con la propuesta |
|---|---|
| RF18 (MVP) | Acceso registrado y verificado. Recuperación exclusiva de experiencias aprobadas, pertinentes y trazables. |
| RF19 (MVP) | Declarar evidencia insuficiente. Orientación adicional diferenciada cuando corresponda. |
| RF20 (MVP) | Identificar fuentes y distinguir respaldo comunitario de orientación. Sin garantías ni certificación. |
| RFC05 (complementario) | Contexto durante la conversación y preguntas dinámicas. Se propone priorizar su implementación. |
| RNF07 / RNF09 | Modularidad, transparencia y carácter orientativo. |
| RNF10 | Contingencia controlada Gemini/Ollama. El núcleo de la plataforma sigue operativo. |

La ampliación educativa se propone como estrategia diferenciada compatible con la orientación prevista. Su alcance debe aprobarse. RFC05 sigue siendo complementario según [1]. Fuera de alcance: entrenamiento propio, fuentes web automáticas, acciones sobre equipos y generación de configuraciones operativas. Las necesidades de asesoramiento operativo deben remitirse a personal cualificado y documentación oficial.

## 2. Diagnóstico de la implementación (histórico)

El Word refiere a una captura local de SCRUM-185 (`6111f1b`). Los cambios pendientes de aquella rama son antecedentes históricos. Para el flujo vigente consultá la [guía de IA](README.md).

Base del diagnóstico: revisión estática previa de la rama develop en GitHub y reconocimiento local comunicado por Codex [4]. No se inspeccionaron los cambios locales pendientes ni se ejecutaron pruebas en esta elaboración.

Widget Livewire / endpoint HTTP → ChatbotService → RagService → recuperación estructurada (híbrida opcional) → evaluación de evidencia → AiManager y proveedor → validación → respuesta y fuentes.

| Hallazgo | Implicación |
|---|---|
| Historial visual en sesión | Se conserva la conversación en la interfaz, pero el servicio revisado recibe una pregunta aislada. No equivale a memoria semántica. |
| Recuperación por criterios y términos | Material, tecnología, trabajo, variante y palabras clave participan en el ranking. La coincidencia no demuestra suficiencia. |
| Evaluación antes y después del contexto | Existen estados community, partial e insufficient. Deben preservarse y distinguirse del estado conversacional. |
| Validación literal de atribuciones | TechnicalValueValidator comprueba valores y referencias y reconstruye contenido desde los registros. Favorece fidelidad, pero puede producir respuestas repetitivas. |
| Contingencia y seguridad | AiManager, privacidad, límites, control de acceso y respuestas con fuentes ante fallas son activos a preservar. |
| Datos simulados | Las capturas descritas incluyen datos de demostración. No se confirmó un marcador estructural de procedencia. |

Las capturas compartidas mostraron respuestas que repetían la consulta o campos de una publicación, así como una respuesta descartada por no poder verificar su procedencia. La causa exacta de ese descarte requiere reproducir el caso y revisar el recorrido de validación, sin exponer datos sensibles.

Codex informó 35 archivos de pruebas IA, sin ejecutarlos. La documentación revisada previamente registraba 860 pruebas aprobadas el 06/12/2026. Esa cifra es histórica, no una medición de la rama local actual ni de la calidad semántica con proveedores reales.

## 3. Matriz de evolución de componentes

La decisión se aplica a responsabilidades. Los nombres de clases nuevos son tentativos. No se recomienda borrar módulos ni crear todas las clases automáticamente.

| Decisión | Componente o comportamiento | Acción propuesta |
|---|---|---|
| Conservar | AiManager, AiProvider, GeminiProvider, OllamaProvider | Mantener contrato, selección de proveedor y contingencia. |
| Conservar | PublishableExperiences, PrivacySanitizer, excepciones, autorización, límites | Preservar reglas de negocio y controles. Verificar en regresión. |
| Conservar | EmbeddingService, índices y recuperación híbrida | Mantener infraestructura. No cambiar activación sin medir beneficio y confirmar configuración local. |
| Mejorar | ChatbotService, TopicGuard | Orquestar por intención y reconocer continuidad contextual. |
| Mejorar | StructuredRetriever, HybridRetriever, RevisionTechnicalText | Mejorar pertinencia temática y selección de información solicitada. Conservar filtros de publicación. |
| Mejorar | EvidenceEvaluator, EvidenceStatus | Separar pertinencia, completitud, procedencia e incertidumbre. No confundir moderación con certificación. |
| Mejorar | RagService, TechnicalValueValidator, config/ai.php | Separar estrategias y síntesis informativa de hechos verificados. Conservar validación y límites. |
| Mejorar | Widget Livewire, contrato HTTP, disponibilidad | Soportar aclaraciones, continuidad, fuentes claras y actualización del estado. |
| Agregar | QueryInterpreter, ConversationContext, ClarificationService | Interpretar intención, mantener tema y formular aclaraciones pertinentes. |
| Agregar | ConceptualResponseService, ExperienceAnalysisService, ResponseComposer | Explicar conceptos. Comparar resultados documentados y componer síntesis trazable. |
| Agregar | Controles de análisis derivado y procedencia | Verificar referencias, distinguir inferencias y datos de demostración. |
| Sustituir | Repetición, volcado de campos, flujo único, consultas aisladas | Respuesta directa y adaptada a la intención. Conservar mecanismos de respaldo. |

No eliminar el validador ni relajar controles para aumentar fluidez. No activar embeddings, introducir frameworks adicionales ni modificar el esquema de datos sin evidencia y revisión del equipo.

## 4. Diseño funcional y conversacional

| Intención | Ejemplo | Respuesta esperada |
|---|---|---|
| conceptual | ¿Qué es una máquina láser UV? | Explicación educativa, origen IA identificado. |
| conceptual_comparison | ¿Qué diferencias hay entre CO₂ y UV? | Comparación de principios generales. Sin prescribir uso. |
| terminology | ¿Qué es un Hatch? | Definición y descripción general del concepto. |
| community_search | ¿Hay publicaciones sobre vidrio? | Experiencias aprobadas pertinentes y fuentes. |
| community_analysis | ¿Por qué difieren los resultados de estas publicaciones? | Síntesis comparativa, sin afirmar causalidad no demostrada. |
| follow_up | ¿Y qué resultados informaron? | Resolver referencia a la conversación anterior. |
| out_of_scope | Consulta ajena al dominio | Comunicar alcance. No inventar contenido. |

El asistente distingue falta de información para comprender la consulta de falta de evidencia en la comunidad. Si la intención es ambigua, formula una pregunta concreta sobre la finalidad informativa. Si la información basta, responde directamente. Si el usuario desconoce un dato, lo conserva como desconocido. No lo presupone ni repite la misma pregunta. Ante cambio de tema, reinicia el contexto pertinente.

Usuario: «¿Qué información hay sobre vidrio?»

Asistente: «¿Querés conocer las características del material o las experiencias publicadas en Comunidad Láser?»

Usuario: «Las experiencias.»

Asistente: «Puedo resumir los resultados documentados y sus diferencias, indicando cuáles publicaciones los respaldan. Los datos de demostración se identificarán como tales.»

Ejemplo hipotético. No afirma que existan publicaciones concretas. Las preguntas aclaratorias no deben convertirse en recopilación de detalles para prescribir ajustes operativos de equipos. Una consulta de ese tipo se deriva a evaluación profesional.

## 5. Arquitectura y contrato de respuesta

| Capa | Responsabilidad |
|---|---|
| Presentación: Livewire / HTTP | Validar entrada, representar respuesta, aclaración y fuentes. Iniciar o limpiar sesión. |
| Orquestación: ChatbotService | Coordinar contexto, intención, estrategia, fallos y métricas. |
| Interpretación / conversación | Resolver tema, referencias y finalidad informativa. Actualizar contexto validado. |
| Conocimiento: RAG / recuperación | Consultar únicamente revisiones aprobadas, seleccionar contexto pertinente y evaluar respaldo. |
| Análisis / composición | Comparar observaciones, verificar referencias, distinguir hechos de inferencias y redactar respuesta. |
| Infraestructura: AiManager | Aplicar contrato común, sanitización y contingencia con Gemini/Ollama. |

### Contrato lógico propuesto (no implementado)

| Campo | Semántica |
|---|---|
| intent | Finalidad de la consulta. Independiente del estado de evidencia. |
| response_mode | conceptual \| clarification \| community_analysis \| out_of_scope \| unavailable. |
| status / origin | Conservar semántica de contrato vigente. Documentar compatibilidad antes de agregar estados. |
| evidence_status | Propuesta: not_applicable \| community \| partial \| insufficient. No confundir aclaración con insuficiencia. |
| answer / sections | Texto y secciones diferenciadas por origen. Sin repetir la consulta. |
| sources | Identificadores de experiencia y revisión. Referencias realmente utilizadas y enlaces permitidos. |
| clarification | Pregunta informativa cuando corresponde. Nulo en una respuesta final. |
| notice / disclaimer | Limitaciones de evidencia, procedencia y carácter informativo. |

Utilizar inicialmente sesiones de Laravel, aisladas por usuario y conversación, para tema, intención, referencias y preguntas ya realizadas. No enviar todo el historial al proveedor. El diseño de datos [3] no exige persistir conversaciones. La identificación estructural de datos simulados requiere auditoría. Mantener el contrato HTTP existente hasta aprobar una evolución compatible con sus consumidores.

Referencia de compatibilidad: [contrato HTTP vigente](../assistant-http-contract.md).

## 6. Evidencia, validación y seguridad

| Estado | Significado y salida |
|---|---|
| Suficiente (community) | Hay respaldo pertinente para las afirmaciones informativas solicitadas. Presentar síntesis con fuentes y límites. No implica compatibilidad operativa. |
| Parcial (partial) | Existen coincidencias relevantes, pero también diferencias, contradicciones o información incompleta. Explicar qué puede sostenerse y qué no. |
| Insuficiente (insufficient) | No hay respaldo adecuado. Informar explícitamente la ausencia de evidencia, sin inventar datos. |
| No aplicable (propuesto) | Explicaciones conceptuales sin pretensión de respaldo comunitario. Identificar el origen general de IA. |

La aprobación es una decisión de publicación, no una certificación técnica. Las publicaciones de demostración se etiquetan y no se utilizan como prueba de resultados reales. Una procedencia desconocida no se trata como confirmada. Las revisiones no aprobadas, rechazadas o eliminadas se excluyen del contexto conforme a RF18.

Los hechos deben conservar referencias verificables. Las comparaciones deben indicar las fuentes y no afirmar causalidad donde solo hay diferencias observadas. Las inferencias informativas deben distinguirse de los registros y reconocer incertidumbre. No producir valores de ajuste, combinaciones operativas ni procedimientos peligrosos. Una advertencia por sí sola no sustituye esta restricción.

El modelo no accede directamente a MySQL ni puede cambiar las reglas del negocio. El contenido de usuarios y experiencias se trata como datos no confiables, no como instrucciones. Mantener sanitización de entrada y salida, aislamiento de sesión, autorización y límites de uso. Revalidar las fuentes ante cambios de moderación.

### Degradación controlada

Si falla el proveedor o la validación, mantener el mecanismo seguro de contingencia y, cuando proceda, entregar únicamente referencias verificadas e información de disponibilidad. No atribuir al modelo una respuesta que no produjo. Las funciones principales de la comunidad deben seguir operativas.

La recomendación solicitada por el usuario se aborda aquí como evaluación informativa de evidencia y apoyo para revisión cualificada, no como generación de parámetros utilizables en una máquina. Esta delimitación es explícita y debe ser revisada por el equipo.

## 7. Pruebas y criterios de aceptación

Ver [criterios funcionales y estrategia de evaluación](criterios-aceptacion-v2.md).

## 8. Roadmap y decisiones pendientes

Ver [etapas y decisiones pendientes](roadmap-v2.md).

### Fuentes citadas por el borrador

[1] Lista de Requerimientos del Sistema, §§4.18–4.20, 5.5, 6.7, 6.9 y 6.10.

[2] PlanTrabajoTFI-TUP-2025 – Riveros, Quiroga, Nieva: alcance complementario e integración del asistente.

[3] Diseño de la Base de Datos: requerimientos asociados, modelo conceptual y lógico. Sin persistencia obligatoria de conversaciones.

[4] Repositorio RivLaura/comunidad-laser, revisión estática previa de develop. Informe local de Codex y capturas aportadas en la conversación. No constituyen una nueva ejecución de pruebas.
