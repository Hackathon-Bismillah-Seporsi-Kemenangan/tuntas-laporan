import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { basemap, jemberOutline, spotlight } from './basemap.js';
import { smoothBoundaries } from './smooth-boundaries.js';

document.querySelectorAll('[data-autosubmit]').forEach((input) => {
    input.addEventListener('change', () => input.form.requestSubmit());
});

document.querySelectorAll('[data-toggle-password]').forEach((button) => {
    button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.togglePassword);
        input.type = input.type === 'password' ? 'text' : 'password';
        button.setAttribute('aria-pressed', input.type === 'text');
    });
});

// Opening a report reloads the page; bring the chosen card back into view in the list.
document.querySelector('[data-report-kecamatan][aria-current]')?.scrollIntoView({ block: 'center' });

const refreshForm = document.getElementById('refresh-form');

if (refreshForm) {
    initRefresh(refreshForm);
}

document.querySelectorAll('[data-mini-map]').forEach(initMiniMap);

const mapElement = document.getElementById('map');

if (mapElement) {
    initMap(mapElement);
}

function initMap(element) {
    // Per kecamatan totals (Kepadatan colors and summaries) and one point per report (Titik).
    const markers = JSON.parse(element.dataset.markers);
    const points = JSON.parse(element.dataset.points ?? '[]');
    // Citizen complaints from the form carry their own GPS point, unlike scraped posts (kecamatan level only).
    const complaints = JSON.parse(element.dataset.complaints ?? '[]');
    const kecamatan = JSON.parse(element.dataset.kecamatan);
    const selected = element.dataset.selected ? JSON.parse(element.dataset.selected) : null;
    // Laporan filtered to one kecamatan (e.g. from "Lihat laporan di Patrang" on Peta) opens on it.
    const focus = element.dataset.focus || null;
    const target = selected?.kecamatan ?? focus;
    // Following a link between Peta and Laporan (same tab) picks the map up where it was and only moves it to the
    // new kecamatan, instead of resetting to all of Jember and zooming in again.
    const saved = target ? JSON.parse(sessionStorage.getItem('map-view') ?? 'null') : null;
    let mode = saved?.mode === 'kepadatan' ? 'kepadatan' : 'titik';
    // Until the boundaries load (or on pages without them) the view falls back to a fixed center.
    let home = null;
    const goHome = () => (home ? map.fitBounds(home) : map.setView([-8.22, 113.64], 10));

    // zoomSnap 0.25 lets fitBounds fill the panel with Jember instead of stopping at the next whole zoom level.
    const map = L.map(element, { zoomControl: false, zoomSnap: 0.25 }).setView(saved?.center ?? [-8.22, 113.64], saved?.zoom ?? 10);
    L.control.zoom({ position: 'topright' }).addTo(map);
    basemap(map);
    window.addEventListener('pagehide', () => sessionStorage.setItem('map-view', JSON.stringify({ center: map.getCenter(), zoom: map.getZoom(), mode })));

    // Reports known only by kecamatan sit close around its center on a golden-angle spiral, so each stays its own dot.
    const spread = {};
    points.forEach((point) => {
        if (point.latlng || !kecamatan[point.kecamatan]) return;
        const i = (spread[point.kecamatan] = (spread[point.kecamatan] ?? -1) + 1);
        const [lat, lng] = kecamatan[point.kecamatan];
        point.latlng = [lat + 0.004 * Math.sqrt(i) * Math.sin(i * 2.4), lng + 0.004 * Math.sqrt(i) * Math.cos(i * 2.4)];
    });

    const layer = L.layerGroup().addTo(map);
    const thinDensity = () => element.style.setProperty('--density-fill', String(map.getZoom() >= 13 ? 0.3 : map.getZoom() >= 12 ? 0.45 : map.getZoom() >= 11 ? 0.6 : 0.72));
    map.on('zoomend', thinDensity);
    thinDensity();
    const highlight = L.layerGroup().addTo(map);
    // In Kepadatan only the spotlit kecamatan shows its report dots, so after drilling in there is still a report to open.
    const focusBadge = L.layerGroup().addTo(map);
    let spotlit = null;
    const byKecamatan = Object.fromEntries(markers.map((marker) => [marker.kecamatan, marker]));
    const scale = JSON.parse(document.querySelector('[data-density-scale]')?.dataset.densityScale ?? '[]');
    // Loaded once for every use: outlines, density and the open report's highlight. A failed load just leaves them out.
    const loadJson = (url) => (url ? fetch(url).then((response) => (response.ok ? response.json() : null)).catch(() => null) : Promise.resolve(null));
    const boundariesLoaded = element.dataset.boundariesUrl
        ? fetch(element.dataset.boundariesUrl).then((response) => (response.ok ? response.json() : null)).then((data) => data && smoothBoundaries(data)).catch(() => null)
        : Promise.resolve(null);

    // Peta sends you to Laporan across all time (the badge may come from any range); Laporan keeps its own filters.
    const detailLink = (id) => {
        const url = new URL(element.dataset.detailUrl ?? window.location.href);
        if (element.dataset.detailUrl) url.searchParams.set('hari', '0');
        url.searchParams.set('laporan', id);
        url.searchParams.delete('page');

        return url.href;
    };

    const filterUrl = (name) => {
        const url = new URL(element.dataset.clickUrl ?? window.location.href);
        url.searchParams.set('kecamatan', name);
        url.searchParams.delete('laporan');
        url.searchParams.delete('page');

        return url.href;
    };

    loadJson(element.dataset.outlineUrl).then((outline) => outline && jemberOutline(map, outline));

    // One focused kecamatan at a time: the open report's, then whichever the user drills into.
    const showHighlight = (boundaries, name) => {
        spotlit = name;
        showFocusBadge();

        return spotlight(highlight, boundaries?.features.find((item) => item.properties.name === name));
    };
    const showFocusBadge = () => {
        focusBadge.clearLayers();
        if (mode === 'kepadatan') points.filter((point) => point.kecamatan === spotlit).forEach((point) => dot(point).addTo(focusBadge));
    };

    // One dot per report: its urgency color and level. Clicking it drills into its kecamatan and opens that report.
    const dot = (point) => {
        const shape = L.marker(point.latlng, {
            icon: L.divIcon({ className: '', iconSize: [22, 22], html: `<span class="map-dot" style="background:${point.color}">${point.level}</span>` }),
            // More urgent reports draw on top where dots overlap.
            zIndexOffset: point.level * 100,
        });
        shape.bindTooltip(`${point.urgency} · ${point.category}<br>${point.place}`, { direction: 'top', offset: [0, -10] });
        shape.on('click', () => {
            shape.closeTooltip();
            drillInto(point.kecamatan, reportPopup(point, detailLink(point.id)), point.latlng, detailLink(point.id));
        });

        return shape;
    };

    // Moves to a kecamatan without ever zooming out: zooms in until it fits (at most 13), or only pans when already closer.
    // On Laporan with a report open, the detail panel (480px) covers the right side of the map.
    // `point` is what lands in the middle: the kecamatan's center, or an open report's location; `close` zooms in to
    // that point (an open report with its own location) instead of fitting the whole kecamatan.
    const moveTo = (shape, animate = true, point = shape.getBounds().getCenter(), close = false) => {
        const right = selected ? 520 : 40;
        const fit = close ? 15 : Math.min(13, map.getBoundsZoom(shape.getBounds(), false, L.point(40 + right, 70 + 40)));
        const zoom = Math.max(map.getZoom(), fit);
        // Center the point in the part of the map the padding leaves visible.
        const center = map.unproject(map.project(point, zoom).add([(right - 40) / 2, (40 - 70) / 2]), zoom);
        // setView glides straight from the current view; flyTo would arc out and drop back in from above.
        map.setView(center, zoom, { animate });
    };

    // Clicking a kecamatan or its badge drills in: fly to its area, keep it highlighted and show a summary there.
    // Leaving the page is the summary's link; without boundaries (Ringkasan) the click still opens the filtered list.
    // `at` is where the card opens (a report's own dot, or the kecamatan center); `fallback` is where to go without boundaries.
    const drillInto = async (name, popupContent, at = kecamatan[name], fallback = filterUrl(name)) => {
        const boundaries = await boundariesLoaded;
        const shape = showHighlight(boundaries, name);
        if (!shape) {
            window.location.href = fallback;

            return;
        }
        moveTo(shape);
        L.popup({ autoPan: false, className: 'report-popup', maxWidth: 280, offset: [0, -8] })
            .setLatLng(at ?? shape.getBounds().getCenter())
            .setContent(popupContent)
            .openOn(map);
    };

    // "Kepadatan": kecamatan polygons colored by report count. Click drills into that kecamatan.
    const renderDensity = (boundaries) => {
        // The base map turns grey in this mode (.map-muted), so the oranges read cleanly; place names still show through the fill.
        const style = (feature) => {
            const total = byKecamatan[feature.properties.name]?.total ?? 0;

            return { className: 'kecamatan kecamatan--density', color: '#fff', weight: 1, opacity: 0.9, fillColor: total ? scale.findLast((step) => total >= step.min).color : '#fff7ed', fillOpacity: 0.72 };
        };
        const geo = L.geoJSON(boundaries, {
            style,
            onEachFeature: (feature, shape) => {
                const name = feature.properties.name;
                const marker = byKecamatan[name];
                shape.bindTooltip(densityTooltip(name, marker), { sticky: true, direction: 'right', offset: [16, 0], className: 'density-tooltip' });
                // The look lives in CSS (.kecamatan.is-active) so it can ease in instead of snapping.
                shape.on('mouseover', () => shape.bringToFront().getElement().classList.add('is-active'));
                shape.on('mouseout', () => shape.getElement().classList.remove('is-active'));
                shape.on('click', () => {
                    // The summary card repeats the tooltip, so drop the tooltip instead of stacking both.
                    shape.closeTooltip();
                    drillInto(name, kecamatanSummary(name, marker, filterUrl(name)));
                });
            },
        });
        geo.addTo(layer);
    };

    const render = async (next) => {
        mode = next;
        document.querySelectorAll('[data-map-mode]').forEach((button) => button.setAttribute('aria-pressed', button.dataset.mapMode === mode));
        const boundaries = await boundariesLoaded;
        layer.clearLayers();
        showFocusBadge();
        renderBadges();
        element.classList.toggle('map-muted', mode === 'kepadatan');
        document.querySelectorAll('[data-map-legend]').forEach((legend) => {
            legend.hidden = legend.dataset.mapLegend !== mode;
        });

        if (mode === 'kepadatan') {
            renderDensity(boundaries);

            return;
        }

        // Thin kecamatan outlines give the points a place to sit; markers draw in their own pane above them.
        if (boundaries) {
            L.geoJSON(boundaries, { interactive: false, style: { color: '#475569', weight: 0.8, opacity: 0.45, fill: false } }).addTo(layer);
        }

    };

    // Titik: every report as its own dot and every citizen complaint as its own pin; nothing is merged.
    const badges = L.layerGroup().addTo(map);
    const renderBadges = () => {
        badges.clearLayers();
        if (mode !== 'titik') return;
        // Complaints sit under the report dots: pins point at an exact spot, dots can be dense in town.
        complaints.forEach((complaint) => {
            L.marker(complaint.latlng, { icon: complaintPin, zIndexOffset: -1000 })
                .bindTooltip(`Aduan warga · ${complaint.landmark}`, { direction: 'top', offset: [0, -22] })
                .bindPopup(complaintPopup(complaint), { className: 'report-popup', maxWidth: 280, offset: [0, -18] })
                .addTo(badges);
        });
        points.forEach((point) => dot(point).addTo(badges));
    };

    document.querySelectorAll('[data-map-mode]').forEach((button) => {
        button.addEventListener('click', () => render(button.dataset.mapMode));
    });

    document.querySelector('[data-map-reset]')?.addEventListener('click', async () => {
        map.closePopup();
        showHighlight(await boundariesLoaded, target);
        goHome();
    });

    // "Hanya di area peta": hide reports whose kecamatan is outside the visible map.
    const onlyInView = document.querySelector('[data-only-in-view]');
    const applyViewFilter = () => {
        const bounds = map.getBounds();
        document.querySelectorAll('[data-report-kecamatan]').forEach((card) => {
            const latlng = kecamatan[card.dataset.reportKecamatan];
            card.hidden = onlyInView.checked && !(latlng && bounds.contains(latlng));
        });
    };
    onlyInView?.addEventListener('change', applyViewFilter);
    map.on('moveend', () => onlyInView?.checked && applyViewFilter());

    render(mode);

    // The open report's (or filtered) kecamatan stays spotlit in both modes.
    boundariesLoaded.then((boundaries) => {
        if (!boundaries) return;
        home = L.geoJSON(boundaries).getBounds();
        const shape = showHighlight(boundaries, target);
        if (!shape) {
            goHome();

            return;
        }
        // Opened fresh (no view to pick up): start from all of Jember and land on the kecamatan without a fly-in.
        if (!saved) map.fitBounds(home, { animate: false });
        moveTo(shape, Boolean(saved), selected?.latlng ? L.latLng(selected.latlng) : undefined, Boolean(selected?.exact));
    });
}

