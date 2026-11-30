# Capítulo de IA del informe del TIF: texto sugerido (SCRUM-204)

Texto en prosa formal para adaptar al informe final. Las cifras provienen de [calibracion.md](calibracion.md), de [matriz-pruebas.md](matriz-pruebas.md) y de las corridas registradas en el repositorio. Los resultados de la evidencia manual con proveedores reales provienen de [evidencia-manual.md](evidencia-manual.md) (corrida del 30/11/2026); sus capturas no se incluyen en el repositorio y se reservan para el informe.

## 1. Descripción del módulo y decisión de arquitectura

El módulo de inteligencia artificial incorpora a la plataforma un asistente de consulta especializado en grabado y corte láser. Su propósito es orientar a los usuarios registrados a partir del conocimiento que la propia comunidad ha validado, y no a partir del conocimiento general de un modelo de lenguaje.

Para ello se adoptó una arquitectura de generación aumentada por recuperación (RAG, *Retrieval-Augmented Generation*). Ante cada consulta, el sistema recupera de la base de datos las experiencias pertinentes y le entrega al modelo de lenguaje únicamente el texto técnico de esas experiencias, con un identificador para cada una. El modelo se limita a redactar una respuesta a partir de ese contexto y a citar sus fuentes. La decisión se fundamenta en tres razones:

- garantiza que las recomendaciones provengan de experiencias aprobadas por la moderación;
- permite indicar de forma verificable de qué experiencia proviene cada dato;
- reduce el riesgo de que el modelo invente parámetros técnicos que el usuario podría aplicar sobre una máquina real.

Una característica central del diseño es que las decisiones relevantes no las toma el modelo, sino la aplicación:
- si la consulta pertenece al dominio;
- qué experiencias son pertinentes;
- cuánto respaldo existe;
- qué avisos y rótulos se muestran.

El modelo interviene únicamente en la redacción. Antes de llegar al usuario, su texto se somete a una validación automática.

Solo se consideran publicables las experiencias aprobadas, no eliminadas y cuya revisión vigente cuenta con una moderación aprobada. Esta definición es única y la comparten el asistente y el listado público de experiencias, de modo que ambos muestran exactamente el mismo conjunto. El asistente atiende una consulta por vez, sin historial conversacional, que quedó fuera del alcance del producto mínimo viable.

## 2. Proveedores y contingencia

El módulo es independiente del proveedor de IA. Se integraron dos:

- **Gemini**, un servicio en la nube de Google, con el modelo de chat `gemini-3.5-flash-lite` y el de embeddings `gemini-embedding-2`;
- **Ollama**, un servidor de modelos que se ejecuta localmente en un contenedor Docker, con `llama3.2` para el chat y `nomic-embed-text` para los embeddings.

La elección del proveedor principal y del alternativo se realiza por configuración, sin modificar el código. Esto permite adaptar el sistema a equipos con distintas capacidades: con GPU, solo con CPU, o con pocos recursos usando únicamente el servicio en la nube.

Ante la falla del proveedor principal, el sistema recurre automáticamente al alternativo. El proveedor que falló por una causa transitoria (falta de conexión, tiempo de espera agotado, límite de uso o error del servidor) queda en una pausa configurable, durante la cual se intenta en último lugar, lo que evita esperar su falla en cada consulta.

Si ningún proveedor responde, el asistente no deja de funcionar: la recuperación de experiencias no depende de la IA, de modo que muestra las experiencias pertinentes sin redacción, con un aviso de indisponibilidad. Un punto de verificación de disponibilidad informa el estado de cada proveedor.

Para las pruebas y demostraciones, el sistema permite simular la caída de un proveedor sin desconectarlo. Esta opción se ignora siempre en el entorno de producción.

## 3. Criterio de evidencia y rótulos

La pertinencia de cada experiencia se determina con reglas explícitas, a partir del material, la tecnología láser y el tipo de trabajo que menciona la consulta. Algunos ejemplos:

- un material específico exige una experiencia de ese mismo material, de modo que una experiencia sobre pino no respalda una consulta sobre roble;
- una experiencia con otra tecnología, con otro tipo de trabajo, o sobre un material genérico, constituye solo un respaldo parcial.

Con estas reglas, cada consulta se clasifica en tres niveles de respaldo:

- **completo**: experiencias que coinciden en todo lo pedido;
- **parcial**: experiencias relacionadas con diferencias que se informan;
- **insuficiente**: no hay experiencias que respalden lo pedido.

La insuficiencia se informa de forma explícita y antes de cualquier otro contenido. Opcionalmente, puede habilitarse una orientación general, claramente rotulada como no respaldada por la comunidad.

Cada respuesta indica su origen:
- texto redactado a partir de experiencias de la comunidad;
- solo experiencias, sin redacción;
- orientación general;
- ninguna respuesta.

Los rótulos, los avisos y la advertencia permanente los incorpora la aplicación desde su configuración, nunca el modelo. La advertencia permanente acompaña a todas las respuestas y aclara que los parámetros pueden variar según la máquina, el material y las condiciones de trabajo. Ninguna respuesta se presenta como una configuración certificada ni como garantía de resultado.

