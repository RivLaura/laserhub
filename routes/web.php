<?php

use App\Http\Controllers\AdminCategoryAssociationController;
use App\Http\Controllers\AdminCategoryController;
use App\Http\Controllers\AdminExperienceController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\AssistantHealthController;
use App\Http\Controllers\CommunityExperienceController;
use App\Http\Controllers\ExperienceCatalogController;
use App\Http\Controllers\ExperiencePhotoController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ModerationDecisionController;
use App\Http\Controllers\ModerationQueueController;
use App\Http\Controllers\ModerationRevisionDetailController;
use App\Http\Controllers\OwnExperienceController;
use App\Http\Controllers\OwnExperienceHatchConfigurationsController;
use App\Http\Controllers\OwnExperiencePhotoDeleteController;
use App\Http\Controllers\OwnExperiencePhotoMetadataController;
use App\Http\Controllers\OwnExperiencePhotoReplaceController;
use App\Http\Controllers\OwnExperiencePhotoUploadController;
use App\Http\Controllers\OwnExperienceTechnicalInformationController;
use App\Http\Controllers\OwnExperienceTechnicalParametersController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\UserPhotoController;
use App\Models\Category;
use App\Models\Experience;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::view('/creditos', 'creditos')->name('creditos');

// v1.1: catálogo público. Cualquier visitante puede explorar las experiencias aprobadas y abrir su
// página. Solo se muestra lo publicable (PublishableExperiences); publicar, editar, moderar y usar el
// asistente siguen pidiendo sesión. El layout cambia según haya sesión o no (layouts/app.blade.php).
Route::livewire('/experiencias', 'pages::experiences.index')->name('community.experiences.index');

// v1.2: comparación lado a lado de 2 o 3 experiencias publicadas (?ids=1,2,3).
Route::livewire('/experiencias/comparar', 'pages::experiences.compare')->name('community.experiences.compare');

Route::livewire('/experiencias/{experience}', 'pages::experiences.show')
    ->where('experience', '[1-9][0-9]*')
    ->name('community.experiences.show');

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

// RF04: el dashboard exige autenticación, no verificación.
Route::middleware(['auth'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');

    Route::get('/experiences', [CommunityExperienceController::class, 'index'])
        ->name('experiences.index');

    Route::get('/experiences/filter-options', [CommunityExperienceController::class, 'filterOptions'])
        ->name('experiences.filter-options.index');

    Route::get('/experiences/{experience}', [CommunityExperienceController::class, 'show'])
        ->where('experience', '[1-9][0-9]*')
        ->name('experiences.show');
});