// The report detail's small map: its kecamatan from the real boundary data, spotlit like the main map, with the report's point.
async function initMiniMap(element) {
    const map = L.map(element, { zoomControl: false, attributionControl: false, dragging: false, scrollWheelZoom: false, doubleClickZoom: false, touchZoom: false, boxZoom: false, keyboard: false, zoomSnap: 0.25 });
    const latlng = JSON.parse(element.dataset.latlng || 'null');
    map.setView(latlng ?? [-8.22, 113.64], 11);
    basemap(map);
    const [boundaries, outline] = await Promise.all([element.dataset.boundariesUrl, element.dataset.outlineUrl].map((url) => fetch(url).then((response) => (response.ok ? response.json() : null)).catch(() => null)));
    if (outline) jemberOutline(map, outline);
    const feature = boundaries?.features.find((item) => item.properties.name === element.dataset.kecamatan);
    const shape = feature && spotlight(L.layerGroup().addTo(map), smoothBoundaries({ type: 'FeatureCollection', features: [feature] }).features[0]);
    if (shape) map.fitBounds(shape.getBounds(), { padding: [12, 12], animate: false });
    if (latlng) L.circleMarker(latlng, { radius: 6, weight: 3, color: '#fff', fillColor: '#ae3118', fillOpacity: 1, interactive: false }).addTo(map);
}

