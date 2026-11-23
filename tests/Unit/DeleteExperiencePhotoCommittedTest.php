<?php

use App\Actions\Experiences\DeleteExperiencePhoto;
use App\Actions\Experiences\StorePhoto;
use App\Models\Experience;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class, DatabaseMigrations::class);

test('physical photo file is deleted after database commit', function () {
    $this->seed(RolePermissionSeeder::class);

    Storage::fake('experience_photos');

    $owner = User::factory()->create();
    $owner->assignRole('usuario');

    $material = Material::create([
        'name' => 'MDF commit foto',
        'active' => true,
    ]);

    $workType = WorkType::create([
        'name' => 'Grabado commit foto',
        'active' => true,
    ]);

    $experience = Experience::create([
        'user_id' => $owner->id,
        'status' => Experience::STATUS_PENDING,
    ]);

    $revision = $experience->revisions()->create([
        'version_number' => 1,
        'material_id' => $material->id,
        'work_type_id' => $workType->id,
        'title' => 'Prueba de eliminación física',
        'description' => 'Descripción de prueba',
        'result' => 'Resultado de prueba',
    ]);

    $photo = app(StorePhoto::class)->execute(
        $owner,
        $revision,
        UploadedFile::fake()->image('resultado.jpg')
    );

    Storage::disk('experience_photos')
        ->assertExists($photo->path);

    app(DeleteExperiencePhoto::class)->execute(
        $owner,
        $revision,
        $photo
    );

    $this->assertDatabaseMissing('photos', [
        'id' => $photo->id,
    ]);

    Storage::disk('experience_photos')
        ->assertMissing($photo->path);
});
