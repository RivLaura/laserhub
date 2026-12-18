<?php

use App\Actions\Moderations\ApproveExperienceRevision;
use App\Actions\Moderations\GetModerationRevisionDetail;
use App\Actions\Moderations\RejectExperienceRevision;
use App\Models\Experience;
use App\Models\Moderation;
use App\Models\User;
use App\Validators\ModerationDecisionValidator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

new class extends Component
{
    #[Locked]
    public int $experienceId;

    #[Locked]
    public int $revisionId;

    /** @var array{observation?: string|null} */
    public array $approval = ['observation' => null];

    /** @var array{reason?: string|null, observation?: string|null} */
    public array $rejection = ['reason' => null, 'observation' => null];

    private bool $hydrated = false;

    public function boot(): void
    {
        Gate::authorize('viewModerationQueue', Experience::class);
    }

    public function mount(string $experience, string $revision): void
    {
        $experienceId = filter_var(ltrim($experience, '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $revisionId = filter_var(ltrim($revision, '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($experienceId === false || $revisionId === false, 404);

        $this->experienceId = $experienceId;
        $this->revisionId = $revisionId;
    }

    public function hydrate(): void
    {
        $this->hydrated = true;
    }

    public function approve(): void
    {
        $this->decide('approval');
    }

    public function reject(): void
    {
        $this->decide('rejection');
    }

    public function resetApproval(): void
    {
        $this->reset('approval');
        $this->resetValidation('approval.*');
    }

    public function resetRejection(): void
    {
        $this->reset('rejection');
        $this->resetValidation('rejection.*');
    }

    public function render(): View
    {
        try {
            $detail = $this->detail($this->moderator());
        } catch (ModelNotFoundException|NotFoundHttpException $exception) {
            if (! $this->hydrated) {
                throw $exception;
            }

            $this->returnToQueue('unavailable');
            $detail = null;
        }

        return $this->view([
            'detail' => $detail,
            'submittedAt' => $detail === null ? null : Carbon::parse($detail['revision']['submitted_at']),
            'author' => $detail === null ? null : $this->author((int) $detail['experience']['author']['id']),
            'previousRejection' => $detail === null ? null : $this->previousRejection(),
        ])->title($detail['revision']['title'] ?? __('administration.experiences.review.action'));
    }

    private function decide(string $form): void
    {
        $moderator = $this->moderator();

        try {
            $this->detail($moderator);
            $revision = Experience::query()->findOrFail($this->experienceId)
                ->revisions()->findOrFail($this->revisionId);

            $approving = $form === 'approval';
            $rules = $approving ? ModerationDecisionValidator::approvalRules() : ModerationDecisionValidator::rejectionRules();
            $input = $approving ? $this->approval : $this->rejection;
            $input = array_map(static function (mixed $value): mixed {
                $value = is_string($value) ? Str::trim($value) : $value;

                return $value === '' ? null : $value;
            }, $input);

            $this->resetValidation();

            /** @var array{observation?: string|null, reason?: string} $validated */
            $validated = Validator::make(
                [$form => $input],
                Arr::prependKeysWith($rules, $form.'.'),
                attributes: [
                    $form.'.observation' => __('administration.experiences.review.observation_field'),
                    'rejection.reason' => __('administration.experiences.review.reason'),
                ],
            )->validate()[$form] ?? [];

            try {
                if ($approving) {
                    app(ApproveExperienceRevision::class)->execute($moderator, $revision, $validated['observation'] ?? null);
                } else {
                    /** @var string $reason */
                    $reason = $validated['reason'];
                    app(RejectExperienceRevision::class)->execute($moderator, $revision, $reason, $validated['observation'] ?? null);
                }
            } catch (ValidationException $exception) {
                $this->detail($moderator);

                throw ValidationException::withMessages(Arr::prependKeysWith($exception->errors(), $form.'.'));
            }
        } catch (ModelNotFoundException|NotFoundHttpException) {
            $this->returnToQueue('unavailable');

            return;
        }

        $this->reset('approval', 'rejection');
        $this->returnToQueue($approving ? 'approved' : 'rejected');
    }

    /**
     * Nombre completo, iniciales y foto de quien publicó (la foto solo si el moderador puede ver usuarios).
     *
     * @return array{name: string, initials: string, avatar_url: ?string}
     */
    private function author(int $authorId): array
    {
        $author = User::query()->select(['id', 'name', 'last_name', 'avatar_path'])->find($authorId);

        if ($author === null) {
            return ['name' => '', 'initials' => '', 'avatar_url' => null];
        }

        $canSeePhoto = Gate::allows('viewAdminList', User::class) && $author->avatar_path !== null;

        return [
            'name' => trim($author->name.' '.$author->last_name),
            'initials' => mb_strtoupper(mb_substr((string) $author->name, 0, 1).mb_substr((string) $author->last_name, 0, 1)),
            'avatar_url' => $canSeePhoto && $author->avatar_path !== null
                ? route('users.photo', ['user' => $author->id, 'v' => substr(md5($author->avatar_path), 0, 10)])
                : null,
        ];
    }

    /**
     * Último rechazo de una versión anterior: si existe, la revisión actual es una corrección.
     *
     * @return array{reason: ?string, observation: ?string, version_number: int, reviewed_at: ?Carbon}|null
     */
    private function previousRejection(): ?array
    {
        $moderation = Moderation::query()
            ->where('decision', Experience::STATUS_REJECTED)
            ->whereHas('experienceRevision', fn ($query) => $query
                ->where('experience_id', $this->experienceId)
                ->whereKeyNot($this->revisionId))
            ->with('experienceRevision:id,version_number')
            ->orderByDesc('reviewed_at')
            ->orderByDesc('id')
            ->first();

        if ($moderation === null || $moderation->experienceRevision === null) {
            return null;
        }

        $reviewedAt = $moderation->getAttribute('reviewed_at');

        return [
            'reason' => $moderation->reason,
            'observation' => $moderation->observation,
            'version_number' => $moderation->experienceRevision->version_number,
            'reviewed_at' => $reviewedAt instanceof \DateTimeInterface ? Carbon::instance($reviewedAt) : null,
        ];
    }

    private function moderator(): User
    {
        $moderator = auth()->user();
        abort_unless($moderator instanceof User, 403);

        return $moderator;
    }

    /** @return array<string, mixed> */
    private function detail(User $moderator): array
    {
        return app(GetModerationRevisionDetail::class)->execute($moderator, $this->experienceId, $this->revisionId);
    }

    private function returnToQueue(string $notice): void
    {
        session()->flash('moderation-review-notice', __("administration.experiences.review.{$notice}"));
        $this->redirectRoute('administration.experiences.pending', navigate: true);
    }
};
?>

<section class="w-full min-w-0 space-y-6 [overflow-wrap:anywhere]">
    <a
        href="{{ route('administration.experiences.pending') }}"
        wire:navigate
        class="inline-flex min-h-11 items-center gap-2 rounded-sm font-medium text-brand hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:text-brand-300"
    >
        <flux:icon.arrow-left class="size-4" aria-hidden="true" />
        {{ __('administration.experiences.review.back') }}
    </a>

    @if ($detail !== null)
        @php
            $revision = $detail['revision'];
            $thickness = $revision['material_thickness'] ?? null;
            if (is_string($thickness) && str_contains($thickness, '.')) {
                $thickness = rtrim(rtrim($thickness, '0'), '.');
                $thickness = $thickness === '' ? '0' : $thickness;
            }
            $tags = array_values(array_filter([
                trim(($revision['material']['name'] ?? '').(filled($revision['material_variant'] ?? null) ? ' · '.$revision['material_variant'] : '').(filled($thickness) ? ' · '.trim($thickness.' '.($revision['material_thickness_unit'] ?? '')) : ''), ' ·'),
                $revision['work_type']['name'] ?? null,
                $revision['laser_technology']['name'] ?? null,
            ], static fn (mixed $value): bool => filled($value)));
            $optionBase = 'inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-lg border px-3 text-sm font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam dark:focus-visible:outline-beam-200';
        @endphp

        <header class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0 space-y-2">
                <h1 class="font-display text-4xl leading-none font-extrabold tracking-[-0.03em] text-night [font-stretch:75%]! sm:text-5xl dark:text-zinc-100">{{ $revision['title'] }}</h1>

                <div class="flex flex-wrap items-center gap-x-3 gap-y-2 text-sm text-[#475569] dark:text-zinc-400">
                    <span class="inline-flex items-center gap-2 font-semibold text-ink dark:text-zinc-100">
                        @if ($author['avatar_url'] !== null)
                            <img src="{{ $author['avatar_url'] }}" alt="" class="size-7 shrink-0 rounded-full object-cover">
                        @else
                            <span aria-hidden="true" class="grid size-7 shrink-0 place-items-center rounded-full bg-beam-100 text-xs font-bold text-beam-800 dark:bg-beam/25 dark:text-beam-200">{{ $author['initials'] }}</span>
                        @endif
                        <span><span class="sr-only">{{ __('administration.experiences.author') }}: </span>{{ $author['name'] !== '' ? $author['name'] : $detail['experience']['author']['name'] }}</span>
                    </span>
                    <span aria-hidden="true" class="h-4 w-px bg-slate-300 dark:bg-zinc-600"></span>
                    <x-experience-status-badge :status="$detail['experience']['status']" :submitted="true" />
                    <span>{{ __('administration.experiences.review_queue.version_label', ['version' => $revision['version_number']]) }}@if ($previousRejection !== null) · {{ __('administration.experiences.review_queue.correction') }}@endif</span>
                    <span aria-hidden="true" class="h-4 w-px bg-slate-300 dark:bg-zinc-600"></span>
                    <span class="inline-flex items-center gap-1.5 text-amber-800 dark:text-amber-200">
                        <flux:icon.clock class="size-4 shrink-0" aria-hidden="true" />
                        {{ __('administration.experiences.review_queue.submitted_ago', ['ago' => $submittedAt->copy()->locale('es')->diffForHumans()]) }}
                        · <time datetime="{{ $submittedAt->toIso8601String() }}">{{ $submittedAt->copy()->timezone(config('app.display_timezone'))->format('d/m/Y H:i') }}</time>
                    </span>
                </div>

                @if ($tags !== [])
                    <ul role="list" class="flex flex-wrap gap-2" aria-label="{{ __('Resumen de la experiencia') }}">
                        @foreach ($tags as $tag)
                            <li class="rounded-full bg-beam-100 px-3 py-1 text-sm font-semibold text-beam-800 dark:bg-beam/25 dark:text-beam-200">{{ $tag }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>

            @can('viewAdminList', \App\Models\Experience::class)
                <flux:button
                    :href="route('administration.experiences.history', ['experience' => $this->experienceId])"
                    wire:navigate
                    icon="clock"
                    class="min-h-10 w-full shrink-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-beam sm:w-auto dark:focus-visible:outline-beam-200"
                >{{ __('Ver trazabilidad') }}</flux:button>
            @endcan
        </header>

        <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_20rem]">
            {{-- Panel de decisión: fijo a la derecha en pantallas anchas y debajo del detalle en las chicas. --}}
            <aside class="grid gap-4 xl:sticky xl:top-6 xl:order-last" aria-label="{{ __('Decisión de moderación') }}">
                @if ($previousRejection !== null)
                    <section data-previous-rejection class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-950 dark:border-red-800/60 dark:bg-red-950/30 dark:text-red-100" aria-labelledby="previous-rejection-heading">
                        <h2 id="previous-rejection-heading" class="flex items-center gap-2 font-bold">
                            <flux:icon.exclamation-circle class="size-5 shrink-0" aria-hidden="true" />
                            {{ __('Rechazo anterior') }}
                        </h2>
                        <dl class="mt-2 space-y-2">
                            @if (filled($previousRejection['reason']))
                                <div>
                                    <dt class="font-semibold">{{ __('Motivo') }}</dt>
                                    <dd class="whitespace-pre-wrap">{{ $previousRejection['reason'] }}</dd>
                                </div>
                            @endif
                            @if (filled($previousRejection['observation']))
                                <div>
                                    <dt class="font-semibold">{{ __('Observaciones') }}</dt>
                                    <dd class="whitespace-pre-wrap">{{ $previousRejection['observation'] }}</dd>
                                </div>
                            @endif
                        </dl>
                        <p class="mt-2 text-xs text-red-800 dark:text-red-300">
                            {{ __('Versión :version', ['version' => $previousRejection['version_number']]) }}@if ($previousRejection['reviewed_at'] !== null) · {{ $previousRejection['reviewed_at']->copy()->timezone(config('app.display_timezone'))->format('d/m/Y') }}@endif
                        </p>
                    </section>
                @endif

                <section
                    x-data="{ choice: null }"
                    class="rounded-xl border border-beam/40 bg-white p-4 shadow-sm dark:border-beam-200/30 dark:bg-zinc-800"
                    aria-labelledby="moderation-decision-heading"
                    data-decision-panel
                >
                    <h2 id="moderation-decision-heading" class="text-lg font-bold text-ink dark:text-zinc-100">{{ __('Tu decisión') }}</h2>

                    <div class="mt-3 flex gap-2" role="group" aria-label="{{ __('Decisión de moderación') }}">
                        <button
                            type="button"
                            x-on:click="choice = 'approval'; $wire.resetRejection(); $nextTick(() => $refs.approvalObservation?.focus())"
                            x-bind:aria-pressed="(choice === 'approval').toString()"
                            data-decision-option="approval"
                            class="{{ $optionBase }}"
                            x-bind:class="choice === 'approval'
                                ? 'border-emerald-600 bg-emerald-600 text-white dark:border-emerald-500 dark:bg-emerald-600'
                                : 'border-emerald-300 bg-white text-emerald-800 hover:bg-emerald-50 dark:border-emerald-700/70 dark:bg-zinc-800 dark:text-emerald-300 dark:hover:bg-emerald-950/40'"
                        >
                            <flux:icon.check class="size-5" aria-hidden="true" />
                            {{ __('administration.experiences.review.approve') }}
                        </button>
                        <button
                            type="button"
                            x-on:click="choice = 'rejection'; $wire.resetApproval(); $nextTick(() => $refs.rejectionReason?.focus())"
                            x-bind:aria-pressed="(choice === 'rejection').toString()"
                            data-decision-option="rejection"
                            class="{{ $optionBase }}"
                            x-bind:class="choice === 'rejection'
                                ? 'border-red-700 bg-red-700 text-white dark:border-red-600 dark:bg-red-700'
                                : 'border-red-300 bg-white text-red-700 hover:bg-red-50 dark:border-red-800/70 dark:bg-zinc-800 dark:text-red-300 dark:hover:bg-red-950/40'"
                        >
                            <flux:icon.x-mark class="size-5" aria-hidden="true" />
                            {{ __('administration.experiences.review.reject') }}
                        </button>
                    </div>

                    <p x-show="choice === null" class="mt-3 text-sm text-[#475569] dark:text-zinc-400">
                        {{ __('Elegí una opción para completar la decisión.') }}
                    </p>

                    <form x-show="choice === 'approval'" x-cloak wire:submit="approve" class="mt-4 space-y-3" data-decision-form="approval">
                        <p class="text-sm text-[#334155] dark:text-zinc-300">{{ __('administration.experiences.review.approval_prompt', ['version' => $revision['version_number'], 'title' => $revision['title']]) }}</p>

                        @foreach (['photos', 'title', 'description', 'result'] as $field)
                            @error('approval.'.$field)
                                <p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
                            @enderror
                        @endforeach

                        <flux:textarea x-ref="approvalObservation" wire:model="approval.observation" :label="__('administration.experiences.review.observation')" maxlength="2000" rows="3" />

                        <div class="flex flex-col gap-2">
                            <button type="submit" wire:loading.attr="disabled" wire:target="approve" class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-lg bg-emerald-700 px-4 text-sm font-semibold text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700 disabled:opacity-60 dark:bg-emerald-600 dark:hover:bg-emerald-700">
                                <flux:icon.check-circle class="size-5" aria-hidden="true" />
                                {{ __('administration.experiences.review.confirm_approval') }}
                            </button>
                            <button type="button" x-on:click="choice = null; $wire.resetApproval()" wire:loading.attr="disabled" wire:target="approve" class="min-h-10 rounded-lg text-sm font-semibold text-[#475569] hover:bg-slate-100 dark:text-zinc-300 dark:hover:bg-zinc-700">{{ __('Cancelar') }}</button>
                        </div>
                    </form>

                    <form x-show="choice === 'rejection'" x-cloak wire:submit="reject" class="mt-4 space-y-3" data-decision-form="rejection">
                        <p class="text-sm text-[#334155] dark:text-zinc-300">{{ __('administration.experiences.review.rejection_prompt', ['version' => $revision['version_number'], 'title' => $revision['title']]) }}</p>

                        <flux:textarea x-ref="rejectionReason" wire:model="rejection.reason" :label="__('administration.experiences.review.reason')" :badge="__('Obligatorio')" maxlength="2000" rows="3" required />
                        <flux:textarea wire:model="rejection.observation" :label="__('administration.experiences.review.observation')" maxlength="2000" rows="3" />

                        <div class="flex flex-col gap-2">
                            <button type="submit" wire:loading.attr="disabled" wire:target="reject" class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-lg bg-red-700 px-4 text-sm font-semibold text-white hover:bg-red-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-700 disabled:opacity-60 dark:bg-red-700 dark:hover:bg-red-800">
                                <flux:icon.x-circle class="size-5" aria-hidden="true" />
                                {{ __('administration.experiences.review.confirm_rejection') }}
                            </button>
                            <button type="button" x-on:click="choice = null; $wire.resetRejection()" wire:loading.attr="disabled" wire:target="reject" class="min-h-10 rounded-lg text-sm font-semibold text-[#475569] hover:bg-slate-100 dark:text-zinc-300 dark:hover:bg-zinc-700">{{ __('Cancelar') }}</button>
                        </div>
                    </form>
                </section>

                <p class="flex items-start gap-2 rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm text-[#475569] dark:border-zinc-700 dark:bg-zinc-900/40 dark:text-zinc-400">
                    <flux:icon.information-circle class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                    <span>{{ __('Antes de decidir, revisá que la foto muestre el resultado y que los parámetros coincidan con lo descripto.') }}</span>
                </p>
            </aside>

            <x-my-experiences.own-revision :revision="$revision" class="min-w-0" />
        </div>
    @endif
</section>
