<?php

namespace App\Services\Ai\Conversation;

use App\Services\Ai\AiManager;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\Retrieval\StructuredRetriever;
use App\Services\Ai\TechnicalValueValidator;
use Illuminate\Support\Facades\Log;
use JsonException;
use Throwable;

/**
 * Interpreta un mensaje de la conversación y extrae los datos del trabajo (asistente
 * conversacional, laboratorio). Dos fuentes:
 *
 * 1. Reglas: los mismos términos del catálogo que usa la recuperación (materiales,
 *    variantes, tipos de trabajo y tecnologías) más patrones para recubrimiento, forma de la
 *    pieza, potencia, rotativo, marca de la máquina y "no sé".
 * 2. IA (config('ai.conversation.interpreter') = hybrid): el modelo devuelve un JSON con la
 *    misma ficha. Sirve para el lenguaje informal; cada valor se valida contra el catálogo y
 *    los valores permitidos, y solo completa lo que las reglas no encontraron. Si el
 *    proveedor no responde o el JSON no es válido, quedan las reglas.
 *
 * Nunca completa un dato que la persona no dijo.
 *
 * @phpstan-import-type Slots from ConversationState
 * @phpstan-import-type State from ConversationState
 *
 * intent: parameters (pide valores para un trabajo), general (otra pregunta de láser: cómo
 * funciona, diferencias, seguridad, mantenimiento, fallas, software…), answer (responde la
 * pregunta pendiente) o null si no se puede saber.
 *
 * @phpstan-type Parsed array{slots: Slots, unknown: bool, new_topic: ?bool, found: bool, intent: ?string}
 */
class QueryInterpreter
{
    public function __construct(
        private readonly StructuredRetriever $retriever,
        private readonly AiManager $ai,
        private readonly TechnicalValueValidator $validator,
    ) {}

    /**
     * @param  State  $state
     * @param  list<string>  $pendingTexts  preguntas que el asistente hizo en la respuesta anterior
     * @return Parsed
     */
    public function interpret(string $message, array $state, array $pendingTexts = []): array
    {
        $parsed = $this->rules($message, $state);

        if (config('ai.conversation.interpreter', 'hybrid') !== 'hybrid') {
            return $parsed;
        }

        $ai = $this->withAi($message, $state, $pendingTexts, $parsed['slots']['material'] ?? $state['slots']['material']);

        if ($ai === null) {
            return $parsed;
        }

        foreach (ConversationState::SLOTS as $slot) {
            if ($parsed['slots'][$slot] === null && $ai['slots'][$slot] !== null) {
                $parsed['slots'][$slot] = $ai['slots'][$slot];
            }
        }

        // Una variante de la IA solo vale para el material que quedó en la ficha.
        if ($parsed['slots']['variant'] !== null && $ai['slots']['material'] !== null
            && $parsed['slots']['material'] !== null && $ai['slots']['material'] !== $parsed['slots']['material']
            && $this->variantFor($parsed['slots']['variant'], $parsed['slots']['material']) === null) {
            $parsed['slots']['variant'] = null;
        }

        $parsed['unknown'] = $parsed['unknown'] || $ai['unknown'];
        $parsed['new_topic'] = $ai['new_topic'];
        $parsed['intent'] = $ai['intent'] ?? $parsed['intent'];
        $parsed['found'] = $parsed['unknown'] || array_filter($parsed['slots'], fn (?string $value): bool => $value !== null) !== [];

        return $parsed;
    }

