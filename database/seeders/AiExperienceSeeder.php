<?php

namespace Database\Seeders;

use App\Actions\Experiences\CreateExperience;
use App\Actions\Experiences\CreateRejectedExperienceCorrection;
use App\Actions\Experiences\DeleteExperience;
use App\Actions\Experiences\ResubmitApprovedExperience;
use App\Actions\Experiences\ResubmitRejectedExperience;
use App\Actions\Experiences\StoreHatchConfigurations;
use App\Actions\Experiences\StorePhoto;
use App\Actions\Experiences\StoreTechnicalParameters;
use App\Actions\Experiences\SubmitExperienceRevision;
use App\Actions\Experiences\UpdateExperienceRevision;
use App\Actions\Moderations\ApproveExperienceRevision;
use App\Actions\Moderations\RejectExperienceRevision;
use App\Models\Experience;
use App\Models\ExperienceRevision;
use App\Models\LaserTechnology;
use App\Models\Machine;
use App\Models\Material;
use App\Models\Software;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Throwable;

/**
 * Datos de prueba controlados para el módulo de IA (SCRUM-202).
 *
 * Crea experiencias en todos los estados (aprobadas, pendientes, borrador, rechazadas,
 * corregida, modificada después de aprobada y eliminada) usando SOLO las Actions del
 * dominio, para verificar que el asistente use como conocimiento únicamente las
 * experiencias aprobadas con su revisión vigente aprobada. Guía: docs/ai/datos-de-prueba.md.
 *
 * Los parámetros técnicos son ilustrativos para pruebas y NO son configuraciones
 * recomendadas (igual que la sección 8.3 del informe). El contenido está adaptado del
 * ExperienceSeeder de TifTEST; las fotos son de Wikimedia Commons (database/seeders/images/CREDITOS.md).
 *
 * No hay ninguna experiencia de Corcho ni de Tela, y Goma tiene solo una rechazada,
 * para probar las consultas sobre materiales sin experiencias publicables.
 *
 * Seguridad (revisión del PR #63):
 * - Solo se ejecuta en los entornos de ALLOWED_ENVIRONMENTS; en cualquier otro no escribe nada.
 * - Nunca modifica una cuenta existente: si un correo demo ya existe y no es de una carga
 *   demo completa anterior, aborta sin escribir.
 * - La contraseña demo sale de AI_DEMO_PASSWORD (config ai.demo.demo_password) o se genera
 *   al azar y se muestra una sola vez en la consola. No se guarda en ningún archivo.
 * - Todo lo que es dato demo (usuarios, roles de esos usuarios y escenarios) va en una sola
 *   transacción; si algo falla, también se borran las fotos guardadas.
 * - Idempotencia: sin datos demo crea todo; con la carga completa no hace nada; con una carga
 *   parcial o inconsistente aborta.
 */
class AiExperienceSeeder extends Seeder
{
    /** Entornos donde se permite cargar los datos demo (lista de permitidos, no de excluidos). */
    public const ALLOWED_ENVIRONMENTS = ['testing'];

    /** Largo mínimo de AI_DEMO_PASSWORD. */
    public const MIN_PASSWORD_LENGTH = 12;

    /** Largo de la contraseña aleatoria cuando AI_DEMO_PASSWORD no está definida. */
    public const GENERATED_PASSWORD_LENGTH = 20;

    // Dominio reservado .test (RFC 2606): no puede recibir correo real.
    public const AUTHOR_EMAIL = 'autora.ia@comunidad-laser.test';

    public const SECOND_AUTHOR_EMAIL = 'autor2.ia@comunidad-laser.test';

    public const MODERATOR_EMAIL = 'moderador.ia@comunidad-laser.test';

    private User $author;

    private User $secondAuthor;

    private User $moderator;

    /** @var list<string> Rutas guardadas en el disco de fotos durante esta corrida. */
    private array $storedPhotos = [];

    public function run(): void
    {
        // 1. Entorno: antes de cualquier escritura (ni roles, ni catálogos, ni usuarios).
        if (! app()->environment(self::ALLOWED_ENVIRONMENTS)) {
            $this->command?->warn(sprintf(
                'AiExperienceSeeder solo se ejecuta en testing (entorno actual: %s).',
                app()->environment(),
            ));

            return;
        }

        if (SampleDataSeeder::hasDemoAccounts()) {
            $this->command?->warn('La base contiene cuentas de demostración del TIF. Usá una base de testing aislada para los fixtures de IA.');

            return;
        }

        // 2. Validaciones de solo lectura: contraseña configurada, cuentas y carga existentes.
        $configuredPassword = $this->configuredPassword();

        if ($this->existingDemoLoadIsComplete()) {
            $this->command?->warn('Los datos de prueba de IA ya existen en esta base de testing.');

            return;
        }

        // 3. Roles y catálogos: quedan fuera de la transacción porque son idempotentes
        // (firstOrCreate, nunca modifican lo existente) y no son datos demo, sino datos de
        // referencia que también usa la aplicación. Si la carga demo falla, que queden no
        // deja nada inconsistente y la próxima corrida los reutiliza.
        $this->call([RolePermissionSeeder::class, AiCatalogSeeder::class]);

        $password = $configuredPassword ?? Str::password(self::GENERATED_PASSWORD_LENGTH, symbols: false);

        // 4. Datos demo: todo o nada.
        $this->storedPhotos = [];

        try {
            DB::transaction(function () use ($password): void {
                $this->author = $this->createDemoUser(self::AUTHOR_EMAIL, 'Autora', 'Demo IA', 'usuario', $password);
                $this->secondAuthor = $this->createDemoUser(self::SECOND_AUTHOR_EMAIL, 'Autor', 'Segundo IA', 'usuario', $password);
                $this->moderator = $this->createDemoUser(self::MODERATOR_EMAIL, 'Moderador', 'Demo IA', 'administrador', $password);

                $this->seedApproved();
                $this->seedRejectedThenCorrected();
                $this->seedPending();
                $this->seedRejected();
                $this->seedApprovedThenModified();
                $this->seedApprovedThenDeleted();
            });
        } catch (Throwable $exception) {
            // StorePhoto ya borra sus archivos cuando se revierte la transacción externa
            // (afterRollBack de la transacción anidada). Esto es una segunda red por si el
            // rollback no llegara a ejecutar esos callbacks: no quedan archivos huérfanos.
            $this->deleteStoredPhotos();

            throw $exception;
        }

        if ($configuredPassword === null) {
            $this->command?->warn(
                'Contraseña generada para los usuarios demo (se muestra solo esta vez y no se guarda en ningún lado): '
                .OutputFormatter::escape($password)
            );
        }

        $this->printSummary();
    }

