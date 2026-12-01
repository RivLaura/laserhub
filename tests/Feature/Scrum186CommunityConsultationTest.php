<?php

/*
 * SCRUM-186 — Pruebas de consulta comunitaria que no cubren los tests existentes.
 * La visibilidad, la búsqueda, los filtros y el acceso ya están cubiertos por
 * CommunityExperiencesPageTest, CommunityExperienceDetailPageTest, CommunityExperienceHttpTest
 * y ListApprovedExperiencesTest (Laura); acá solo se suma lo que falta, sin depender del idioma.
 */

use App\Models\Experience;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;

// Detalle comunitario (⚡show): el material base y cada característica de la revisión (color, variante,
// espesor y unidad) se muestran como valores separados, cada uno en su propio <dd>, en el orden del grupo
// "Material" y antes del tipo de trabajo del grupo siguiente. Se verifica con los datos de prueba, no con
// las etiquetas.
test('muestra el material base y cada característica de la revisión como valores separados en el detalle', function () {
    $reader = User::factory()->unverified()->create();
    $experience = User::factory()->create()->experiences()->create(['status' => Experience::STATUS_APPROVED]);
    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'title' => 'Experiencia SCRUM-186',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
        'material_id' => Material::create(['name' => 'Material base QA186', 'active' => true])->id,
        'work_type_id' => WorkType::create(['name' => 'Tipo de trabajo QA186', 'active' => true])->id,
        'material_color' => 'Color QA186',
        'material_variant' => 'Variante QA186',
        'material_thickness' => '2.500',
        'material_thickness_unit' => 'cm',
    ]);
    $revision->moderations()->create([
        'moderator_id' => $experience->user_id,
        'decision' => Experience::STATUS_APPROVED,
        'reviewed_at' => now(),
    ]);

    $this->actingAs($reader)
        ->get(route('community.experiences.show', $experience))
        ->assertOk()
        ->assertSeeInOrder([
            '<dd>Material base QA186</dd>',
            '<dd>Color QA186</dd>',
            '<dd>Variante QA186</dd>',
            '<dd>2.500</dd>',
            '<dd>cm</dd>',
            '<dd>Tipo de trabajo QA186</dd>',
        ], false);
});