    /**
     * Extracción por reglas.
     *
     * @param  State  $state
     * @return Parsed
     */
    public function rules(string $message, array $state): array
    {
        $text = $this->retriever->normalizeQuestion($message);
        $slots = array_fill_keys(ConversationState::SLOTS, null);
        $pending = $state['pending'];

        $materials = $this->retriever->detectMaterials($text);
        if ($materials !== []) {
            uasort($materials, fn (array $a, array $b): int => count($b) <=> count($a));
            $material = (string) array_key_first($materials);
            $slots['material'] = $material;
            $specific = array_values(array_diff($materials[$material], $this->retriever->genericTerms($material)));
            $slots['variant'] = $specific !== [] ? implode(' ', $specific) : null;
        }

        $work = $this->retriever->detectWorkTypes($text);
        if (in_array('Corte y grabado', $work, true)) {
            $slots['work'] = 'Corte y grabado';
        } elseif (count($work) === 1) {
            $slots['work'] = $work[0];
        }

        $technologies = $this->retriever->detectTechnologies($text);
        if (count($technologies) === 1) {
            $slots['technology'] = $technologies[0];
        }

        if (preg_match('/(?<![a-z0-9.,])(\d+(?:[.,]\d+)?)\s*(?:w|watts?|vatios?)\b/', $text, $power) === 1) {
            $slots['power'] = str_replace(',', '.', $power[1]).' W';
        }

        $slots['coating'] = match (true) {
            preg_match('/\b(?:sin pintar|sin pintura|a la vista|sin recubrimiento|desnud[oa]|pulid[oa]|cepillad[oa])\b/', $text) === 1 => 'no',
            preg_match('/\banodizad[oa]s?\b/', $text) === 1 => 'anodizado',
            preg_match('/\b(?:pintad[oa]s?|pintura|recubiert[oa]s?|recubrimiento|esmaltad[oa]s?|lacad[oa]s?|epoxi|powder)\b/', $text) === 1 => 'pintado',
            default => null,
        };

        if (preg_match('/\b(vasos?|termos?|botellas?|tazas?|mates?|copas?|latas?|tubos?|lapiceras?|boligrafos?|cilindr\w*)\b/', $text, $object) === 1) {
            $slots['shape'] = 'cilindrica';
            $slots['object'] = str_starts_with($object[1], 'cilindr') ? null : rtrim($object[1], 's');
        } elseif (preg_match('/\b(placas?|planchas?|chapas?|laminas?|tarjetas?|llaveros?|plan[oa]s?)\b/', $text, $object) === 1) {
            $slots['shape'] = 'plana';
            $slots['object'] = preg_match('/^plan[oa]s?$/', $object[1]) === 1 ? null : rtrim($object[1], 's');
        }

        if (preg_match('/\b(?:sin|no tengo|no uso|no cuento con)\s+(?:un\s+|el\s+)?(?:rotativo|rotary|rodillo|rotatorio)\b/', $text) === 1) {
            $slots['rotary'] = 'no';
        } elseif (preg_match('/\b(?:rotativo|rotary|rodillo|rotatorio)\b/', $text) === 1) {
            $slots['rotary'] = 'si';
        } elseif (in_array('rotary', $pending, true) && ! in_array('coating', $pending, true)) {
            if (preg_match('/(?:^|[,;]\s*)(?:si|claro|tengo|dale)\b/', $text) === 1) {
                $slots['rotary'] = 'si';
            } elseif (preg_match('/(?:^|[,;]\s*)no\b(?!\s+(?:lo\s+|la\s+)?(?:se|sabria|recuerdo|estoy))/', $text) === 1) {
                $slots['rotary'] = 'no';
            }
        }

        $slots['machine'] = $this->machine($text);

        $unknown = preg_match('/\b(?:no (?:lo |la )?se|no sabria|no recuerdo|no estoy segur[oa]|ni idea|desconozco|no tengo idea)\b/', $text) === 1;

        $asksParameters = preg_match('/\b(?:parametros?|configuracion(?:es)?|configurar|potencia|velocidad|frecuencia|ajustes?|valores|settings|que uso|que pongo|cuanta|cuanto)\b/', $text) === 1;
        $asksGeneral = preg_match('/\b(?:por ?que|problemas?|fallas?|errores?|limpi\w*|manten\w*|lentes?|espejos?|seguridad|peligr\w*|toxic\w*|diferencias?|que es|que son|que significa|como funciona|para que sirve|recomend\w*|comprar|compro|software|programas?|archivos?|vector\w*|svg|dxf|enfoc\w*|enfoque|calibr\w*|aline\w*|extraccion|humo|ventilacion|kerf|dithering|tramado|vida util)\b/', $text) === 1;

        return [
            'slots' => $slots,
            'unknown' => $unknown,
            'new_topic' => null,
            'intent' => $asksParameters ? 'parameters' : ($asksGeneral ? 'general' : null),
            'found' => $unknown || array_filter($slots, fn (?string $value): bool => $value !== null) !== [],
        ];
    }

