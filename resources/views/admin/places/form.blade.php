@extends('admin.layout')
@section('title', $place->exists ? 'Edit place' : 'Add place')

@section('content')
    <h1>{{ $place->exists ? 'Edit: ' . $place->name : 'Add a place' }}</h1>

    <form method="post" enctype="multipart/form-data"
          action="{{ $place->exists ? route('admin.places.update', $place) : route('admin.places.store') }}">
        @csrf
        @if ($place->exists) @method('PUT') @endif

        <div class="grid">
            <section class="card">
                <h2>Details</h2>
                <label>Name (English) *
                    <input type="text" name="name" value="{{ old('name', $place->name) }}" required maxlength="150">
                </label>
                <label>Name (বাংলা)
                    <input type="text" name="bn_name" value="{{ old('bn_name', $place->bn_name) }}" maxlength="150">
                </label>
                <label>Category *
                    <select name="category" required>
                        @foreach ($categories as $key => $label)
                            <option value="{{ $key }}" @selected(old('category', $place->category) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Short summary <span class="muted">(shown on the card, max 300 characters)</span>
                    <textarea name="summary" rows="2" maxlength="300">{{ old('summary', $place->summary) }}</textarea>
                </label>
                <label>Full description
                    <textarea name="description" rows="7" maxlength="8000">{{ old('description', $place->description) }}</textarea>
                </label>
                <label>Address / how to get there
                    <input type="text" name="address" value="{{ old('address', $place->address) }}" maxlength="255">
                </label>
                <div class="two">
                    <label>Latitude
                        <input type="text" inputmode="decimal" name="latitude" value="{{ old('latitude', $place->latitude) }}" placeholder="23.7189">
                    </label>
                    <label>Longitude
                        <input type="text" inputmode="decimal" name="longitude" value="{{ old('longitude', $place->longitude) }}" placeholder="90.3881">
                    </label>
                </div>
                <label class="check">
                    <input type="hidden" name="is_published" value="0">
                    <input type="checkbox" name="is_published" value="1" @checked(old('is_published', $place->is_published))>
                    Published (visible on the public map)
                </label>
            </section>

            <section class="card">
                <h2>Location on the map</h2>
                <p class="muted">Choose the most specific level you know. A place always needs a division; district and upazila are optional.</p>
                <label>Division *
                    <select name="division_id" id="division" required></select>
                </label>
                <label>District
                    <select name="district_id" id="district"></select>
                </label>
                <label>Upazila / city thana
                    <select name="upazila_id" id="upazila"></select>
                </label>
            </section>
        </div>

        <section class="card">
            <h2>Photos</h2>
            @if ($place->exists && $place->images->count())
                <div class="photos">
                    @foreach ($place->images as $img)
                        <figure>
                            <img src="{{ $img->url() }}" alt="" loading="lazy">
                            <label class="check small">
                                <input type="radio" name="cover_image_id" value="{{ $img->id }}" @checked($img->is_cover)> Cover photo
                            </label>
                            <input type="text" name="captions[{{ $img->id }}]" value="{{ old('captions.' . $img->id, $img->caption) }}" placeholder="Caption (optional)" maxlength="255">
                            <label class="check small danger-text">
                                <input type="checkbox" name="delete_images[]" value="{{ $img->id }}"> Delete this photo
                            </label>
                        </figure>
                    @endforeach
                </div>
            @endif
            <label>Add photos <span class="muted">(JPG, PNG or WebP, up to 5 MB each, up to 20 at a time)</span>
                <input type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple>
            </label>
            <div id="preview" class="photos"></div>
        </section>

        <div class="actions-bar">
            <button type="submit" class="btn">{{ $place->exists ? 'Save changes' : 'Create place' }}</button>
            <a href="{{ route('admin.places.index') }}" class="btn ghost">Cancel</a>
        </div>
    </form>

    <script>
        (function () {
            var tree = @json($tree);
            var current = {
                division: @json((int) old('division_id', $place->division_id)),
                district: @json((int) old('district_id', $place->district_id)),
                upazila: @json((int) old('upazila_id', $place->upazila_id))
            };
            var selDv = document.getElementById('division');
            var selDi = document.getElementById('district');
            var selUp = document.getElementById('upazila');

            function fill(sel, items, chosen, blank) {
                sel.textContent = '';
                if (blank) { var o = document.createElement('option'); o.value = ''; o.textContent = blank; sel.appendChild(o); }
                items.forEach(function (it) {
                    var o = document.createElement('option'); o.value = it.id; o.textContent = it.name;
                    if (it.id === chosen) o.selected = true; sel.appendChild(o);
                });
            }
            function dv() { return tree.filter(function (d) { return d.id === Number(selDv.value); })[0]; }
            function di() { var d = dv(); return d && d.districts.filter(function (x) { return x.id === Number(selDi.value); })[0]; }

            fill(selDv, tree, current.division, 'Choose a division...');
            function loadDistricts(chosen) { var d = dv(); fill(selDi, d ? d.districts : [], chosen, '(whole division)'); loadUpazilas(chosen === current.district ? current.upazila : 0); }
            function loadUpazilas(chosen) { var d = di(); fill(selUp, d ? d.upazilas : [], chosen, '(whole district)'); }
            selDv.addEventListener('change', function () { loadDistricts(0); });
            selDi.addEventListener('change', function () { loadUpazilas(0); });
            loadDistricts(current.district);

            var input = document.querySelector('input[type=file][name="images[]"]');
            var prev = document.getElementById('preview');
            input.addEventListener('change', function () {
                prev.textContent = '';
                Array.prototype.forEach.call(input.files, function (f) {
                    var fig = document.createElement('figure'), img = document.createElement('img'), cap = document.createElement('figcaption');
                    img.src = URL.createObjectURL(f); img.alt = ''; cap.textContent = f.name + ' (' + Math.round(f.size / 1024) + ' KB)';
                    if (f.size > 5 * 1024 * 1024) { cap.textContent += ' - too large (max 5 MB)'; cap.className = 'danger-text'; }
                    fig.appendChild(img); fig.appendChild(cap); prev.appendChild(fig);
                });
            });
        })();
    </script>
@endsection
