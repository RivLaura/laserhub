<?php

use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new #[Title('Configuración del perfil')] class extends Component
{
    use ProfileValidationRules;
    use WithFileUploads;

    public string $name = '';

    /** Foto de perfil elegida y todavía sin guardar. */
    public ?TemporaryUploadedFile $photo = null;

    public string $email = '';

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->email = Auth::user()->email;
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $validated = $this->validate($this->profileRules($user->id));

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        Flux::toast(variant: 'success', text: __('Profile updated.'));
    }

    /**
     * Valida la foto apenas se elige, para mostrar el error antes de guardar.
     */
    public function updatedPhoto(): void
    {
        $this->validatePhoto();
    }

    /**
     * Guarda la foto de perfil elegida y reemplaza la anterior.
     */
    public function updatePhoto(): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        $this->validatePhoto();

        $path = $this->photo?->store(sprintf('users/%d', $user->id), User::AVATAR_DISK);

        if (! is_string($path)) {
            Flux::toast(variant: 'danger', text: __('No pudimos guardar la foto. Volvé a intentarlo.'));

            return;
        }

        $previous = $user->avatar_path;
        $user->forceFill(['avatar_path' => $path])->save();

        if ($previous !== null && $previous !== $path) {
            Storage::disk(User::AVATAR_DISK)->delete($previous);
        }

        $this->reset('photo');
        Flux::toast(variant: 'success', text: __('Foto de perfil actualizada.'));
        $this->redirectRoute('profile.edit', navigate: true);
    }

    private function validatePhoto(): void
    {
        $this->validate(
            ['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=6000,max_height=6000']],
            [
                'photo.required' => __('Elegí una imagen.'),
                'photo.image' => __('El archivo tiene que ser una imagen.'),
                'photo.mimes' => __('La foto tiene que ser JPG, PNG o WebP.'),
                'photo.max' => __('La foto no puede superar los 2 MB.'),
                'photo.dimensions' => __('La foto es demasiado grande. Usá una de hasta 6000 × 6000 píxeles.'),
            ],
        );
    }

    /**
     * Quita la foto de perfil actual.
     */
    public function removePhoto(): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        if ($user->avatar_path !== null) {
            Storage::disk(User::AVATAR_DISK)->delete($user->avatar_path);
            $user->forceFill(['avatar_path' => null])->save();
        }

        $this->reset('photo');
        Flux::toast(variant: 'success', text: __('Foto de perfil quitada.'));
        $this->redirectRoute('profile.edit', navigate: true);
    }

    /**
     * Send an email verification notification to the current user.
     */
    public function resendVerificationNotification(ThrottleRequests $throttle): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        try {
            $throttle->handle(request(), fn () => response()->noContent(), config('fortify.limiters.verification'));
        } catch (ThrottleRequestsException) {
            Flux::toast(variant: 'danger', text: __('Alcanzaste el límite de reenvíos. Volvé a intentarlo en un minuto.'));

            return;
        }

        $user->sendEmailVerificationNotification();

        if (request()->attributes->get(User::VERIFICATION_MAIL_FAILED)) {
            Flux::toast(variant: 'danger', text: __('No pudimos enviar el correo de verificación. Volvé a solicitarlo en unos minutos.'));

            return;
        }

        Session::flash('status', 'verification-link-sent');
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        return Auth::user() instanceof MustVerifyEmail && ! Auth::user()->hasVerifiedEmail();
    }

    #[Computed]
    public function showDeleteUser(): bool
    {
        return ! Auth::user() instanceof MustVerifyEmail
            || (Auth::user() instanceof MustVerifyEmail && Auth::user()->hasVerifiedEmail());
    }
}; ?>

