<?php

namespace Database\Seeders;

use App\Actions\Categories\AddCategoryAssociations;
use App\Actions\Categories\CreateCategory;
use App\Models\Category;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $admin = User::where('email', UserSeeder::ADMIN_EMAIL)->firstOrFail();

        if (! $admin->hasVerifiedEmail() || ! $admin->hasRole('administrador')) {
            throw new RuntimeException('Se requiere la cuenta administradora verificada de la demostración.');
        }

        /** @var list<array{string, 'material'|'work_type', list<string>, string}> $categories */
        $categories = [
            ['Maderas y tableros', 'material', ['Madera', 'MDF'], 'Madera maciza y tableros de fibra.'],
            ['Materiales transparentes', 'material', ['Acrílico', 'Vidrio'], 'Acrílicos y vidrios.'],
            ['Piedra y cerámica', 'material', ['Piedra', 'Cerámica'], 'Piezas de piedra natural o cerámica.'],
            ['Corte y fabricación', 'work_type', ['Corte', 'Corte y grabado'], 'Piezas cortadas y trabajos combinados.'],
            ['Diseños sobre superficie', 'work_type', ['Grabado', 'Marcado'], 'Grabado decorativo y marcado de piezas.'],
        ];

        DB::transaction(function () use ($admin, $categories): void {
            foreach ($categories as [$name, $type, $members, $description]) {
                $ids = $type === 'material'
                    ? Material::whereIn('name', $members)->where('active', true)->orderBy('id')->pluck('id')->all()
                    : WorkType::whereIn('name', $members)->where('active', true)->orderBy('id')->pluck('id')->all();

                if (count($ids) !== count($members)) {
                    throw new RuntimeException("Faltan catálogos activos para la categoría {$name}.");
                }

                $category = Category::where(['name' => $name, 'type' => $type])->first();

                if ($category !== null) {
                    $existingIds = $type === 'material'
                        ? $category->materials()->orderBy('materials.id')->pluck('materials.id')->all()
                        : $category->workTypes()->orderBy('work_types.id')->pluck('work_types.id')->all();

                    if (! $category->active || $existingIds !== $ids) {
                        throw new RuntimeException("La categoría existente {$name} no es compatible con la carga.");
                    }

                    continue;
                }

                $category = app(CreateCategory::class)->execute($admin, $name, $type, $description);
                $field = $type === 'material' ? 'material_ids' : 'work_type_ids';
                app(AddCategoryAssociations::class)->execute($admin, (string) $category->id, [$field => $ids]);
            }
        });
    }
}
