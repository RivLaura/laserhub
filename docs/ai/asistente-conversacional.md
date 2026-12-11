# Asistente conversacional (laboratorio)

Evolución del asistente para que deje de funcionar como un buscador de experiencias y actúe como un asistente especializado en láser: interpreta la consulta, pregunta cuando le falta un dato crítico y sugiere parámetros tomando como base las experiencias aprobadas y publicadas.

> Trabajo local, en la copia `comunidad-laser-lab` (rama `asistente-conversacional`). No forma parte del repositorio original hasta que se apruebe.

## Comportamiento

1. **Interpretar.** Cada mensaje completa una ficha del trabajo: qué hacer (grabar, marcar, cortar), material y variante, recubrimiento, forma de la pieza, tipo de láser, potencia, máquina y rotativo.
2. **Preguntar solo lo que falta.** Laravel decide qué es crítico: material, trabajo, láser, la variante para metal y el recubrimiento si la pieza de metal es cilíndrica (vaso, termo…). El rotativo se pregunta solo si la pieza es cilíndrica y entra en una ronda que ya tiene otra pregunta. Hasta 2 rondas de hasta 2 preguntas. Una consulta completa no recibe preguntas.
3. **No suponer.** Un dato que la persona no dijo queda vacío. Si responde "no sé" o no responde, no se le vuelve a preguntar y la respuesta lo informa como *sin confirmar*.
4. **Buscar con la ficha.** Laravel arma una consulta canónica con términos del catálogo. Si en metal se pidió grabado y la comunidad solo tiene marcado, busca marcado y lo avisa. Si la pieza es cilíndrica, prioriza experiencias sobre piezas parecidas (termos, vasos, mates…).
5. **Sugerir.** El modelo redacta "Luego de analizar las experiencias aprobadas de Comunidad Láser…" con los parámetros y sus citas `[E1]`, y explica las diferencias con el trabajo de la persona.
6. **Responder cualquier pregunta de láser.** Las preguntas que no piden parámetros (cómo funciona una tecnología, diferencias, seguridad, mantenimiento, fallas, software, archivos, compra de equipos) se responden con el conocimiento general del modelo (`status: general`, `origin: ai_knowledge`), teniendo en cuenta el trabajo en curso y sin valores de configuración. Si TopicGuard no reconoce la consulta, el modelo decide si es de láser; solo lo que no tiene relación con el láser se responde como fuera de tema. Una pregunta general en medio de la conversación no borra la ficha ni la pregunta pendiente.
7. **Advertir.** Combinaciones que no suelen funcionar (diodo o CO2 sobre metal a la vista, fibra sobre vidrio, diodo sobre acrílico transparente), pieza pintada, falta de rotativo y materiales peligrosos (PVC, vinilo).

## Garantías que se mantienen

- Los números salen **solo** de las experiencias aprobadas. `SuggestionValidator` comprueba que cada cifra con unidad de configuración (%, mm/s, kHz, pasadas…) coincida, valor y unidad, con un parámetro de una experiencia citada, y que cualquier otra cifra figure en una experiencia citada o en la consulta.
- Si la verificación falla (también después de una corrección) o el proveedor no responde, **no se descarta la respuesta**: `SuggestionRenderer` arma la sugerencia con los valores registrados, con `origin: community_summary`.
- El conocimiento general del modelo se usa para interpretar, preguntar y advertir, nunca para dar cifras. La orientación sin evidencia (`AI_ORIENTATION_ENABLED`) sigue sin cifras.
- Privacidad: la consulta se sanitiza antes de salir; el modelo recibe la ficha en texto, la consulta original y el contexto, nunca el historial. La ficha se guarda en la sesión de cada usuario, vence a los 30 minutos y "Limpiar" la borra.
- Filtro de tema, límites de consultas, advertencia permanente y fuentes con enlace, sin cambios.

## Componentes

| Clase | Responsabilidad |
|---|---|
| `Conversation\ConversationState` | Forma de la ficha, vencimiento, resumen y texto para el modelo |
| `Conversation\QueryInterpreter` | Extrae datos por reglas y, en modo `hybrid`, con IA validada contra el catálogo |
| `Conversation\ClarificationPolicy` | Decide qué preguntar y qué advertir |
| `Conversation\ConversationalAssistant` | Orquesta el turno y arma la consulta canónica |
| `Conversation\ConversationMemory` | Guarda la ficha en la sesión del usuario |
| `SuggestionValidator` / `SuggestionRenderer` | Verifican la sugerencia y arman la de respaldo |
| `RagService` | `respondToTask()`, `clarification()`, `guard()` y el modo `suggestion` |
| `ChatbotService::askInConversation()` | Punto de entrada del widget y del endpoint |

## Configuración

| Variable | Valor por defecto | Efecto |
|---|---|---|
| `AI_CONVERSATION_ENABLED` | `true` | Activa la ficha y las preguntas. En `false`, una consulta por vez como antes. |
| `AI_CONVERSATION_INTERPRETER` | `hybrid` | `hybrid`: reglas + IA (una llamada más por mensaje). `rules`: solo reglas, sin costo extra. |
| `AI_CONVERSATION_MAX_ROUNDS` | `2` | Rondas de preguntas por tema. |
| `AI_CONVERSATION_TTL` | `30` | Minutos sin actividad antes de empezar de cero. |
| `AI_ANSWER_MODE` | `suggestion` | `suggestion`: sugerencia redactada y verificada. `claims`: atribuciones JSON (comportamiento original). |

Preguntas, opciones, equivalencias, advertencias y marcas de máquinas están en `config/ai.php`, sección `conversation`.

**Costo:** en modo `hybrid` cada mensaje usa una llamada para interpretar y, al responder, una para redactar (más una corrección si no se verifica).

## Pruebas

La suite existente fija `AI_CONVERSATION_ENABLED=false` y `AI_ANSWER_MODE=claims` en `phpunit.xml`, así sigue probando el comportamiento original. Las pruebas nuevas activan la conversación con `config()`:

```bash
./vendor/bin/sail pest tests/Feature/Ai/ConversationalAssistantTest.php tests/Feature/Ai/SuggestionValidatorTest.php
./vendor/bin/sail pest tests/Feature/Ai
```
