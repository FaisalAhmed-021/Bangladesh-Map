<?php

namespace Database\Seeders;

use App\Models\District;
use App\Models\Division;
use App\Models\Upazila;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Loads database/data/hierarchy.json:
 * 8 divisions > 64 districts > 544 map polygons (483 upazilas + 61 city thanas).
 * Safe to run more than once (updateOrCreate on slug).
 */
class GeographySeeder extends Seeder
{
    public function run(): void
    {
        $tree = json_decode(file_get_contents(database_path('data/hierarchy.json')), true, 512, JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($tree) {
            foreach ($tree as $dv) {
                $division = Division::updateOrCreate(
                    ['slug' => $dv['slug']],
                    ['name' => $dv['name'], 'bn_name' => $dv['bn'], 'color' => $dv['color']]
                );

                foreach ($dv['districts'] as $d) {
                    $district = District::updateOrCreate(
                        ['slug' => $d['slug']],
                        [
                            'division_id' => $division->id,
                            'name' => $d['name'],
                            'bn_name' => $d['bn'],
                            'official_upazila_count' => $d['official_upazila_count'],
                        ]
                    );

                    foreach ($d['upazilas'] as $u) {
                        Upazila::updateOrCreate(
                            ['slug' => $u['slug']],
                            [
                                'district_id' => $district->id,
                                'name' => $u['name'],
                                'bn_name' => $u['bn'] ?: null,
                                'kind' => $u['kind'],
                            ]
                        );
                    }
                }
            }
        });
    }
}
