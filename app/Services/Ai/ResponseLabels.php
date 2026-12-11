<?php

namespace App\Services\Ai;

/**
 * Rótulos que diferencian cada tipo de respuesta (SCRUM-169, RF20 y RNF09). Los pone
 * Laravel a partir del origen y del estado, nunca el modelo. Los textos están en
 * config('ai.messages.labels'). Guía: docs/ai/rag.md, "Tratamiento diferenciado".
 *
 * - orientation_label: quién redactó answer y con qué respaldo.
 * - sources_label: qué son las experiencias listadas en sources.
 *
 * Invariante: orientation_label !== null si y solo si answer !== null. Solo los orígenes
 * community_context y ai_orientation (SCRUM-198) tienen answer, y solo esos reciben
 * orientation_label.
 *
 * El orden de presentación es notice → orientation_label → answer → sources_label →
 * sources → disclaimer: la falta de evidencia (notice) siempre se informa antes que el
 * texto del modelo, y la advertencia permanente (SCRUM-170) cierra todas las respuestas.
 *
 * @phpstan-type Labels array{orientation_label: ?string, sources_label: ?string}
 */
class ResponseLabels
{
    /**
     * @return Labels
     */
    public function for(string $origin, string $status): array
    {
        return match ($origin) {
            RagService::ORIGIN_COMMUNITY_CONTEXT => match ($status) {
                EvidenceStatus::COMMUNITY => $this->labels('community_answer', 'backing_sources'),
                // partial, o un estado inesperado: hay answer, así que lleva rótulo, y se usa
                // el más prudente para no afirmar más respaldo del que hay.
                default => $this->labels('partial_answer', 'backing_sources'),
            },
            // Sugerencia armada por Laravel con los valores registrados (asistente conversacional).
            RagService::ORIGIN_COMMUNITY_SUMMARY => $this->labels('summary_answer', 'backing_sources'),
            // Respuesta general sobre láser (asistente conversacional): nunca tiene fuentes.
            RagService::ORIGIN_AI_KNOWLEDGE => $this->labels('general_answer', null),
            // Sin answer: solo se rotulan las experiencias.
            RagService::ORIGIN_SOURCES_ONLY => $this->labels(null, 'matching_sources'),
            // Orientación general sin evidencia (SCRUM-198): nunca tiene fuentes.
            RagService::ORIGIN_AI_ORIENTATION => $this->labels('orientation_answer', null),
            // RagService::ORIGIN_NONE: el notice ya informa la falta de evidencia o el
            // fuera de tema.
            default => $this->labels(null, null),
        };
    }

    /**
     * @return Labels
     */
    private function labels(?string $orientationKey, ?string $sourcesKey): array
    {
        return [
            'orientation_label' => $this->text($orientationKey),
            'sources_label' => $this->text($sourcesKey),
        ];
    }

    private function text(?string $key): ?string
    {
        // Nunca null si hay clave: así se cumple el invariante aunque falte el texto.
        return $key === null ? null : (string) config("ai.messages.labels.{$key}");
    }
}
