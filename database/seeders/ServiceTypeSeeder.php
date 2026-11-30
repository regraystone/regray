<?php

namespace Database\Seeders;

use App\Models\ServiceType;
use Illuminate\Database\Seeder;

class ServiceTypeSeeder extends Seeder
{
    public function run(): void
    {
        /** @var list<array{slug: string, name: string, image?: string}> $types */
        $types = require database_path('seeders/data/services.php');

        foreach ($types as $sort => $type) {
            ServiceType::query()->updateOrCreate(['slug' => $type['slug']], [
                'name' => $type['name'],
                'sort_order' => $sort,
                'is_active' => true,
            ]);

            // Its picture card on the Inquire page; one an admin uploaded stays.
            if (isset($type['image'])) {
                ServiceType::query()->where('slug', $type['slug'])->whereNull('thumbnail_path')->update(['thumbnail_path' => $type['image']]);
            }
        }
    }
}
