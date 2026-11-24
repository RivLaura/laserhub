<?php

namespace App\Services\Ai\Knowledge;

use App\Models\Experience;
use App\Models\ExperienceRevision;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * LA definición única de "experiencia publicable" (SCRUM-159): lo único que el asistente
 * puede usar como conocimiento de la comunidad.
 *
 * Replica la regla del dominio para un usuario común (ni autor ni administrador):
 * - ExperiencePolicy::view(): la experiencia no está eliminada (SoftDeletes);
 * - ExperienceRevisionPolicy::view(): la experiencia está approved, la revisión es la
 *   vigente (isLatestRevision(): la de mayor version_number, igual que
 *   Experience::latestRevision()) y tiene una moderación con decision = approved.
 *
 * Así quedan afuera las pendientes, los borradores, las rechazadas, las eliminadas y las
 * aprobadas que se modificaron y tienen una revisión nueva sin aprobar.
 *
 * El listado público del Sprint 3 (SCRUM-214) debería reutilizar query() para que el
 * listado y el asistente muestren exactamente lo mismo. Si la regla del dominio cambia,
 * se cambia acá, y solo acá.
 */
class PublishableExperiences
{
    /**
     * Experiencias publicables con su revisión vigente aprobada ya precargada
     * (con las relaciones de RevisionTechnicalText::eagerLoads() y sus moderaciones).
     *
     * @return Builder<Experience>
     */
    public function query(): Builder
    {
        // El scope de SoftDeletes ya excluye las eliminadas.
        return Experience::query()
            ->where('status', Experience::STATUS_APPROVED)
            ->whereHas('latestRevision', fn (Builder $revision) => $revision->whereHas(
                'moderations',
                fn (Builder $moderation) => $moderation->where('decision', Experience::STATUS_APPROVED),
            ))
            // También las moderaciones, para que revisionFor() no consulte una por experiencia.
            ->with(['latestRevision' => fn (Relation $revision) => $revision->with([...RevisionTechnicalText::eagerLoads(), 'moderations'])]);
    }

    /**
     * La revisión vigente si la experiencia es publicable; null si no lo es.
     */
    public function revisionFor(Experience $experience): ?ExperienceRevision
    {
        if ($experience->trashed() || $experience->status !== Experience::STATUS_APPROVED) {
            return null;
        }

        $revision = $experience->latestRevision;

        if ($revision === null) {
            return null;
        }

        $approved = $revision->relationLoaded('moderations')
            ? $revision->moderations->contains('decision', Experience::STATUS_APPROVED)
            : $revision->moderations()->where('decision', Experience::STATUS_APPROVED)->exists();

        return $approved ? $revision : null;
    }

    public function isPublishable(Experience $experience): bool
    {
        return $this->revisionFor($experience) !== null;
    }
}
