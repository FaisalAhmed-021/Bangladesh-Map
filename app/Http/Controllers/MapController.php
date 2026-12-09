<?php

namespace App\Http\Controllers;

use App\Models\Division;
use App\Models\Place;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MapController extends Controller
{
    public function index()
    {
        return view('map');
    }

    /**
     * Whole hierarchy with counts, used for tooltips and side panel.
     * GET /api/hierarchy
     */
    public function hierarchy(): JsonResponse
    {
        $placeCounts = Place::query()
            ->where('is_published', true)
            ->selectRaw('division_id, district_id, upazila_id, count(*) as c')
            ->groupBy('division_id', 'district_id', 'upazila_id')
            ->get();

        $byDivision = [];
        $byDistrict = [];
        $byUpazila = [];
        foreach ($placeCounts as $row) {
            $byDivision[$row->division_id] = ($byDivision[$row->division_id] ?? 0) + $row->c;
            if ($row->district_id) {
                $byDistrict[$row->district_id] = ($byDistrict[$row->district_id] ?? 0) + $row->c;
            }
            if ($row->upazila_id) {
                $byUpazila[$row->upazila_id] = ($byUpazila[$row->upazila_id] ?? 0) + $row->c;
            }
        }

        $divisions = Division::with(['districts' => fn ($q) => $q->orderBy('name'), 'districts.upazilas' => fn ($q) => $q->orderBy('name')])
            ->orderBy('name')
            ->get()
            ->map(fn ($dv) => [
                'slug' => $dv->slug,
                'name' => $dv->name,
                'bn' => $dv->bn_name,
                'color' => $dv->color,
                'districtCount' => $dv->districts->count(),
                'places' => $byDivision[$dv->id] ?? 0,
                'districts' => $dv->districts->map(fn ($d) => [
                    'slug' => $d->slug,
                    'name' => $d->name,
                    'bn' => $d->bn_name,
                    'officialUpazilas' => $d->official_upazila_count,
                    'drawnUpazilas' => $d->upazilas->where('kind', 'upazila')->count(),
                    'cityThanas' => $d->upazilas->where('kind', 'city_thana')->count(),
                    'places' => $byDistrict[$d->id] ?? 0,
                    'upazilas' => $d->upazilas->map(fn ($u) => [
                        'slug' => $u->slug,
                        'name' => $u->name,
                        'bn' => $u->bn_name,
                        'kind' => $u->kind,
                        'places' => $byUpazila[$u->id] ?? 0,
                    ])->values(),
                ])->values(),
            ])->values();

        return response()->json(['divisions' => $divisions])
            ->header('Cache-Control', 'public, max-age=60');
    }

    /**
     * Places for one area, or a text search.
     * GET /api/places?level=division|district|upazila&slug=...
     * GET /api/places?q=lalbagh
     */
    public function places(Request $request): JsonResponse
    {
        $data = $request->validate([
            'level' => 'nullable|in:division,district,upazila',
            'slug' => 'nullable|string|max:120',
            'q' => 'nullable|string|max:80',
        ]);

        $query = Place::query()
            ->where('is_published', true)
            ->with(['images', 'division:id,name,slug', 'district:id,name,slug', 'upazila:id,name,slug'])
            ->orderBy('name');

        if (! empty($data['q'])) {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $data['q']) . '%';
            $op = \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(fn ($q) => $q->where('name', $op, $like)->orWhere('bn_name', $op, $like));
        } elseif (! empty($data['level']) && ! empty($data['slug'])) {
            // A division/district also shows the places of everything inside it.
            $column = ['division' => 'division', 'district' => 'district', 'upazila' => 'upazila'][$data['level']];
            $query->whereHas($column, fn ($q) => $q->where('slug', $data['slug']));
        } else {
            return response()->json(['places' => []]);
        }

        $places = $query->limit(100)->get()->map(fn (Place $p) => [
            'id' => $p->id,
            'name' => $p->name,
            'bn' => $p->bn_name,
            'category' => $p->category,
            'categoryLabel' => Place::CATEGORIES[$p->category] ?? 'Other',
            'summary' => $p->summary,
            'description' => $p->description,
            'address' => $p->address,
            'lat' => $p->latitude,
            'lng' => $p->longitude,
            'division' => $p->division?->only(['name', 'slug']),
            'district' => $p->district?->only(['name', 'slug']),
            'upazila' => $p->upazila?->only(['name', 'slug']),
            'images' => $p->images->map(fn ($i) => ['url' => $i->url(), 'caption' => $i->caption])->values(),
        ]);

        return response()->json(['places' => $places])
            ->header('Cache-Control', 'public, max-age=30');
    }
}
