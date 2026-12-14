<?php

/*
 * SCRUM-216 (commit 1) — Componentes de presentación de "Mis experiencias":
 * <x-experience-status-badge>, <x-my-experiences.revision-history> y <x-my-experiences.revision-detail>.
 * Se renderizan con Blade::render y datos con la forma que devuelve GetOwnExperienceDetail (sin base de datos).
 * Las aserciones usan data-*, aria-current, href, datetime y orden; no dependen de los textos del idioma.
 */

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Blade;

function scrum216Xpath(string $html): DOMXPath
{
    $previous = libxml_use_internal_errors(true);
    $dom = new DOMDocument;
    $dom->loadHTML('<?xml encoding="UTF-8"><div id="scrum216-root">'.$html.'</div>', LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    return new DOMXPath($dom);
}

/** @return list<string> */
function scrum216Values(DOMXPath $xpath, string $query): array
{
    $values = [];

    foreach ($xpath->query($query) as $node) {
        $values[] = trim($node->nodeValue ?? '');
    }

    return $values;
}

/** @return array<string, mixed> */
function scrum216Revision(array $overrides = []): array
{
    return array_replace([
        'id' => 31,
        'version_number' => 2,
        'title' => 'Llavero de MDF SCRUM-216',
        'description' => 'Descripción SCRUM-216',
        'result' => 'Resultado SCRUM-216',
        'observations' => 'Observaciones SCRUM-216',
        'design_characteristics' => 'Diseño SCRUM-216',
        'material_id' => 1,
        'material_color' => 'Color-216',
        'material_variant' => 'Variante-216',
        'material_thickness' => '3.000',
        'material_thickness_unit' => 'Unidad-216',
        'work_type_id' => 1,
        'laser_technology_id' => null,
        'machine_id' => 1,
        'software_id' => 1,
        'submitted_at' => Carbon::parse('2026-11-30 15:00:00', 'UTC'),
        'material' => ['id' => 1, 'name' => 'Material-216', 'active' => true],
        'work_type' => ['id' => 1, 'name' => 'Trabajo-216', 'active' => true],
        'laser_technology' => ['id' => 1, 'name' => 'Tecnologia-216', 'active' => true],
        'machine' => ['id' => 1, 'name' => 'Maquina-216', 'brand' => 'Marca-216', 'nominal_power' => '40W-216', 'laser_technology_id' => 1, 'active' => true],
        'software' => ['id' => 1, 'name' => 'Software-216', 'version' => 'V-216', 'active' => true],
        'technical_parameters' => [],
        'hatch_configurations' => [],
        'photos' => [
            ['id' => 7, 'file_name' => 'a.jpg', 'mime_type' => 'image/jpeg', 'file_size' => 1000, 'alt_text' => 'Alt-216', 'display_order' => 1, 'url' => 'http://localhost/experience-photos/7'],
            ['id' => 8, 'file_name' => 'b.jpg', 'mime_type' => 'image/jpeg', 'file_size' => 1000, 'alt_text' => null, 'display_order' => 2, 'url' => 'http://localhost/experience-photos/8'],
        ],
        'moderations' => [
            ['id' => 5, 'decision' => 'rejected', 'reason' => 'Completar los datos del material', 'observation' => 'Revisar los valores técnicos', 'reviewed_at' => Carbon::parse('2026-11-29 10:00:00', 'UTC')],
        ],
    ], $overrides);
}

// --- Etiqueta de estado ---

it('marca cada estado con un data-status estable y siempre con texto', function (string $status, bool $submitted, string $expected) {
    $xpath = scrum216Xpath(Blade::render(
        '<x-experience-status-badge :status="$status" :submitted="$submitted" />',
        ['status' => $status, 'submitted' => $submitted],
    ));

    $badges = $xpath->query('//*[@data-status]');

    expect($badges->length)->toBe(1)
        ->and($badges->item(0)->getAttribute('data-status'))->toBe($expected)
        ->and(trim($badges->item(0)->textContent))->not->toBe('');
})->with([
    'borrador' => ['pending', false, 'draft'],
    'en revisión' => ['pending', true, 'in_review'],
    'aprobada' => ['approved', true, 'approved'],
    'rechazada' => ['rejected', true, 'rejected'],
    'rechazada con corrección sin enviar' => ['rejected', false, 'rejected'],
]);

it('distingue los cuatro estados con textos distintos', function () {
    $texts = collect([['pending', false], ['pending', true], ['approved', true], ['rejected', true]])
        ->map(fn (array $case): string => trim(scrum216Xpath(Blade::render(
            '<x-experience-status-badge :status="$status" :submitted="$submitted" />',
            ['status' => $case[0], 'submitted' => $case[1]],
        ))->query('//*[@data-status]')->item(0)->textContent));

    expect($texts->unique())->toHaveCount(4);
});

it('escapa un estado desconocido y lo marca como unknown', function () {
    $html = Blade::render('<x-experience-status-badge :status="$status" />', ['status' => '<script>alert(1)</script>']);
    $xpath = scrum216Xpath($html);

    expect($xpath->query('//*[@data-status]')->item(0)->getAttribute('data-status'))->toBe('unknown')
        ->and($xpath->query('//script')->length)->toBe(0)
        ->and($html)->toContain('&lt;script&gt;');
});

// --- Historial de versiones ---

function scrum216History(): array
{
    return [
        ['id' => 11, 'version_number' => 1, 'title' => 'Versión uno', 'submitted_at' => Carbon::parse('2026-11-20 12:00:00', 'UTC')],
        ['id' => 13, 'version_number' => 3, 'title' => 'Versión tres', 'submitted_at' => null],
        ['id' => 12, 'version_number' => 2, 'title' => 'Versión dos', 'submitted_at' => '2026-11-25T12:00:00.000000Z'],
    ];
}

it('ordena el historial por versión y enlaza cada ítem a ?revision=ID', function () {
    $xpath = scrum216Xpath(Blade::render(
        '<x-my-experiences.revision-history :revisions="$revisions" :current-revision-id="12" :latest-revision-id="13" />',
        ['revisions' => scrum216History()],
    ));

    $items = $xpath->query('//ol[@data-revision-history]/li');
    $ids = [];
    $hrefs = [];

    foreach ($items as $item) {
        $ids[] = $item->getAttribute('data-revision-id');
        $hrefs[] = $xpath->query('.//a', $item)->item(0)->getAttribute('href');
    }

    expect($ids)->toBe(['13', '12', '11'])
        ->and($hrefs)->toBe(['?revision=13', '?revision=12', '?revision=11']);
});

it('antepone baseUrl al enlace cuando se pasa', function () {
    $xpath = scrum216Xpath(Blade::render(
        '<x-my-experiences.revision-history :revisions="$revisions" :current-revision-id="12" :latest-revision-id="13" base-url="/mis-experiencias/4" />',
        ['revisions' => scrum216History()],
    ));

    expect($xpath->query('//li[@data-revision-id="11"]//a')->item(0)->getAttribute('href'))
        ->toBe('/mis-experiencias/4?revision=11');
});

it('pone aria-current solo en la revisión que se está viendo y la marca de vigente solo en la vigente', function () {
    $xpath = scrum216Xpath(Blade::render(
        '<x-my-experiences.revision-history :revisions="$revisions" :current-revision-id="12" :latest-revision-id="13" />',
        ['revisions' => scrum216History()],
    ));

    $current = $xpath->query('//a[@aria-current]');

    expect($current->length)->toBe(1)
        ->and($current->item(0)->getAttribute('aria-current'))->toBe('page')
        ->and($current->item(0)->getAttribute('href'))->toBe('?revision=12')
        ->and(scrum216Values($xpath, '//li[@data-latest]/@data-revision-id'))->toBe(['13'])
        ->and($xpath->query('//li[@data-revision-id="13"]//*[@data-latest-badge]')->length)->toBe(1)
        ->and($xpath->query('//*[@data-latest-badge]')->length)->toBe(1);
});

it('muestra la fecha de envío solo en las revisiones enviadas', function () {
    $xpath = scrum216Xpath(Blade::render(
        '<x-my-experiences.revision-history :revisions="$revisions" :current-revision-id="13" :latest-revision-id="13" />',
        ['revisions' => scrum216History()],
    ));

    expect(scrum216Values($xpath, '//li/@data-submitted'))->toBe(['false', 'true', 'true'])
        ->and($xpath->query('//li[@data-revision-id="13"]//time')->length)->toBe(0)
        ->and($xpath->query('//li[@data-revision-id="12"]//time')->item(0)->getAttribute('datetime'))->toStartWith('2026-11-25T12:00:00')
        ->and($xpath->query('//li[@data-revision-id="11"]//time')->item(0)->getAttribute('datetime'))->toStartWith('2026-11-20T12:00:00');
});

it('escapa el título de una revisión en el historial', function () {
    $html = Blade::render(
        '<x-my-experiences.revision-history :revisions="$revisions" :current-revision-id="1" :latest-revision-id="1" />',
        ['revisions' => [['id' => 1, 'version_number' => 1, 'title' => '<script>alert(1)</script>', 'submitted_at' => null]]],
    );

    expect(scrum216Xpath($html)->query('//script')->length)->toBe(0)
        ->and($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
});

// --- Detalle de solo lectura ---

it('muestra los datos generales y agrupa Material, Proceso, Equipamiento y Software en ese orden', function () {
    $xpath = scrum216Xpath(Blade::render('<x-my-experiences.revision-detail :revision="$revision" />', ['revision' => scrum216Revision()]));

    expect(scrum216Values($xpath, '//*[@data-field]/@data-field'))->toBe(['title', 'description', 'result', 'observations', 'design_characteristics'])
        ->and(scrum216Values($xpath, '//*[@data-field]/dd'))->toBe(['Llavero de MDF SCRUM-216', 'Descripción SCRUM-216', 'Resultado SCRUM-216', 'Observaciones SCRUM-216', 'Diseño SCRUM-216'])
        ->and(scrum216Values($xpath, '//*[@data-group]/@data-group'))->toBe(['material', 'process', 'equipment', 'software'])
        ->and(scrum216Values($xpath, '//*[@data-group="material"]//dd'))->toBe(['Material-216', 'Color-216', 'Variante-216', '3.000', 'Unidad-216'])
        ->and(scrum216Values($xpath, '//*[@data-group="process"]//dd'))->toBe(['Trabajo-216', 'Tecnologia-216'])
        ->and(scrum216Values($xpath, '//*[@data-group="equipment"]//dd'))->toBe(['Maquina-216', 'Marca-216', '40W-216'])
        ->and(scrum216Values($xpath, '//*[@data-group="software"]//dd'))->toBe(['Software-216', 'V-216']);
});

it('muestra las fotos en orden con la URL protegida que da el backend', function () {
    $xpath = scrum216Xpath(Blade::render('<x-my-experiences.revision-detail :revision="$revision" />', ['revision' => scrum216Revision()]));

    expect(scrum216Values($xpath, '//li[@data-photo-id]/@data-photo-id'))->toBe(['7', '8'])
        ->and(scrum216Values($xpath, '//li[@data-photo-id]//img/@src'))->toBe(['http://localhost/experience-photos/7', 'http://localhost/experience-photos/8'])
        ->and($xpath->query('//li[@data-photo-id="7"]//img')->item(0)->getAttribute('alt'))->toBe('Alt-216')
        ->and($xpath->query('//li[@data-photo-id="8"]//img')->item(0)->getAttribute('alt'))->toContain('Llavero de MDF SCRUM-216')
        ->and($xpath->query('//*[@data-photos-empty]')->length)->toBe(0);
});

it('marca el estado vacío cuando la revisión no tiene fotos', function () {
    $xpath = scrum216Xpath(Blade::render('<x-my-experiences.revision-detail :revision="$revision" />', ['revision' => scrum216Revision(['photos' => []])]));

    expect($xpath->query('//*[@data-photos-empty]')->length)->toBe(1)
        ->and($xpath->query('//img')->length)->toBe(0);
});

it('muestra motivo y observaciones junto a la decisión y la fecha y hora del rechazo', function () {
    config(['app.display_timezone' => 'America/Argentina/Buenos_Aires']);

    $html = Blade::render('<x-my-experiences.revision-detail :revision="$revision" />', ['revision' => scrum216Revision()]);
    $xpath = scrum216Xpath($html);

    expect(scrum216Values($xpath, '//li[@data-moderation-id]/@data-decision'))->toBe(['rejected'])
        ->and($xpath->query('//li[@data-moderation-id="5"]//time')->item(0)->getAttribute('datetime'))->toStartWith('2026-11-29T10:00:00')
        ->and(scrum216Values($xpath, '//li[@data-moderation-id="5"]//time'))->toBe(['29/11/2026 07:00'])
        ->and($xpath->query('//*[@data-moderations-empty]')->length)->toBe(0)
        ->and(scrum216Values($xpath, '//li[@data-moderation-id="5"]//*[@data-rejection-reason]/dt'))->toBe(['Motivo del rechazo'])
        ->and(scrum216Values($xpath, '//li[@data-moderation-id="5"]//*[@data-rejection-reason]/dd'))->toBe(['Completar los datos del material'])
        ->and(scrum216Values($xpath, '//li[@data-moderation-id="5"]//*[@data-rejection-observation]/dt'))->toBe(['Observaciones de moderación'])
        ->and(scrum216Values($xpath, '//li[@data-moderation-id="5"]//*[@data-rejection-observation]/dd'))->toBe(['Revisar los valores técnicos']);
});

it('omite los campos vacíos de un rechazo y conserva sus demás datos', function (?string $reason, ?string $observation, array $expectedReasons, array $expectedObservations) {
    $revision = scrum216Revision();
    $revision['moderations'][0]['reason'] = $reason;
    $revision['moderations'][0]['observation'] = $observation;

    $xpath = scrum216Xpath(Blade::render('<x-my-experiences.revision-detail :revision="$revision" />', ['revision' => $revision]));

    expect(scrum216Values($xpath, '//li[@data-moderation-id="5"]/@data-decision'))->toBe(['rejected'])
        ->and(scrum216Values($xpath, '//*[@data-rejection-reason]/dd'))->toBe($expectedReasons)
        ->and(scrum216Values($xpath, '//*[@data-rejection-observation]/dd'))->toBe($expectedObservations);
})->with([
    'observación nula' => ['Completar material', null, ['Completar material'], []],
    'observación vacía' => ['Completar material', '', ['Completar material'], []],
    'observación con espacios' => ['Completar material', '   ', ['Completar material'], []],
    'motivo histórico nulo' => [null, 'Revisar fotografías', [], ['Revisar fotografías']],
]);

it('renderiza los textos del rechazo como texto escapado y conserva sus saltos de línea', function () {
    $revision = scrum216Revision();
    $reason = "<script>alert(1)</script>\nCompletar material";
    $observation = '<img src=x onerror=alert(1)>';
    $revision['moderations'][0]['reason'] = $reason;
    $revision['moderations'][0]['observation'] = $observation;

    $html = Blade::render('<x-my-experiences.revision-detail :revision="$revision" />', ['revision' => $revision]);
    $xpath = scrum216Xpath($html);

    expect(scrum216Values($xpath, '//*[@data-rejection-reason]/dd'))->toBe([$reason])
        ->and(scrum216Values($xpath, '//*[@data-rejection-observation]/dd'))->toBe([$observation])
        ->and($xpath->query('//script | //img[@onerror]')->length)->toBe(0)
        ->and($html)->toContain('&lt;script&gt;', '&lt;img src=x onerror=alert(1)&gt;');
});

it('conserva la decisión y la fecha de una aprobación sin mostrar sus observaciones como rechazo', function () {
    $revision = scrum216Revision();
    $revision['moderations'][0]['decision'] = 'approved';
    $revision['moderations'][0]['reason'] = null;
    $revision['moderations'][0]['observation'] = 'Observación de la aprobación';

    $html = Blade::render('<x-my-experiences.revision-detail :revision="$revision" />', ['revision' => $revision]);
    $xpath = scrum216Xpath($html);

    expect(scrum216Values($xpath, '//li[@data-moderation-id="5"]/@data-decision'))->toBe(['approved'])
        ->and(scrum216Values($xpath, '//li[@data-moderation-id="5"]//time/@datetime'))->toBe(['2026-11-29T10:00:00+00:00'])
        ->and($xpath->query('//*[@data-rejection-reason or @data-rejection-observation]')->length)->toBe(0)
        ->and($html)->not->toContain('Observación de la aprobación');
});

it('marca el estado vacío cuando la revisión no tiene moderaciones', function () {
    $xpath = scrum216Xpath(Blade::render('<x-my-experiences.revision-detail :revision="$revision" />', ['revision' => scrum216Revision(['moderations' => []])]));

    expect($xpath->query('//*[@data-moderations-empty]')->length)->toBe(1)
        ->and($xpath->query('//li[@data-moderation-id]')->length)->toBe(0);
});

it('escapa los textos de la revisión', function () {
    $html = Blade::render('<x-my-experiences.revision-detail :revision="$revision" />', ['revision' => scrum216Revision([
        'title' => '<script>alert("titulo")</script>',
        'description' => '<img src=x onerror=alert(1)>',
        'material_color' => '<b>color</b>',
    ])]);
    $xpath = scrum216Xpath($html);

    expect($xpath->query('//script')->length)->toBe(0)
        ->and($xpath->query('//img[@onerror]')->length)->toBe(0)
        ->and($xpath->query('//*[@data-group="material"]//b')->length)->toBe(0)
        ->and(scrum216Values($xpath, '//*[@data-field="title"]/dd'))->toBe(['<script>alert("titulo")</script>'])
        ->and($html)->toContain('&lt;script&gt;');
});

it('muestra Sin especificar en vez de vacío para los opcionales nulos', function () {
    $xpath = scrum216Xpath(Blade::render('<x-my-experiences.revision-detail :revision="$revision" />', ['revision' => scrum216Revision([
        'observations' => null,
        'software' => null,
        'machine' => null,
    ])]));

    $observations = scrum216Values($xpath, '//*[@data-field="observations"]/dd')[0];

    expect($observations)->not->toBe('')
        ->and(scrum216Values($xpath, '//*[@data-group="software"]//dd'))->each->toBe($observations)
        ->and(scrum216Values($xpath, '//*[@data-group="equipment"]//dd'))->each->toBe($observations);
});

// --- Parámetros técnicos y Hatch (commit 3) ---

function scrum216ParametersHtml(array $parameters, array $configurations): string
{
    return Blade::render(
        '<x-my-experiences.revision-parameters :technical-parameters="$parameters" :hatch-configurations="$configurations" />',
        ['parameters' => $parameters, 'configurations' => $configurations],
    );
}

it('muestra los parámetros y las configuraciones Hatch en el orden recibido, con su unidad', function () {
    $xpath = scrum216Xpath(scrum216ParametersHtml(
        [
            ['id' => 2, 'name' => 'P-b', 'value' => '60', 'unit' => '%', 'value_type' => 'number', 'observation' => null, 'display_order' => 1],
            ['id' => 1, 'name' => 'P-a', 'value' => 'texto-216', 'unit' => null, 'value_type' => 'text', 'observation' => 'Obs-216', 'display_order' => 2],
        ],
        [
            ['id' => 9, 'name' => 'H-1', 'observation' => null, 'display_order' => 1, 'parameters' => [
                ['id' => 5, 'name' => 'V-1', 'value' => '100', 'unit' => 'mm/s', 'value_type' => 'number', 'display_order' => 1],
            ]],
        ],
    ));

    expect(scrum216Values($xpath, '//*[@data-technical-parameter-id]/@data-technical-parameter-id'))->toBe(['2', '1'])
        ->and(scrum216Values($xpath, '//*[@data-technical-parameter-id]/dd[@data-value]'))->toBe(['60 %', 'texto-216'])
        ->and(scrum216Values($xpath, '//*[@data-technical-parameter-id="1"]/dd[not(@data-value)]'))->toBe(['Obs-216'])
        ->and(scrum216Values($xpath, '//*[@data-hatch-configuration-id="9"]//*[@data-hatch-parameter-id]/dd'))->toBe(['100 mm/s'])
        ->and($xpath->query('//*[@data-parameters-empty] | //*[@data-hatch-empty]')->length)->toBe(0);
});

it('muestra los booleanos como texto distinto de 1 y 0', function () {
    $xpath = scrum216Xpath(scrum216ParametersHtml([
        ['id' => 1, 'name' => 'Aire', 'value' => '1', 'unit' => null, 'value_type' => 'boolean', 'observation' => null, 'display_order' => 1],
        ['id' => 2, 'name' => 'Rotativo', 'value' => '0', 'unit' => null, 'value_type' => 'boolean', 'observation' => null, 'display_order' => 2],
    ], []));

    [$yes, $no] = scrum216Values($xpath, '//*[@data-technical-parameter-id]/dd[@data-value]');

    expect($yes)->not->toBeIn(['1', '0', ''])
        ->and($no)->not->toBeIn(['1', '0', ''])
        ->and($yes)->not->toBe($no);
});

it('marca los estados vacíos de parámetros, de Hatch y de una configuración sin parámetros', function () {
    $empty = scrum216Xpath(scrum216ParametersHtml([], []));
    $noParameters = scrum216Xpath(scrum216ParametersHtml([], [
        ['id' => 3, 'name' => 'H-vacía', 'observation' => null, 'display_order' => 1, 'parameters' => []],
    ]));

    expect($empty->query('//*[@data-parameters-empty]')->length)->toBe(1)
        ->and($empty->query('//*[@data-hatch-empty]')->length)->toBe(1)
        ->and($noParameters->query('//*[@data-hatch-configuration-id="3"]//*[@data-hatch-parameters-empty]')->length)->toBe(1);
});

it('escapa los nombres, valores y observaciones de parámetros y Hatch', function () {
    $html = scrum216ParametersHtml(
        [['id' => 1, 'name' => '<script>a()</script>', 'value' => '<b>v</b>', 'unit' => null, 'value_type' => 'text', 'observation' => '<i>o</i>', 'display_order' => 1]],
        [['id' => 2, 'name' => '<script>h()</script>', 'observation' => '<u>x</u>', 'display_order' => 1, 'parameters' => []]],
    );
    $xpath = scrum216Xpath($html);

    expect($xpath->query('//script | //b | //i | //u')->length)->toBe(0)
        ->and($html)->toContain('&lt;script&gt;a()&lt;/script&gt;')
        ->and($html)->toContain('&lt;script&gt;h()&lt;/script&gt;');
});

// --- Detalle propio con el orden del detalle comunitario ---

it('muestra la ficha técnica compacta con solo los datos cargados y avisa cuáles faltan', function () {
    $revision = scrum216Revision(['material_color' => null, 'software' => null]);
    $html = Blade::render('<x-my-experiences.own-revision :revision="$revision" />', ['revision' => $revision]);

    expect($html)->toContain('3 Unidad-216', 'Marca-216 Maquina-216', 'data-technical-missing')
        ->and(scrum216Xpath($html)->query('//*[@data-technical-missing]')->item(0)->textContent)->toContain('color', 'software')
        ->and($html)->not->toContain('Sin especificar');
});

it('muestra las fotos en carrusel con contador y los textos en tarjetas', function () {
    $xpath = scrum216Xpath(Blade::render('<x-my-experiences.own-revision :revision="$revision" />', ['revision' => scrum216Revision()]));

    expect(scrum216Values($xpath, '//figure[@data-photo-id]/@data-photo-id'))->toBe(['7', '8'])
        ->and($xpath->query('//*[@aria-label="Fotografía siguiente"]')->length)->toBeGreaterThan(0)
        ->and(scrum216Values($xpath, '//*[@data-field]/@data-field'))->toBe(['description', 'result', 'observations', 'design_characteristics'])
        ->and($xpath->query('//*[@data-revision-parameters]')->length)->toBe(1);
});

it('muestra el estado vacío de fotos y de moderación en los componentes propios', function () {
    $html = Blade::render('<x-my-experiences.own-revision :revision="$revision" />', ['revision' => scrum216Revision(['photos' => []])]);
    $moderations = Blade::render('<x-my-experiences.own-moderations :moderations="[]" />');

    expect($html)->toContain('data-photos-empty')
        ->and($moderations)->toContain('data-moderations-empty')
        ->not->toContain('data-decision=');
});
