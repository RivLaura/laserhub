<?php

use App\Actions\Experiences\CompareApprovedExperiences;
use App\Models\Experience;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    /** @var list<int> */
    #[Locked]
    public array $ids = [];

    #[Locked]
    public bool $invalid = false;

    public function boot(): void
    {
        Gate::authorize('viewAny', Experience::class);
    }

    public function mount(Request $request): void
    {
        $raw = $request->query('ids');
        $parts = is_string($raw) ? explode(',', $raw) : [];
        $ids = [];

        foreach ($parts as $part) {
            $id = filter_var(trim($part), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) {
                $this->invalid = true;

                return;
            }
            $ids[] = $id;
        }

        $ids = array_values(array_unique($ids));
        if (count($ids) < 2 || count($ids) > CompareApprovedExperiences::MAX) {
            $this->invalid = true;

            return;
        }

        $this->ids = $ids;
    }

    public function render()
    {
        $comparison = null;
        $queryFailed = false;

        if (! $this->invalid) {
            try {
                $comparison = app(CompareApprovedExperiences::class)->execute($this->ids);
            } catch (QueryException $exception) {
                report($exception);
                $queryFailed = true;
            }
        }

        return $this->view([
            'comparison' => $comparison,
            'queryFailed' => $queryFailed,
        ])
            ->title('Comparar experiencias')
            ->layoutData(['seo' => [
                'description' => 'Comparación lado a lado de parámetros láser compartidos por la comunidad.',
                'robots' => 'noindex',
                'canonical' => route('community.experiences.index'),
            ]]);
    }
};
?>

<section class="mx-auto w-full max-w-[100rem] space-y-5 px-3 py-5 sm:px-6 sm:py-6" aria-labelledby="compare-heading">
    <header class="space-y-2">
        <a href="{{ route('community.experiences.index') }}" wire:navigate class="inline-flex min-h-9 items-center gap-2 font-bold text-ink underline-offset-4 hover:underline dark:text-zinc-100">
            <flux:icon.arrow-left class="size-4" aria-hidden="true" />
            Volver al explorador
        </a>
        <h1 id="compare-heading" class="font-display text-[2.5rem] text-ink sm:text-[3.25rem] dark:text-zinc-100">
            Comparar experiencias
        </h1>
        <p class="text-lg text-ink-soft dark:text-zinc-300">
            Los parámetros principales se muestran en la misma unidad para poder compararlos. Las filas que cambian entre experiencias están resaltadas.
        </p>
    </header>

    @if ($invalid)
        <p role="alert">Elegí entre 2 y 3 experiencias desde el explorador para compararlas.</p>
    @elseif ($queryFailed)
        <div class="space-y-3">
            <p role="alert">No pudimos cargar la comparación.</p>
            <flux:button wire:click="$refresh">Reintentar</flux:button>
        </div>
    @elseif ($comparison !== null && count($comparison['experiences']) < 2)
        <p role="alert">Algunas de las experiencias elegidas ya no están publicadas. Elegí otras desde el explorador.</p>
    @elseif ($comparison !== null)
        @if ($comparison['missing'] > 0)
            <p role="status" class="text-sm text-ink-soft dark:text-zinc-300">
                {{ $comparison['missing'] === 1 ? 'Una de las experiencias elegidas ya no está publicada y no se muestra.' : 'Algunas experiencias elegidas ya no están publicadas y no se muestran.' }}
            </p>
        @endif

        <div class="overflow-x-auto rounded-sheet border border-ink/15 bg-white dark:border-zinc-700 dark:bg-zinc-800">
            <table class="w-full min-w-[40rem] border-collapse text-left text-[0.9375rem]">
                <caption class="sr-only">Comparación de {{ count($comparison['experiences']) }} experiencias</caption>
                <thead>
                    <tr class="border-b-2 border-ink dark:border-zinc-500">
                        <th scope="col" class="w-48 px-4 py-3 align-bottom font-normal text-ink-soft dark:text-zinc-400">Dato</th>
                        @foreach ($comparison['experiences'] as $experience)
                            <th scope="col" class="px-4 py-3 align-top">
                                <a href="{{ route('community.experiences.show', $experience['id']) }}" wire:navigate class="text-lg leading-snug font-bold text-ink underline-offset-4 hover:underline dark:text-zinc-100">
                                    {{ $experience['title'] }}
                                </a>
                                @if ($experience['author'])
                                    <span class="mt-0.5 block text-sm font-normal text-ink-soft dark:text-zinc-400">por {{ $experience['author'] }}</span>
                                @endif
                            </th>
                        @endforeach
                    </tr>
                </thead>

                @foreach ($comparison['sections'] as $section)
                    @continue($section['rows'] === [])
                    <tbody>
                        <tr>
                            <th scope="colgroup" colspan="{{ count($comparison['experiences']) + 1 }}" class="bg-paper/70 px-4 pt-4 pb-2 font-bold text-ink dark:bg-zinc-900 dark:text-zinc-100">
                                {{ $section['title'] }}
                            </th>
                        </tr>
                        @foreach ($section['rows'] as $row)
                            <tr @class(['border-t border-ink/10 dark:border-zinc-700', 'bg-beam-50 shadow-[inset_3px_0_0_var(--color-beam)] dark:bg-beam/15' => $row['differs']])>
                                <th scope="row" class="px-4 py-3 align-top font-normal text-ink-soft dark:text-zinc-200">
                                    {{ $row['label'] }}
                                    @if ($row['differs'])
                                        <span class="sr-only">(cambia entre experiencias)</span>
                                    @endif
                                </th>
                                @foreach ($row['cells'] as $cell)
                                    <td class="px-4 py-3 align-top font-bold text-ink tabular-nums [overflow-wrap:anywhere] dark:text-zinc-100">
                                        @forelse ($cell as $value)
                                            <span class="block">{{ $value }}</span>
                                        @empty
                                            <span class="text-ink-soft/80" aria-label="Sin dato">—</span>
                                        @endforelse
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                @endforeach
            </table>
        </div>
    @endif
</section>