<section class="w-full min-w-0">
    @include('partials.settings-heading')

    <x-pages::settings.layout :heading="__('Profile')" :subheading="__('Update your name and email address')">
        @php($avatarUrl = auth()->user()->avatarUrl())

        <form wire:submit="updatePhoto" class="mb-8 border-b border-slate-200 pb-8 dark:border-zinc-700" aria-labelledby="titulo-foto-perfil">
            <h3 id="titulo-foto-perfil" class="text-base font-semibold text-[#172554] dark:text-zinc-100">{{ __('Foto de perfil') }}</h3>

            <div class="mt-4 flex flex-wrap items-center gap-5">
                @if ($photo && $photo->isPreviewable() && ! $errors->has('photo'))
                    <img src="{{ $photo->temporaryUrl() }}" alt="{{ __('Vista previa de la nueva foto de perfil') }}" class="size-20 shrink-0 rounded-full object-cover ring-2 ring-[#C4B5FD]">
                @elseif ($avatarUrl)
                    <img src="{{ $avatarUrl }}" alt="{{ __('Tu foto de perfil') }}" class="size-20 shrink-0 rounded-full object-cover">
                @else
                    <span aria-hidden="true" class="flex size-20 shrink-0 items-center justify-center rounded-full bg-[#3156A3] text-2xl font-bold text-white">
                        {{ auth()->user()->initials() }}
                    </span>
                @endif

                <div class="min-w-0 flex-1 space-y-3">
                    <div>
                        <label for="foto-perfil" class="block text-sm font-medium text-[#172554] dark:text-zinc-100">{{ __('Elegir imagen') }}</label>
                        <input
                            id="foto-perfil"
                            type="file"
                            wire:model="photo"
                            accept="image/jpeg,image/png,image/webp"
                            aria-describedby="foto-perfil-ayuda"
                            class="mt-1 block w-full max-w-sm text-sm text-[#334155] file:me-3 file:min-h-11 file:cursor-pointer file:rounded-md file:border-0 file:bg-[#EDE7FA] file:px-4 file:py-2 file:font-semibold file:text-[#6838AA] hover:file:bg-[#E0D4F7] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:text-zinc-300 dark:file:bg-zinc-800 dark:file:text-[#C4B5FD]"
                        >
                        <p id="foto-perfil-ayuda" class="mt-1 text-xs text-[#64748b] dark:text-zinc-400">{{ __('JPG, PNG o WebP de hasta 2 MB. Se muestra recortada en círculo.') }}</p>
                        <div wire:loading wire:target="photo" class="mt-1 text-xs text-[#6838AA] dark:text-[#C4B5FD]">{{ __('Cargando imagen…') }}</div>
                        @error('photo')
                            <p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <flux:button type="submit" variant="primary" data-test="update-photo-button" wire:loading.attr="disabled" wire:target="photo,updatePhoto"
                            class="min-h-11 [--color-accent:#3156A3] [--color-accent-foreground:white] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:focus-visible:outline-[#C4B5FD]"
                        >
                            {{ __('Guardar foto') }}
                        </flux:button>

                        @if ($avatarUrl)
                            <flux:button type="button" variant="ghost" wire:click="removePhoto" data-test="remove-photo-button" class="min-h-11">
                                {{ __('Quitar foto') }}
                            </flux:button>
                        @endif
                    </div>
                </div>
            </div>
        </form>

        <form wire:submit="updateProfileInformation" class="space-y-5">
            <flux:input wire:model="name" :label="__('Name')" type="text" required autofocus autocomplete="name" />

            <div>
                <flux:input wire:model="email" :label="__('Email')" type="email" required autocomplete="email" />

                @if ($this->hasUnverifiedEmail)
                    <div class="mt-3 space-y-2 rounded-lg bg-[#E5EDFB] p-3 text-[#172554] dark:bg-zinc-800 dark:text-zinc-100">
                        <flux:text class="text-inherit!">
                            {{ __('Your email address is unverified.') }}
                        </flux:text>

                        <flux:link
                            as="button"
                            class="cursor-pointer rounded-sm text-start text-sm text-[#3156A3]! focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:text-[#C4B5FD]! dark:focus-visible:outline-[#C4B5FD]"
                            wire:click.prevent="resendVerificationNotification"
                        >
                            {{ __('Click here to re-send the verification email.') }}
                        </flux:link>

                        @if (session('status') === 'verification-link-sent')
                            <flux:text role="status" class="font-medium text-green-800! dark:text-green-400!">
                                {{ __('A new verification link has been sent to your email address.') }}
                            </flux:text>
                        @endif
                    </div>
                @endif
            </div>

            <flux:button variant="primary" type="submit" data-test="update-profile-button"
                class="min-h-11 w-full sm:w-auto [--color-accent:#3156A3] [--color-accent-foreground:white] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8050C7] dark:focus-visible:outline-[#C4B5FD]"
            >
                {{ __('Save') }}
            </flux:button>
        </form>

        @if ($this->showDeleteUser)
            <div class="border-t border-slate-200 pt-6 dark:border-zinc-700">
                <livewire:pages::settings.delete-user-form />
            </div>
        @endif
    </x-pages::settings.layout>
</section>