    /**
     * Interpretación con IA. Devuelve null si está apagada, si el proveedor no responde o si
     * la respuesta no es un JSON válido.
     *
     * @param  State  $state
     * @param  list<string>  $pendingTexts
     * @return Parsed|null
     */
    private function withAi(string $message, array $state, array $pendingTexts, ?string $knownMaterial): ?array
    {
        $materials = array_keys((array) config('ai.retrieval.materials', []));
        $system = strtr((string) config('ai.conversation.interpreter_prompt'), [
            ':materials' => implode(', ', array_map(fn (string $name): string => '"'.$name.'"', $materials)),
        ]);

        $ficha = array_filter([
            'trabajo' => $state['slots']['work'],
            'material' => $state['slots']['material'],
            'variante' => $state['slots']['variant'],
            'recubrimiento' => $state['slots']['coating'],
            'forma' => $state['slots']['shape'],
            'tecnologia' => $state['slots']['technology'],
            'potencia' => $state['slots']['power'],
            'rotativo' => $state['slots']['rotary'],
        ], fn (?string $value): bool => $value !== null);

        $content = 'FICHA ACTUAL: '.json_encode((object) $ficha, JSON_UNESCAPED_UNICODE)
            ."\nPREGUNTA PENDIENTE: ".($pendingTexts !== [] ? implode(' ', $pendingTexts) : 'ninguna')
            ."\nMENSAJE NUEVO: ".$message;

        try {
            $reply = $this->ai->chat($system, [['role' => 'user', 'content' => $content]]);
        } catch (AiProviderException) {
            return null;
        } catch (Throwable $e) {
            $this->warn(['exception' => $e::class]);

            return null;
        }

        $data = $this->decode($reply['text']);

        if ($data === null) {
            $this->warn(['provider' => $reply['provider'], 'reason' => 'invalid_json']);

            return null;
        }

        $slots = array_fill_keys(ConversationState::SLOTS, null);
        $slots['work'] = $this->choice($data['trabajo'] ?? null, ConversationState::WORK_TYPES);
        $slots['material'] = $this->choice($data['material'] ?? null, $materials);
        $slots['technology'] = $this->choice($data['tecnologia'] ?? null, ConversationState::TECHNOLOGIES);
        $slots['coating'] = match ($this->choice($data['recubrimiento'] ?? null, ['pintado', 'anodizado', 'ninguno'])) {
            'pintado' => 'pintado',
            'anodizado' => 'anodizado',
            'ninguno' => 'no',
            default => null,
        };
        $slots['shape'] = $this->choice(is_string($data['forma'] ?? null) ? $this->retriever->fold($data['forma']) : null, ConversationState::SHAPES);
        $slots['rotary'] = $this->choice(is_string($data['rotativo'] ?? null) ? $this->retriever->fold($data['rotativo']) : null, ConversationState::ROTARY);

        $material = $slots['material'] ?? $knownMaterial;
        $slots['variant'] = is_string($data['variante'] ?? null) && $material !== null ? $this->variantFor($data['variante'], $material) : null;

        if (is_string($data['potencia'] ?? null) && preg_match('/^\s*(\d+(?:[.,]\d+)?)\s*w(?:atts?)?\s*$/i', $data['potencia'], $power) === 1) {
            $slots['power'] = str_replace(',', '.', $power[1]).' W';
        }

        $slots['object'] = $this->shortText($data['objeto'] ?? null, 30, '/^[\p{L} ]+$/u');
        $slots['machine'] = $this->shortText($data['maquina'] ?? null, 60, '/^[\p{L}\p{N} .+()\-]+$/u');

        return [
            'slots' => $slots,
            'unknown' => ($data['no_sabe'] ?? false) === true,
            'new_topic' => is_bool($data['nuevo_tema'] ?? null) ? $data['nuevo_tema'] : null,
            'found' => true,
            'intent' => match ($this->choice($data['intencion'] ?? null, ['parametros', 'general', 'respuesta'])) {
                'parametros' => 'parameters',
                'general' => 'general',
                'respuesta' => 'answer',
                default => null,
            },
        ];
    }

    /**
     * Términos de la variante que pertenecen al material, según el catálogo de recuperación;
     * null si ninguno pertenece.
     */
    private function variantFor(string $variant, string $material): ?string
    {
        $detected = $this->retriever->detectMaterials($this->retriever->normalizeQuestion($variant));

        if (! isset($detected[$material])) {
            return null;
        }

        $specific = array_values(array_diff($detected[$material], $this->retriever->genericTerms($material)));

        return $specific !== [] ? implode(' ', $specific) : null;
    }

    private function machine(string $text): ?string
    {
        foreach ((array) config('ai.conversation.machine_brands', []) as $brand) {
            if (! is_string($brand) || $brand === '') {
                continue;
            }

            if (preg_match('/\b'.preg_quote($brand, '/').'\b(?:\s+([a-z0-9][a-z0-9\-]{0,10}))?/', $text, $match) === 1) {
                $model = $match[1] ?? '';

                return trim(ucfirst($brand).' '.(in_array($model, ['de', 'con', 'y', 'para', 'que'], true) ? '' : strtoupper($model)));
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $allowed
     */
    private function choice(mixed $value, array $allowed): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $folded = $this->retriever->fold(trim($value));

        foreach ($allowed as $option) {
            if ($this->retriever->fold($option) === $folded) {
                return $option;
            }
        }

        return null;
    }

    private function shortText(mixed $value, int $max, string $pattern): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value !== '' && mb_strlen($value) <= $max && preg_match($pattern, $value) === 1 && ! $this->validator->hasControlText($value)
            ? $value
            : null;
    }

    /** @return array<string, mixed>|null */
    private function decode(string $text): ?array
    {
        $start = strpos($text, '{');
        $end = strrpos($text, '}');

        if ($start === false || $end === false || $end <= $start || $end - $start > 4000) {
            return null;
        }

        try {
            $data = json_decode(substr($text, $start, $end - $start + 1), true, 3, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($data) && ! array_is_list($data) ? $data : null;
    }

    /** @param array<string, mixed> $context */
    private function warn(array $context): void
    {
        try {
            Log::warning('No se pudo interpretar el mensaje con IA: se usan solo las reglas', $context);
        } catch (Throwable) {
            // Un log que falla no puede romper la conversación.
        }
    }
}
