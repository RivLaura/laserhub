<?php

namespace App\Services\Ai;

/**
 * Arma el aviso de evidencia que acompaña cada respuesta (SCRUM-166). Lo arma Laravel a
 * partir de la clasificación de EvidenceStatus (RF19, RNF09): el modelo nunca escribe ni
 * modifica estos textos, y la insuficiencia se informa de forma explícita, sin presentarla
 * como certeza técnica. Los textos están en config('ai.messages').
 *
 * Mapeo:
 * - community → messages.community;
 * - partial → messages.partial_{primary_reason} (work, technology, generic_material,
 *   unspecified_material);
 * - insufficient con evidence = none → messages.no_experiences;
 * - insufficient con evidence = insufficient → messages.insufficient.
 * Ante una clasificación desconocida se usa messages.insufficient: nunca se afirma más
 * respaldo del que hay. messages.ai_unavailable no se usa acá: es solo para fallas de
 * infraestructura (SCRUM-174/194).
 *
 * Marcadores: :material (materiales pedidos), :found (materiales de las experiencias, o el
 * tipo de trabajo encontrado en partial_work), :requested (tipo de trabajo pedido),
 * :technology y :generic. Las listas se unen en español ("corcho, tela y papel") y en
 * minúscula, salvo las siglas (MDF, CO2, UV). Si falta un dato se usa un texto neutro, así
 * nunca queda un marcador sin reemplazar.
 *
 * @phpstan-import-type Classification from EvidenceStatus
 */
class EvidenceNotice
{
    /**
     * @param  Classification  $classification
     */
    public function notice(array $classification): string
    {
        $key = $this->messageKey($classification);
        $alternative = $classification['details']['covered_alternative'] ?? null;

        if ($key === 'community' && $alternative !== null) {
            return strtr($this->message('community_alternative'), [':alternative' => $alternative]);
        }

        return strtr($this->message($key), $this->replacements($classification, $key === 'partial_work'));
    }

    /**
     * Valores de los marcadores (:material, :found, :requested, :technology, :generic) para
     * una clasificación. También los usa RagService para las instrucciones parciales.
     * Con $foundIsWork, :found es el tipo de trabajo encontrado en lugar de los materiales.
     *
     * @param  Classification  $classification
     * @return array<string, string>
     */
    public function replacements(array $classification, bool $foundIsWork = false): array
    {
        $details = $classification['details'];
        $requestedMaterials = $this->splitList($details['material']);

        return [
            ':material' => $this->naturalList($requestedMaterials, 'este material'),
            ':found' => $foundIsWork
                ? $this->naturalList($this->splitList($details['work_found']), 'otro tipo de trabajo')
                : $this->naturalList($details['materials_found'], 'otro material'),
            ':requested' => $this->naturalList($this->splitList($details['work_requested']), 'ese tipo de trabajo'),
            ':technology' => $this->naturalList($this->splitList($details['technology']), 'la tecnología indicada'),
            ':generic' => $this->naturalList($requestedMaterials, 'el material'),
        ];
    }

    /**
     * @param  Classification  $classification
     */
    private function messageKey(array $classification): string
    {
        return match ($classification['status']) {
            EvidenceStatus::COMMUNITY => 'community',
            EvidenceStatus::PARTIAL => $classification['primary_reason'] !== null
                && $this->hasMessage('partial_'.$classification['primary_reason'])
                    ? 'partial_'.$classification['primary_reason']
                    : 'insufficient',
            EvidenceStatus::INSUFFICIENT => $classification['evidence'] === EvidenceStatus::EVIDENCE_NONE
                ? 'no_experiences'
                : 'insufficient',
            default => 'insufficient',
        };
    }

    private function message(string $key): string
    {
        $message = config("ai.messages.{$key}");

        return is_string($message) && $message !== '' ? $message : (string) config('ai.messages.insufficient');
    }

    private function hasMessage(string $key): bool
    {
        $message = config("ai.messages.{$key}");

        return is_string($message) && $message !== '';
    }

    /**
     * "Grabado, Marcado" → ['Grabado', 'Marcado']. Solo para valores simples (materiales del
     * catálogo y tipos de trabajo), no para etiquetas con detalles entre paréntesis.
     *
     * @return list<string>
     */
    private function splitList(?string $value): array
    {
        if ($this->nonEmpty($value) === null) {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', (string) $value)), fn (string $item): bool => $item !== ''));
    }

    /**
     * "corcho", "corcho y tela", "corcho, tela y papel"; en minúscula salvo las siglas.
     *
     * @param  list<string>  $items
     */
    private function naturalList(array $items, string $fallback): string
    {
        $items = array_values(array_unique(array_filter(array_map(
            fn (string $item): string => $this->lowercase(trim($item)),
            $items,
        ), fn (string $item): bool => $item !== '')));

        if ($items === []) {
            return $fallback;
        }

        $last = array_pop($items);

        return $items === [] ? $last : implode(', ', $items).' y '.$last;
    }

    /**
     * Pasa a minúscula cada palabra, salvo las siglas escritas en mayúscula (MDF, CO2, UV, AISI).
     */
    private function lowercase(string $text): string
    {
        return (string) preg_replace_callback(
            '/[\p{L}\p{N}]+/u',
            fn (array $word): string => preg_match('/^(?=.*\p{Lu})[\p{Lu}\p{N}]{2,}$/u', $word[0]) === 1
                ? $word[0]
                : mb_strtolower($word[0]),
            $text,
        );
    }

    private function nonEmpty(?string $value): ?string
    {
        $value = $value !== null ? trim($value) : null;

        return $value === '' ? null : $value;
    }
}
