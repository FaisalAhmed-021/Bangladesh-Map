<?php

namespace Database\Seeders;

use App\Models\District;
use App\Models\Place;
use Illuminate\Database\Seeder;

/**
 * A small starter set of well-known places so the panel is not empty on day one.
 * They are written from general knowledge and have NO images: review each one in
 * the admin panel before you publish the site, and add your own photos.
 */
class StarterPlacesSeeder extends Seeder
{
    public function run(): void
    {
        $rows = json_decode(file_get_contents(database_path('data/starter_places.json')), true, 512, JSON_THROW_ON_ERROR);
        $districts = District::all()->keyBy('slug');

        foreach ($rows as $r) {
            $district = $districts->get($r['district']);
            if (! $district) {
                $this->command?->warn("Unknown district slug: {$r['district']} ({$r['name']})");
                continue;
            }

            Place::firstOrCreate(
                ['name' => $r['name'], 'district_id' => $district->id],
                [
                    'bn_name' => $r['bn'] ?? null,
                    'category' => $r['category'],
                    'summary' => $r['summary'],
                    'address' => $r['address'] ?? null,
                    'division_id' => $district->division_id,
                    'is_published' => true,
                ]
            );
        }
    }
}