// Citizen complaint: a classic map pin (exact point), unlike the round count badges of scraped posts.
const complaintPin = L.divIcon({ className: '', iconSize: [24, 24], iconAnchor: [12, 24], html: '<span class="complaint-pin"></span>' });

function complaintPopup(complaint) {
    const box = document.createElement('div');
    box.className = 'w-60';
    const line = (text, className) => box.append(Object.assign(document.createElement('p'), { className, textContent: text }));
    line(`Aduan warga · ${complaint.category ?? 'Belum dikategorikan'} · ${complaint.status}`, 'text-xs text-brand-700');
    line(complaint.landmark, 'mt-2 text-sm font-medium text-gray-900');
    line(complaint.description, 'mt-1 text-xs text-gray-600');
    line(`Kecamatan ${complaint.kecamatan} · ${complaint.ago}`, 'mt-3 text-xs text-gray-600');
    box.append(Object.assign(document.createElement('a'), { href: complaint.url, className: 'aduan-secondary mt-4 w-full', textContent: 'Buka di Tinjauan aduan' }));

    return box;
}

// Drill-in card: the kecamatan, its count and top category, then one clear way to open its reports.
function kecamatanSummary(name, marker, url) {
    const box = document.createElement('div');
    box.className = 'w-56';
    box.append(Object.assign(document.createElement('p'), { className: 'text-base font-semibold text-gray-900', textContent: name }));
    if (!marker) {
        box.append(Object.assign(document.createElement('p'), { className: 'mt-1 text-sm text-gray-600', textContent: 'Belum ada laporan di kecamatan ini.' }));

        return box;
    }
    box.append(
        Object.assign(document.createElement('p'), { className: 'mt-1 text-sm text-gray-700', textContent: `${marker.total} laporan` }),
        Object.assign(document.createElement('p'), { className: 'text-sm text-gray-600', textContent: `Paling banyak: ${marker.most_category}` }),
        Object.assign(document.createElement('a'), { href: url, className: 'aduan-secondary mt-4 w-full', textContent: `Lihat laporan di ${name}` }),
    );

    return box;
}

