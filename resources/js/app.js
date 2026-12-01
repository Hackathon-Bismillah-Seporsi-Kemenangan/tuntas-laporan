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

    const filterByKecamatan = (name) => {
        const url = new URL(element.dataset.clickUrl ?? window.location.href);
        url.searchParams.set('kecamatan', name);
        url.searchParams.delete('laporan');
        url.searchParams.delete('page');
        window.location.href = url;
    };

    const render = (mode) => {
        layer.clearLayers();
        markers.forEach((marker) => {
            const shape = mode === 'kepadatan'
                ? L.circle(marker.latlng, { radius: 1000 + marker.total * 500, color: marker.color, weight: 1, fillOpacity: 0.35 })
                : L.marker(marker.latlng, {
                    icon: L.divIcon({
                        className: '',
                        html: `<span class="map-marker" style="background:${marker.color}">${marker.total}</span>`,
                        iconSize: [32, 32],
                    }),
                });
            shape.bindTooltip(`${marker.kecamatan}: ${marker.total} laporan`);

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
        L.popup({ closeButton: false, autoClose: false, closeOnClick: false, autoPan: false, className: 'report-popup', maxWidth: 260, offset: [0, -12] })
            .setLatLng(selected.latlng)
            .setContent(document.getElementById('selected-popup').innerHTML)
            .openOn(map);
    }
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

// "Perbarui": start crawl + classification in the background and show its progress until it finishes.
function initRefresh(form) {
    const dialog = document.getElementById('refresh-dialog');
    const el = (name) => dialog.querySelector(`[data-refresh-${name}]`);
    const csrf = form.querySelector('[name=_token]').value;
    let timer = null;

    const show = (status) => {
        const done = status.state === 'done' || status.state === 'failed';
        const waitingSeconds = (Date.now() - Date.parse(status.started_at)) / 1000;

        el('label').textContent = status.step > 0 && !done ? `${status.label} (${status.step}/${status.total})` : status.label;
        el('bar').style.width = `${done ? 100 : Math.max(5, ((status.step - 1) / status.total) * 100)}%`;
        el('spinner').hidden = done;
        el('reload').hidden = !done;
        el('errors').replaceChildren(...(status.errors ?? []).map((error) => Object.assign(document.createElement('li'), { textContent: error })));

        if (status.state === 'running' && status.step === 0 && waitingSeconds > 20) {
            el('hint').textContent = 'Belum ada worker antrean yang mengambil tugas ini. Jalankan: php artisan queue:work --timeout=3600';
        }

        if (done) {
            clearInterval(timer);
            el('hint').textContent = status.state === 'done' ? 'Data terbaru sudah masuk.' : 'Proses berhenti. Data yang sudah diambil tetap tersimpan.';
        }
    };

    const poll = async () => {
        const response = await fetch(form.dataset.statusUrl, { headers: { Accept: 'application/json' } });
        show(await response.json());
    };

    const open = () => {
        dialog.showModal();
        clearInterval(timer);
        timer = setInterval(poll, 3000);
    };

    form.addEventListener('submit', async (event) => {
        event.preventDefault();

        if (!confirm('Ambil data baru dari semua medsos? Proses memakai kredit Apify (sekitar $1) dan bisa 10–40 menit.')) {
            return;
        }

        const response = await fetch(form.action, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
        });
        open();
        show(await response.json());
    });

    el('close').addEventListener('click', () => {
        clearInterval(timer);
        dialog.close();
    });
    el('reload').addEventListener('click', () => window.location.reload());

    // A run started earlier (or from another tab) is still going: show its progress right away.
    if (form.dataset.running === 'true') {
        open();
        poll();
    }
}
