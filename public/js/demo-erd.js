/*
 * Diagram relasi (ERD) database demo — SVG murni, tanpa library.
 * Data dari <script id="db-erd-data">: [{name, rows, columns: [{name, type, pk, fk: {table, column}|null}]}].
 * Fitur: tata letak otomatis per tingkat relasi, geser kotak, geser/zoom kanvas,
 * sorot relasi saat diklik, klik dua kali membuka isi tabel, unduh SVG/PNG.
 */
(function () {
    'use strict';

    var host = document.getElementById('db-erd');
    var dataEl = document.getElementById('db-erd-data');
    if (!host || !dataEl) return;

    var tables = JSON.parse(dataEl.textContent || '[]');
    var svg = host.querySelector('svg');
    var NS = 'http://www.w3.org/2000/svg';
    var W = 230, HEAD = 30, ROW = 19, PAD = 8, GAP_X = 90, GAP_Y = 34;

    var css = getComputedStyle(document.documentElement);
    var v = function (name, fallback) { return (css.getPropertyValue(name) || '').trim() || fallback; };
    var C = {
        panel: v('--panel', '#11161b'), head: v('--panel-raised', '#171d23'), line: v('--line-strong', 'rgba(221,235,244,.15)'),
        text: v('--text', '#edf3f4'), muted: v('--muted', '#9aa9ad'), quiet: v('--quiet', '#65747a'), accent: v('--accent', '#7ce2bc'),
        amber: v('--amber', '#e8c47d'), bg: v('--bg', '#0c0f12')
    };

    if (tables.length === 0) {
        host.innerHTML = '<p class="field-help" style="padding:16px">Belum ada tabel aplikasi di database demo.</p>';
        return;
    }

    // ---- Tata letak: tabel yang dirujuk di kiri, perujuknya di kanan. ----
    var byName = {};
    tables.forEach(function (t) { byName[t.name] = t; t.refs = []; });
    var edges = [];
    tables.forEach(function (t) {
        t.columns.forEach(function (c, i) {
            if (c.fk && byName[c.fk.table]) {
                edges.push({ from: t.name, fromIndex: i, to: c.fk.table, toColumn: c.fk.column });
                if (c.fk.table !== t.name) t.refs.push(c.fk.table);
            }
        });
    });
    var rank = {};
    var depth = function (name, seen) {
        if (rank[name] !== undefined) return rank[name];
        if (seen[name]) return 0;
        seen[name] = true;
        var r = 0;
        byName[name].refs.forEach(function (ref) { r = Math.max(r, depth(ref, seen) + 1); });
        return (rank[name] = r);
    };
    tables.forEach(function (t) { depth(t.name, {}); });
    var columns = [];
    tables.forEach(function (t) { (columns[rank[t.name]] = columns[rank[t.name]] || []).push(t); });
    columns.forEach(function (list, x) {
        list.sort(function (a, b) { return b.columns.length - a.columns.length; });
        var y = 20;
        list.forEach(function (t) {
            t.x = 20 + x * (W + GAP_X);
            t.y = y;
            t.h = HEAD + t.columns.length * ROW + PAD;
            y += t.h + GAP_Y;
        });
    });

    // ---- Gambar ----
    var el = function (tag, attrs, parent) {
        var node = document.createElementNS(NS, tag);
        Object.keys(attrs || {}).forEach(function (k) { node.setAttribute(k, attrs[k]); });
        if (parent) parent.appendChild(node);
        return node;
    };
    var text = function (parent, x, y, value, attrs) {
        var node = el('text', Object.assign({ x: x, y: y, fill: C.text, 'font-size': 11, 'font-family': 'Inter, system-ui, sans-serif' }, attrs || {}), parent);
        node.textContent = value;
        return node;
    };
    var clip = function (s, n) { return s.length > n ? s.slice(0, n - 1) + '…' : s; };

    var defs = el('defs', {}, svg);
    var marker = el('marker', { id: 'erd-one', viewBox: '0 0 10 10', refX: 9, refY: 5, markerWidth: 9, markerHeight: 9, orient: 'auto-start-reverse' }, defs);
    el('path', { d: 'M 0 0 L 10 5 L 0 10 z', fill: C.accent }, marker);

    var world = el('g', {}, svg);
    var edgeLayer = el('g', {}, world);
    var tableLayer = el('g', {}, world);

    tables.forEach(function (t) {
        var g = el('g', { 'class': 'erd-table', 'data-table': t.name, transform: 'translate(' + t.x + ',' + t.y + ')' }, tableLayer);
        el('rect', { width: W, height: t.h, rx: 9, fill: C.panel, stroke: C.line, 'stroke-width': 1.2, 'class': 'erd-box' }, g);
        el('path', { d: 'M0 9 a9 9 0 0 1 9 -9 h' + (W - 18) + ' a9 9 0 0 1 9 9 v' + (HEAD - 9) + ' h-' + W + ' z', fill: C.head }, g);
        text(g, 10, 19, clip(t.name, 24), { 'font-weight': 700, 'font-size': 12 });
        text(g, W - 10, 19, t.rows + ' baris', { 'text-anchor': 'end', fill: C.quiet, 'font-size': 9.5 });
        el('line', { x1: 0, y1: HEAD, x2: W, y2: HEAD, stroke: C.line }, g);
        t.columns.forEach(function (c, i) {
            var y = HEAD + 14 + i * ROW;
            var mark = c.pk ? '🔑 ' : (c.fk ? '🔗 ' : '');
            text(g, 10, y, mark + clip(c.name, 20), { fill: c.pk ? C.amber : (c.fk ? C.accent : C.text), 'font-weight': c.pk ? 600 : 400 });
            text(g, W - 10, y, clip(c.type.toLowerCase(), 12), { 'text-anchor': 'end', fill: C.muted, 'font-size': 9.5, 'font-family': 'ui-monospace, monospace' });
        });
    });

    var anchor = function (t, index, side) {
        return { x: t.x + (side === 'right' ? W : 0), y: t.y + (index === null ? HEAD / 2 : HEAD + 10 + index * ROW) };
    };
    var drawEdges = function () {
        edgeLayer.innerHTML = '';
        edges.forEach(function (e) {
            var a = byName[e.from], b = byName[e.to];
            var toIndex = b.columns.findIndex(function (c) { return c.name === e.toColumn; });
            var leftToRight = a.x > b.x + W / 2;
            var p1 = anchor(a, e.fromIndex, leftToRight ? 'left' : 'right');
            var p2 = anchor(b, toIndex < 0 ? null : toIndex, leftToRight ? 'right' : 'left');
            var dx = Math.max(40, Math.abs(p2.x - p1.x) / 2) * (leftToRight ? -1 : 1);
            el('path', {
                d: 'M' + p1.x + ' ' + p1.y + ' C' + (p1.x + dx) + ' ' + p1.y + ' ' + (p2.x - dx) + ' ' + p2.y + ' ' + p2.x + ' ' + p2.y,
                fill: 'none', stroke: C.accent, 'stroke-width': 1.4, 'stroke-opacity': .7, 'marker-end': 'url(#erd-one)',
                'class': 'erd-edge', 'data-from': e.from, 'data-to': e.to
            }, edgeLayer);
            el('circle', { cx: p1.x, cy: p1.y, r: 3, fill: C.accent, 'class': 'erd-edge', 'data-from': e.from, 'data-to': e.to }, edgeLayer);
        });
    };
    drawEdges();

    // ---- Kamera: geser & zoom lewat viewBox ----
    var bounds = function () {
        var maxX = 0, maxY = 0;
        tables.forEach(function (t) { maxX = Math.max(maxX, t.x + W); maxY = Math.max(maxY, t.y + t.h); });
        return { w: maxX + 20, h: maxY + 20 };
    };
    var view = { x: 0, y: 0, w: 0, h: 0 };
    var apply = function () { svg.setAttribute('viewBox', [view.x, view.y, view.w, view.h].join(' ')); };
    var fit = function () {
        var b = bounds();
        var ratio = host.clientWidth / Math.max(1, host.clientHeight);
        view.w = Math.max(b.w, b.h * ratio);
        view.h = view.w / ratio;
        view.x = (b.w - view.w) / 2;
        view.y = 0;
        apply();
    };
    var zoom = function (factor, cx, cy) {
        cx = cx === undefined ? view.x + view.w / 2 : cx;
        cy = cy === undefined ? view.y + view.h / 2 : cy;
        var w = Math.min(Math.max(view.w * factor, 200), 8000);
        var k = w / view.w;
        view.x = cx - (cx - view.x) * k;
        view.y = cy - (cy - view.y) * k;
        view.w = w;
        view.h = view.h * k;
        apply();
    };
    var toWorld = function (event) {
        var r = svg.getBoundingClientRect();
        return { x: view.x + (event.clientX - r.left) / r.width * view.w, y: view.y + (event.clientY - r.top) / r.height * view.h };
    };
    fit();
    window.addEventListener('resize', fit);

    host.addEventListener('wheel', function (event) {
        event.preventDefault();
        var p = toWorld(event);
        zoom(event.deltaY > 0 ? 1.12 : 1 / 1.12, p.x, p.y);
    }, { passive: false });

    // ---- Seret: kotak tabel atau kanvas ----
    var drag = null;
    var lastClick = { name: null, at: 0 };
    svg.addEventListener('pointerdown', function (event) {
        var g = event.target.closest('.erd-table');
        var p = toWorld(event);
        drag = g ? { table: byName[g.getAttribute('data-table')], node: g, dx: p.x - byName[g.getAttribute('data-table')].x, dy: p.y - byName[g.getAttribute('data-table')].y, moved: false }
            : { pan: true, sx: event.clientX, sy: event.clientY, vx: view.x, vy: view.y, moved: false };
        svg.setPointerCapture(event.pointerId);
    });
    svg.addEventListener('pointermove', function (event) {
        if (!drag) return;
        if (drag.pan) {
            var r = svg.getBoundingClientRect();
            view.x = drag.vx - (event.clientX - drag.sx) / r.width * view.w;
            view.y = drag.vy - (event.clientY - drag.sy) / r.height * view.h;
            drag.moved = true;
            apply();
            return;
        }
        var p = toWorld(event);
        drag.table.x = p.x - drag.dx;
        drag.table.y = p.y - drag.dy;
        drag.node.setAttribute('transform', 'translate(' + drag.table.x + ',' + drag.table.y + ')');
        drag.moved = true;
        drawEdges();
        highlight(selected);
    });
    svg.addEventListener('pointerup', function (event) {
        // Pointer capture membuat event.target selalu <svg>; pakai tabel yang dicatat saat pointerdown.
        if (drag && !drag.moved) {
            var name = drag.table ? drag.table.name : null;
            var now = Date.now();
            if (name && lastClick.name === name && now - lastClick.at < 400) {
                window.location.href = host.getAttribute('data-table-url').replace('__TABLE__', encodeURIComponent(name));
                return;
            }
            lastClick = { name: name, at: now };
            highlight(name); // klik area kosong (name null) menghapus sorotan
        }
        drag = null;
    });

    // ---- Sorot relasi ----
    var selected = null;
    var highlight = function (name) {
        selected = name;
        var related = {};
        if (name) {
            related[name] = true;
            edges.forEach(function (e) { if (e.from === name) related[e.to] = true; if (e.to === name) related[e.from] = true; });
        }
        tableLayer.querySelectorAll('.erd-table').forEach(function (g) {
            g.style.opacity = !name || related[g.getAttribute('data-table')] ? 1 : .25;
            g.querySelector('.erd-box').setAttribute('stroke', g.getAttribute('data-table') === name ? C.accent : C.line);
        });
        edgeLayer.querySelectorAll('.erd-edge').forEach(function (p) {
            p.style.opacity = !name || p.getAttribute('data-from') === name || p.getAttribute('data-to') === name ? 1 : .1;
        });
    };
    // ---- Tombol ----
    var exportSvg = function () {
        var b = bounds();
        var copy = svg.cloneNode(true);
        copy.setAttribute('viewBox', '0 0 ' + b.w + ' ' + b.h);
        copy.setAttribute('width', b.w);
        copy.setAttribute('height', b.h);
        copy.querySelectorAll('[style]').forEach(function (n) { n.removeAttribute('style'); });
        var bg = document.createElementNS(NS, 'rect');
        ['width', 'height'].forEach(function (k, i) { bg.setAttribute(k, i ? b.h : b.w); });
        bg.setAttribute('fill', C.bg);
        copy.insertBefore(bg, copy.firstChild);
        return { markup: new XMLSerializer().serializeToString(copy), w: b.w, h: b.h };
    };
    var save = function (blob, ext) {
        var a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = 'erd-' + (host.getAttribute('data-project') || 'database') + '.' + ext;
        document.body.appendChild(a);
        a.click();
        setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
    };
    document.querySelectorAll('[data-erd]').forEach(function (button) {
        button.addEventListener('click', function () {
            var action = button.getAttribute('data-erd');
            if (action === 'zoom-in') zoom(1 / 1.25);
            if (action === 'zoom-out') zoom(1.25);
            if (action === 'fit') fit();
            if (action === 'svg') save(new Blob([exportSvg().markup], { type: 'image/svg+xml' }), 'svg');
            if (action === 'png') {
                var out = exportSvg();
                var img = new Image();
                img.onload = function () {
                    var scale = 2, canvas = document.createElement('canvas');
                    canvas.width = out.w * scale;
                    canvas.height = out.h * scale;
                    var ctx = canvas.getContext('2d');
                    ctx.scale(scale, scale);
                    ctx.drawImage(img, 0, 0);
                    canvas.toBlob(function (blob) { save(blob, 'png'); }, 'image/png');
                };
                img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(out.markup);
            }
        });
    });

    // ---- Pencarian daftar tabel ----
    var search = document.querySelector('[data-db-search]');
    if (search) {
        search.addEventListener('input', function () {
            var q = search.value.trim().toLowerCase();
            document.querySelectorAll('[data-db-item]').forEach(function (li) {
                li.hidden = q !== '' && li.getAttribute('data-db-item').toLowerCase().indexOf(q) === -1;
            });
        });
    }
})();
