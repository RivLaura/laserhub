<?php

namespace App\Services\Ai;

/**
 * Enmascara datos personales reconocibles mediante patrones locales. Las señales
 * explícitas de identidad permiten tratar nombres y domicilios con mayor precisión.
 * Nombres aislados, formatos no previstos e identificadores indirectos pueden permanecer.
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

    public const NAME = '[nombre omitido]';

    public const ADDRESS = '[dirección omitida]';

    public const OMITTED = '[contenido omitido]';

    private const REDACTIONS = [
        self::LINK, self::EMAIL, self::HANDLE, self::NUMBER, self::NAME, self::ADDRESS, self::OMITTED,
    ];

    /** Unidades técnicas: un número seguido de una de ellas es un parámetro, no un dato personal. */
    private const UNITS = 'mm\/s|mm\/min|mm|cm|µm|um|nm|m|kHz|MHz|Hz|kW|mW|W|DPI|PPI|LPI|ns|µs|us|ms|s|min|kg|g|mJ|J|V|A|px|pasadas?';

    public function clean(string $text): string
    {
        if (preg_match('//u', $text) !== 1) {
            return self::OMITTED;
        }

        $patterns = [
            '/&(?:\#0*64|\#x0*40|commat);/i' => '@',
            '/(?:\bhttps?:\/\/|(?<![\p{L}\p{N}.@])www\.)[^\s<>"\']+?(?=[.,;:!?)\]]*(?:\s|$))/iu' => self::LINK,
            '/[\p{L}\p{N}._%+-]+@[\p{L}\p{N}.-]+\.\p{L}{2,}/u' => self::EMAIL,
            '/(?<![\p{L}\p{N}._%+@-])@[A-Za-z0-9_](?:[A-Za-z0-9_.]*[A-Za-z0-9_])?/u' => self::HANDLE,
            '/(\b(?:mi nombre es|nombre completo\h*:|titular\h*:|responsable de contacto\h*:)\h+)(?-i:\p{Lu}[\p{L}\p{M}’\x{27}-]*(?:\h+(?:(?:de|del|la)\h+)?\p{Lu}[\p{L}\p{M}’\x{27}-]*){1,3})/iu' => '${1}'.self::NAME,
            '/(\b(?:domicilio|direcci[oó]n postal)\h*(?::|\bes\b)\h*)(?:[\p{L}\p{M}.\x{27}’\h-]+)\h+[0-9]{1,6}(?:\h*(?:,\h*)?(?:piso|depto\.?|departamento)\h+[\p{L}\p{N}]+)*/iu' => '${1}'.self::ADDRESS,
            '/(\bpasaporte\h*:?\h+)(?=[A-Z0-9-]{5,20}\b)(?=[A-Z0-9-]*[0-9])[A-Z0-9-]+\b/iu' => '${1}'.self::NUMBER,
            '/(\b(?:tel[eé]fono|celular|whatsapp|dni|cuil|cuit)\h*:?\h+)(?:\+?\(?[0-9](?:[ ().-]*[0-9]){5,})(?!\d)/iu' => '${1}'.self::NUMBER,
            '/(?<![\p{L}\p{N}.,+])(?:\+?\(?\d(?:[\h.()-]{0,2}\d){7,}|\d\.\d{3}\.\d{3})'.$this->notTechnical().'/u' => self::NUMBER,
        ];

        for ($pass = 0; $pass < 3; $pass++) {
            $initial = $text;
            foreach ($patterns as $pattern => $replacement) {
                $text = preg_replace($pattern, $replacement, $text);

                if ($text === null) {
                    return self::OMITTED;
                }
            }

            if ($text === $initial) {
                return $text;
            }
        }

        return self::OMITTED;
    }

    public function cleanEvidenceField(string $value): ?string
    {
        $clean = $this->clean($value);
        $remaining = str_replace(self::REDACTIONS, '', $clean);

        return preg_match('/[\p{L}\p{N}]/u', $remaining) === 1 ? $clean : null;
    }

    public function hasRedactions(string $value): bool
    {
        return array_any(self::REDACTIONS, fn (string $marker): bool => str_contains($value, $marker));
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
