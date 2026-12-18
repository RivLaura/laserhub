<?php

namespace App\Services\Ai\Conversation;

/**
 * Ficha del trabajo que el asistente conversacional mantiene por usuario (laboratorio).
 * Es un arreglo simple, para guardarlo en la sesión sin serializar objetos:
 *
 * - slots: lo que se sabe del trabajo. Cada valor es null mientras la persona no lo dijo;
 *   nunca se completa por suposición.
 *     work: Grabado, Marcado, Corte o Corte y grabado
 *     material: material del catálogo (claves de config('ai.retrieval.materials'))
 *     variant: términos de la variante, en minúsculas y sin tildes (por ejemplo "acero inoxidable")
 *     coating: no, pintado o anodizado
 *     shape: cilindrica o plana; object: el objeto nombrado (por ejemplo "vaso")
 *     technology: Diodo, CO2, Fibra o UV; power: por ejemplo "30 W"; machine: marca y modelo
 *     rotary: si o no
 * - asked: datos que ya se preguntaron (no se vuelven a preguntar).
 * - unknown: datos preguntados que la persona no supo o no respondió.
 * - pending: datos preguntados en la última respuesta, que esperan respuesta.
 * - rounds: rondas de preguntas del tema actual.
 * - origin_question: la consulta que abrió el tema, sanitizada.
 * - updated_at: último uso (timestamp); vencido el TTL, la conversación empieza de cero.
 *
 * @phpstan-type Slots array{work: ?string, material: ?string, variant: ?string, coating: ?string, shape: ?string, object: ?string, technology: ?string, power: ?string, machine: ?string, rotary: ?string}
 * @phpstan-type State array{slots: Slots, asked: list<string>, unknown: list<string>, pending: list<string>, rounds: int, origin_question: ?string, updated_at: int}
 */
final class ConversationState
{
    public const SLOTS = ['work', 'material', 'variant', 'coating', 'shape', 'object', 'technology', 'power', 'machine', 'rotary'];

    /** Datos que el asistente puede preguntar, en orden de prioridad. */
    public const ASKABLE = ['material', 'work', 'variant', 'coating', 'technology', 'rotary'];

    public const WORK_TYPES = ['Grabado', 'Marcado', 'Corte', 'Corte y grabado'];

    public const TECHNOLOGIES = ['Diodo', 'CO2', 'Fibra', 'UV'];

    public const COATINGS = ['no', 'pintado', 'anodizado'];

    public const SHAPES = ['cilindrica', 'plana'];

    public const ROTARY = ['si', 'no'];

    /** @return State */
    public static function empty(): array
    {
        return [
            'slots' => array_fill_keys(self::SLOTS, null),
            'asked' => [],
            'unknown' => [],
            'pending' => [],
            'rounds' => 0,
            'origin_question' => null,
            'updated_at' => time(),
        ];
    }

    /**
     * Estado válido a partir de lo guardado en la sesión. Descarta valores con otra forma y,
     * si pasó el TTL sin actividad, devuelve un estado vacío.
     *
     * @return State
     */
    public static function normalize(mixed $stored): array
    {
        $state = self::empty();

        if (! is_array($stored)) {
            return $state;
        }

        $ttl = max(1, (int) config('ai.conversation.ttl_minutes', 30)) * 60;
        $updated = is_int($stored['updated_at'] ?? null) ? $stored['updated_at'] : 0;

        if ($updated < time() - $ttl) {
            return $state;
        }

        $slots = is_array($stored['slots'] ?? null) ? $stored['slots'] : [];
        foreach (self::SLOTS as $slot) {
            $value = $slots[$slot] ?? null;
            $state['slots'][$slot] = is_string($value) && trim($value) !== '' ? $value : null;
        }

        foreach (['asked', 'unknown', 'pending'] as $list) {
            $values = is_array($stored[$list] ?? null) ? $stored[$list] : [];
            $state[$list] = array_values(array_unique(array_filter($values, fn (mixed $slot): bool => in_array($slot, self::ASKABLE, true))));
        }

        $state['rounds'] = is_int($stored['rounds'] ?? null) ? max(0, $stored['rounds']) : 0;
        $state['origin_question'] = is_string($stored['origin_question'] ?? null) ? $stored['origin_question'] : null;
        $state['updated_at'] = $updated;

        return $state;
    }

