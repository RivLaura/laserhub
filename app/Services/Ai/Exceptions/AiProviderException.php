<?php

namespace App\Services\Ai\Exceptions;

use RuntimeException;

/**
 * Falla de un proveedor de IA (sin conexión, error HTTP, respuesta inválida, etc.).
 *
 * Los mensajes se registran en los logs: nunca deben incluir prompts, contexto
 * de experiencias, claves de API ni URLs con credenciales.
 */
class AiProviderException extends RuntimeException {}