Route::middleware(['auth', 'verified'])->group(function () {
    // --- SCRUM-78 (frontend): pantalla Livewire "Publicar experiencia". ---
    // Bloque aislado: no mezclar con las rutas JSON de experiencias (SCRUM-211/214).
    Route::livewire('mis-experiencias/nueva', 'pages::experiences.create')
        ->name('my-experiences.create');
    // --- Fin SCRUM-78 ---

    // --- SCRUM-87 (frontend): pantalla Livewire "Editar experiencia" (parámetros técnicos; Hatch se suma en esta misma pantalla). ---
    // Bloque aislado. La autorización no va en la ruta: GetOwnExperienceDetail limita a experiencias propias
    // (404 si es ajena) y las Actions de guardado autorizan la revisión editable. SCRUM-216 reutiliza esta pantalla.
    Route::livewire('mis-experiencias/{experience}/editar', 'pages::experiences.edit')
        ->whereNumber('experience')
        ->name('my-experiences.edit');
    // --- Fin SCRUM-87 ---

    // --- SCRUM-216 (frontend): pantalla Livewire "Mis experiencias" (listado propio). ---
    // Bloque aislado. El listado se autoriza con viewOwnList (correo verificado y experiences.update-own; 403 si
    // falta), en la ruta y otra vez en ListOwnExperiences. El detalle propio usa GetOwnExperienceDetail (404 si es ajena,
    // borrada o la revisión es de otra experiencia). whereNumber evita chocar con mis-experiencias/nueva.
    // SCRUM-244: la misma habilidad que usa ListOwnExperiences (SCRUM-242) decide el acceso y los enlaces.
    Route::livewire('mis-experiencias', 'pages::my-experiences.index')
        ->can('viewOwnList', Experience::class)
        ->name('my-experiences.index');
    Route::livewire('mis-experiencias/{experience}', 'pages::my-experiences.show')
        ->whereNumber('experience')
        ->name('my-experiences.show');
    // --- Fin SCRUM-216 ---

    // --- SCRUM-138: gestión visual de categorías ---
    Route::view('/administracion', 'pages.administration.index')
        ->can('accessAdministration')
        ->name('administration.index');

    Route::livewire('/administracion/usuarios', 'pages::administration.users.index')
        ->can('viewAdminList', User::class)
        ->name('administration.users.index');

    Route::livewire('/administracion/experiencias', 'pages::administration.experiences.index')
        ->can('viewAdminList', Experience::class)
        ->name('administration.experiences.index');

    Route::livewire('/administracion/experiencias/por-revisar', 'pages::administration.experiences.pending')
        ->can('viewModerationQueue', Experience::class)
        ->name('administration.experiences.pending');

    Route::livewire('/administracion/experiencias/{experience}/trazabilidad', 'pages::administration.experiences.history')
        ->where('experience', '[1-9][0-9]*')
        ->can('viewAdminList', Experience::class)
        ->name('administration.experiences.history');

    Route::livewire('/administracion/experiencias/{experience}/revisiones/{revision}', 'pages::administration.experiences.review')
        ->whereNumber(['experience', 'revision'])
        ->can('viewModerationQueue', Experience::class)
        ->name('administration.experiences.review');

    Route::livewire('/administracion/categorias', 'pages::administration.categories.index')
        ->can('viewAny', Category::class)
        ->name('administration.categories.index');

    Route::livewire('/administracion/categorias/{category}', 'pages::administration.categories.show')
        ->where('category', '[1-9][0-9]*')
        ->can('viewAny', Category::class)
        ->name('administration.categories.show');
    // --- Fin SCRUM-138 ---

    // --- SCRUM-194 (asistente de IA) ---
    // Bloque aislado del módulo de IA. Contrato: docs/assistant-http-contract.md.
    // Límite de consultas por usuario (SCRUM-200): limitador 'assistant' en
    // AppServiceProvider, con los valores de config('ai.assistant').
    Route::post('/assistant/ask', AssistantController::class)
        ->middleware('throttle:assistant')
        ->name('assistant.ask');

    // Disponibilidad del asistente (SCRUM-201). Throttle propio: consultar el estado
    // no gasta consultas del limitador 'assistant'.
    Route::get('/assistant/health', AssistantHealthController::class)
        ->middleware('throttle:30,1')
        ->name('assistant.health');
    // --- Fin SCRUM-194 ---

    Route::get('/admin/users', [AdminUserController::class, 'index'])
        ->can('viewAdminList', User::class)
        ->name('admin.users.index');

    Route::get('/admin/experiences', [AdminExperienceController::class, 'index'])
        ->can('viewAdminList', Experience::class)
        ->name('admin.experiences.index');

    Route::get('/admin/experiences/{experience}/current-revision', [AdminExperienceController::class, 'show'])
        ->can('viewAdminList', Experience::class)
        ->name('admin.experiences.current-revision.show');

    Route::get('/admin/categories', [AdminCategoryController::class, 'index'])
        ->name('admin.categories.index');

    Route::get('/admin/categories/{category}', [AdminCategoryController::class, 'show'])
        ->name('admin.categories.show');

    Route::get('/admin/categories/{category}/association-options', [AdminCategoryAssociationController::class, 'options'])
        ->name('admin.categories.association-options.index');

    Route::post('/admin/categories/{category}/associations', [AdminCategoryAssociationController::class, 'store'])
        ->name('admin.categories.associations.store');

    Route::post('/admin/categories', [AdminCategoryController::class, 'store'])
        ->name('admin.categories.store');

    Route::patch('/admin/categories/{category}', [AdminCategoryController::class, 'update'])
        ->name('admin.categories.update');

    Route::patch('/admin/categories/{category}/status', [AdminCategoryController::class, 'updateStatus'])
        ->whereNumber('category')
        ->name('admin.categories.status.update');

    Route::get('/experience-catalogs', ExperienceCatalogController::class)
        ->name('experiences.catalogs.index');

    Route::get('/my-experiences', [OwnExperienceController::class, 'index'])
        ->name('experiences.own.index');

    Route::get('/my-experiences/{experience}', [OwnExperienceController::class, 'show'])
        ->whereNumber('experience')
        ->name('experiences.own.show');

    Route::post('/my-experiences', [OwnExperienceController::class, 'store'])
        ->name('experiences.own.store');

    Route::patch('/my-experiences/{experience}/revisions/{revision}', [OwnExperienceController::class, 'update'])
        ->whereNumber('experience')
        ->whereNumber('revision')
        ->name('experiences.own.revisions.update');

    Route::delete('/my-experiences/{experience}', [OwnExperienceController::class, 'destroy'])
        ->whereNumber('experience')
        ->name('experiences.own.destroy');

    Route::post('/my-experiences/{experience}/revisions/{revision}/corrections', [OwnExperienceController::class, 'storeCorrection'])
        ->whereNumber('experience')
        ->whereNumber('revision')
        ->name('experiences.own.revisions.corrections.store');

    Route::post('/my-experiences/{experience}/revisions/{revision}/submissions', [OwnExperienceController::class, 'submit'])
        ->whereNumber('experience')
        ->whereNumber('revision')
        ->name('experiences.own.revisions.submissions.store');

    Route::post('/my-experiences/{experience}/revisions/{revision}/versions', [OwnExperienceController::class, 'storeApprovedVersion'])
        ->whereNumber('experience')
        ->whereNumber('revision')
        ->name('experiences.own.revisions.versions.store');

    Route::put('/my-experiences/{experience}/revisions/{revision}/technical-information', OwnExperienceTechnicalInformationController::class)
        ->whereNumber('experience')
        ->whereNumber('revision')
        ->name('experiences.own.revisions.technical.update');

    Route::put('/my-experiences/{experience}/revisions/{revision}/technical-parameters', OwnExperienceTechnicalParametersController::class)
        ->whereNumber('experience')
        ->whereNumber('revision')
        ->name('experiences.own.revisions.parameters.update');

    Route::put('/my-experiences/{experience}/revisions/{revision}/hatch-configurations', OwnExperienceHatchConfigurationsController::class)
        ->whereNumber('experience')
        ->whereNumber('revision')
        ->name('experiences.own.revisions.hatch.update');

    Route::post('/my-experiences/{experience}/revisions/{revision}/photos', OwnExperiencePhotoUploadController::class)
        ->whereNumber('experience')
        ->whereNumber('revision')
        ->name('experiences.own.revisions.photos.store');

    Route::delete('/my-experiences/{experience}/revisions/{revision}/photos/{photo}', OwnExperiencePhotoDeleteController::class)
        ->whereNumber('experience')
        ->whereNumber('revision')
        ->whereNumber('photo')
        ->name('experiences.own.revisions.photos.destroy');

    Route::patch('/my-experiences/{experience}/revisions/{revision}/photos/{photo}', OwnExperiencePhotoMetadataController::class)
        ->whereNumber('experience')
        ->whereNumber('revision')
        ->whereNumber('photo')
        ->name('experiences.own.revisions.photos.update');

    Route::post('/my-experiences/{experience}/revisions/{revision}/photos/{photo}/replace', OwnExperiencePhotoReplaceController::class)
        ->whereNumber('experience')
        ->whereNumber('revision')
        ->whereNumber('photo')
        ->name('experiences.own.revisions.photos.replace');

    Route::get('/moderation/revisions', ModerationQueueController::class)
        ->name('moderation.revisions.index');

    Route::get('/moderation/experiences/{experience}/revisions/{revision}', ModerationRevisionDetailController::class)
        ->whereNumber('experience')
        ->whereNumber('revision')
        ->name('moderation.revisions.show');

    Route::post('/moderation/experiences/{experience}/revisions/{revision}/approve', [ModerationDecisionController::class, 'approve'])
        ->whereNumber('experience')
        ->whereNumber('revision')
        ->name('moderation.revisions.approve');

    Route::post('/moderation/experiences/{experience}/revisions/{revision}/reject', [ModerationDecisionController::class, 'reject'])
        ->whereNumber('experience')
        ->whereNumber('revision')
        ->name('moderation.revisions.reject');
});

// v1.1: las fotos de experiencias publicables son públicas (catálogo y vista previa en redes).
// El resto sigue protegido por ExperienceRevisionPolicy::view().
Route::get('/experience-photos/{photo}', ExperiencePhotoController::class)
    ->name('experience-photos.show');

Route::middleware('auth')
    ->get('/users/{user}/photo', UserPhotoController::class)
    ->whereNumber('user')
    ->name('users.photo');

require __DIR__.'/settings.php';
