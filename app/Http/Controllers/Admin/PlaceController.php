<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\District;
use App\Models\Division;
use App\Models\Place;
use App\Models\PlaceImage;
use App\Models\Upazila;
use App\Services\ImageStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PlaceController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $divisionId = $request->integer('division_id') ?: null;

        $places = Place::query()
            ->with(['division:id,name', 'district:id,name', 'upazila:id,name'])
            ->withCount('images')
            ->when($q !== '', function ($query) use ($q) {
                $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
                $op = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
                $query->where(fn ($w) => $w->where('name', $op, $like)->orWhere('bn_name', $op, $like));
            })
            ->when($divisionId, fn ($query) => $query->where('division_id', $divisionId))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('admin.places.index', [
            'places' => $places,
            'divisions' => Division::orderBy('name')->get(['id', 'name']),
            'q' => $q,
            'divisionId' => $divisionId,
        ]);
    }

    public function create()
    {
        return view('admin.places.form', $this->formData(new Place(['is_published' => true, 'category' => 'tourist'])));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $place = Place::create($data);
        $this->saveNewImages($request, $place);

        return redirect()->route('admin.places.edit', $place)->with('status', 'Place created.');
    }

    public function edit(Place $place)
    {
        return view('admin.places.form', $this->formData($place->load('images')));
    }

    public function update(Request $request, Place $place)
    {
        $data = $this->validated($request);
        $place->update($data);

        // Remove ticked images (only images that belong to THIS place).
        $deleteIds = array_map('intval', (array) $request->input('delete_images', []));
        if ($deleteIds) {
            PlaceImage::where('place_id', $place->id)->whereIn('id', $deleteIds)->get()->each(function (PlaceImage $img) {
                $img->delete(); // its photo data is removed with it
            });
        }

        // Update captions of the remaining images.
        foreach ((array) $request->input('captions', []) as $id => $caption) {
            PlaceImage::where('place_id', $place->id)->where('id', (int) $id)
                ->update(['caption' => $caption !== null && $caption !== '' ? mb_substr((string) $caption, 0, 255) : null]);
        }

        $this->saveNewImages($request, $place);

        // Cover image: the chosen one, otherwise the first remaining image.
        $coverId = $request->integer('cover_image_id');
        $own = fn () => PlaceImage::where('place_id', $place->id);
        if ($coverId && $own()->where('id', $coverId)->exists()) {
            $own()->update(['is_cover' => false]);
            $own()->where('id', $coverId)->update(['is_cover' => true]);
        } elseif (! $own()->where('is_cover', true)->exists()) {
            $own()->orderBy('sort_order')->orderBy('id')->first()?->update(['is_cover' => true]);
        }

        return redirect()->route('admin.places.edit', $place)->with('status', 'Place saved.');
    }

    public function destroy(Place $place)
    {
        $place->delete(); // images and their photo data are removed with it

        return redirect()->route('admin.places.index')->with('status', 'Place deleted.');
    }

    // ----------------------------------------------------------------------

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'bn_name' => 'nullable|string|max:150',
            'category' => ['required', Rule::in(array_keys(Place::CATEGORIES))],
            'summary' => 'nullable|string|max:300',
            'description' => 'nullable|string|max:8000',
            'address' => 'nullable|string|max:255',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'division_id' => 'required|integer|exists:divisions,id',
            'district_id' => 'nullable|integer|exists:districts,id',
            'upazila_id' => 'nullable|integer|exists:upazilas,id',
            'is_published' => 'nullable|boolean',
            'images' => 'nullable|array|max:20',
            'images.*' => 'image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        // Keep the three levels consistent: upazila -> district -> division.
        if (! empty($data['upazila_id'])) {
            $upazila = Upazila::findOrFail($data['upazila_id']);
            if (empty($data['district_id'])) {
                $data['district_id'] = $upazila->district_id;
            }
            if ((int) $upazila->district_id !== (int) $data['district_id']) {
                throw ValidationException::withMessages(['upazila_id' => 'This upazila does not belong to the chosen district.']);
            }
        }
        if (! empty($data['district_id'])) {
            $district = District::findOrFail($data['district_id']);
            if ((int) $district->division_id !== (int) $data['division_id']) {
                throw ValidationException::withMessages(['district_id' => 'This district does not belong to the chosen division.']);
            }
        }

        $data['is_published'] = $request->boolean('is_published');
        unset($data['images']);

        return $data;
    }

    private function saveNewImages(Request $request, Place $place): void
    {
        $order = (int) PlaceImage::where('place_id', $place->id)->max('sort_order');
        $hasCover = PlaceImage::where('place_id', $place->id)->where('is_cover', true)->exists();

        foreach ((array) $request->file('images', []) as $file) {
            ImageStore::save($file, $place->id, ++$order, ! $hasCover);
            $hasCover = true;
        }
    }

    private function formData(Place $place): array
    {
        // Compact tree for the cascading selects in the form.
        $tree = Division::with(['districts:id,division_id,name', 'districts.upazilas:id,district_id,name,kind'])
            ->orderBy('name')->get(['id', 'name'])
            ->map(fn ($dv) => [
                'id' => $dv->id,
                'name' => $dv->name,
                'districts' => $dv->districts->sortBy('name')->map(fn ($d) => [
                    'id' => $d->id,
                    'name' => $d->name,
                    'upazilas' => $d->upazilas->sortBy('name')->map(fn ($u) => [
                        'id' => $u->id,
                        'name' => $u->name . ($u->kind === 'city_thana' ? ' (city thana)' : ''),
                    ])->values(),
                ])->values(),
            ])->values();

        return ['place' => $place, 'tree' => $tree, 'categories' => Place::CATEGORIES];
    }
}