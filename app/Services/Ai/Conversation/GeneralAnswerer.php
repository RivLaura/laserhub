<?php

namespace App\Services\Ai\Conversation;

use App\Services\Ai\AiManager;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\TechnicalValueValidator;
use JsonException;
use Throwable;

/**
 * Preguntas de láser que no piden parámetros (asistente conversacional): cómo funciona una
 * tecnología, diferencias, seguridad, mantenimiento, fallas, software, archivos o compras.
 * El modelo responde con su conocimiento general; Laravel verifica que el texto no traiga
 * valores de configuración (esos salen solo de las experiencias aprobadas), enlaces, citas
 * ni texto de control. Si no se verifica ni con una corrección, devuelve null.
 *
 * isLaserTopic() le pregunta al modelo si una consulta que las reglas no reconocen está
 * relacionada con el láser, para no rechazar preguntas válidas escritas con otras palabras.
 *
 * @phpstan-import-type State from ConversationState
 */
class GeneralAnswerer
{
    private const MAX_BYTES = 8192;

    private const DEFAULT_SETTING_UNITS = ['%', 'mm/s', 'mm/min', 'pasadas', 'pasada', 'kHz', 'dpi', 'lpi'];

    public function __construct(
        private readonly AiManager $ai,
        private readonly TechnicalValueValidator $validator,
    ) {}

    /** El modelo decide si la consulta es de láser. Ante cualquier falla, false. */
    public function isLaserTopic(string $question): bool
    {
        try {
            $reply = $this->ai->chat((string) config('ai.conversation.topic_prompt'), [['role' => 'user', 'content' => $question]]);
        } catch (AiProviderException) {
            return false;
        } catch (Throwable) {
            return false;
        }

        $start = strpos($reply['text'], '{');
        $end = strrpos($reply['text'], '}');

        if ($start === false || $end === false || $end <= $start) {
            return false;
        }

        try {
            $data = json_decode(substr($reply['text'], $start, $end - $start + 1), true, 2, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return false;
        }

        return is_array($data) && ($data['laser'] ?? null) === true;
    }

    /**
     * @param  State  $state
     * @return array{text: string, provider: string}|null
     */
    public function answer(string $question, array $state): ?array
    {
        $system = (string) config('ai.conversation.general_prompt');
        $task = ConversationState::hasTopic($state) ? ConversationState::taskText($state) : '';
        $content = ($task !== '' ? "TRABAJO EN CURSO:\n{$task}\n\n" : '')."PREGUNTA:\n{$question}";
        $messages = [['role' => 'user', 'content' => $content]];

        try {
            $reply = $this->ai->chat($system, $messages);
        } catch (AiProviderException) {
            return null;
        }

        if ($this->valid($reply['text'])) {
            return ['text' => trim($reply['text']), 'provider' => $reply['provider']];
        }

        try {
            $retry = $this->ai->chat($system, [...$messages, ['role' => 'user', 'content' => (string) config('ai.messages.general_correction_request')]], [$reply['provider']]);
        } catch (AiProviderException) {
            return null;
        }

        return $this->valid($retry['text']) ? ['text' => trim($retry['text']), 'provider' => $retry['provider']] : null;
    }

    private function valid(string $text): bool
    {
        $text = trim($text);

        return $text !== ''
            && strlen($text) <= self::MAX_BYTES
            && preg_match('//u', $text) === 1
            && ! $this->validator->hasControlText($text)
            && preg_match('/https?:\/\/|www\.|<[a-z\/!]|\[\s*E\s*\d/iu', $text) !== 1
            && preg_match('/\p{N}\h*(?:'.$this->settingUnits().')(?![\p{L}\p{N}\/])/iu', $text) !== 1;
    }

    private function settingUnits(): string
    {
        $configured = config('ai.validation.setting_units', self::DEFAULT_SETTING_UNITS);
        $units = is_array($configured) ? array_values(array_filter($configured, fn (mixed $unit): bool => is_string($unit) && $unit !== '')) : [];
        $units = $units === [] ? self::DEFAULT_SETTING_UNITS : $units;
        usort($units, fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return implode('|', array_map(fn (string $unit): string => preg_quote($unit, '/'), $units));
    }
}
