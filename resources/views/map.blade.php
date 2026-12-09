<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Bangladesh Interactive Map - Divisions, Districts, Upazilas</title>
    <meta name="description" content="Explore Bangladesh: hover and click divisions, districts and upazilas to see counts and well-known places.">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" href="data:,">
    <link rel="stylesheet" href="{{ asset('css/map.css') }}">
</head>
<body>
<div class="app" id="app">
    <header class="topbar">
        <div class="brand">
            <span class="brand-mark" aria-hidden="true"></span>
            <div>
                <h1>Bangladesh Map</h1>
                <p>Division &rsaquo; District &rsaquo; Upazila</p>
            </div>
        </div>
        <div class="search">
            <input id="search" type="search" placeholder="Search a division, district, upazila or place..." autocomplete="off" aria-label="Search">
            <ul id="search-results" class="search-results" hidden></ul>
        </div>
    </header>

    <main class="layout">
        <section class="map-wrap" id="map-wrap">
            <nav class="crumbs" id="crumbs" aria-label="Breadcrumb"></nav>
            <svg id="map" role="img" aria-label="Map of Bangladesh">
                <g id="layer-upazila"></g>
                <g id="layer-district"></g>
                <g id="layer-division"></g>
            </svg>
            <div class="map-tools">
                <button id="zoom-in" aria-label="Zoom in">+</button>
                <button id="zoom-out" aria-label="Zoom out">&minus;</button>
                <button id="zoom-reset" aria-label="Show all of Bangladesh" title="Show all of Bangladesh">&#8962;</button>
            </div>
            <div id="tooltip" class="tooltip" hidden></div>
            <div id="loading" class="loading">Loading map...</div>
            <p class="hint" id="hint">Hover to preview &middot; click to open</p>
        </section>

        <aside class="panel" id="panel" aria-live="polite"></aside>
    </main>

    <footer class="footer">
        Boundaries &copy; <a href="https://www.geoboundaries.org" target="_blank" rel="noopener">geoBoundaries</a> (CC BY 4.0, based on BBS / OCHA, 2020).
        Official counts from Survey of Bangladesh NSDI (495 upazilas). Not a legally certified boundary map.
    </footer>
</div>
<script src="{{ asset('js/map.js') }}" defer></script>
</body>
</html>
