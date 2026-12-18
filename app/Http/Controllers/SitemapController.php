<?php

namespace App\Http\Controllers;

use App\Models\Experience;
use App\Services\Ai\Knowledge\PublishableExperiences;
use Illuminate\Http\Response;

/**
 * Sitemap para buscadores (v1.1): la portada, el catálogo y cada experiencia publicable.
 * Usa PublishableExperiences, la misma regla que el catálogo y el asistente, así que nunca
 * lista pendientes, rechazadas, eliminadas ni versiones sin aprobar.
 */
class SitemapController extends Controller
{
    /** Límite del protocolo de sitemaps por archivo. */
    private const MAX_URLS = 50_000;

    public function __invoke(PublishableExperiences $publishableExperiences): Response
    {
        $experiences = $publishableExperiences->query()
            ->withOnly([])
            ->orderByDesc('experiences.updated_at')
            ->orderByDesc('experiences.id')
            ->limit(self::MAX_URLS - 2)
            ->get(['experiences.id', 'experiences.updated_at']);

        $urls = [
            ['loc' => route('home'), 'lastmod' => null],
            ['loc' => route('community.experiences.index'), 'lastmod' => $experiences->first()?->updated_at],
            ...$experiences->map(fn (Experience $experience): array => [
                'loc' => route('community.experiences.show', $experience->id),
                'lastmod' => $experience->updated_at,
            ]),
        ];

        return response()
            ->view('sitemap', ['urls' => $urls])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
