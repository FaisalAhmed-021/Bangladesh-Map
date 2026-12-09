/* Bangladesh interactive map - vanilla JS, no libraries.
 * Levels: country > division > district > upazila.
 * Hover = red border + tooltip with counts. Click = zoom in and open the side panel.
 */
(function () {
  'use strict';

  var NS = 'http://www.w3.org/2000/svg';
  var svg = document.getElementById('map');
  var wrap = document.getElementById('map-wrap');
  var tip = document.getElementById('tooltip');
  var panel = document.getElementById('panel');
  var crumbs = document.getElementById('crumbs');
  var loading = document.getElementById('loading');
  var layers = {
    division: document.getElementById('layer-division'),
    district: document.getElementById('layer-district'),
    upazila: document.getElementById('layer-upazila')
  };

  var SCALE = 1000;
  var proj = null;
  var H = null;                 // hierarchy from /api/hierarchy
  var idx = { division: {}, district: {}, upazila: {} };   // slug -> record
  var paths = { division: {}, district: {}, upazila: {} }; // slug -> <path>
  var boxes = { division: {}, district: {}, upazila: {} }; // slug -> bbox
  var state = { division: null, district: null, upazila: null };
  var view = { x: 0, y: 0, w: 1, h: 1 };
  var home = null;
  var hovered = null;
  var placeCache = {};
  var pendingFocusPlace = null;

  // ---------- helpers ----------------------------------------------------
  function el(tag, attrs, text) {
    var n = document.createElement(tag);
    if (attrs) for (var k in attrs) { if (k === 'class') n.className = attrs[k]; else n.setAttribute(k, attrs[k]); }
    if (text != null) n.textContent = text;
    return n;
  }
  function plural(n, one, many) { return n + ' ' + (n === 1 ? one : (many || one + 's')); }
  function hexToHsl(hex) {
    var r = parseInt(hex.slice(1, 3), 16) / 255, g = parseInt(hex.slice(3, 5), 16) / 255, b = parseInt(hex.slice(5, 7), 16) / 255;
    var mx = Math.max(r, g, b), mn = Math.min(r, g, b), l = (mx + mn) / 2, h = 0, s = 0, d = mx - mn;
    if (d) {
      s = l > .5 ? d / (2 - mx - mn) : d / (mx + mn);
      if (mx === r) h = (g - b) / d + (g < b ? 6 : 0); else if (mx === g) h = (b - r) / d + 2; else h = (r - g) / d + 4;
      h *= 60;
    }
    return { h: h, s: s * 100, l: l * 100 };
  }
  // Every district gets its own light shade of its division's colour.
  // Golden-ratio spacing keeps neighbours visibly different and never repeats within a division.
  function districtColor(divColor, i) {
    var c = hexToHsl(divColor);
    var g = (i * 0.6180339887) % 1;
    var l = 76 + 18 * g;                                  // 76% .. 94% lightness (all light)
    var h = (c.h + (((i * 7) % 5) - 2) * 4 + 360) % 360;   // +-8 degrees of hue
    var s = Math.max(35, Math.min(c.s, 75) - (i % 3) * 6);
    return 'hsl(' + h.toFixed(1) + ',' + s.toFixed(1) + '%,' + l.toFixed(1) + '%)';
  }

  // ---------- projection / geometry --------------------------------------
  function buildProjection(fc) {
    var minX = 1e9, maxX = -1e9, minY = 1e9, maxY = -1e9;
    eachCoord(fc.features, function (x, y) {
      if (x < minX) minX = x; if (x > maxX) maxX = x; if (y < minY) minY = y; if (y > maxY) maxY = y;
    });
    var k = Math.cos(((minY + maxY) / 2) * Math.PI / 180);
    proj = function (lon, lat) { return [(lon - minX) * k * SCALE, (maxY - lat) * SCALE]; };
    home = { x: 0, y: 0, w: (maxX - minX) * k * SCALE, h: (maxY - minY) * SCALE };
  }
  function eachCoord(features, fn) {
    features.forEach(function (f) {
      var g = f.geometry; if (!g) return;
      var polys = g.type === 'Polygon' ? [g.coordinates] : g.coordinates;
      polys.forEach(function (p) { p.forEach(function (ring) { ring.forEach(function (c) { fn(c[0], c[1]); }); }); });
    });
  }
  function pathData(geom) {
    var polys = geom.type === 'Polygon' ? [geom.coordinates] : geom.coordinates;
    var d = [], minX = 1e9, maxX = -1e9, minY = 1e9, maxY = -1e9;
    polys.forEach(function (p) {
      p.forEach(function (ring) {
        var s = '';
        ring.forEach(function (c, i) {
          var q = proj(c[0], c[1]);
          if (q[0] < minX) minX = q[0]; if (q[0] > maxX) maxX = q[0];
          if (q[1] < minY) minY = q[1]; if (q[1] > maxY) maxY = q[1];
          s += (i ? 'L' : 'M') + q[0].toFixed(1) + ' ' + q[1].toFixed(1);
        });
        d.push(s + 'Z');
      });
    });
    return { d: d.join(''), box: { x: minX, y: minY, w: maxX - minX, h: maxY - minY } };
  }
  function unionBox(list) {
    var minX = 1e9, maxX = -1e9, minY = 1e9, maxY = -1e9;
    list.forEach(function (b) {
      if (!b) return;
      minX = Math.min(minX, b.x); minY = Math.min(minY, b.y);
      maxX = Math.max(maxX, b.x + b.w); maxY = Math.max(maxY, b.y + b.h);
    });
    return { x: minX, y: minY, w: maxX - minX, h: maxY - minY };
  }

  // ---------- view / animation -------------------------------------------
  function applyView() { svg.setAttribute('viewBox', view.x.toFixed(1) + ' ' + view.y.toFixed(1) + ' ' + view.w.toFixed(1) + ' ' + view.h.toFixed(1)); }
  function fitBox(b, pad) {
    var r = svg.getBoundingClientRect();
    var ar = r.width / Math.max(r.height, 1);
    var w = b.w * (1 + pad), h = b.h * (1 + pad);
    if (w / h < ar) w = h * ar; else h = w / ar;
    return { x: b.x + b.w / 2 - w / 2, y: b.y + b.h / 2 - h / 2, w: w, h: h };
  }
  var anim = null;
  function animateTo(target, ms) {
    if (anim) cancelAnimationFrame(anim);
    var from = { x: view.x, y: view.y, w: view.w, h: view.h };
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduce || !ms) { view = target; applyView(); return; }
    var t0 = performance.now();
    (function step(t) {
      var p = Math.min(1, (t - t0) / ms), e = 1 - Math.pow(1 - p, 3);
      view = {
        x: from.x + (target.x - from.x) * e, y: from.y + (target.y - from.y) * e,
        w: from.w + (target.w - from.w) * e, h: from.h + (target.h - from.h) * e
      };
      applyView();
      if (p < 1) anim = requestAnimationFrame(step); else anim = null;
    })(t0);
  }
  function zoomBy(f, cx, cy) {
    var r = svg.getBoundingClientRect();
    var px = cx == null ? .5 : (cx - r.left) / r.width, py = cy == null ? .5 : (cy - r.top) / r.height;
    var w = view.w * f, h = view.h * f;
    var minW = home.w / 60; if (w < minW) return;
    if (w > home.w * 1.6) return;
    if (anim) { cancelAnimationFrame(anim); anim = null; }
    view = { x: view.x + (view.w - w) * px, y: view.y + (view.h - h) * py, w: w, h: h };
    applyView();
  }

  // ---------- build map ---------------------------------------------------
  function build(divFC, distFC, upaFC) {
    buildProjection(upaFC);
    function add(layer, level, fc) {
      var frag = document.createDocumentFragment();
      fc.features.forEach(function (f) {
        var p = document.createElementNS(NS, 'path');
        var o = pathData(f.geometry);
        var slug = f.properties.slug;
        p.setAttribute('d', o.d);
        p.setAttribute('data-level', level);
        p.setAttribute('data-slug', slug);
        paths[level][slug] = p; boxes[level][slug] = o.box;
        frag.appendChild(p);
      });
      layers[level].appendChild(frag);
    }
    add(layers.upazila, 'upazila', upaFC);
    add(layers.district, 'district', distFC);
    add(layers.division, 'division', divFC);

    // fills: upazila takes the shade of its district
    H.divisions.forEach(function (dv) {
      idx.division[dv.slug] = dv;
      dv.districts.forEach(function (d, i) {
        d.division = dv; d.color = districtColor(dv.color, i);
        idx.district[d.slug] = d;
        d.upazilas.forEach(function (u) {
          u.district = d; idx.upazila[u.slug] = u;
          var p = paths.upazila[u.slug];
          if (p) p.setAttribute('fill', u.kind === 'city_thana' ? shade(d.color) : d.color);
        });
      });
    });
    // a district's own hover fill is transparent; keep reference to colours for the panel
    fitHome();
  }
  function shade(c) { return c; }
  function fitHome() { view = fitBox(home, 0.04); applyView(); }

  // ---------- state / scope ----------------------------------------------
  function levelName() { return state.upazila ? 'upazila' : state.district ? 'district' : state.division ? 'division' : 'country'; }

  function applyScope() {
    var lvl = levelName();
    svg.setAttribute('data-level', lvl);
    var dv = state.division, dist = state.district;
    Object.keys(paths.division).forEach(function (s) {
      var p = paths.division[s];
      toggle(p, 'out-scope', dv && s !== dv);
      toggle(p, 'sel', dv && s === dv && lvl === 'division');
    });
    Object.keys(paths.district).forEach(function (s) {
      var p = paths.district[s], d = idx.district[s];
      var inDiv = !dv || d.division.slug === dv;
      toggle(p, 'out-scope', !inDiv);
      toggle(p, 'in-scope', dv && d.division.slug === dv && lvl === 'division');
      toggle(p, 'sel', dist && s === dist && lvl === 'district');
    });
    Object.keys(paths.upazila).forEach(function (s) {
      var p = paths.upazila[s], u = idx.upazila[s];
      var inDist = dist && u.district.slug === dist;
      var out = dist ? !inDist : (dv ? u.district.division.slug !== dv : false);
      toggle(p, 'out-scope', out);
      toggle(p, 'in-scope', !!inDist);
      toggle(p, 'sel', state.upazila && s === state.upazila);
    });
    clearHover();
  }
  function toggle(node, cls, on) { if (!node) return; if (on) node.classList.add(cls); else node.classList.remove(cls); }

  function go(division, district, upazila, opts) {
    opts = opts || {};
    if (upazila && idx.upazila[upazila]) { district = idx.upazila[upazila].district.slug; }
    if (district && idx.district[district]) { division = idx.district[district].division.slug; }
    state.division = division && idx.division[division] ? division : null;
    state.district = state.division && district && idx.district[district] ? district : null;
    state.upazila = state.district && upazila && idx.upazila[upazila] ? upazila : null;

    applyScope();
    var box;
    if (state.upazila) box = boxes.upazila[state.upazila]; else if (state.district) box = boxes.district[state.district];
    else if (state.division) box = boxes.division[state.division]; else box = home;
    if (state.upazila) {
      // keep the whole district in view but centred on the upazila's district
      var db = boxes.district[state.district];
      animateTo(fitBox(db, 0.25), opts.instant ? 0 : 450);
    } else {
      animateTo(fitBox(box, state.division ? 0.16 : 0.04), opts.instant ? 0 : 450);
    }
    renderCrumbs(); renderPanel();
    if (!opts.noHash) writeHash();
  }

  function writeHash() {
    var parts = [state.division, state.district, state.upazila].filter(Boolean);
    var h = parts.length ? '#/' + parts.join('/') : '#/';
    if (location.hash !== h) history.replaceState(null, '', h);
  }
  function readHash() {
    var m = location.hash.replace(/^#\/?/, '').split('/').filter(Boolean);
    return { division: m[0], district: m[1], upazila: m[2] };
  }

  // ---------- breadcrumbs -------------------------------------------------
  function renderCrumbs() {
    crumbs.textContent = '';
    var items = [{ label: 'Bangladesh', fn: function () { go(null); } }];
    if (state.division) items.push({ label: idx.division[state.division].name + ' Division', fn: function () { go(state.division); } });
    if (state.district) items.push({ label: idx.district[state.district].name + ' District', fn: function () { go(state.division, state.district); } });
    if (state.upazila) items.push({ label: idx.upazila[state.upazila].name, fn: function () {} });
    items.forEach(function (it, i) {
      var b = el('button', { type: 'button' }, it.label);
      if (i === items.length - 1) b.setAttribute('aria-current', 'true'); else b.addEventListener('click', it.fn);
      crumbs.appendChild(b);
    });
  }

  // ---------- tooltip / hover --------------------------------------------
  function tooltipFor(path) {
    var level = path.getAttribute('data-level'), slug = path.getAttribute('data-slug');
    var box = el('div');
    var title = el('div'); var b = el('b', null, ''); title.appendChild(b); box.appendChild(title);
    function row(t, cls) { box.appendChild(el('div', { class: cls || 'row' }, t)); }
    if (level === 'division') {
      var dv = idx.division[slug], up = dv.districts.reduce(function (a, d) { return a + d.officialUpazilas; }, 0);
      b.textContent = dv.name + ' Division'; if (dv.bn) title.appendChild(el('span', { class: 'bn' }, dv.bn));
      row(plural(dv.districtCount, 'district') + ' in this division');
      row(plural(up, 'upazila'));
      var same = dv.districts.filter(function (d) { return d.slug === dv.slug || d.name === dv.name; })[0];
      if (same) row('Includes ' + same.name + ' District (same name as the division)', 'note');
      if (dv.places) row(plural(dv.places, 'place') + ' listed');
      row('Click to open', 'note');
    } else if (level === 'district') {
      var d = idx.district[slug];
      b.textContent = d.name + ' District'; if (d.bn) title.appendChild(el('span', { class: 'bn' }, d.bn));
      row(plural(d.officialUpazilas, 'upazila') + ' (official)');
      if (d.cityThanas) row('+ ' + plural(d.cityThanas, 'city thana') + ' (city corporation, not upazilas)', 'note');
      if (d.drawnUpazilas !== d.officialUpazilas) row(d.drawnUpazilas + ' shown on this map', 'note');
      row(d.division.name + ' Division');
      if (d.places) row(plural(d.places, 'place') + ' listed');
      row('Click to open', 'note');
    } else {
      var u = idx.upazila[slug];
      b.textContent = u.name; if (u.bn) title.appendChild(el('span', { class: 'bn' }, u.bn));
      row(u.kind === 'city_thana' ? 'City thana (not counted as an upazila)' : 'Upazila');
      row(u.district.name + ' District, ' + u.district.division.name + ' Division');
      if (u.places) row(plural(u.places, 'place') + ' listed');
    }
    return box;
  }
  function placeTip(e) {
    var r = wrap.getBoundingClientRect();
    var x = e.clientX - r.left + 14, y = e.clientY - r.top + 14;
    var tw = tip.offsetWidth, th = tip.offsetHeight;
    if (x + tw > r.width - 8) x = e.clientX - r.left - tw - 14;
    if (y + th > r.height - 8) y = e.clientY - r.top - th - 14;
    tip.style.left = Math.max(6, x) + 'px'; tip.style.top = Math.max(6, y) + 'px';
  }
  function setHover(path, e) {
    if (path === hovered) { if (e) placeTip(e); return; }
    clearHover();
    hovered = path; path.classList.add('hl');
    path.parentNode.appendChild(path);          // bring border to front
    tip.textContent = ''; tip.appendChild(tooltipFor(path)); tip.hidden = false;
    if (e) placeTip(e);
  }
  function clearHover() { if (hovered) hovered.classList.remove('hl'); hovered = null; tip.hidden = true; }

  var drag = null, moved = false;
  svg.addEventListener('pointermove', function (e) {
    if (drag) {
      var dx = e.clientX - drag.x, dy = e.clientY - drag.y;
      if (Math.abs(dx) + Math.abs(dy) > 4) { moved = true; svg.classList.add('dragging'); clearHover(); }
      if (moved) {
        var r = svg.getBoundingClientRect();
        view.x = drag.vx - dx * view.w / r.width; view.y = drag.vy - dy * view.h / r.height; applyView();
      }
      return;
    }
    var t = e.target;
    if (t && t.tagName === 'path' && getComputedStyle(t).pointerEvents !== 'none') setHover(t, e); else clearHover();
  });
  svg.addEventListener('pointerleave', function () { if (!drag) clearHover(); });
  svg.addEventListener('pointerdown', function (e) {
    moved = false; drag = { x: e.clientX, y: e.clientY, vx: view.x, vy: view.y };
    if (anim) { cancelAnimationFrame(anim); anim = null; }
  });
  window.addEventListener('pointerup', function () { drag = null; svg.classList.remove('dragging'); });
  svg.addEventListener('click', function (e) {
    if (moved) { moved = false; return; }
    var t = e.target;
    if (!t || t.tagName !== 'path' || getComputedStyle(t).pointerEvents === 'none') return;
    var level = t.getAttribute('data-level'), slug = t.getAttribute('data-slug');
    if (level === 'division') go(slug);
    else if (level === 'district') go(state.division, slug);
    else go(state.division, state.district, slug);
  });
  svg.addEventListener('wheel', function (e) { e.preventDefault(); zoomBy(e.deltaY > 0 ? 1.15 : 1 / 1.15, e.clientX, e.clientY); }, { passive: false });
  document.getElementById('zoom-in').addEventListener('click', function () { zoomBy(1 / 1.4); });
  document.getElementById('zoom-out').addEventListener('click', function () { zoomBy(1.4); });
  document.getElementById('zoom-reset').addEventListener('click', function () { go(null); });
  window.addEventListener('resize', function () { go(state.division, state.district, state.upazila, { instant: true, noHash: true }); });
  window.addEventListener('hashchange', function () { var h = readHash(); go(h.division, h.district, h.upazila, { noHash: true }); });

  // ---------- side panel --------------------------------------------------
  function stat(n, label) { var s = el('div', { class: 'stat' }); s.appendChild(el('b', null, String(n))); s.appendChild(el('span', null, label)); return s; }
  function chips(items, onClick, cls) {
    var box = el('div', { class: 'chips' });
    items.forEach(function (it) {
      var b = el('button', { type: 'button', class: 'chip' + (it.thana ? ' thana' : '') }, it.label);
      if (it.title) b.title = it.title;
      b.addEventListener('mouseenter', function () { var p = it.path; if (p && p.getAttribute('data-level') === levelOfScope()) { p.classList.add('hl'); p.parentNode.appendChild(p); } });
      b.addEventListener('mouseleave', function () { if (it.path) it.path.classList.remove('hl'); });
      b.addEventListener('click', function () { if (it.path) it.path.classList.remove('hl'); onClick(it); });
      box.appendChild(b);
    });
    return box;
  }
  function levelOfScope() { var l = levelName(); return l === 'country' ? 'division' : l === 'division' ? 'district' : 'upazila'; }

  function renderPanel() {
    panel.textContent = '';
    var lvl = levelName();
    if (lvl === 'country') return panelCountry();
    if (lvl === 'division') return panelDivision(idx.division[state.division]);
    if (lvl === 'district') return panelDistrict(idx.district[state.district]);
    return panelUpazila(idx.upazila[state.upazila]);
  }
  function panelCountry() {
    var nd = 0, nu = 0, places = 0;
    H.divisions.forEach(function (dv) { nd += dv.districtCount; places += dv.places; dv.districts.forEach(function (d) { nu += d.officialUpazilas; }); });
    panel.appendChild(el('h2', null, 'Bangladesh'));
    panel.appendChild(el('p', { class: 'sub' }, 'Hover any region to preview it, click to open it.'));
    var st = el('div', { class: 'stats' });
    st.appendChild(stat(H.divisions.length, 'divisions')); st.appendChild(stat(nd, 'districts')); st.appendChild(stat(nu, 'upazilas')); st.appendChild(stat(places, 'places listed'));
    panel.appendChild(st);
    panel.appendChild(el('h3', null, 'Divisions'));
    var items = H.divisions.map(function (dv) { return { label: dv.name, slug: dv.slug, path: paths.division[dv.slug], color: dv.color }; });
    var box = chips(items, function (it) { go(it.slug); });
    Array.prototype.forEach.call(box.children, function (b, i) {
      var sw = el('span', { class: 'swatch' }); sw.style.background = items[i].color; b.insertBefore(sw, b.firstChild);
    });
    panel.appendChild(box);
    panel.appendChild(el('p', { class: 'note-box' }, 'Counts follow the official 495-upazila list. Metropolitan thanas inside city corporations (for example Dhaka and Chattogram city) are drawn on the map but are not counted as upazilas.'));
  }
  function panelDivision(dv) {
    var up = dv.districts.reduce(function (a, d) { return a + d.officialUpazilas; }, 0);
    var h = el('h2', null, dv.name + ' Division'); panel.appendChild(h);
    panel.appendChild(el('p', { class: 'sub' }, dv.bn || ''));
    var st = el('div', { class: 'stats' });
    st.appendChild(stat(dv.districtCount, 'districts')); st.appendChild(stat(up, 'upazilas')); st.appendChild(stat(dv.places, 'places'));
    panel.appendChild(st);
    var same = dv.districts.filter(function (d) { return d.name === dv.name; })[0];
    if (same) panel.appendChild(el('p', { class: 'note-box' }, dv.name + ' is both a division and a district. The ' + dv.name + ' District is included in the ' + dv.districtCount + ' districts below.'));
    panel.appendChild(el('h3', null, 'Districts'));
    panel.appendChild(chips(dv.districts.map(function (d) { return { label: d.name, slug: d.slug, path: paths.district[d.slug], title: plural(d.officialUpazilas, 'upazila') }; }), function (it) { go(dv.slug, it.slug); }));
    loadPlaces('division', dv.slug, dv.name + ' Division');
  }
  function panelDistrict(d) {
    panel.appendChild(el('h2', null, d.name + ' District'));
    panel.appendChild(el('p', { class: 'sub' }, (d.bn ? d.bn + ' · ' : '') + d.division.name + ' Division'));
    var st = el('div', { class: 'stats' });
    st.appendChild(stat(d.officialUpazilas, 'upazilas'));
    if (d.cityThanas) st.appendChild(stat(d.cityThanas, 'city thanas'));
    st.appendChild(stat(d.places, 'places'));
    panel.appendChild(st);
    if (d.drawnUpazilas !== d.officialUpazilas) {
      panel.appendChild(el('p', { class: 'note-box' }, 'The official list has ' + d.officialUpazilas + ' upazilas, but this map’s 2020 boundary data draws ' + d.drawnUpazilas + '. Newer upazilas are not drawn yet.'));
    }
    var ups = d.upazilas.filter(function (u) { return u.kind === 'upazila'; }), th = d.upazilas.filter(function (u) { return u.kind !== 'upazila'; });
    function mk(u) { return { label: u.name, slug: u.slug, path: paths.upazila[u.slug], thana: u.kind !== 'upazila' }; }
    panel.appendChild(el('h3', null, 'Upazilas'));
    panel.appendChild(chips(ups.map(mk), function (it) { go(d.division.slug, d.slug, it.slug); }));
    if (th.length) {
      panel.appendChild(el('h3', null, 'City thanas (city corporation)'));
      panel.appendChild(chips(th.map(mk), function (it) { go(d.division.slug, d.slug, it.slug); }));
    }
    loadPlaces('district', d.slug, d.name + ' District');
  }
  function panelUpazila(u) {
    panel.appendChild(el('h2', null, u.name));
    panel.appendChild(el('p', { class: 'sub' }, (u.bn ? u.bn + ' · ' : '') + (u.kind === 'city_thana' ? 'City thana' : 'Upazila') + ' of ' + u.district.name + ' District'));
    var back = el('button', { type: 'button', class: 'chip' }, '← All of ' + u.district.name + ' District');
    back.addEventListener('click', function () { go(u.district.division.slug, u.district.slug); });
    panel.appendChild(back);
    loadPlaces('upazila', u.slug, u.name);
  }

  // ---------- places ------------------------------------------------------
  function loadPlaces(level, slug, label) {
    var h = el('h3', null, 'Places'); panel.appendChild(h);
    var host = el('div'); panel.appendChild(host);
    host.appendChild(el('p', { class: 'empty' }, 'Loading places...'));
    var key = level + ':' + slug;
    var p = placeCache[key] ? Promise.resolve(placeCache[key]) :
      fetch('/api/places?level=' + encodeURIComponent(level) + '&slug=' + encodeURIComponent(slug), { headers: { Accept: 'application/json' } })
        .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
        .then(function (j) { placeCache[key] = j.places; return j.places; });
    var token = level + slug; host._t = token;
    p.then(function (list) {
      if (!host.isConnected) return;
      host.textContent = '';
      if (!list.length) { host.appendChild(el('p', { class: 'empty' }, 'No places have been added for ' + label + ' yet.')); return; }
      list.forEach(function (pl) { host.appendChild(placeCard(pl)); });
      if (pendingFocusPlace) {
        var n = host.querySelector('[data-place="' + pendingFocusPlace + '"]');
        if (n) { n.scrollIntoView({ block: 'start' }); n.style.outline = '2px solid var(--hl)'; }
        pendingFocusPlace = null;
      }
    }).catch(function () { host.textContent = ''; host.appendChild(el('p', { class: 'empty' }, 'Could not load places. Please try again.')); });
  }
  function placeCard(pl) {
    var card = el('article', { class: 'place', 'data-place': pl.id });
    var ph = el('div', { class: 'photos' });
    var imgs = pl.images || [], i = 0;
    if (imgs.length) {
      var im = el('img', { alt: pl.name, loading: 'lazy' }); im.src = imgs[0].url; ph.appendChild(im);
      if (imgs.length > 1) {
        var cnt = el('span', { class: 'count' }, '1 / ' + imgs.length);
        function show(n) { i = (n + imgs.length) % imgs.length; im.src = imgs[i].url; im.alt = imgs[i].caption || pl.name; cnt.textContent = (i + 1) + ' / ' + imgs.length; }
        var pv = el('button', { type: 'button', class: 'nav prev', 'aria-label': 'Previous photo' }, '‹'); pv.addEventListener('click', function () { show(i - 1); });
        var nx = el('button', { type: 'button', class: 'nav next', 'aria-label': 'Next photo' }, '›'); nx.addEventListener('click', function () { show(i + 1); });
        ph.appendChild(pv); ph.appendChild(nx); ph.appendChild(cnt);
      }
    } else { ph.appendChild(el('div', { class: 'noimg' }, 'No photo yet')); }
    card.appendChild(ph);
    var body = el('div', { class: 'body' });
    var h4 = el('h4', null, pl.name); if (pl.bn) h4.appendChild(el('span', { class: 'where' }, '  ' + pl.bn));
    body.appendChild(h4);
    body.appendChild(el('span', { class: 'cat' }, pl.categoryLabel));
    if (pl.summary) body.appendChild(el('p', null, pl.summary));
    if (pl.description) { var d = el('p', null, pl.description); d.style.whiteSpace = 'pre-line'; body.appendChild(d); }
    var where = [pl.address, pl.upazila && pl.upazila.name, pl.district && pl.district.name, pl.division && pl.division.name].filter(Boolean);
    if (where.length) body.appendChild(el('p', { class: 'where' }, where.join(' · ')));
    if (pl.lat != null && pl.lng != null) {
      var a = el('a', { class: 'map-link', target: '_blank', rel: 'noopener', href: 'https://www.openstreetmap.org/?mlat=' + pl.lat + '&mlon=' + pl.lng + '#map=15/' + pl.lat + '/' + pl.lng }, 'Open on OpenStreetMap');
      body.appendChild(a);
    }
    card.appendChild(body);
    return card;
  }

  // ---------- search ------------------------------------------------------
  var sIn = document.getElementById('search'), sOut = document.getElementById('search-results'), sTimer = null, sSeq = 0;
  function norm(s) { return (s || '').toLowerCase(); }
  function localSearch(q) {
    var out = [];
    H.divisions.forEach(function (dv) {
      if (norm(dv.name + ' ' + dv.bn).indexOf(q) > -1) out.push({ label: dv.name + ' Division', type: 'Division', go: function () { go(dv.slug); } });
      dv.districts.forEach(function (d) {
        if (norm(d.name + ' ' + d.bn).indexOf(q) > -1) out.push({ label: d.name + ' District', type: dv.name, go: function () { go(dv.slug, d.slug); } });
        d.upazilas.forEach(function (u) {
          if (norm(u.name + ' ' + u.bn).indexOf(q) > -1) out.push({ label: u.name, type: (u.kind === 'upazila' ? 'Upazila' : 'City thana') + ', ' + d.name, go: function () { go(dv.slug, d.slug, u.slug); } });
        });
      });
    });
    out.sort(function (a, b) { return (norm(a.label).indexOf(q) === 0 ? 0 : 1) - (norm(b.label).indexOf(q) === 0 ? 0 : 1); });
    return out.slice(0, 8);
  }
  function showResults(list) {
    sOut.textContent = '';
    list.forEach(function (r) {
      var li = el('li'); li.appendChild(el('span', null, r.label)); li.appendChild(el('small', null, r.type));
      li.addEventListener('mousedown', function (e) { e.preventDefault(); sOut.hidden = true; sIn.value = ''; r.go(); });
      sOut.appendChild(li);
    });
    sOut.hidden = !list.length;
  }
  sIn.addEventListener('input', function () {
    var q = norm(sIn.value.trim()); clearTimeout(sTimer);
    if (q.length < 2) { sOut.hidden = true; return; }
    var base = localSearch(q); showResults(base);
    var seq = ++sSeq;
    sTimer = setTimeout(function () {
      fetch('/api/places?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (seq !== sSeq) return;
          var more = (j.places || []).slice(0, 6).map(function (p) {
            return { label: p.name, type: 'Place' + (p.district ? ', ' + p.district.name : ''), go: function () {
              pendingFocusPlace = p.id;
              if (p.upazila) go(p.division.slug, p.district.slug, p.upazila.slug);
              else if (p.district) go(p.division.slug, p.district.slug); else go(p.division.slug);
            } };
          });
          showResults(base.concat(more));
        }).catch(function () {});
    }, 250);
  });
  sIn.addEventListener('blur', function () { setTimeout(function () { sOut.hidden = true; }, 150); });
  sIn.addEventListener('keydown', function (e) { if (e.key === 'Escape') { sOut.hidden = true; sIn.blur(); } });

  // ---------- boot --------------------------------------------------------
  function getJSON(u) { return fetch(u, { headers: { Accept: 'application/json' } }).then(function (r) { if (!r.ok) throw new Error(u + ' ' + r.status); return r.json(); }); }
  Promise.all([getJSON('/data/divisions.geojson'), getJSON('/data/districts.geojson'), getJSON('/data/upazilas.geojson'), getJSON('/api/hierarchy')])
    .then(function (r) {
      H = r[3];
      build(r[0], r[1], r[2]);
      loading.remove();
      var h = readHash();
      go(h.division, h.district, h.upazila, { instant: true, noHash: true });
    })
    .catch(function (err) {
      loading.textContent = 'Could not load the map. Please refresh the page.';
      if (window.console) console.error(err);
    });
})();
