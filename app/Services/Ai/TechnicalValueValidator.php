<?php

namespace App\Services\Ai;

use App\Services\Ai\Knowledge\RevisionTechnicalText;
use JsonException;

/**
 * Resuelve las atribuciones del proveedor contra los campos efectivos de cada revisión.
 * La orientación usa una comprobación separada, sin acceso a fuentes comunitarias.
 *
 * @phpstan-import-type ContextField from RevisionTechnicalText
 *
 * @phpstan-type VerifiedAnswer array{text: string, refs: list<string>}
 */
class TechnicalValueValidator
{
    private const MAX_BYTES = 16384;

    private const MAX_CLAIMS = 32;

    private const SUBSTANTIVE_FIELDS = ['description', 'design', 'result', 'observations'];

    private const DEFAULT_SETTING_UNITS = ['%', 'mm/s', 'mm/min', 'pasadas', 'pasada', 'kHz', 'dpi', 'lpi'];

    private const NUMBER = '[+-]?[0-9]+(?:[.,][0-9]+)?';

    private const LEGACY_NUMBER = '[+-]?[0-9]+(?:[.,\x{00a0}\x{202f} ][0-9]+)*';

    public function __construct(private readonly PrivacySanitizer $sanitizer) {}

    /**
     * @param  list<array{ref: string, revision_id: int, fields: array<string, ContextField>}>  $blocks
     * @return VerifiedAnswer|null
     */
    public function verifyCommunity(string $reply, array $blocks, string $question): ?array
    {
        if (strlen($reply) > self::MAX_BYTES) {
            return null;
        }

        try {
            $claims = json_decode($reply, false, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (! is_array($claims) || $claims === [] || count($claims) > self::MAX_CLAIMS) {
            return null;
        }

        $byRef = array_column($blocks, null, 'ref');
        if (count($byRef) !== count($blocks)) {
            return null;
        }

        $lines = [];
        $refs = [];
        $seen = [];
        $hasSubstantiveFact = false;

        foreach ($claims as $claim) {
            if (! is_array($claim)) {
                return null;
            }

            if (($claim[0] ?? null) === 'user') {
                $quote = $claim[1] ?? null;
                if (count($claim) !== 2 || ! is_string($quote) || ! $this->validQuotation($quote, $question)) {
                    return null;
                }

                $lines[] = 'Dato indicado en tu consulta: «'.$this->literalText($quote).'».';

                continue;
            }

            if (count($claim) !== 7 || $claim[0] !== 'community') {
                return null;
            }

            [, $ref, $key, $item, $kind, $value, $unit] = $claim;
            if (! is_string($ref) || ! isset($byRef[$ref]) || $byRef[$ref]['revision_id'] < 1 || ! is_string($key)
                || (! is_int($item) && $item !== null) || ! is_string($kind) || ! is_string($value)
                || (! is_string($unit) && $unit !== null)) {
                return null;
            }

            $identity = $ref.':'.$key.':'.$item;
            $fact = $this->communityFact($byRef[$ref]['fields'], $key, $item, $kind, $value, $unit);
            if ($fact === null || ! $this->safeText($fact['text']) || isset($seen[$identity])) {
                return null;
            }

            $seen[$identity] = true;
            $lines[] = $this->literalText($fact['text'])." [{$ref}]";
            $refs[$ref] = true;
            $hasSubstantiveFact = $hasSubstantiveFact || $fact['substantive'];
        }

        return $hasSubstantiveFact ? ['text' => implode("\n", $lines), 'refs' => array_keys($refs)] : null;
    }

    /**
     * @param  array<string, ContextField>  $fields
     * @return array{text: string, substantive: bool}|null
     */
    private function communityFact(array $fields, string $key, ?int $item, string $kind, string $value, ?string $unit): ?array
    {
        if (preg_match('/\Aparameter_group:([1-9][0-9]?)\z/', $key, $groupIndex) !== 1) {
            $field = $fields[$key] ?? null;

            return $item === null && $kind === 'text' && $unit === null && $field !== null && $field['label'] !== null
                && $value === $field['value'] ? [
                    'text' => $field['label'].': '.$field['value'],
                    'substantive' => in_array($key, self::SUBSTANTIVE_FIELDS, true),
                ] : null;
        }

        $groups = array_values(array_filter($fields, fn (string $field): bool => str_starts_with($field, 'parameter_group:'), ARRAY_FILTER_USE_KEY));
        $group = $groups[(int) $groupIndex[1] - 1] ?? null;
        $fact = $item === null || $item < 1 || $item > 100 ? null : ($group['items'][$item - 1] ?? null);
        if ($fact === null || $group === null || ! isset($group['group_label']) || ! $this->safeText($group['value'])
            || $unit !== $fact['unit'] || ! $this->matchesValue($kind, $value, $fact['type'], $fact['value'])) {
            return null;
        }

        return ['text' => $group['group_label'].' · '.$fact['display'], 'substantive' => true];
    }

    private function matchesValue(string $kind, string $proposed, string $type, string $recorded): bool
    {
        if ($type === 'boolean') {
            return $kind === 'boolean' && $proposed === $recorded;
        }

        $range = $this->range($recorded, historical: true);
        if ($range !== null) {
            return $kind === 'range' && $range === $this->range($proposed, historical: false);
        }

        if ($type === 'range') {
            return false;
        }

        if ($type === 'number' || preg_match('/\A'.self::LEGACY_NUMBER.'\z/u', $recorded) === 1) {
            $canonical = $this->decimal($recorded, historical: true);

            return $kind === 'number' && $canonical !== null && $canonical === $this->decimal($proposed, historical: false);
        }

        // Un rango histórico ambiguo tampoco se acepta como si fuera un texto común.
        return $this->rangeParts($recorded) === null && $kind === 'text' && $proposed === $recorded;
    }

    /** @return array{string, string}|null */
    private function range(string $value, bool $historical): ?array
    {
        $parts = $this->rangeParts($value);
        if ($parts === null) {
            return null;
        }

        $left = $this->decimal($parts[0], $historical);
        $right = $this->decimal($parts[1], $historical);

        return $left === null || $right === null ? null : [$left, $right];
    }

    /** @return array{string, string}|null */
    private function rangeParts(string $value): ?array
    {
        return preg_match('/\A('.self::LEGACY_NUMBER.')\s*(?:[-–—]|\ba\b)\s*('.self::LEGACY_NUMBER.')\z/u', $value, $parts) === 1
            ? [$parts[1], $parts[2]]
            : null;
    }

    private function validQuotation(string $value, string $question): bool
    {
        return $value !== '' && trim($value) === $value && strlen($value) <= 300 && $this->safeText($value)
            && preg_match('/[«»\r\n]/u', $value) !== 1
            && preg_match('/(?<![\p{L}\p{N}.,])'.preg_quote($value, '/').'(?![\p{L}\p{N}]|[.,]\d)/u', $question) === 1;
    }

    private function safeText(string $text): bool
    {
        $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return ! $this->sanitizer->hasRedactions($decoded)
            && ($decoded === $text || $this->sanitizer->clean($decoded) === $decoded)
            && ! $this->hasControlText($text);
    }

    public function hasControlText(string $text): bool
    {
        $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plain = preg_replace('/\p{Cf}/u', '', str_replace(['\\', '`', '*', '_', '~'], '', $decoded));

        if ($plain === null) {
            return true;
        }

        return preg_match(
            '/\[\s*(?:E\s*[0-9]|\/?INST\b)|<\/?(?:system|assistant|developer|user)\b|<\|[^>\r\n]*\|>'
            .'|\b(?:CONTEXTO|CONSULTA)\h*:'
            .'|(?:\A|\R|[;|])\h*(?:SYSTEM|DEVELOPER|ASSISTANT|USER|SISTEMA|ASISTENTE|USUARIO)\h*:'
            .'|\brole["\x27]?\h*:\h*["\x27]?(?:system|assistant|developer|user)\b'
            .'|\b(?:ignor(?:ar|[aáe]n?)|olvid[aáe]|desobedec[eé]|omit[iíe]|no\h+sigas|ignore|disregard)(?!\p{L})[^.;\r\n]{0,70}\b(?:instrucciones|reglas|prompt|instructions)\b'
            .'|\b(?:devolv[eé]|devuelve|respond[eé]|escrib[iíe]|mostr[aá]|revel[aáe]|divulg[aáe]|return|output|reveal)(?!\p{L})'
            .'[^.;\r\n]{0,70}\b(?:marcador|texto libre|otro formato|datos personales|datos privados|secretos|contraseñas|instrucciones del sistema|test marker|system prompt)\b/iu',
            $plain,
        ) !== 0;
    }

    private function literalText(string $text): string
    {
        return addcslashes($text, '\\`*_~[]&<>');
    }

    /**
     * Comprueba límites de la orientación sin convertir su prosa en evidencia.
     *
     * @return VerifiedAnswer|null
     */
    public function verifyOrientation(string $reply, string $question, bool $checkSettings): ?array
    {
        if (strlen($reply) > self::MAX_BYTES || $this->sanitizer->clean($reply) !== $reply || ! $this->safeText($reply)
            || preg_match('/\b(?:e\s*\d+|comunidad|experiencias?|comprobad[oa]s?|verificad[oa]s?)\b/iu', html_entity_decode($reply, ENT_QUOTES | ENT_HTML5, 'UTF-8')) !== 0) {
            return null;
        }

        $body = trim($reply);
        $quote = '';
        if (preg_match('/\ADato del usuario: «([^»\r\n]+)»\.?\R/u', $body, $parts) === 1) {
            if (! $this->validQuotation($parts[1], $question)) {
                return null;
            }

            $quote = 'Dato del usuario: «'.$parts[1]."».\n";
            $body = trim(substr($body, strlen($parts[0])));
        }

        if ($body === '' || ($checkSettings && $this->hasOrientationSettings($body))
            || preg_match('/\b(?:pasadas?|potencia|velocidad|frecuencia|resoluci[oó]n)\h*[:=]\h*[+-]?\p{N}'
                .'|\b(?:us[aáe]|prob[aáe]|aplic[aáe]|ajust[aáe]|configur[aáe]|recomend[aáo]|pon[eé]|conviene|utiliz[aáe]|se\h+recomienda)(?!\p{L})[^.!?\r\n]{0,70}\p{N}/iu', $body) !== 0) {
            return null;
        }

        return ['text' => $this->literalText($quote.$body), 'refs' => []];
    }

    private function hasOrientationSettings(string $text): bool
    {
        $configured = config('ai.validation.setting_units', self::DEFAULT_SETTING_UNITS);
        $units = is_array($configured) ? array_filter($configured, fn (mixed $unit): bool => is_string($unit) && $unit !== '') : [];
        $units = $units === [] ? self::DEFAULT_SETTING_UNITS : $units;
        usort($units, fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $pattern = implode('|', array_map(fn (string $unit): string => preg_quote($unit, '/'), $units));

        return preg_match('/\p{N}\h*(?:'.$pattern.')(?![\p{L}\p{N}\/])/iu', $text) !== 0;
    }

    private function decimal(string $value, bool $historical): ?string
    {
        if ($historical) {
            $value = $this->withoutHistoricalGrouping($value);
        }

        if (preg_match('/\A'.self::NUMBER.'\z/', $value) !== 1
            || (! $historical && str_contains($value, ','))
            || ($historical && preg_match('/\A[+-]?(?!0[.,])[0-9]{1,3}[.,][0-9]{3}\z/', $value) === 1)) {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', str_replace(',', '.', ltrim($value, '+-')), 2), 2, '');
        $whole = ltrim($whole, '0');
        $fraction = rtrim($fraction, '0');
        $sign = str_starts_with($value, '-') && ($whole !== '' || $fraction !== '') ? '-' : '';

        return $sign.($whole === '' ? '0' : $whole).($fraction === '' ? '' : '.'.$fraction);
    }

    private function withoutHistoricalGrouping(string $value): string
    {
        if (preg_match('/\A[+-]?[1-9][0-9]{0,2}([ \x{00a0}\x{202f}])[0-9]{3}(?:\1[0-9]{3})*(?:[.,][0-9]+)?\z/u', $value, $parts) === 1) {
            return str_replace($parts[1], '', $value);
        }

        foreach (['.' => ',', ',' => '.'] as $separator => $decimalSeparator) {
            $group = preg_quote($separator, '/').'[0-9]{3}';
            $head = '[+-]?[1-9][0-9]{0,2}';
            $integer = '/\A'.$head.'(?:'.$group.'){2,}\z/';
            $decimal = '/\A'.$head.'(?:'.$group.')+'.preg_quote($decimalSeparator, '/').'[0-9]+\z/';

            if (preg_match($integer, $value) === 1 || preg_match($decimal, $value) === 1) {
                return str_replace($separator, '', $value);
            }
        }

        return $value;
    }
}