    // --- Escenarios --------------------------------------------------------------

    /** a. Aprobadas: crear → parámetros → Hatch → foto → enviar → aprobar. */
    private function seedApproved(): void
    {
        foreach ($this->approvedScenarios() as $index => $scenario) {
            // Las aprobadas se reparten entre los dos autores.
            $author = $index % 3 === 2 ? $this->secondAuthor : $this->author;
            $experience = $this->createComplete($author, $scenario);
            $this->submitAndApprove($author, $experience, 'Experiencia de prueba con información completa.');
        }
    }

    /** b. Revisión 1 rechazada; revisión 2 corregida y aprobada (la IA usa la 2). */
    private function seedRejectedThenCorrected(): void
    {
        $scenario = $this->ceramicScenario();
        $experience = $this->createComplete($this->author, [
            ...$scenario,
            'observations' => 'Solo en estado "bizcocho" (ya cocido una vez, poroso). NO esmaltado previo.',
        ]);

        $revision = $this->submit($this->author, $experience);
        app(RejectExperienceRevision::class)->execute(
            $this->moderator,
            $revision,
            'Faltan las precauciones de seguridad',
            'El polvo cerámico es tóxico: indicá la protección y la extracción necesarias.',
        );

        $correction = app(CreateRejectedExperienceCorrection::class)->execute($this->author, $revision);
        app(UpdateExperienceRevision::class)->execute($this->author, $correction, [
            'observations' => $scenario['observations'],
        ]);
        // La corrección copia parámetros y Hatch, pero no las fotos.
        $this->attachPhoto($this->author, $correction, $scenario['photo']);

        app(ResubmitRejectedExperience::class)->execute($this->author, $correction->refresh());
        app(ApproveExperienceRevision::class)->execute($this->moderator, $correction->refresh(), 'Se agregaron las precauciones de seguridad.');
    }

    /** c. Dos pendientes enviadas a moderación y d. un borrador sin enviar. */
    private function seedPending(): void
    {
        foreach ($this->pendingSubmittedScenarios() as $scenario) {
            $this->submit($this->secondAuthor, $this->createComplete($this->secondAuthor, $scenario));
        }

        // Borrador: datos y parámetros cargados, sin foto y sin enviar.
        $this->createComplete($this->author, $this->draftScenario());
    }

    /** e. Dos rechazadas con motivo y observación. */
    private function seedRejected(): void
    {
        foreach ($this->rejectedScenarios() as $scenario) {
            $experience = $this->createComplete($this->secondAuthor, $scenario);
            $revision = $this->submit($this->secondAuthor, $experience);

            app(RejectExperienceRevision::class)->execute(
                $this->moderator,
                $revision,
                $scenario['rejection']['reason'],
                $scenario['rejection']['observation'],
            );
        }
    }

    /** f. Aprobada y después modificada: queda pendiente con la revisión 2 enviada. */
    private function seedApprovedThenModified(): void
    {
        $scenario = $this->modifiedScenario();
        $experience = $this->createComplete($this->author, $scenario);
        $approved = $this->submitAndApprove($this->author, $experience, 'Experiencia de prueba con información completa.');

        $revision = app(ResubmitApprovedExperience::class)->execute($this->author, $approved, [
            'observations' => 'Con la nueva lente se subió la potencia al 30 % para lograr más profundidad.',
            'result' => 'Grabado más profundo y oscuro; algo más de carbonización en los bordes.',
        ]);

        // El cambio técnico: otra potencia (los parámetros se copian de la revisión 1).
        app(StoreTechnicalParameters::class)->execute($this->author, $revision, $this->parameters(array_map(
            fn (array $parameter): array => $parameter[0] === 'Potencia' ? ['Potencia', 30, '%'] : $parameter,
            $scenario['parameters'],
        )));
        $this->attachPhoto($this->author, $revision, $scenario['photo']);
        app(SubmitExperienceRevision::class)->execute($this->author, $revision->refresh());
    }

