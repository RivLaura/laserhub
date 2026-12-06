<?php

use App\Actions\Moderations\ApproveExperienceRevision;
use App\Actions\Moderations\GetModerationRevisionDetail;
use App\Actions\Moderations\RejectExperienceRevision;
use App\Models\Experience;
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
        class="inline-flex min-h-11 items-center gap-2 rounded-sm font-medium text-[#3156A3] hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:text-[#93c5fd]"
    >
        <flux:icon.arrow-left class="size-4" aria-hidden="true" />
        {{ __('administration.experiences.review.back') }}
    </a>

    @if ($detail !== null)
        @php
            $revision = $detail['revision'];
        @endphp

        <header class="space-y-4">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <h1 class="min-w-0 text-3xl font-bold tracking-tight text-[#172554] dark:text-zinc-100">{{ $revision['title'] }}</h1>

                @can('viewAdminList', \App\Models\Experience::class)
                    <flux:button
                        :href="route('administration.experiences.history', ['experience' => $this->experienceId])"
                        wire:navigate
                        class="min-h-11 w-full shrink-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] sm:w-auto dark:focus-visible:outline-[#C4B5FD]"
                    >{{ __('Ver trazabilidad') }}</flux:button>
                @endcan
            </div>

            <dl class="grid gap-3 text-sm text-[#334155] sm:grid-cols-2 lg:max-w-5xl lg:grid-cols-4 dark:text-zinc-300">
                <div>
                    <dt class="font-semibold">{{ __('administration.experiences.author') }}</dt>
                    <dd>{{ $detail['experience']['author']['name'] }}</dd>
                </div>
                <div>
                    <dt class="font-semibold">{{ __('administration.experiences.version') }}</dt>
                    <dd>{{ $revision['version_number'] }}</dd>
                </div>
                <div>
                    <dt class="font-semibold">{{ __('Estado de la revisión') }}</dt>
                    <dd><x-experience-status-badge :status="$detail['experience']['status']" :submitted="true" /></dd>
                </div>
                <div>
                    <dt class="font-semibold">{{ __('administration.experiences.submitted_at') }}</dt>
                    <dd><time datetime="{{ $submittedAt->toIso8601String() }}">{{ $submittedAt->copy()->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</time></dd>
                </div>
            </dl>
        </header>

        <x-my-experiences.revision-detail :revision="$revision" :show-moderations="false" :show-title="false">
            <x-slot:gallery>
                <section class="min-w-0 space-y-4 rounded-xl border border-slate-200 bg-white p-4 sm:p-6 dark:border-zinc-700 dark:bg-zinc-800" aria-labelledby="moderation-photos-heading">
                    <h2 id="moderation-photos-heading" class="text-xl font-semibold text-[#172554] dark:text-zinc-100">{{ __('Fotografías') }}</h2>

                    @if ($revision['photos'] === [])
                        <p data-photos-empty class="text-sm text-[#334155] dark:text-zinc-300">{{ __('Esta versión no tiene fotografías.') }}</p>
                    @else
                        @php
                            $photos = array_map(static fn (array $photo): array => [
                                'url' => $photo['url'],
                                'alt' => filled($photo['alt_text'] ?? null) ? $photo['alt_text'] : __('Fotografía de').' '.$revision['title'],
                            ], $revision['photos']);
                        @endphp

                        <div
                            wire:key="moderation-gallery-{{ $revision['id'] }}"
                            x-data="{ photos: @js($photos), selected: 0, unavailable: false }"
                            class="space-y-3"
                        >
                            <figure
                                id="moderation-selected-photo"
                                class="relative grid aspect-video place-items-center overflow-hidden rounded-lg border border-slate-200 bg-slate-50 dark:border-zinc-700 dark:bg-zinc-900"
                            >
                                <img
                                    src="{{ $photos[0]['url'] }}"
                                    alt="{{ $photos[0]['alt'] }}"
                                    x-bind:src="photos[selected].url"
                                    x-bind:alt="photos[selected].alt"
                                    x-init="$nextTick(() => { if ($el.complete && ! $el.naturalWidth) unavailable = true })"
                                    x-on:load="unavailable = false"
                                    x-on:error="unavailable = true"
                                    x-show="!unavailable"
                                    class="absolute inset-0 h-full w-full object-contain"
                                />
                                <span x-show="unavailable" style="display: none" role="status" class="px-4 text-center text-sm text-[#334155] dark:text-zinc-300">
                                    {{ __('Fotografía no disponible') }}
                                </span>
                            </figure>

                            @if (count($photos) > 1)
                                <ul class="flex flex-wrap gap-2" aria-label="{{ __('Seleccionar fotografía') }}">
                                    @foreach ($photos as $index => $photo)
                                        <li>
                                            <button
                                                type="button"
                                                aria-controls="moderation-selected-photo"
                                                aria-label="{{ __('Ver fotografía :number', ['number' => $loop->iteration]) }}: {{ $photo['alt'] }}"
                                                aria-pressed="{{ $loop->first ? 'true' : 'false' }}"
                                                x-bind:aria-pressed="selected === {{ $index }} ? 'true' : 'false'"
                                                x-on:click="if (selected !== {{ $index }}) { unavailable = false; selected = {{ $index }} }"
                                                class="relative grid h-14 w-20 place-items-center overflow-hidden rounded-md border border-slate-300 bg-slate-50 text-sm font-semibold text-[#334155] aria-pressed:border-[#8050C7] aria-pressed:ring-2 aria-pressed:ring-[#8050C7] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:border-zinc-600 dark:bg-zinc-900 dark:text-zinc-300 dark:aria-pressed:ring-[#C4B5FD] dark:focus-visible:outline-[#C4B5FD]"
                                            >
                                                <span aria-hidden="true">{{ $loop->iteration }}</span>
                                                <img src="{{ $photo['url'] }}" alt="" loading="lazy" x-on:error="$el.hidden = true" class="absolute inset-0 h-full w-full object-cover" />
                                            </button>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    @endif
                </section>
            </x-slot:gallery>
        </x-my-experiences.revision-detail>
        <x-my-experiences.revision-parameters
            :technical-parameters="$revision['technical_parameters']"
            :hatch-configurations="$revision['hatch_configurations']"
        />

        <section class="space-y-4 rounded-xl border border-slate-200 bg-white p-4 sm:p-6 dark:border-zinc-700 dark:bg-zinc-800" aria-labelledby="moderation-decision-heading">
            <h2 id="moderation-decision-heading" class="text-xl font-semibold text-[#172554] dark:text-zinc-100">{{ __('Decisión de moderación') }}</h2>
            <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                <flux:modal.trigger name="approve-revision">
                    <flux:button variant="primary" class="min-h-11 w-full [--color-accent:#3156A3] [--color-accent-foreground:white] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] sm:w-auto dark:focus-visible:outline-[#C4B5FD]">{{ __('administration.experiences.review.approve') }}</flux:button>
                </flux:modal.trigger>
                <flux:modal.trigger name="reject-revision">
                    <flux:button variant="danger" class="min-h-11 w-full focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] sm:w-auto dark:focus-visible:outline-[#C4B5FD]">{{ __('administration.experiences.review.reject') }}</flux:button>
                </flux:modal.trigger>
            </div>
        </section>

        <flux:modal name="approve-revision" @close="resetApproval" :dismissible="false" :closable="false" class="w-[calc(100%-2rem)] min-w-0 max-w-lg">
            <form
                wire:submit="approve"
                x-init="$el.closest('dialog').setAttribute('aria-labelledby', 'approve-revision-heading')"
                class="space-y-4"
            >
                <flux:heading id="approve-revision-heading" size="lg">{{ __('administration.experiences.review.confirm_approval') }}</flux:heading>
                <flux:text class="[overflow-wrap:anywhere]">{{ __('administration.experiences.review.approval_prompt', ['version' => $revision['version_number'], 'title' => $revision['title']]) }}</flux:text>

                @foreach (['photos', 'title', 'description', 'result'] as $field)
                    @error('approval.'.$field)
                        <p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
                    @enderror
                @endforeach

                <flux:textarea wire:model="approval.observation" :label="__('administration.experiences.review.observation')" maxlength="2000" />

                <div class="flex flex-wrap justify-end gap-3">
                    <flux:modal.close>
                        <flux:button type="button" wire:loading.attr="disabled" wire:target="approve">{{ __('Cancelar') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="approve">{{ __('administration.experiences.review.approve') }}</flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal name="reject-revision" @close="resetRejection" :dismissible="false" :closable="false" class="w-[calc(100%-2rem)] min-w-0 max-w-lg">
            <form
                wire:submit="reject"
                x-init="$el.closest('dialog').setAttribute('aria-labelledby', 'reject-revision-heading')"
                class="space-y-4"
            >
                <flux:heading id="reject-revision-heading" size="lg">{{ __('administration.experiences.review.confirm_rejection') }}</flux:heading>
                <flux:text class="[overflow-wrap:anywhere]">{{ __('administration.experiences.review.rejection_prompt', ['version' => $revision['version_number'], 'title' => $revision['title']]) }}</flux:text>

                <flux:textarea wire:model="rejection.reason" :label="__('administration.experiences.review.reason')" maxlength="2000" required />
                <flux:textarea wire:model="rejection.observation" :label="__('administration.experiences.review.observation')" maxlength="2000" />

                <div class="flex flex-wrap justify-end gap-3">
                    <flux:modal.close>
                        <flux:button type="button" wire:loading.attr="disabled" wire:target="reject">{{ __('Cancelar') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="danger" wire:loading.attr="disabled" wire:target="reject">{{ __('administration.experiences.review.reject') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</section>