Además, una validación automática verifica que cada valor técnico (un número con su unidad) y cada cita de la respuesta figuren en las experiencias entregadas como contexto o en la propia consulta. Si se detectan valores no verificados, se solicita una única corrección al mismo proveedor. Si la corrección persiste en el error, el texto se descarta y el usuario recibe solo las experiencias, con un aviso.

## 4. Privacidad

Ningún texto llega a un proveedor de IA sin pasar antes por un componente de sanitización. Ese componente reemplaza por marcadores neutros los datos personales:

- direcciones de correo;
- números de teléfono y de documento;
- enlaces y nombres de usuario de redes sociales.

Los valores técnicos se conservan. La sanitización se aplica en un único punto, por el que pasan todas las llamadas a los proveedores, de modo que el tratamiento de los datos es el mismo cualquiera sea el proveedor.

De cada experiencia solo se envía su texto técnico, sin datos del autor, fotografías, moderaciones ni identificadores internos. Los registros de la aplicación no almacenan el texto de las consultas ni de las respuestas: solo se registran el estado, el proveedor, el motivo de una falla y los tiempos.

La clave de acceso a Gemini se lee únicamente desde la configuración del servidor, viaja en una cabecera HTTP y nunca en la dirección, y no se expone en respuestas, registros ni mensajes de error.

## 5. Calibración

El criterio de relevancia se calibró con un banco de 56 preguntas distribuidas en siete categorías:

- con evidencia;
- otra tecnología;
- otro tipo de trabajo;
- material sin experiencias;
- fuera de tema;
- preguntas conceptuales;
- sinónimos.

El banco se construyó sobre los escenarios reales de los datos de prueba, que incluyen diez experiencias publicables. Una pregunta se considera acertada cuando coinciden tanto el nivel de respaldo como las experiencias tomadas como evidencia.

En la primera medición, el sistema acertó 47 de las 56 preguntas. Los errores se concentraban en los sinónimos (0 de 7), porque términos como "trupán", "perspex" o "inox" no se reconocían como nombres de materiales del catálogo. Tras ampliar las listas de términos, el resultado ascendió a 54 de 56. La corrida del benchmark con Gemini del 27/11/2026 confirmó ese total.

Las dos preguntas que siguen fallando quedaron documentadas como limitaciones:
- "cortar policarbonato con CO2", un material ajeno al catálogo;
- "¿qué es el grabado láser?", una pregunta conceptual sin experiencias que la respalden.

También se evaluó la búsqueda vectorial por similitud semántica, combinada con la recuperación estructurada. Con los datos disponibles, ambos modos obtuvieron exactamente el mismo resultado (47 de 56), y ningún resultado aportado solo por la búsqueda vectorial llegó a constituir evidencia.

Con `gemini-embedding-2`, sobre 50 preguntas del dominio, las similitudes entre las preguntas y sus experiencias correctas se ubicaron entre 0,679 y 0,850, mientras que la máxima similitud con una experiencia incorrecta fue de 0,766. Los rangos se superponen, por lo que la similitud por sí sola no permite decidir la evidencia. Esto justifica que la decisión quede a cargo de las reglas explícitas.

En consecuencia:
- la búsqueda vectorial quedó deshabilitada por defecto;
- el umbral de similitud de Gemini se fijó en 0,77, apenas por encima de la máxima incorrecta, priorizando la precisión. Con ese umbral, ninguna experiencia incorrecta lo supera, y, según la corrida del benchmark con Gemini del 27/11/2026, en 22 preguntas alguna experiencia correcta queda por debajo; esas experiencias igualmente las aporta la recuperación estructurada;
- el umbral de Ollama (0,60) permanece sin calibrar, porque al momento de la medición no contaba con índice, y debe calibrarse antes de habilitar la búsqueda vectorial con ese proveedor.

## 6. Pruebas

El módulo cuenta con una batería de pruebas automáticas que no se comunica con proveedores reales: las respuestas de Gemini y de Ollama se simulan a nivel HTTP.

En su última ejecución, la suite del módulo de IA comprendió 382 pruebas que, con sus variantes de datos, suman 655 casos. Todos fueron superados. La suite completa de la aplicación comprendió 1719 casos, también superados.

Una matriz relaciona cada requisito con las pruebas que lo verifican:
- RF18, RF19 y RF20;
- los requisitos no funcionales de transparencia y de independencia del proveedor (RNF09 y RNF10);
- la privacidad y el control de acceso.

Las pruebas cubren:
- el acceso exclusivo para usuarios autenticados y verificados;
- la recuperación limitada a experiencias aprobadas, con su versión vigente;
- la exclusión de experiencias pendientes, rechazadas, en borrador o eliminadas, tanto en la búsqueda estructurada como en la vectorial;
- las respuestas con y sin evidencia;
- la privacidad, desde la consulta hasta el pedido enviado al proveedor;
- la clasificación de errores;
- la contingencia entre proveedores.