    /** g. Aprobada y después eliminada lógicamente. */
    private function seedApprovedThenDeleted(): void
    {
        $experience = $this->createComplete($this->author, $this->deletedScenario());
        $this->submitAndApprove($this->author, $experience, 'Experiencia de prueba con información completa.');

        app(DeleteExperience::class)->execute($this->author, $experience->refresh());
    }

    // --- Flujo del dominio -------------------------------------------------------

    /**
     * Crea la experiencia (revisión 1) con sus parámetros, Hatch y foto, si los tiene.
     *
     * @param  array<string, mixed>  $scenario
     */
    private function createComplete(User $author, array $scenario): Experience
    {
        $experience = app(CreateExperience::class)->execute($author, $this->experienceData($scenario));
        $revision = $this->currentRevision($experience);

        if (! empty($scenario['parameters'])) {
            /** @var array<int, array<int, mixed>> $parameters */
            $parameters = $scenario['parameters'];
            app(StoreTechnicalParameters::class)->execute($author, $revision, $this->parameters($parameters));
        }

        if (! empty($scenario['hatch'])) {
            /** @var array<int, array{name: string, observation?: string, parameters: array<int, array<int, mixed>>}> $hatch */
            $hatch = $scenario['hatch'];
            app(StoreHatchConfigurations::class)->execute($author, $revision, $this->hatchConfigurations($hatch));
        }

        if (isset($scenario['photo'])) {
            /** @var array{file: string, alt: string} $photo */
            $photo = $scenario['photo'];
            $this->attachPhoto($author, $revision, $photo);
        }

        return $experience;
    }

    private function submit(User $author, Experience $experience): ExperienceRevision
    {
        return app(SubmitExperienceRevision::class)->execute($author, $this->currentRevision($experience));
    }

    private function submitAndApprove(User $author, Experience $experience, string $observation): ExperienceRevision
    {
        $revision = $this->submit($author, $experience);
        app(ApproveExperienceRevision::class)->execute($this->moderator, $revision, $observation);

        return $revision->refresh();
    }

    /**
     * Foto real de database/seeders/images, subida con StorePhoto (modo test de UploadedFile
     * para evitar is_uploaded_file).
     *
     * @param  array{file: string, alt: string}  $photo
     */
    private function attachPhoto(User $author, ExperienceRevision $revision, array $photo): void
    {
        $path = database_path("seeders/images/{$photo['file']}");

        $stored = app(StorePhoto::class)->execute(
            $author,
            $revision,
            new UploadedFile($path, $photo['file'], 'image/jpeg', null, true),
            $photo['alt'],
            1,
        );

        $this->storedPhotos[] = $stored->path;
    }

    private function deleteStoredPhotos(): void
    {
        $disk = Storage::disk((string) config('photos.disk'));

        foreach ($this->storedPhotos as $path) {
            $disk->delete($path);
        }

        $this->storedPhotos = [];
    }

    private function currentRevision(Experience $experience): ExperienceRevision
    {
        return $experience->revisions()->orderByDesc('version_number')->firstOrFail();
    }

    // --- Armado de datos ---------------------------------------------------------

    /**
     * @param  array<string, mixed>  $scenario
     * @return array<string, mixed>
     */
    private function experienceData(array $scenario): array
    {
        $machineId = null;

        if (isset($scenario['machine'])) {
            /** @var array{0: string, 1: string} $machine */
            $machine = $scenario['machine'];
            $machineId = Machine::where(['brand' => $machine[0], 'name' => $machine[1]])->value('id');
        }

        $thickness = $scenario['thickness'] ?? null;

        return [
            'title' => $scenario['title'],
            'description' => $scenario['description'],
            'result' => $scenario['result'],
            'observations' => $scenario['observations'] ?? null,
            'design_characteristics' => $scenario['design'] ?? null,
            'material_id' => Material::where('name', $scenario['material'])->value('id'),
            'material_variant' => $scenario['variant'] ?? null,
            'material_color' => $scenario['color'] ?? null,
            'material_thickness' => $thickness,
            'material_thickness_unit' => $thickness !== null ? 'mm' : null,
            'work_type_id' => WorkType::where('name', $scenario['work_type'])->value('id'),
            // Con máquina, la tecnología sale de la máquina y la revisión la guarda en null.
            'machine_id' => $machineId,
            'laser_technology_id' => $machineId === null && isset($scenario['technology'])
                ? LaserTechnology::where('name', $scenario['technology'])->value('id')
                : null,
            'software_id' => isset($scenario['software']) ? Software::where('name', $scenario['software'])->value('id') : null,
        ];
    }

    /**
     * [nombre, valor, unidad?, observación?] → formato de StoreTechnicalParameters.
     *
     * @param  array<int, array<int, mixed>>  $parameters
     * @return array<int, array{name: string, value: string|int|float|bool, unit: string|null, value_type: string, observation: string|null, display_order: int}>
     */
    private function parameters(array $parameters, bool $withObservation = true): array
    {
        $result = [];

        foreach (array_values($parameters) as $index => $parameter) {
            /** @var string|int|float|bool $value */
            $value = $parameter[1];

            $item = [
                'name' => (string) $parameter[0],
                'value' => $value,
                'unit' => isset($parameter[2]) ? (string) $parameter[2] : null,
                'value_type' => match (true) {
                    is_bool($value) => 'boolean',
                    is_int($value), is_float($value) => 'number',
                    default => 'text',
                },
                'observation' => isset($parameter[3]) ? (string) $parameter[3] : null,
                'display_order' => $index + 1,
            ];

            // Los parámetros Hatch no admiten observación (HatchConfigurationsValidator).
            if (! $withObservation) {
                unset($item['observation']);
            }

            $result[] = $item;
        }

        /** @var array<int, array{name: string, value: string|int|float|bool, unit: string|null, value_type: string, observation: string|null, display_order: int}> */
        return $result;
    }

