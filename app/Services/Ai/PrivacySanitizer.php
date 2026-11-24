<?php

namespace App\Services\Ai;

/**
 * Quita datos personales evidentes del texto libre antes de enviarlo a un proveedor de IA
 * (SCRUM-173). Es una red de seguridad: además, el contexto técnico de una revisión nunca
 * incluye datos del autor (SCRUM-161). AiManager lo aplica a todo lo que sale hacia
 * cualquier proveedor, Gemini u Ollama (RNF10).
 *
 * Reemplazos, en este orden (los enlaces van primero para que un correo dentro de una URL
 * no la parta en dos):
 * 1. Enlaces http(s):// o www. → [enlace omitido]. La puntuación final (punto, coma,
 *    paréntesis) queda fuera del enlace.
 * 2. Correos → [correo omitido].
 * 3. Usuarios de redes (@mitaller_laser) que no son parte de un correo → [usuario omitido].
 * 4. Teléfonos y documentos → [número omitido]:
 *    - 8 o más dígitos seguidos o separados por un espacio, guion o punto, con + opcional
 *      (+54 9 11 1234-5678, 11 4567 8901, 20-12345678-9, 12.345.678, 12345678);
 *    - DNI con puntos de 7 dígitos (1.234.567).
 *    No se enmascara un número pegado a una letra o a un decimal, ni uno seguido de una
 *    unidad técnica (mm, mm/s, kHz, W, DPI, nm, µm, %, °, x, etc.).
 *
 * Así no cambian los valores técnicos: 70 %, 1200 mm/s, 1.200 mm/s, 30 kHz, 0,05 mm,
 * 1064 nm, 300 DPI, acero 304, 45°, 100 x 50 mm, 2026 o la versión 1.1.4, que tienen
 * menos de 8 dígitos o van seguidos de una unidad.
 */
class PrivacySanitizer
{
    public const EMAIL = '[correo omitido]';

    public const LINK = '[enlace omitido]';

    public const HANDLE = '[usuario omitido]';

    public const NUMBER = '[número omitido]';

    /** Unidades técnicas: un número seguido de una de ellas es un parámetro, no un dato personal. */
    private const UNITS = 'mm\/s|mm\/min|mm|cm|µm|um|nm|m|kHz|MHz|Hz|kW|mW|W|DPI|PPI|LPI|ns|µs|us|ms|s|min|kg|g|mJ|J|V|A|px|pasadas?';

    public function clean(string $text): string
    {
        if ($text === '') {
            return $text;
        }

        $patterns = [
            '/(?:\bhttps?:\/\/|(?<![\p{L}\p{N}.@])www\.)[^\s<>"\']+?(?=[.,;:!?)\]]*(?:\s|$))/iu' => self::LINK,
            '/[\p{L}\p{N}._%+-]+@[\p{L}\p{N}.-]+\.\p{L}{2,}/u' => self::EMAIL,
            '/(?<![\p{L}\p{N}._%+@-])@[A-Za-z0-9_](?:[A-Za-z0-9_.]*[A-Za-z0-9_])?/u' => self::HANDLE,
            '/(?<![\p{L}\p{N}.,+])(?:\+?\d(?:[ .-]?\d){7,}|\d\.\d{3}\.\d{3})'.$this->notTechnical().'/u' => self::NUMBER,
        ];

        foreach ($patterns as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }

        return $text;
    }

    /**
     * Lo que no puede seguir a un número para enmascararlo: otro dígito o letra, un decimal,
     * ni (con un espacio opcional) %, °, x o una unidad técnica.
     */
    private function notTechnical(): string
    {
        return '(?![\p{L}\p{N}]|[.,]\d|\s?(?:%|°|[x×](?!\p{L})|(?:'.self::UNITS.')(?![\p{L}])))';
    }
}
