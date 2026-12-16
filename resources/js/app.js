import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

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

const mapElement = document.getElementById('map');

if (mapElement) {
    initMap(mapElement);
}

function initMap(element) {
    const markers = JSON.parse(element.dataset.markers);
    const kecamatan = JSON.parse(element.dataset.kecamatan);
    const selected = element.dataset.selected ? JSON.parse(element.dataset.selected) : null;
    const home = { center: [-8.22, 113.64], zoom: 10 };

    const map = L.map(element, { zoomControl: false }).setView(home.center, home.zoom);
    L.control.zoom({ position: 'topright' }).addTo(map);
    // Free OSM tiles, no API key. Fine for demo traffic; heavy use needs our own tile source (OSM tile policy).
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
        maxZoom: 18,
    }).addTo(map);

    const layer = L.layerGroup().addTo(map);
    const byKecamatan = Object.fromEntries(markers.map((marker) => [marker.kecamatan, marker]));
    const scale = JSON.parse(document.querySelector('[data-density-scale]')?.dataset.densityScale ?? '[]');
    let boundaries = null;

    const filterByKecamatan = (name) => {
        const url = new URL(element.dataset.clickUrl ?? window.location.href);
        url.searchParams.set('kecamatan', name);
        url.searchParams.delete('laporan');
        url.searchParams.delete('page');
        window.location.href = url;
    };

    // "Kepadatan": kecamatan polygons colored by report count. Click filters the reports to that kecamatan.
    const renderDensity = () => {
        // The base map turns grey in this mode (.map-muted), so the oranges read cleanly; place names still show through the fill.
        const style = (feature) => {
            const total = byKecamatan[feature.properties.name]?.total ?? 0;

            return { color: '#fff', weight: 1.5, opacity: 0.9, fillColor: total ? scale.findLast((step) => total >= step.min).color : '#fff7ed', fillOpacity: 0.8 };
        };
        const geo = L.geoJSON(boundaries, {
            style,
            onEachFeature: (feature, shape) => {
                const name = feature.properties.name;
                const marker = byKecamatan[name];
                shape.bindTooltip(densityTooltip(name, marker), { sticky: true, direction: 'right', offset: [16, 0], className: 'density-tooltip' });
                shape.on('mouseover', () => shape.setStyle({ weight: 2.5, color: '#9a3412' }).bringToFront());
                shape.on('mouseout', () => geo.resetStyle(shape));
                shape.on('click', () => filterByKecamatan(name));
            },
        });
        geo.addTo(layer);
    };

    const render = async (mode) => {
        if (mode === 'kepadatan') {
            boundaries ??= await fetch(element.dataset.boundariesUrl).then((response) => response.json());
        }

        layer.clearLayers();
        element.classList.toggle('map-muted', mode === 'kepadatan');
        document.querySelectorAll('[data-map-legend]').forEach((legend) => {
            legend.hidden = legend.dataset.mapLegend !== mode;
        });

        if (mode === 'kepadatan') {
            renderDensity();

            return;
        }

        markers.forEach((marker) => {
            // One badge per urgency level, side by side, so lower levels are not hidden behind the most urgent one.
            const shape = L.marker(marker.latlng, {
                icon: L.divIcon({
                    className: '',
                    html: `<span class="map-marker-group">${marker.urgencies.map((level) => `<span class="map-marker" style="background:${level.color}">${level.total}</span>`).join('')}</span>`,
                    iconSize: [marker.urgencies.length * 26 + 6, 32],
                }),
            });
            shape.bindTooltip(`${marker.kecamatan}: ${marker.total} laporan<br>${marker.urgencies.map((level) => `${level.label}: ${level.total}`).join('<br>')}`);

            if (element.dataset.detailUrl) {
                shape.bindPopup(() => reportPopup(marker, element.dataset.detailUrl), { className: 'report-popup', maxWidth: 280, offset: [0, -8] });
            } else {
                shape.on('click', () => filterByKecamatan(marker.kecamatan));
            }

            shape.addTo(layer);
        });
    };

    document.querySelectorAll('[data-map-mode]').forEach((button) => {
        button.addEventListener('click', () => {
            render(button.dataset.mapMode);
            document.querySelectorAll('[data-map-mode]').forEach((other) => other.setAttribute('aria-pressed', other === button));
        });
    });

    document.querySelector('[data-map-reset]')?.addEventListener('click', () => map.setView(home.center, home.zoom));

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

    render('titik');

    if (selected?.latlng) {
        // Keep the selected report visible left of the detail panel (480px wide).
        map.setView(selected.latlng, 11, { animate: false }).panBy([240, 0], { animate: false });
    }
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
function reportPopup(marker, detailUrl) {
    const box = document.createElement('div');
    const line = (text, className) => {
        const p = document.createElement('p');
        p.className = className;
        p.textContent = text;
        box.append(p);

        return p;
    };

    line(`${marker.top.category} · ${marker.top.urgency}`, 'text-xs text-brand-700');
    line(marker.top.title, 'mt-2 text-sm font-medium text-gray-900');
    line(marker.top.place, 'mt-2 text-xs text-gray-600');
    line(`Lokasi perkiraan (tingkat ${marker.top.precision})`, 'mt-1 text-xs text-gray-600');
    const footer = line(`Sumber: ${marker.top.platform} · ${marker.top.ago}`, 'mt-3 flex items-end justify-between gap-3 text-xs text-gray-600');

    const link = document.createElement('a');
    link.href = `${detailUrl}?hari=0&laporan=${marker.top.id}`;
    link.className = 'shrink-0 text-brand-700 hover:underline';
    link.textContent = marker.total > 1 ? `Lihat detail (${marker.total}) →` : 'Lihat detail →';
    footer.append(link);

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