    /**
     * Hay un trabajo en curso: se conoce el material, el trabajo o el láser.
     *
     * @param  State  $state
     */
    public static function hasTopic(array $state): bool
    {
        return $state['slots']['material'] !== null || $state['slots']['work'] !== null || $state['slots']['technology'] !== null;
    }

    /**
     * Resumen legible de la ficha, para mostrar qué entendió el asistente.
     *
     * @param  State  $state
     */
    public static function summary(array $state): string
    {
        $slots = $state['slots'];
        $parts = [];

        if ($slots['work'] !== null) {
            $parts[] = $slots['work'];
        }

        if ($slots['material'] !== null) {
            $details = array_values(array_filter([
                $slots['variant'],
                match ($slots['coating']) {
                    'no' => 'a la vista, sin recubrimiento',
                    'pintado' => 'pintado o con recubrimiento',
                    'anodizado' => 'anodizado',
                    default => null,
                },
            ]));
            $parts[] = $slots['material'].($details !== [] ? ' ('.implode(', ', array_unique($details)).')' : '');
        }

        if ($slots['shape'] !== null) {
            $parts[] = ($slots['shape'] === 'cilindrica' ? 'pieza cilíndrica' : 'pieza plana').($slots['object'] !== null ? ' ('.$slots['object'].')' : '');
        } elseif ($slots['object'] !== null) {
            $parts[] = $slots['object'];
        }

        if ($slots['technology'] !== null || $slots['power'] !== null) {
            $parts[] = trim('láser '.($slots['technology'] ?? '').' '.($slots['power'] ?? ''));
        }

        if ($slots['machine'] !== null) {
            $parts[] = $slots['machine'];
        }

        if ($slots['rotary'] !== null) {
            $parts[] = $slots['rotary'] === 'si' ? 'con rotativo' : 'sin rotativo';
        }

        return implode(' · ', $parts);
    }

    /**
     * Nombres legibles de los datos que siguen sin confirmar.
     *
     * @param  State  $state
     * @return list<string>
     */
    public static function unknownLabels(array $state): array
    {
        $labels = [];

        foreach ($state['unknown'] as $slot) {
            if ($state['slots'][$slot] !== null) {
                continue;
            }

            $labels[] = match ($slot) {
                'material' => 'material',
                'work' => 'tipo de trabajo',
                'variant' => $state['slots']['material'] === 'Metal' ? 'tipo de metal' : 'variante del material',
                'coating' => 'recubrimiento de la pieza',
                'technology' => 'tipo de láser',
                'rotary' => 'accesorio rotativo',
                default => $slot,
            };
        }

        return $labels;
    }

    /**
     * La ficha en texto, para el modelo que redacta la sugerencia.
     *
     * @param  State  $state
     * @param  list<string>  $notes
     */
    public static function taskText(array $state, array $notes = []): string
    {
        $slots = $state['slots'];
        $lines = [];

        $add = function (string $label, ?string $value) use (&$lines): void {
            if ($value !== null && $value !== '') {
                $lines[] = "{$label}: {$value}";
            }
        };

        $add('Trabajo', $slots['work']);
        $add('Material', $slots['material'] !== null ? $slots['material'].($slots['variant'] !== null ? ' ('.$slots['variant'].')' : '') : null);
        $add('Recubrimiento', match ($slots['coating']) {
            'no' => 'ninguno, metal a la vista',
            'pintado' => 'pintado o con recubrimiento',
            'anodizado' => 'anodizado',
            default => null,
        });
        $add('Forma de la pieza', $slots['shape'] !== null
            ? ($slots['shape'] === 'cilindrica' ? 'cilíndrica' : 'plana').($slots['object'] !== null ? ' ('.$slots['object'].')' : '')
            : $slots['object']);
        $add('Láser', $slots['technology']);
        $add('Potencia de la máquina', $slots['power']);
        $add('Máquina', $slots['machine']);
        $add('Rotativo', $slots['rotary'] === null ? null : ($slots['rotary'] === 'si' ? 'sí' : 'no'));

        $unknown = self::unknownLabels($state);
        if ($unknown !== []) {
            $lines[] = 'Sin confirmar: '.implode(', ', $unknown);
        }

        foreach ($notes as $note) {
            $lines[] = 'Nota: '.$note;
        }

        return implode("\n", $lines);
    }
}