Tres casos de aceptación recorren el servicio de punta a punta:
- una consulta con información pertinente disponible;
- una consulta sin evidencia suficiente;
- la indisponibilidad del proveedor externo, en tres variantes: respuesta del proveedor alternativo, caída simulada y caída de todos los proveedores.

Estos mismos casos se documentaron en una guía de evidencia manual y se ejecutaron con los proveedores reales el 30/11/2026, en un entorno local con Gemini como proveedor principal y Ollama en Docker, solo con CPU, como alternativo. Todos los casos dieron el resultado esperado:

- la consulta con evidencia obtuvo una respuesta basada en la experiencia pertinente, tanto con Gemini como con Ollama;
- la consulta sin evidencia informó la insuficiencia sin llamar al modelo;
- ante una falla real de conexión con Gemini, respondió Ollama;
- con todos los proveedores caídos, el asistente mostró la experiencia pertinente sin redacción, con el aviso de indisponibilidad, y el punto de verificación informó la falta de disponibilidad.

Las capturas de estas pruebas se conservan fuera del repositorio, como material del informe.

## 7. Limitaciones

El módulo presenta las siguientes limitaciones conocidas:

- **Latencia.** En las pruebas manuales, el tiempo de respuesta fue de alrededor de 1,1 s con Gemini y de entre 5 y 8 s con Ollama solo con CPU y el modelo ya cargado; la primera consulta tras iniciar Ollama demoró unos 32 s, por la carga del modelo en memoria. Las consultas sin evidencia respondieron en menos de 100 ms, porque no se llama al modelo, y con todos los proveedores caídos, en menos de 400 ms, mostrando solo las experiencias. Además, cuando la validación detecta valores no verificados, la solicitud de corrección implica una segunda llamada al modelo y prolonga el tiempo de respuesta.
- **Sin conversación.** El asistente responde de a una consulta, sin memoria de las anteriores.
- **Alcance de la validación.** Verifica los valores contra el conjunto del contexto y no contra la experiencia citada en particular, de modo que no detecta un valor real atribuido a otra experiencia.
- **Redacción con el modelo local.** En las pruebas manuales, el modelo local `llama3.2` en ocasiones no citó sus fuentes con el formato esperado y en otras reprodujo el texto de la experiencia entregada como contexto en lugar de redactar una respuesta. Con Gemini, la respuesta fue redactada y citó su fuente.
- **Seguridad.** El sistema no incorpora todavía advertencias específicas para materiales peligrosos, como el PVC, lo que queda como trabajo futuro.
- **Escala.** La recuperación estructurada carga los candidatos en memoria. Con un volumen de experiencias significativamente mayor, convendrá recalibrar y habilitar la búsqueda vectorial, que escala mejor.

## Anexo: diccionario de datos

El módulo de IA agrega una sola tabla. Los demás datos que usa (experiencias, revisiones, catálogos y usuarios) pertenecen al dominio de la plataforma y no se modificaron. Los estados transitorios del módulo (la pausa de un proveedor, el contador del límite de consultas y la caché del estado de disponibilidad) se guardan en la caché de la aplicación, no en tablas propias.

### Tabla `experience_embeddings`

Guarda un vector (embedding) por cada revisión vigente publicable, proveedor y modelo de embeddings. Fuente: migración `2026_11_23_220023_create_experience_embeddings_table.php`.

| Columna | Tipo | Nulo | Descripción |
|---|---|---|---|
| `id` | BIGINT UNSIGNED, autoincremental | No | Clave primaria. |
| `experience_revision_id` | BIGINT UNSIGNED | No | Revisión vectorizada. Clave foránea a `experience_revisions.id`. |
| `provider` | VARCHAR(50) | No | Proveedor que generó el vector (`gemini`, `ollama`). |
| `model` | VARCHAR(150) | No | Modelo de embeddings (por ejemplo, `gemini-embedding-2`). |
| `dimensions` | INT UNSIGNED | No | Cantidad de componentes del vector. |
| `vector` | JSON | No | Componentes del vector. |
| `content_hash` | CHAR(64) | No | SHA-256 del texto técnico vectorizado; evita volver a vectorizar si el texto no cambió. |
| `metadata` | JSON | Sí | Datos de trazabilidad (`experience_id` y `version_number`), sin datos del autor. |
| `created_at` | TIMESTAMP | Sí | Fecha de creación. |
| `updated_at` | TIMESTAMP | Sí | Fecha de última modificación. |

**Índices y restricciones:**
- **Clave primaria:** `id`.
- **Único** `experience_embeddings_revision_provider_model_unique` sobre (`experience_revision_id`, `provider`, `model`): un solo vector por revisión, proveedor y modelo.
- **Clave foránea** `experience_revision_id` → `experience_revisions.id`, con **restricción de borrado** (`RESTRICT`). La aplicación elimina los embeddings antes de borrar físicamente una revisión.
