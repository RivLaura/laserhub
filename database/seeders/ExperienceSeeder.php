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
use App\Actions\Experiences\ValidatePhotoUpload;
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
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * @phpstan-type Scenario array{author: string, title: string, material: string, variant: string, work: string, laser: string, software: string, description: string, result: string, image: string, note: string, settings?: array{int, int}, direct_technology?: true, rejection?: array{string, string}, thickness?: float|int, color?: string, state?: 'corrected'|'pending'|'rejected'|'draft'|'modified'|'deleted'}
 */
class ExperienceSeeder extends Seeder
{
    use WithoutModelEvents;

    private const string SIMULATION = 'Caso ficticio del TIF. La imagen es una simulación y los datos técnicos son ilustrativos.';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        DB::transaction(function (): void {
            $users = User::whereIn('email', array_keys(UserSeeder::PROFILES))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('email');

            if ($this->checkCompatibility()) {
                $this->command?->info('Las experiencias de demostración ya existen.');

                return;
            }

            $moderator = $users->get(UserSeeder::ADMIN_EMAIL);
            if ($moderator === null || $users->count() !== count(UserSeeder::PROFILES)) {
                throw new RuntimeException('Ejecutá UserSeeder antes de cargar las experiencias.');
            }

            foreach ($this->scenarios() as $asset => $scenario) {
                $author = $users->get($scenario['author']) ?? throw new RuntimeException('Falta una cuenta autora de la demostración.');
                $this->seedScenario($author, $moderator, $asset, $scenario);
            }
        });
    }

    /** Comprueba las dependencias de solo lectura antes de que SampleDataSeeder inicie la carga. */
    public function checkCompatibility(): bool
    {
        if (User::whereIn('email', [AiExperienceSeeder::AUTHOR_EMAIL, AiExperienceSeeder::SECOND_AUTHOR_EMAIL, AiExperienceSeeder::MODERATOR_EMAIL])->exists()) {
            throw new RuntimeException('La base contiene cuentas de los fixtures de IA.');
        }

        foreach (User::whereIn('email', array_keys(UserSeeder::PROFILES))->get() as $user) {
            $profile = UserSeeder::PROFILES[$user->email] ?? throw new RuntimeException(
                "El correo {$user->email} es incompatible con el conjunto de demostración.",
            );
            [$name, $lastName, $role, $verified] = $profile;

            if ($user->name !== $name || $user->last_name !== $lastName || $user->getRoleNames()->all() !== [$role]
                || $user->hasVerifiedEmail() !== $verified) {
                throw new RuntimeException("La cuenta {$user->email} es incompatible con el conjunto de demostración.");
            }
        }

        $scenarios = $this->scenarios();
        $existing = Experience::withTrashed()->with(['user', 'revisions' => fn ($revisions) => $revisions->where('version_number', 1)])->get();
        if ($existing->isNotEmpty()) {
            $expected = array_column($scenarios, 'author', 'title');
            $matched = [];

            foreach ($existing as $experience) {
                $title = $experience->revisions->first()?->title;

                if ($title === null || isset($matched[$title]) || ($expected[$title] ?? null) !== $experience->user?->email) {
                    throw new RuntimeException('La base contiene experiencias incompatibles con la demostración.');
                }

                $matched[$title] = true;
            }

            if (count($matched) !== count($expected)) {
                throw new RuntimeException('La carga de experiencias de demostración está incompleta.');
            }

            return true;
        }

        $hashes = [];
        foreach (array_keys($scenarios) as $asset) {
            $file = $this->photoFile($asset);
            app(ValidatePhotoUpload::class)->execute($file);
            $hash = hash_file('sha256', $file->getPathname());

            if ($hash === false || isset($hashes[$hash])) {
                throw new RuntimeException("La imagen {$asset} es ilegible o está repetida.");
            }

            $hashes[$hash] = true;
        }

        return false;
    }

    /** @param Scenario $scenario */
    protected function seedScenario(User $author, User $moderator, string $asset, array $scenario): void
    {
        $machineId = null;
        $technologyId = null;

        if ($scenario['direct_technology'] ?? false) {
            $technologyId = LaserTechnology::where(['name' => $scenario['laser'], 'active' => true])->firstOrFail()->id;
        } else {
            [$brand, $model] = CatalogSeeder::MACHINES[$scenario['laser']];
            $machineId = Machine::where(['brand' => $brand, 'name' => $model, 'active' => true])->firstOrFail()->id;
        }

        $material = Material::where(['name' => $scenario['material'], 'active' => true])->firstOrFail();
        $workType = WorkType::where(['name' => $scenario['work'], 'active' => true])->firstOrFail();
        $software = Software::where(['name' => $scenario['software'], 'version' => null, 'active' => true])->firstOrFail();
        $experience = app(CreateExperience::class)->execute($author, [
            'title' => $scenario['title'],
            'description' => $scenario['description'],
            'result' => $scenario['result'],
            'observations' => self::SIMULATION.' '.$scenario['note'],
            'material_id' => $material->id,
            'material_variant' => $scenario['variant'],
            'material_color' => $scenario['color'] ?? null,
            'material_thickness' => $scenario['thickness'] ?? null,
            'material_thickness_unit' => isset($scenario['thickness']) ? 'mm' : null,
            'work_type_id' => $workType->id,
            'machine_id' => $machineId,
            'laser_technology_id' => $technologyId,
            'software_id' => $software->id,
        ]);
        $revision = $experience->revisions()->firstOrFail();
        $parameters = [
            ['name' => 'Modo', 'value' => $scenario['work'], 'value_type' => 'text', 'display_order' => 1],
        ];

        if (isset($scenario['settings'])) {
            [$power, $speed] = $scenario['settings'];
            $parameters[] = ['name' => 'Potencia', 'value' => $power, 'unit' => '%', 'value_type' => 'number', 'observation' => 'Valor simulado para el TIF.', 'display_order' => 2];
            $parameters[] = ['name' => 'Velocidad', 'value' => $speed, 'unit' => 'mm/s', 'value_type' => 'number', 'observation' => 'Valor simulado para el TIF.', 'display_order' => 3];
        }

        app(StoreTechnicalParameters::class)->execute($author, $revision, $parameters);

        if (in_array($scenario['laser'], ['Fibra', 'UV'], true)) {
            app(StoreHatchConfigurations::class)->execute($author, $revision, [[
                'name' => 'Relleno de muestra',
                'observation' => 'Configuración ilustrativa del dibujo.',
                'display_order' => 1,
                'parameters' => [['name' => 'Patrón', 'value' => 'Líneas paralelas', 'value_type' => 'text', 'display_order' => 1]],
            ]]);
        }

        $this->attachPhoto($author, $revision, $asset, $scenario['image']);
        $state = $scenario['state'] ?? null;

        if ($state === 'draft') {
            return;
        }

        $revision = app(SubmitExperienceRevision::class)->execute($author, $revision);
        if ($state === 'pending') {
            return;
        }

        if ($state === 'rejected') {
            [$reason, $feedback] = $scenario['rejection'] ?? throw new RuntimeException('Falta el motivo del rechazo simulado.');
            app(RejectExperienceRevision::class)->execute($moderator, $revision, $reason, $feedback);

            return;
        }

        if ($state === 'corrected') {
            app(RejectExperienceRevision::class)->execute($moderator, $revision, 'Falta identificar el acabado de la pieza', 'Aclarar si el azulejo estaba esmaltado.');
            $revision = app(CreateRejectedExperienceCorrection::class)->execute($author, $revision);
            app(UpdateExperienceRevision::class)->execute($author, $revision, [
                'observations' => self::SIMULATION.' La muestra representa un azulejo de bizcocho poroso sin esmalte. El resultado de un azulejo esmaltado queda fuera de este ejemplo.',
            ]);
            $this->attachPhoto($author, $revision, $asset, $scenario['image']);
            app(ResubmitRejectedExperience::class)->execute($author, $revision->refresh());
        }

        app(ApproveExperienceRevision::class)->execute($moderator, $revision->refresh(), 'La descripción y el resultado simulado son coherentes con la muestra.');

        if ($state === 'modified') {
            $modified = app(ResubmitApprovedExperience::class)->execute($author, $revision->refresh(), [
                'result' => 'La palabra TALLER quedó centrada y las dos hojas quedaron parejas. Actualicé la ficha para aclarar que la pieza de la imagen se muestra de frente.',
            ]);
            $this->attachPhoto($author, $modified, $asset, $scenario['image']);
            app(SubmitExperienceRevision::class)->execute($author, $modified->refresh());
        }

        if ($state === 'deleted') {
            app(DeleteExperience::class)->execute($author, $experience->refresh());
        }
    }

    protected function photoFile(string $asset): UploadedFile
    {
        $filename = "demo-{$asset}.jpg";
        $path = database_path("seeders/images/{$filename}");

        if (! is_file($path)) {
            throw new RuntimeException("Falta la imagen de demostración {$filename}.");
        }

        return new UploadedFile($path, $filename, 'image/jpeg', null, true);
    }

    protected function attachPhoto(User $author, ExperienceRevision $revision, string $asset, string $description): void
    {
        app(StorePhoto::class)->execute($author, $revision, $this->photoFile($asset), 'Imagen simulada: '.$description, 1);
    }

    /** @return array<string, Scenario> */
    protected function scenarios(): array
    {
        $lucia = UserSeeder::FIRST_AUTHOR_EMAIL;
        $martin = UserSeeder::SECOND_AUTHOR_EMAIL;

        return [
            'llaveros-pino' => [
                'author' => $lucia, 'title' => 'Llaveros de pino con nombres para regalar',
                'material' => 'Madera', 'variant' => 'Pino', 'thickness' => 3, 'work' => 'Grabado', 'laser' => 'Diodo', 'software' => 'LightBurn',
                'settings' => [28, 45],
                'description' => 'Me pidieron dos llaveros para regalar. Elegí pino claro y grabé los nombres Ana y Leo en piezas rectangulares.',
                'result' => 'Los nombres quedaron oscuros y se leen a primera vista. La veta sigue visible alrededor de las letras.',
                'note' => 'Usé nombres cortos para dejar espacio entre el grabado y la argolla.',
                'image' => 'Dos llaveros rectangulares de pino claro con nombres grabados y argollas metálicas.',
            ],
            'acero' => [
                'author' => $martin, 'title' => 'Placa de acero inoxidable para identificar una pieza del taller',
                'material' => 'Metal', 'variant' => 'Acero inoxidable AISI 304', 'thickness' => 1.5, 'work' => 'Marcado', 'laser' => 'Fibra', 'software' => 'EzCad2',
                'settings' => [34, 700],
                'description' => 'Armé una placa de identificación con un dibujo parecido a un código QR y una serie ficticia.',
                'result' => 'El recuadro y la serie oscura contrastan con el acero cepillado.',
                'note' => 'Dejé libres las esquinas para los tornillos. El código es de muestra.',
                'image' => 'Placa de acero cepillado con código de muestra, serie oscura y cuatro perforaciones.',
            ],
            'mdf' => [
                'author' => $martin, 'title' => 'Cajita de MDF para presentar un regalo',
                'material' => 'MDF', 'variant' => 'Fibra de densidad media', 'thickness' => 6, 'work' => 'Corte', 'laser' => 'CO2', 'software' => 'LightBurn',
                'settings' => [56, 14],
                'description' => 'Quería presentar un regalo chico en una caja abierta. Dibujé los laterales con dientes para probar el encastre.',
                'result' => 'Las cuatro paredes encastraron y la caja quedó derecha. El canto oscuro enmarca las esquinas.',
                'note' => 'La dejé sin pintar porque quería que quedaran a la vista las uniones.',
                'image' => 'Caja abierta de MDF crudo con cantos oscuros y uniones dentadas.',
            ],
            'sodocalcico' => [
                'author' => $lucia, 'title' => 'Vaso personalizado con montañas para un cumpleaños',
                'material' => 'Vidrio', 'variant' => 'Sodocálcico, vaso cilíndrico', 'color' => 'Transparente', 'work' => 'Grabado', 'laser' => 'CO2', 'software' => 'LightBurn',
                'settings' => [19, 180],
                'description' => 'Para un cumpleaños elegí un vaso recto y una silueta de montañas en un solo lado.',
                'result' => 'El dibujo quedó mate. Sobre un fondo oscuro se distinguen mejor las cumbres.',
                'note' => 'Dejé el otro lado del vaso liso para que el motivo quedara bien localizado.',
                'image' => 'Vaso cilíndrico transparente con montañas esmeriladas sobre fondo oscuro.',
            ],
            'taza-borosilicato' => [
                'author' => $martin, 'title' => 'Taza de borosilicato personalizada con un nombre y una estrella',
                'material' => 'Vidrio', 'variant' => 'Borosilicato, taza transparente', 'color' => 'Transparente', 'work' => 'Marcado', 'laser' => 'UV', 'software' => 'EzCad2',
                'direct_technology' => true, 'settings' => [26, 370],
                'description' => 'Personalicé una taza con el nombre Luna y una estrella chica en el frente, con el asa a un lado.',
                'result' => 'El nombre y la estrella se ven mate sobre el vidrio transparente.',
                'note' => 'Con un fondo oscuro el nombre se distingue bien incluso con la taza vacía.',
                'image' => 'Taza transparente con asa y el nombre Luna junto a una estrella en acabado mate.',
            ],
            'carton' => [
                'author' => $lucia, 'title' => 'Caja de cartón con encastres para un emprendimiento',
                'material' => 'Cartón', 'variant' => 'Ondulado, onda B', 'thickness' => 4, 'work' => 'Corte y grabado', 'laser' => 'Diodo', 'software' => 'LaserGRBL',
                'direct_technology' => true, 'settings' => [32, 16],
                'description' => 'Armé un prototipo de empaque para un emprendimiento. Usé pestañas de encastre y una hoja grabada como detalle en la tapa.',
                'result' => 'La caja cerró sin cinta y la hoja quedó visible sobre el cartón.',
                'note' => 'Dejé la tapa libre alrededor de la hoja para agregar una etiqueta después.',
                'image' => 'Caja de cartón ondulado con ranuras cortadas y un motivo de hojas en la tapa.',
            ],
            'ceramica' => [
                'author' => $lucia, 'title' => 'Azulejo decorativo de cerámica con una flor',
                'material' => 'Cerámica', 'variant' => 'Bizcocho sin esmaltar', 'work' => 'Grabado', 'laser' => 'CO2', 'software' => 'LightBurn',
                'settings' => [23, 220], 'state' => 'corrected',
                'description' => 'Preparé un azulejo decorativo con una flor sencilla y registré cómo se veía el dibujo sobre la superficie clara.',
                'result' => 'El motivo quedó oscuro y poco profundo. La textura porosa se ve entre las líneas.',
                'note' => 'Dejé un margen claro alrededor de la flor.',
                'image' => 'Azulejo claro y mate con un dibujo floral de líneas finas.',
            ],
            'numeradores' => [
                'author' => $martin, 'title' => 'Numeradores de mesa en acrílico para un evento',
                'material' => 'Acrílico', 'variant' => 'PMMA', 'color' => 'Transparente', 'thickness' => 3, 'work' => 'Corte y grabado', 'laser' => 'CO2', 'software' => 'LightBurn',
                'settings' => [44, 12],
                'description' => 'Preparé los numeradores 04, 05 y 06 para un evento. Cada placa se sostiene con una base de acrílico.',
                'result' => 'Los números mate se distinguen de frente y las placas se mantienen de pie.',
                'note' => 'Elegí números grandes para que se lean desde el pasillo.',
                'image' => 'Tres numeradores transparentes con bases y cifras grabadas 04, 05 y 06.',
            ],
            'etiquetas-cuero' => [
                'author' => $lucia, 'title' => 'Etiquetas de cuero vegetal con nombres',
                'material' => 'Cuero', 'variant' => 'Curtido vegetal', 'thickness' => 2.5, 'work' => 'Grabado', 'laser' => 'CO2', 'software' => 'LightBurn',
                'settings' => [24, 170],
                'description' => 'Preparé etiquetas para identificar regalos. Grabé un nombre y una hoja chica en cada tira de cuero.',
                'result' => 'Las letras quedaron oscuras y el motivo se reconoce sin perder la textura del cuero.',
                'note' => 'Dejé el agujero y el cordón fuera del área del nombre.',
                'image' => 'Etiquetas rectangulares de cuero color suela con nombres grabados, orificios y cordón.',
            ],
            'pizarra' => [
                'author' => $martin, 'title' => 'Posavasos de pizarra con una brújula grabada',
                'material' => 'Piedra', 'variant' => 'Pizarra natural', 'thickness' => 5, 'color' => 'Gris oscuro', 'work' => 'Grabado', 'laser' => 'CO2', 'software' => 'LightBurn',
                'settings' => [20, 190],
                'description' => 'Personalicé un posavasos de pizarra con una brújula centrada y dejé libre el borde irregular.',
                'result' => 'Las líneas claras se distinguen sobre la piedra oscura.',
                'note' => 'El espacio alrededor del dibujo deja a la vista la textura de la piedra.',
                'image' => 'Posavasos de pizarra oscura con borde natural y una brújula grabada.',
            ],
            'termo' => [
                'author' => $martin, 'title' => 'Termo de acero inoxidable con nombre y montañas',
                'material' => 'Metal', 'variant' => 'Acero inoxidable', 'work' => 'Marcado', 'laser' => 'Fibra', 'software' => 'EzCad2',
                'settings' => [31, 640],
                'description' => 'Personalicé un termo de acero con el nombre Martín y una silueta de montañas para distinguirlo en el trabajo.',
                'result' => 'El dibujo oscuro y el nombre destacan sobre el cuerpo cepillado.',
                'note' => 'Concentré el diseño en un solo lado para que se vea completo al sostener el termo.',
                'image' => 'Termo alto de acero cepillado con el nombre Martín y una silueta de montañas.',
            ],
            'mate' => [
                'author' => $lucia, 'title' => 'Mate de acero inoxidable con iniciales',
                'material' => 'Metal', 'variant' => 'Acero inoxidable', 'work' => 'Marcado', 'laser' => 'Fibra', 'software' => 'EzCad2',
                'settings' => [29, 615],
                'description' => 'Preparé un mate para regalar y elegí las iniciales LC para el frente.',
                'result' => 'Las iniciales se leen sobre el acero con un contraste oscuro discreto.',
                'note' => 'El diseño deja espacio alrededor de las letras para que no compitan con los reflejos del mate.',
                'image' => 'Mate de acero cepillado con bombilla e iniciales LC marcadas sobre el cuerpo.',
            ],
            'maqueta' => [
                'author' => $martin, 'title' => 'Maqueta de vivienda en MDF con ambientes a la vista',
                'material' => 'MDF', 'variant' => 'Fibra de densidad media', 'thickness' => 3, 'work' => 'Corte', 'laser' => 'CO2', 'software' => 'LightBurn',
                'settings' => [48, 19],
                'description' => 'Armé una maqueta sencilla para mostrar la distribución de una vivienda. Dejé el techo abierto para ver las divisiones.',
                'result' => 'Las paredes y los tabiques quedaron en pie y se distinguen las aberturas.',
                'note' => 'Preferí dejar el MDF crudo para que se noten los encastres.',
                'image' => 'Maqueta de vivienda en MDF crudo con tabiques, aberturas y techo abierto.',
            ],
            'bambu' => [
                'author' => $lucia, 'title' => 'Llavero de bambú con un sol grabado',
                'material' => 'Madera', 'variant' => 'Bambú', 'work' => 'Grabado', 'laser' => 'CO2', 'software' => 'LightBurn',
                'settings' => [21, 145], 'state' => 'pending',
                'description' => 'Probé un dibujo de sol para un llavero decorativo de bambú y envié la ficha a revisión.',
                'result' => 'Se reconoce el sol, aunque algunos de los rayos finos tienen menos contraste.',
                'note' => 'Dejé la argolla fuera del dibujo para que el frente se vea despejado.',
                'image' => 'Llavero de bambú con veta en franjas, argolla y un sol grabado.',
            ],
            'eva' => [
                'author' => $lucia, 'title' => 'Adorno de goma EVA con forma de estrella',
                'material' => 'Goma', 'variant' => 'Goma EVA', 'color' => 'Verde', 'work' => 'Grabado', 'laser' => 'Diodo', 'software' => 'LightBurn',
                'state' => 'rejected',
                'rejection' => ['Resultado insuficientemente documentado', 'Describí la zona irregular y aclará qué parte del trabajo representa la imagen simulada.'],
                'description' => 'Armé una ficha de prueba para un adorno de espuma EVA con forma de estrella y un dibujo superficial.',
                'result' => 'La simulación muestra una zona más oscura cerca de un borde y el motivo se ve irregular.',
                'note' => 'Esta ficha describe la apariencia de una muestra ficticia. No incluye parámetros operativos.',
                'image' => 'Adorno de espuma EVA verde en forma de estrella con dibujo tenue y una zona oscura.',
            ],
            'aluminio' => [
                'author' => $martin, 'title' => 'Placa de aluminio anodizado para el inventario del taller',
                'material' => 'Metal', 'variant' => 'Aluminio anodizado', 'color' => 'Negro', 'work' => 'Marcado', 'laser' => 'Fibra', 'software' => 'EzCad2',
                'settings' => [30, 650], 'state' => 'rejected',
                'rejection' => ['El identificador no se lee completo', 'Aclarar la pérdida de contraste del último dígito antes de volver a enviar la ficha.'],
                'description' => 'Preparé una placa negra con el identificador M-042 para organizar un cajón de herramientas.',
                'result' => 'Se alcanza a leer M-04. El último dígito apenas se distingue.',
                'note' => 'La destinaba a inventario, así que importa que se lea el código completo.',
                'image' => 'Placa negra de aluminio anodizado con perforaciones y una serie de contraste desigual.',
            ],
            'llavero-acrilico' => [
                'author' => $martin, 'title' => 'Primer recorte de un llavero de acrílico negro',
                'material' => 'Acrílico', 'variant' => 'PMMA', 'color' => 'Negro', 'thickness' => 5, 'work' => 'Corte', 'laser' => 'CO2', 'software' => 'LightBurn',
                'settings' => [47, 16], 'state' => 'draft',
                'description' => 'Guardé en borrador una primera pieza rectangular con esquinas redondeadas y agujero para la argolla.',
                'result' => 'La pieza quedó lisa y ya tiene argolla. La cara está sin personalizar.',
                'note' => 'Todavía estoy decidiendo qué diseño va en el frente.',
                'image' => 'Llavero de acrílico negro con la cara lisa, esquinas redondeadas y argolla metálica.',
            ],
            'haya' => [
                'author' => $lucia, 'title' => 'Cartel decorativo de haya para la entrada del taller',
                'material' => 'Madera', 'variant' => 'Haya', 'work' => 'Grabado', 'laser' => 'CO2', 'software' => 'LightBurn',
                'settings' => [23, 155], 'state' => 'modified',
                'description' => 'Hice un cartel de haya con la palabra Taller y dos hojas chicas para decorar la entrada.',
                'result' => 'El texto oscuro quedó legible sobre la madera clara.',
                'note' => 'Dejé espacio libre a ambos lados para enmarcar el texto.',
                'image' => 'Cartel claro de haya con la palabra Taller y una hoja grabada a cada lado.',
            ],
            'espejado' => [
                'author' => $lucia, 'title' => 'Estrella colgante de acrílico espejado dorado',
                'material' => 'Acrílico', 'variant' => 'Acrílico espejado', 'color' => 'Dorado', 'thickness' => 3, 'work' => 'Corte', 'laser' => 'CO2', 'software' => 'LightBurn',
                'settings' => [41, 15], 'state' => 'deleted',
                'description' => 'Corté una estrella espejada con un agujero para pasar una cinta. Después retiré la ficha porque el pedido pasó a otro diseño.',
                'result' => 'La estrella conserva el reflejo en la cara dorada y quedó lista para colgar.',
                'note' => 'La cinta fina deja casi todo el frente a la vista.',
                'image' => 'Estrella dorada de acrílico espejado con cinta blanca y superficie reflectante.',
            ],
        ];
    }
}
