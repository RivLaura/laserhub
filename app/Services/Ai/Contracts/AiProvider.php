<?php

namespace App\Services\Ai\Contracts;

use App\Services\Ai\Exceptions\AiProviderException;

/**
 * Contrato común de los proveedores de IA. La lógica del asistente depende solo de
 * esta interfaz, de modo que Ollama y Gemini son intercambiables por configuración.
 */
interface AiProvider
{
    /** Nombre del proveedor tal como figura en config/ai.php (por ejemplo, "ollama"). */
    public function name(): string;

    /** Indica si tiene lo necesario para operar (por ejemplo, la clave de API). */
    public function isConfigured(): bool;

    /** Modelo de embeddings, para la columna "model" de experience_embeddings. */
    public function embeddingModel(): string;

    /**
     * Identifica el espacio vectorial (proveedor + modelo + dimensiones):
     * vectores de modelos distintos no se comparan entre sí.
     */
    public function embeddingKey(): string;

    /** Similitud coseno mínima para considerar relevante una experiencia con este modelo. */
    public function similarityThreshold(): float;

    /**
     * Vector de una consulta del usuario.
     *
     * @return array<int, float>
     *
     * @throws AiProviderException
     */
    public function embedQuery(string $text): array;

    /**
     * Vector de un documento a indexar (texto técnico de una revisión).
     *
     * @return array<int, float>
     *
     * @throws AiProviderException
     */
    public function embedDocument(string $text, ?string $title = null): array;

    /**
     * Respuesta del modelo de chat.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     *
     * @throws AiProviderException
     */
    public function chat(string $system, array $messages): string;

    /**
     * Estado del proveedor, para diagnóstico.
     *
     * @return array{reachable: bool, detail: string}
     */
    public function health(): array;
}
