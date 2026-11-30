<?php

namespace Database\Seeders;

use App\Models\EdgeProfile;
use App\Models\StoneType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The edge profiles, each with its picture (an admin's own stays), and the
 * ones each stone type is cut with: while no type
 * has any yet (a new database), every type gets every one but the "advise
 * me" choice, in the list's order, as the migration that added them did.
 * Once any type has its own, the Stone types page owns them all, so a type
 * left with none on purpose stays that way.
 */
class EdgeProfileSeeder extends Seeder
{
    public function run(): void
    {
        $profiles = [
            ['name' => 'Reverse Chamfer', 'image' => 'edge-profiles/ec709d82c202237b59b57152ae50cf30.jpg', 'is_advisory' => false, 'sort_order' => 0, 'description' => 'A small angled cut under the top edge, so the top looks thin and crisp from above.'],
            ['name' => 'Full Bullnose', 'image' => 'edge-profiles/407c1704e46cb697d7cbc1f27a273d47.jpg', 'is_advisory' => false, 'sort_order' => 1, 'description' => 'Fully rounded top and bottom. Soft to the touch, with no sharp corner to bump into.'],
            ['name' => 'Double Bullnose', 'image' => 'edge-profiles/d0629d53e72721ba28ceb5318318562e.jpg', 'is_advisory' => false, 'sort_order' => 2, 'description' => 'Two rounded edges stacked, for a thicker, more substantial edge.'],
            ['name' => 'Half Bullnose', 'image' => 'edge-profiles/b45373c5a73dbedeeb5d840c10687bd3.jpg', 'is_advisory' => false, 'sort_order' => 3, 'description' => 'Rounded on top and flat underneath: a soft edge with a clean, square bottom.'],
            ['name' => 'Straight Edge', 'image' => 'edge-profiles/83de65b205dcc8e05f79f1f6152b370f.jpg', 'is_advisory' => false, 'sort_order' => 4, 'description' => 'Square and flat with lightly eased corners. Clean and modern.'],
            ['name' => 'Half Bevel', 'image' => 'edge-profiles/90339c66b7a9c33c98e01cd369e3c3ff.jpg', 'is_advisory' => false, 'sort_order' => 5, 'description' => 'One angled cut along the top edge, for a subtle, tailored look.'],
            ['name' => 'Full Bevel', 'image' => 'edge-profiles/169369fedcebaaab531011f599f3c13b.jpg', 'is_advisory' => false, 'sort_order' => 6, 'description' => 'A deep angled cut along the edge, for a bold, faceted profile.'],
            ['name' => 'Not sure yet, advise me', 'is_advisory' => true, 'sort_order' => 7, 'description' => 'We will recommend an edge that suits your stone and how the piece is used.'],
        ];

        foreach ($profiles as $profile) {
            EdgeProfile::query()->firstOrCreate(
                ['name' => $profile['name']],
                ['is_advisory' => $profile['is_advisory'], 'is_active' => true, 'sort_order' => $profile['sort_order'], 'description' => $profile['description']]
            );

            // One added before edges had descriptions gets its own; one an admin wrote stays.
            EdgeProfile::query()->withTrashed()->where('name', $profile['name'])->whereNull('description')->update(['description' => $profile['description']]);

            if (isset($profile['image'])) {
                EdgeProfile::query()->withTrashed()->where('name', $profile['name'])->whereNull('thumbnail_path')->update(['thumbnail_path' => $profile['image']]);
            }
        }

        $edges = EdgeProfile::query()->where('is_advisory', false)->orderBy('sort_order')->orderBy('id')->pluck('id')->values();

        if (DB::table('edge_profile_stone_type')->exists()) {
            return;
        }

        StoneType::query()->get()->each(
            fn (StoneType $type) => $type->edgeProfiles()->sync($edges->mapWithKeys(fn (int $id, int $order): array => [$id => ['sort_order' => $order]])->all()),
        );
    }
}
