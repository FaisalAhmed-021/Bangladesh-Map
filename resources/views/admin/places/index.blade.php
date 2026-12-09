@extends('admin.layout')
@section('title', 'Places')

@section('content')
    <h1>Places <span class="muted">({{ $places->total() }})</span></h1>

    <form method="get" class="filters card">
        <input type="search" name="q" value="{{ $q }}" placeholder="Search by name...">
        <select name="division_id" aria-label="Division">
            <option value="">All divisions</option>
            @foreach ($divisions as $dv)
                <option value="{{ $dv->id }}" @selected($divisionId === $dv->id)>{{ $dv->name }}</option>
            @endforeach
        </select>
        <button class="btn" type="submit">Filter</button>
        @if ($q !== '' || $divisionId)
            <a href="{{ route('admin.places.index') }}" class="btn ghost">Clear</a>
        @endif
    </form>

    <div class="card table-wrap">
        <table>
            <thead>
            <tr>
                <th>Name</th><th>Category</th><th>Where</th><th>Photos</th><th>Status</th><th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($places as $place)
                <tr>
                    <td><b>{{ $place->name }}</b>@if ($place->bn_name)<br><span class="muted">{{ $place->bn_name }}</span>@endif</td>
                    <td>{{ \App\Models\Place::CATEGORIES[$place->category] ?? $place->category }}</td>
                    <td>
                        {{ $place->upazila?->name }}@if ($place->upazila), @endif
                        {{ $place->district?->name }}@if ($place->district), @endif
                        {{ $place->division?->name }}
                    </td>
                    <td>@if ($place->images_count) {{ $place->images_count }} @else <span class="badge warn">none</span> @endif</td>
                    <td>@if ($place->is_published) <span class="badge ok">Published</span> @else <span class="badge">Hidden</span> @endif</td>
                    <td class="actions">
                        <a href="{{ route('admin.places.edit', $place) }}" class="btn small">Edit</a>
                        <form method="post" action="{{ route('admin.places.destroy', $place) }}" class="inline"
                              onsubmit="return confirm('Delete this place and all its photos?');">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn small danger">Delete</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">No places found.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    @if ($places->hasPages())
        <div class="pager">
            @if ($places->onFirstPage())
                <span class="btn ghost disabled">&larr; Previous</span>
            @else
                <a class="btn ghost" href="{{ $places->previousPageUrl() }}">&larr; Previous</a>
            @endif
            <span class="muted">Page {{ $places->currentPage() }} of {{ $places->lastPage() }}</span>
            @if ($places->hasMorePages())
                <a class="btn ghost" href="{{ $places->nextPageUrl() }}">Next &rarr;</a>
            @else
                <span class="btn ghost disabled">Next &rarr;</span>
            @endif
        </div>
    @endif
@endsection