    /**
     * @param  array<int, array{name: string, observation?: string, parameters: array<int, array<int, mixed>>}>  $configurations
     * @return array<int, array<string, mixed>>
     */
    private function hatchConfigurations(array $configurations): array
    {
        return array_map(fn (array $configuration, int $index): array => [
            'name' => $configuration['name'],
            'observation' => $configuration['observation'] ?? null,
            'display_order' => $index + 1,
            'parameters' => $this->parameters($configuration['parameters'], withObservation: false),
        ], $configurations, array_keys($configurations));
    }

    // --- Cuentas, contraseña e idempotencia --------------------------------------

    /**
     * Contraseña de AI_DEMO_PASSWORD, o null si no está definida (se genera una aleatoria).
     */
    private function configuredPassword(): ?string
    {
        $password = config('ai.demo.demo_password');

        if (! is_string($password) || $password === '') {
            return null;
        }

        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH || strtolower($password) === 'password') {
            throw new RuntimeException(sprintf(
                'AI_DEMO_PASSWORD es demasiado simple: tiene que tener al menos %d caracteres y no puede ser "password". Cambiala o dejala vacía para generar una aleatoria.',
                self::MIN_PASSWORD_LENGTH,
            ));
        }

        return $password;
    }

    /**
     * Solo lectura. true si ya existe la carga demo completa de una corrida anterior;
     * false si no hay ningún dato demo. En cualquier otro caso aborta sin escribir.
     */
    private function existingDemoLoadIsComplete(): bool
    {
        $existing = User::whereIn('email', array_keys($this->expectedDemoRoles()))->get()->keyBy('email');

        if ($existing->isEmpty()) {
            return false;
        }

        // Una cuenta que no está en el estado demo esperado no la creó este seeder: no se toca.
        foreach ($existing as $email => $user) {
            if (! $this->isExpectedDemoAccount($user, $this->expectedDemoRoles()[$email])) {
                throw $this->foreignAccount($user);
            }
        }

        $actual = Experience::withTrashed()
            ->whereIn('user_id', $existing->pluck('id'))
            ->with('latestRevision')
            ->get()
            ->map(fn (Experience $experience): string => $this->manifestEntry(
                (string) $experience->latestRevision?->title,
                $experience->status,
                $experience->trashed(),
            ))
            ->sort()
            ->values()
            ->all();

        // Cuentas demo sin ninguna experiencia: no hay forma de saber de dónde salieron.
        if ($actual === []) {
            throw $this->foreignAccount($existing->first());
        }

        $expected = $this->expectedManifest();

        if ($existing->count() !== count($this->expectedDemoRoles()) || $actual !== $expected) {
            $missing = array_values(array_diff($expected, $actual));
            $unexpected = array_values(array_diff($actual, $expected));

            throw new RuntimeException(sprintf(
                'Carga demo incompleta: hay %d de %d cuentas demo y %d de %d experiencias esperadas (faltan o difieren %d, sobran %d). Usá una base de testing aislada y vacía.',
                $existing->count(),
                count($this->expectedDemoRoles()),
                count($actual),
                count($expected),
                count($missing),
                count($unexpected),
            ));
        }

        return true;
    }

    /** @return array<string, string> correo → único rol esperado */
    private function expectedDemoRoles(): array
    {
        return [
            self::AUTHOR_EMAIL => 'usuario',
            self::SECOND_AUTHOR_EMAIL => 'usuario',
            self::MODERATOR_EMAIL => 'administrador',
        ];
    }

    private function isExpectedDemoAccount(User $user, string $role): bool
    {
        return $user->email_verified_at !== null
            && $user->getRoleNames()->all() === [$role];
    }

    private function foreignAccount(?User $user): RuntimeException
    {
        return new RuntimeException(sprintf(
            'La cuenta %s ya existe y no fue creada por este seeder; no se modifica. Usá una base de testing aislada y vacía.',
            $user?->email,
        ));
    }

    /**
     * Carga completa esperada: título, estado y si está eliminada, de cada experiencia demo.
     *
     * @return list<string>
     */
    private function expectedManifest(): array
    {
        $entries = [];

        foreach ([...$this->approvedScenarios(), $this->ceramicScenario()] as $scenario) {
            $entries[] = $this->manifestEntry((string) $scenario['title'], Experience::STATUS_APPROVED, false);
        }

        foreach ([...$this->pendingSubmittedScenarios(), $this->draftScenario(), $this->modifiedScenario()] as $scenario) {
            $entries[] = $this->manifestEntry((string) $scenario['title'], Experience::STATUS_PENDING, false);
        }

        foreach ($this->rejectedScenarios() as $scenario) {
            $entries[] = $this->manifestEntry((string) $scenario['title'], Experience::STATUS_REJECTED, false);
        }

        $entries[] = $this->manifestEntry((string) $this->deletedScenario()['title'], Experience::STATUS_APPROVED, true);

        sort($entries);

        return $entries;
    }

    private function manifestEntry(string $title, string $status, bool $trashed): string
    {
        return $title.' | '.$status.($trashed ? ' | eliminada' : '');
    }

    /** Solo se llama dentro de la transacción y para correos que no existen. */
    private function createDemoUser(string $email, string $name, string $lastName, string $role, string $password): User
    {
        $user = User::create([
            'email' => $email,
            'name' => $name,
            'last_name' => $lastName,
            'password' => Hash::make($password),
        ]);

        $user->forceFill(['email_verified_at' => now()])->save();
        $user->assignRole($role);

        return $user;
    }

    private function printSummary(): void
    {
        $rows = Experience::withTrashed()
            ->whereIn('user_id', [$this->author->id, $this->secondAuthor->id])
            ->with(['latestRevision.material', 'latestRevision.laserTechnology', 'latestRevision.machine.laserTechnology'])
            ->orderBy('id')
            ->get()
            ->map(function (Experience $experience): array {
                $revision = $experience->latestRevision;

                return [
                    $revision?->title,
                    $revision?->material?->name,
                    // Con máquina, la tecnología sale de la máquina.
                    $revision->machine->laserTechnology->name ?? $revision?->laserTechnology?->name,
                    $experience->status.($experience->trashed() ? ' (eliminada)' : ''),
                    $revision?->version_number,
                ];
            })
            ->all();

        $this->command?->table(['Título', 'Material', 'Tecnología', 'Estado', 'Versión vigente'], $rows);
    }

    // --- Contenido (adaptado de TifTEST) -----------------------------------------

    /** @return array<int, array<string, mixed>> */
    private function approvedScenarios(): array
    {
        return [
            [
                'title' => 'Grabado fotográfico en madera de pino 3 mm - Retrato familiar',
                'description' => 'Retrato familiar grabado sobre una tabla de pino para regalo, con un láser de diodo de escritorio.',
                'material' => 'Madera', 'variant' => 'Pino', 'thickness' => 3,
                'work_type' => 'Grabado', 'machine' => ['xTool', 'D1 10W'], 'software' => 'LightBurn',
                'design' => 'Retrato en escala de grises con dithering Jarvis',
                'parameters' => [
                    ['Potencia', 60, '%'], ['Velocidad', 2000, 'mm/min'], ['Resolución', 254, 'DPI'], ['Pasadas', 1],
                    ['Enfoque', 'Superficie'], ['Aire asistido', true, null, 'Baja presión'], ['Mesa', 'Panel de panal'],
                ],
                'result' => 'Excelente detalle en tonos medios. Las zonas oscuras se carbonizan ligeramente y dan contraste. Los blancos puros quedan sin marcar.',
                'observations' => 'Preprocesar la foto con dithering Jarvis y ajustar la curva de tonos. La veta pronunciada del pino puede interferir en detalles finos. Probar primero en un retazo.',
                'photo' => ['file' => 'madera-grabado.jpg', 'alt' => 'Diseño pixelado grabado con láser sobre madera (imagen ilustrativa)'],
            ],
            [
                'title' => 'Corte limpio de acrílico transparente 3 mm - Señalética',
                'description' => 'Corte de letras y placas de señalética en acrílico transparente.',
                'material' => 'Acrílico', 'variant' => 'PMMA', 'color' => 'Transparente', 'thickness' => 3,
                'work_type' => 'Corte', 'machine' => ['Glowforge', 'Pro 45W'], 'software' => 'Glowforge App',
                'parameters' => [
                    ['Potencia', 100, '%'], ['Velocidad', 8, 'mm/s'], ['Pasadas', 1], ['Enfoque', 'Superficie'],
                    ['Aire asistido', true, null, 'Integrado en el equipo'], ['Protección', 'Papel de enmascarar en ambas caras'],
                ],
                'result' => 'Corte limpio, bordes pulidos por llama. Sin rebabas ni residuos. Medidas exactas según el diseño.',
                'observations' => 'El papel de enmascarar evita marcas de humo en la superficie; sin él, el humo mancha el acrílico y es muy difícil de limpiar. Velocidad lenta: mejor pulido, pero más tiempo.',
                'photo' => ['file' => 'acrilico-corte.jpg', 'alt' => 'Piezas de acrílico transparente cortadas con láser (imagen ilustrativa)'],
            ],
            [
                'title' => 'Grabado profundo en cuero vegetal curtido - Cartera personalizada',
                'description' => 'Grabado profundo de un diseño en la tapa de una cartera de cuero.',
                'material' => 'Cuero', 'variant' => 'Curtido vegetal', 'thickness' => 2.5,
                'work_type' => 'Grabado', 'machine' => ['Thunder Laser', 'Nova 51 80W'], 'software' => 'LightBurn',
                'design' => 'Tipografía de hasta 6 pt',
                'parameters' => [
                    ['Potencia', 25, '%'], ['Velocidad', 200, 'mm/s'], ['Resolución', 318, 'DPI'], ['Pasadas', 2],
                    ['Enfoque', -1, 'mm', 'Ligeramente desenfocado para no cortar'], ['Aire asistido', true, null, 'Presión media'],
                ],
                'result' => 'Grabado nítido, tacto agradable y buena definición en tipografía pequeña (mínimo 6 pt). El cuero no se quema ni encoge.',
                'observations' => 'El cuero vegetal reacciona muy bien al láser. Desenfocar 1 mm ensancha el haz y evita cortes accidentales. Probar la potencia en una esquina y sellar con cera o aceite después.',
                'photo' => ['file' => 'cuero-grabado.jpg', 'alt' => 'Estuche de cuero con un diseño grabado (imagen ilustrativa)'],
            ],
            [
                'title' => 'Marcado láser en acero inoxidable 304 - Códigos QR industriales',
                'description' => 'Marcado negro (annealing) de códigos QR sobre placas de acero inoxidable.',
                'material' => 'Metal', 'variant' => 'Acero inoxidable AISI 304', 'thickness' => 1.5,
                'work_type' => 'Marcado', 'machine' => ['Raycus', '20W Fibra (JPT MOPA)'], 'software' => 'EzCad2',
                'design' => 'Código QR de 20 × 20 mm',
                'parameters' => [
                    ['Potencia', 60, '%'], ['Velocidad', 800, 'mm/s'], ['Frecuencia', 30, 'kHz'], ['Ancho de pulso', 100, 'ns'],
                    ['Pasadas', 1], ['Enfoque', 'Superficie'], ['Aire asistido', false],
                ],
                'hatch' => [
                    ['name' => 'Relleno principal', 'observation' => 'Define el contraste del QR.', 'parameters' => [
                        ['Ángulo', 45, '°'], ['Intervalo', 0.03, 'mm'], ['Patrón', 'Bidireccional'],
                    ]],
                    ['name' => 'Pasada cruzada', 'parameters' => [
                        ['Ángulo', 135, '°'], ['Intervalo', 0.03, 'mm'], ['Patrón', 'Bidireccional'],
                    ]],
                ],
                'result' => 'Marcado negro de alto contraste (annealing), sin relieve, resistente a la corrosión. QR legible con un teléfono.',
                'observations' => 'Solo con láser de fibra o MOPA: el CO2 no marca acero sin recubrimiento. La frecuencia y el ancho de pulso son críticos. Desengrasar con alcohol antes.',
                'photo' => ['file' => 'acero-marcado.jpg', 'alt' => 'Pieza de acero inoxidable con texto marcado con láser (imagen ilustrativa)'],
            ],
            [
                'title' => 'Corte de MDF 6 mm - Caja con uniones finger joint',
                'description' => 'Corte de piezas para una caja con uniones finger joint.',
                'material' => 'MDF', 'variant' => 'Fibra de densidad media', 'thickness' => 6,
                'work_type' => 'Corte', 'machine' => ['OMTech', '80W CO2 (Ruida)'], 'software' => 'LightBurn',
                'parameters' => [
                    ['Potencia', 85, '%'], ['Velocidad', 12, 'mm/s'], ['Pasadas', 1], ['Enfoque', 'Superficie'],
                    ['Aire asistido', true, null, 'Alta presión'], ['Compensación de kerf', 0.15, 'mm'],
                ],
                'result' => 'Corte limpio, uniones ajustadas a presión. Carbonización mínima en los bordes. Estructura rígida.',
                'observations' => 'El MDF genera mucho humo y residuos: la extracción potente es obligatoria. El aire asistido a alta presión limpia el corte y reduce la carbonización.',
                'photo' => ['file' => 'mdf-corte.jpg', 'alt' => 'Cabezal láser cortando formas en una placa de fibra de densidad media (imagen ilustrativa)'],
            ],
            [
                'title' => 'Grabado en vidrio (vaso cervecero) - Efecto esmerilado',
                'description' => 'Grabado con efecto esmerilado en vasos cerveceros usando eje rotativo.',
                'material' => 'Vidrio', 'variant' => 'Sodocálcico, vaso cilíndrico',
                'work_type' => 'Grabado', 'machine' => ['OMTech', '50W CO2 + Rotary Axis'], 'software' => 'LightBurn',
                'parameters' => [
                    ['Potencia', 15, '%'], ['Velocidad', 250, 'mm/s'], ['Resolución', 254, 'DPI'], ['Pasadas', 1],
                    ['Aire asistido', false, null, 'Evita la condensación'], ['Eje rotativo', true], ['Máscara', 'Cinta de papel húmeda'],
                ],
                'result' => 'Efecto esmerilado uniforme y diseño nítido. Sin astillado ni grietas.',
                'observations' => 'Poner cinta de papel húmeda sobre el área a grabar: el agua disipa el calor y evita microfisuras. Calibrar el rotativo con la circunferencia real.',
                'photo' => ['file' => 'vidrio-grabado.jpg', 'alt' => 'Copa de vidrio con un diseño grabado (imagen ilustrativa)'],
            ],
            [
                // Sin máquina: solo la tecnología.
                'title' => 'Corte y grabado en cartón ondulado 4 mm - Prototipos de packaging',
                'description' => 'Prototipos de packaging con corte y medio corte para los pliegues, con un láser de diodo.',
                'material' => 'Cartón', 'variant' => 'Ondulado, onda B', 'thickness' => 4,
                'work_type' => 'Corte y grabado', 'technology' => 'Diodo', 'software' => 'LaserGRBL',
                'parameters' => [
                    ['Potencia de corte', 100, '%'], ['Velocidad de corte', 400, 'mm/min'], ['Pasadas de corte', 2],
                    ['Potencia de medio corte', 20, '%', 'Para los pliegues'], ['Velocidad de medio corte', 3000, 'mm/min'], ['Aire asistido', true],
                ],
                'result' => 'Corte limpio sin chamuscar. El medio corte marca bien los pliegues. Prototipos listos en minutos.',
                'observations' => 'El cartón es inflamable: nunca dejar el equipo sin supervisión. El aire asistido ayuda a apagar microllamas.',
                'photo' => ['file' => 'carton-corte.jpg', 'alt' => 'Cubo de cartón de doble pared cortado con láser, con uniones dentadas (imagen ilustrativa)'],
            ],
            [
                'title' => 'Grabado en pizarra natural - Posavasos',
                'description' => 'Grabado de un diseño lineal sobre posavasos de pizarra natural.',
                'material' => 'Piedra', 'variant' => 'Pizarra natural', 'color' => 'Gris oscuro', 'thickness' => 5,
                'work_type' => 'Grabado', 'machine' => ['Thunder Laser', 'Nova 35 60W'], 'software' => 'LightBurn',
                'parameters' => [
                    ['Potencia', 30, '%'], ['Velocidad', 300, 'mm/s'], ['Resolución', 300, 'DPI'], ['Pasadas', 1],
                    ['Enfoque', 'Superficie'], ['Aire asistido', true],
                ],
                'result' => 'El grabado queda gris claro sobre el fondo oscuro, con buen contraste y sin fisuras.',
                'observations' => 'Limpiar el polvo con un paño húmedo después de grabar. Un poco de aceite realza el contraste.',
                'photo' => ['file' => 'piedra-grabado.jpg', 'alt' => 'Diseño grabado con láser sobre piedra (imagen ilustrativa)'],
            ],
            [
                // Sin máquina y con Hatch: láser UV.
                'title' => 'Marcado UV en vidrio borosilicato - Frascos de laboratorio',
                'description' => 'Marcado de escalas y códigos en frascos de vidrio borosilicato con un láser UV.',
                'material' => 'Vidrio', 'variant' => 'Borosilicato, frasco de laboratorio', 'color' => 'Transparente',
                'work_type' => 'Marcado', 'technology' => 'UV', 'software' => 'EzCad2',
                'parameters' => [
                    ['Potencia', 80, '%'], ['Velocidad', 1000, 'mm/s'], ['Frecuencia', 40, 'kHz'], ['Pasadas', 2],
                ],
                'hatch' => [
                    ['name' => 'Relleno fino', 'parameters' => [
                        ['Ángulo', 0, '°'], ['Intervalo', 0.02, 'mm'], ['Patrón', 'Unidireccional'],
                    ]],
                ],
                'result' => 'Marcado blanco fino y legible, sin microfisuras gracias a la baja carga térmica.',
                'observations' => 'El borosilicato resiste mejor el choque térmico que el vidrio común, pero con CO2 graba peor; el UV da un marcado más fino.',
                'photo' => ['file' => 'vidrio-grabado.jpg', 'alt' => 'Vidrio con un diseño grabado; ilustra el marcado sobre vidrio'],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function ceramicScenario(): array
    {
        return [
            'title' => 'Grabado en cerámica (bizcocho) - Azulejos decorativos',
            'description' => 'Grabado decorativo sobre azulejos de bizcocho antes del esmaltado.',
            'material' => 'Cerámica', 'variant' => 'Bizcocho / porcelana cruda',
            'work_type' => 'Grabado', 'machine' => ['Thunder Laser', 'Nova 35 60W'], 'software' => 'LightBurn',
            'design' => 'Azulejo de 15 × 15 cm',
            'parameters' => [
                ['Potencia', 12, '%'], ['Velocidad', 400, 'mm/s'], ['Resolución', 318, 'DPI'], ['Pasadas', 1],
                ['Enfoque', 'Superficie'], ['Aire asistido', true, null, 'Baja presión'],
            ],
            'result' => 'Grabado limpio, contraste blanco sobre arcilla. Se puede esmaltar encima después.',
            'observations' => 'Solo en estado "bizcocho" (ya cocido una vez, poroso). NO esmaltado previo. El polvo cerámico es tóxico: usar mascarilla FFP3 y extracción. Probar primero en el reverso.',
            'photo' => ['file' => 'piedra-grabado.jpg', 'alt' => 'Diseño grabado con láser sobre piedra; ilustra el grabado en materiales minerales'],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function pendingSubmittedScenarios(): array
    {
        return [
            [
                'title' => 'Corte de papel kraft 300 g - Tarjetas troqueladas',
                'description' => 'Tarjetas de invitación con calado fino en papel kraft.',
                'material' => 'Papel', 'variant' => 'Kraft 300 g/m²',
                'work_type' => 'Corte', 'machine' => ['xTool', 'D1 10W'], 'software' => 'LightBurn',
                'parameters' => [['Potencia', 40, '%'], ['Velocidad', 1500, 'mm/min'], ['Pasadas', 1]],
                'result' => 'Calado limpio con bordes apenas tostados.',
                'photo' => ['file' => 'carton-corte.jpg', 'alt' => 'Pieza de cartón cortada con láser; ilustra el corte de papel y cartón'],
            ],
            [
                'title' => 'Grabado en madera de bambú - Tablas de cocina',
                'description' => 'Grabado de un logo en tablas de cocina de bambú.',
                'material' => 'Madera', 'variant' => 'Bambú', 'thickness' => 15,
                'work_type' => 'Grabado', 'machine' => ['OMTech', '60W CO2 (Ruida RDC6445)'], 'software' => 'LightBurn',
                'parameters' => [['Potencia', 22, '%'], ['Velocidad', 350, 'mm/s'], ['Resolución', 300, 'DPI']],
                'result' => 'Grabado oscuro y parejo; las uniones del bambú marcan distinto.',
                'photo' => ['file' => 'madera-grabado.jpg', 'alt' => 'Diseño grabado con láser sobre madera (imagen ilustrativa)'],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function draftScenario(): array
    {
        return [
            'title' => 'Corte de acrílico 5 mm - Borrador',
            'description' => 'Pruebas de corte en acrílico de 5 mm, todavía en preparación.',
            'material' => 'Acrílico', 'variant' => 'PMMA', 'color' => 'Negro', 'thickness' => 5,
            'work_type' => 'Corte', 'machine' => ['OMTech', '80W CO2 (Ruida)'], 'software' => 'LightBurn',
            'parameters' => [['Potencia', 70, '%'], ['Velocidad', 6, 'mm/s']],
            'result' => 'Pendiente de completar.',
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function rejectedScenarios(): array
    {
        return [
            [
                // Goma tiene solo esta experiencia, rechazada.
                'title' => 'Grabado en goma EVA 5 mm - Sellos',
                'description' => 'Prueba de sellos grabados en goma EVA para estampar.',
                'material' => 'Goma', 'variant' => 'Goma EVA', 'thickness' => 5,
                'work_type' => 'Grabado', 'machine' => ['xTool', 'D1 10W'], 'software' => 'LightBurn',
                'parameters' => [['Potencia', 60, '%'], ['Pasadas', 2]],
                'result' => 'Relieve definido, bordes algo derretidos.',
                'photo' => ['file' => 'cuero-grabado.jpg', 'alt' => 'Material blando con un diseño grabado (imagen ilustrativa)'],
                'rejection' => [
                    'reason' => 'Faltan parámetros de velocidad',
                    'observation' => 'Indicá la velocidad utilizada para que otros puedan reproducir el resultado.',
                ],
            ],
            [
                'title' => 'Marcado en aluminio anodizado negro - Placas identificatorias',
                'description' => 'Marcado blanco sobre placas de aluminio anodizado.',
                'material' => 'Metal', 'variant' => 'Aluminio anodizado', 'color' => 'Negro', 'thickness' => 1,
                'work_type' => 'Marcado', 'machine' => ['Raycus', '20W Fibra (JPT MOPA)'], 'software' => 'EzCad2',
                'parameters' => [['Potencia', 30, '%'], ['Velocidad', 1500, 'mm/s'], ['Frecuencia', 60, 'kHz']],
                'result' => 'Marcado blanco brillante sobre el anodizado.',
                // La foto es de madera a propósito: motiva el rechazo.
                'photo' => ['file' => 'madera-grabado.jpg', 'alt' => 'Diseño grabado sobre madera'],
                'rejection' => [
                    'reason' => 'La foto no corresponde al resultado',
                    'observation' => 'La fotografía muestra un grabado en madera; subí una foto de la placa de aluminio marcada.',
                ],
            ],
        ];
    }

    /** @return array{title: string, description: string, result: string, material: string, variant: string, thickness: int, work_type: string, machine: array{0: string, 1: string}, software: string, parameters: array<int, array<int, mixed>>, photo: array{file: string, alt: string}} */
    private function modifiedScenario(): array
    {
        return [
            'title' => 'Grabado en madera de haya - Posavasos personalizados',
            'description' => 'Grabado de nombres en posavasos de haya.',
            'material' => 'Madera', 'variant' => 'Haya', 'thickness' => 8,
            'work_type' => 'Grabado', 'machine' => ['OMTech', '60W CO2 (Ruida RDC6445)'], 'software' => 'LightBurn',
            'parameters' => [['Potencia', 20, '%'], ['Velocidad', 300, 'mm/s'], ['Resolución', 254, 'DPI'], ['Pasadas', 1]],
            'result' => 'Grabado marrón claro, parejo.',
            'photo' => ['file' => 'madera-grabado.jpg', 'alt' => 'Diseño grabado con láser sobre madera (imagen ilustrativa)'],
        ];
    }

    /** @return array<string, mixed> */
    private function deletedScenario(): array
    {
        return [
            'title' => 'Corte de acrílico espejado 3 mm - Espejos decorativos',
            'description' => 'Corte de espejos decorativos en acrílico espejado dorado.',
            'material' => 'Acrílico', 'variant' => 'Acrílico espejado', 'color' => 'Dorado', 'thickness' => 3,
            'work_type' => 'Corte', 'machine' => ['Glowforge', 'Pro 45W'], 'software' => 'Glowforge App',
            'parameters' => [['Potencia', 100, '%'], ['Velocidad', 10, 'mm/s'], ['Pasadas', 1]],
            'result' => 'Corte limpio; la capa espejada no se daña si se corta con la cara espejada hacia abajo.',
            'photo' => ['file' => 'acrilico-corte.jpg', 'alt' => 'Piezas de acrílico cortadas con láser (imagen ilustrativa)'],
        ];
    }
}