// "Ambulu · 42 laporan / Terbanyak: Jalan & Jembatan". Built with textContent like reportPopup.
function densityTooltip(name, marker) {
    const box = document.createElement('div');
    box.append(
        Object.assign(document.createElement('p'), { className: 'text-sm text-gray-900', textContent: `${name} · ${marker?.total ?? 0} laporan` }),
        Object.assign(document.createElement('p'), { className: 'mt-1 text-xs text-gray-600', textContent: marker ? `Terbanyak: ${marker.most_category}` : 'Belum ada laporan' }),
    );

    return box;
}

// Popup with the most urgent report of a kecamatan. Built with textContent: titles come from the LLM and must not be parsed as HTML.
function reportPopup(report, href) {
    const box = document.createElement('div');
    const line = (text, className) => {
        const p = document.createElement('p');
        p.className = className;
        p.textContent = text;
        box.append(p);

        return p;
    };

    line(`${report.category} · ${report.urgency}`, 'text-xs text-brand-700');
    line(report.title, 'mt-2 text-sm font-medium text-gray-900');
    line(report.place, 'mt-2 text-xs text-gray-600');
    line(report.precision, 'mt-1 text-xs text-gray-600');
    line(`Sumber: ${report.platform} · ${report.ago}`, 'mt-3 text-xs text-gray-600');
    if (report.score !== null) line(`Skor validasi ${report.score}%`, 'mt-1 text-xs font-medium text-gray-900');

    const link = document.createElement('a');
    link.href = href;
    link.className = 'aduan-secondary mt-4 w-full';
    link.textContent = 'Lihat detail laporan';
    box.append(link);

    return box;
}

