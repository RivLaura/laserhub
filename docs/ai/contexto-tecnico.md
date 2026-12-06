# Contexto técnico controlado (SCRUM-161 y SCRUM-229)

`RevisionTechnicalText` organiza los campos en título y descripción, material, trabajo, tecnología, máquina, software, diseño, parámetros generales, grupos Hatch, resultado y observaciones. Con máquina se usa la tecnología de la máquina. Sin máquina se usa la registrada en la revisión. Los campos se obtienen de la revisión vigente aprobada, con las relaciones de `eagerLoads()` precargadas.

La representación histórica de `technical()` concatena una línea por campo. El índice de embeddings conserva esa representación como base y aplica su propia preparación de texto y título. El contexto de generación selecciona un subconjunto sanitizado de campos completos. [Embeddings](embeddings.md)

## Selección y presupuesto

El presupuesto aproximado usa cuatro caracteres por token de `RAG_MAX_CONTEXT_TOKENS`. Se contabilizan encabezados, separadores, referencias y campos tras sanitizar. La consulta se añade por separado. Antes de generar se verifica que la sanitización del mensaje completo no cambie los bloques serializados. Un campo que no cabe se omite completo. También se omiten campos vacíos o incompatibles con el contexto y bloques que carecen de contenido sustantivo. Los campos de identificación pueden aportar criterios de cobertura, mientras que la descripción, el diseño, el resultado, las observaciones o un parámetro seleccionado pueden aportar hechos sustantivos.

Las referencias `E1…En` se asignan a los bloques seleccionados y mantienen su correspondencia con la experiencia y revisión. La cobertura final se evalúa sobre sus campos efectivos. Los IDs internos, los datos estructurados del autor, las fotos y las moderaciones quedan fuera del texto enviado. En texto libre, la sanitización reduce datos personales reconocibles mediante heurísticas. Algunos datos pueden escapar del filtro.

## Atribución y renderizado

Los grupos de parámetros visibles se numeran desde 1 entre los seleccionados. Los elementos dentro de cada grupo también se numeran desde 1. La verificación usa esa posición visible y la revisión asociada a la referencia. Por ejemplo, si el bloque `E1` muestra el primer grupo con `Indicador A: 2.50 uX (muestra de ensayo)`, la atribución `["community","E1","parameter_group:1",1,"number","2.5","uX"]` solo puede acreditar ese dato. Laravel reproduce el dato registrado y las condiciones que siguen presentes en el parámetro y en el grupo. El texto libre generado, las observaciones omitidas y los metadatos de una revisión distinta quedan fuera de la atribución.

La entrada `["user","Muestra A"]` cita un fragmento de la consulta sanitizada y se rotula por separado. Para una respuesta comunitaria se requiere además un hecho sustantivo verificable. Las citas públicas se generan en Laravel.

Las comparaciones numéricas usan cadenas decimales canónicas, sin conversiones de unidades ni equivalencias aproximadas. Los rangos conservan los dos extremos en la misma fuente y el mismo parámetro. Un registro histórico inequívoco como `1.234,567` puede compararse con `1234.567`. `1.234` se rechaza en el registro histórico por ambigüedad y `1.234.56` por agrupación irregular. Los ceros decimales sobrantes se normalizan y las unidades deben coincidir exactamente. [Contrato de atribuciones](rag.md#validación-de-valores-técnicos)
