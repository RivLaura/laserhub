<?php

namespace App\Services\Ai\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Falla de un proveedor de IA, clasificada por motivo (SCRUM-174).
 *
 * Los mensajes se registran en los logs: nunca deben incluir prompts, contexto
 * de experiencias, claves de API, URLs ni el cuerpo de la respuesta. Por eso se
 * construyen siempre con textos fijos desde los constructores con nombre.
 */
class AiProviderException extends RuntimeException
{
    /** Sin conexión con el servidor (conexión rechazada, DNS, red caída). */
    public const CONNECTION = 'connection';

    /** El servidor no respondió dentro del tiempo de espera. */
    public const TIMEOUT = 'timeout';

    /** Clave inválida o sin permisos (HTTP 401/403). */
    public const AUTH = 'auth';

    /** Límite de uso alcanzado (HTTP 429). */
    public const RATE_LIMIT = 'rate_limit';

    /** Cualquier otro error HTTP. */
    public const HTTP = 'http';

    /** Respuesta vacía, sin texto o con un formato inesperado. */
    public const INVALID_RESPONSE = 'invalid_response';

    /** Falta configuración (por ejemplo, la clave de Gemini). */
    public const NOT_CONFIGURED = 'not_configured';

    /** Error no previsto. */
    public const UNEXPECTED = 'unexpected';

    public function __construct(
        string $message = '',
        public readonly string $reason = self::UNEXPECTED,
        public readonly ?int $status = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function connection(string $provider, ?Throwable $previous = null): self
    {
        return new self(self::connectionMessage($provider), self::CONNECTION, previous: $previous);
    }

    /**
     * Mismo mensaje que connection(): solo cambia el motivo, así el texto que ya
     * conocen el usuario y los tests no depende de cómo falló la red.
     */
    public static function timeout(string $provider, ?Throwable $previous = null): self
    {
        return new self(self::connectionMessage($provider), self::TIMEOUT, previous: $previous);
    }

    /**
     * Distingue un tiempo de espera agotado (cURL error 28) de una conexión fallida.
     * El mensaje original (que contiene la URL) solo se inspecciona, nunca se copia.
     */
    public static function fromConnectionFailure(string $provider, Throwable $previous): self
    {
        $detail = $previous->getMessage();

        return preg_match('/cURL error 28\b/i', $detail) === 1 || stripos($detail, 'timed out') !== false
            ? self::timeout($provider, $previous)
            : self::connection($provider, $previous);
    }

    public static function auth(string $provider, int $status = 401): self
    {
        return new self("{$provider} rechazó la autenticación (clave inválida o sin permisos).", self::AUTH, $status);
    }

    public static function rateLimit(string $provider, int $status = 429): self
    {
        return new self("{$provider} alcanzó el límite de uso. Intentá más tarde.", self::RATE_LIMIT, $status);
    }

    public static function http(string $provider, int $status): self
    {
        return new self("{$provider} respondió HTTP {$status}.", self::HTTP, $status);
    }

    /**
     * @param  string  $detail  Texto fijo (por ejemplo, "devolvió una respuesta vacía."), nunca datos de la respuesta.
     */
    public static function invalidResponse(string $provider, string $detail): self
    {
        return new self("{$provider} {$detail}", self::INVALID_RESPONSE);
    }

    /**
     * @param  string  $what  Qué falta configurar (por ejemplo, "la clave").
     */
    public static function notConfigured(string $provider, string $what = 'la configuración'): self
    {
        return new self("Falta configurar {$what} de {$provider}.", self::NOT_CONFIGURED);
    }

    public static function unexpected(string $provider, ?Throwable $previous = null): self
    {
        return new self("Error inesperado al comunicarse con {$provider}.", self::UNEXPECTED, previous: $previous);
    }

    /**
     * Fallas que pueden resolverse solas al reintentar más tarde. Una falla de
     * autenticación o de configuración no se arregla esperando.
     */
    public function retryable(): bool
    {
        return match ($this->reason) {
            self::CONNECTION, self::TIMEOUT, self::RATE_LIMIT => true,
            self::HTTP => $this->status !== null && $this->status >= 500,
            default => false,
        };
    }

    private static function connectionMessage(string $provider): string
    {
        return "No se pudo conectar con {$provider} (sin conexión o tiempo de espera agotado).";
    }
}