// "Perbarui": start crawl + classification in the background and show its progress.
// "Sembunyikan" hides the dialog for this run (also after a page reload); "Hentikan proses" stops the run.
function initRefresh(form) {
    const dialog = document.getElementById('refresh-dialog');
    const el = (name) => dialog.querySelector(`[data-refresh-${name}]`);
    const buttonLabels = document.querySelectorAll('[data-refresh-button-label]');
    const csrf = form.querySelector('[name=_token]').value;
    const hiddenKey = 'refresh-hidden-run';
    const storage = {
        get: () => { try { return sessionStorage.getItem(hiddenKey); } catch { return null; } },
        set: (value) => { try { sessionStorage.setItem(hiddenKey, value); } catch { /* private mode: dialog just shows again */ } },
    };
    let status = JSON.parse(form.dataset.status);
    let timer = null;

    const isActive = () => status.state === 'running' || status.state === 'stopping';

    const render = () => {
        const active = isActive();
        const waitingSeconds = (Date.now() - Date.parse(status.started_at)) / 1000;

        el('label').textContent = status.step > 0 && active ? `${status.label} (${status.step}/${status.total})` : status.label;
        el('bar').style.width = `${active ? Math.max(5, ((status.step - 1) / status.total) * 100) : 100}%`;
        el('spinner').hidden = !active;
        el('stop').hidden = status.state !== 'running';
        el('reload').hidden = active;
        el('errors').replaceChildren(...(status.errors ?? []).map((error) => Object.assign(document.createElement('li'), { textContent: error })));
        el('hint').textContent = {
            done: 'Data terbaru sudah masuk.',
            cancelled: 'Proses dihentikan. Data yang sudah diambil tetap tersimpan.',
            failed: 'Proses berhenti. Data yang sudah diambil tetap tersimpan.',
            stopping: 'Langkah yang sedang berjalan diselesaikan dulu, lalu proses berhenti.',
        }[status.state] ?? (status.step === 0 && waitingSeconds > 20
            ? 'Belum ada worker antrean yang mengambil tugas ini. Jalankan: php artisan queue:work --timeout=3700'
            : 'Bisa 10–40 menit. Sembunyikan untuk tetap bekerja; proses jalan terus di latar.');

        const limitReached = !active && status.runs_today >= status.daily_limit;

        buttonLabels.forEach((label) => {
            label.textContent = active ? `Memperbarui… (${status.step}/${status.total})` : limitReached ? 'Batas harian tercapai' : 'Perbarui';
            label.closest('button').disabled = limitReached;
            label.closest('button').title = active ? '' : `Perbarui hari ini: ${status.runs_today} dari ${status.daily_limit}`;
        });
    };

    const poll = async () => {
        const response = await fetch(form.dataset.statusUrl, { headers: { Accept: 'application/json' } });
        status = await response.json();
        render();

        if (!isActive()) {
            clearInterval(timer);
            timer = null;
        }
    };

    // Keep polling while a run is active, also with the dialog hidden, so the button shows progress.
    const watch = () => {
        render();

        if (isActive() && !timer) {
            timer = setInterval(poll, 3000);
        }
    };

    const send = async (method) => {
        const response = await fetch(form.action, { method, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } });
        status = await response.json();
        watch();
    };

    form.addEventListener('submit', async (event) => {
        event.preventDefault();

        if (isActive()) {
            dialog.showModal();

            return;
        }

        if (status.runs_today >= status.daily_limit) {
            alert(`Batas Perbarui hari ini sudah tercapai (${status.daily_limit} kali). Coba lagi besok.`);

            return;
        }

        const left = status.daily_limit - status.runs_today;

        if (!confirm(`Ambil data baru dari semua medsos? Proses memakai kredit Apify (sekitar $1) dan bisa 10–40 menit. Sisa Perbarui hari ini: ${left} dari ${status.daily_limit}.`)) {
            return;
        }

        await send('POST');
        dialog.showModal();
    });

    el('stop').addEventListener('click', () => {
        if (confirm('Hentikan proses? Langkah yang sedang berjalan diselesaikan dulu.')) {
            send('DELETE');
        }
    });

    el('close').addEventListener('click', () => {
        storage.set(status.started_at);
        dialog.close();
    });
    el('reload').addEventListener('click', () => window.location.reload());

    watch();

    // Reopen after a reload only for a run the user has not hidden.
    if (isActive() && storage.get() !== status.started_at) {
        dialog.showModal();
    }
}
