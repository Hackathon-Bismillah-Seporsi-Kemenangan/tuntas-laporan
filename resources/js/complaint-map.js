import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { gps } from 'exifr';
import { districtAtPoint } from './district-at-point.js';

export async function initComplaintMap(form) {
    const section = form.querySelector('#complaint-location');
    const locate = section.querySelector('[data-locate]');
    const status = section.querySelector('[data-location-status]');
    const district = form.elements.kecamatan;
    const address = form.elements.landmark;
    section.hidden = false;
    // Start locked: the map cannot be panned or zoomed until "Gunakan lokasi saya" is pressed.
    const map = L.map(section.querySelector('[data-map]'), {
        scrollWheelZoom: false,
        dragging: false,
        touchZoom: false,
        doubleClickZoom: false,
        boxZoom: false,
        keyboard: false,
        zoomControl: false,
    }).setView([-8.22, 113.64], 9);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 18,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
    }).addTo(map);
    let marker;
    let accuracyRing;
    let lastAutoAddress = '';
    let selection = 0;
    let deadline;
    let boundaries;

    function stopLocating() {
        selection++;
        clearTimeout(deadline);
        locate.disabled = false;
    }

    function clearPoint() {
        marker?.remove();
        accuracyRing?.remove();
        if (address.value === lastAutoAddress) address.value = '';
        lastAutoAddress = '';
    }

    function selectPoint(point, accuracy, note = '') {
        const name = districtAtPoint(boundaries.features, point.lat, point.lng);
        clearPoint();
        if (!name || !Array.from(district.options).some(option => option.value === name)) {
            district.value = '';
            status.textContent = 'Titik berada di luar batas kecamatan Jember pada peta. Pilih lokasi kejadian di Jember atau isi alamat secara manual.';
            return;
        }
        district.value = name;
        if (accuracy) {
            accuracyRing = L.circle(point, { radius: accuracy, color: '#d1401f', weight: 1, fillOpacity: 0.08, interactive: false }).addTo(map);
        }
        marker = L.circleMarker(point, { radius: 7, weight: 3, color: 'white', fillColor: '#ae3118', fillOpacity: 1, interactive: false }).addTo(map);
        map.setView(point, Math.max(map.getZoom(), accuracy > 1000 ? 12 : 15));
        if (!address.value.trim()) {
            lastAutoAddress = 'Kecamatan ' + name + ', Kabupaten Jember, Jawa Timur';
            address.value = lastAutoAddress;
        }
        const precision = accuracy ? ' Perkiraan akurasi ' + Math.ceil(accuracy) + ' m.' : '';
        status.textContent = 'Kecamatan ' + name + ' terpilih.' + precision + note + ' Periksa alamat dan tambahkan nama jalan atau patokan terdekat.';
    }

    let mapUnlocked = false;
    function unlockMap() {
        if (mapUnlocked) return;
        mapUnlocked = true;
        map.dragging.enable();
        map.touchZoom.enable();
        map.doubleClickZoom.enable();
        map.boxZoom.enable();
        map.keyboard.enable();
        L.control.zoom({ position: 'topleft' }).addTo(map);
    }

    locate.disabled = true;
    try {
        const response = await fetch(section.dataset.boundaries, { signal: AbortSignal.timeout(10000) });
        if (!response.ok) throw new Error();
        boundaries = await response.json();
    } catch {
        status.textContent = 'Batas kecamatan gagal dimuat. Pilih kecamatan dan isi alamat di bawah.';
        return;
    }

    const outlines = L.geoJSON(boundaries, {
        interactive: false,
        style: { color: '#ae3118', weight: 1, opacity: 0.55, fillOpacity: 0.06 },
    }).addTo(map);
    function showDistrict() {
        const layer = outlines.getLayers().find(item => item.feature.properties.name === district.value);
        map.fitBounds((layer ?? outlines).getBounds(), { padding: [6, 6], maxZoom: 13 });
    }
    showDistrict();
    district.addEventListener('change', () => {
        stopLocating();
        clearPoint();
        showDistrict();
        status.textContent = 'Periksa patokan lokasi untuk kecamatan yang dipilih.';
    });
    map.on('click', ({ latlng }) => {
        // Tapping the map also moves it, so it stays inert until the map is unlocked.
        if (!mapUnlocked) return;
        stopLocating();
        selectPoint(latlng);
    });
    locate.disabled = false;
    function requestLocation() {
        stopLocating();
        if (!window.isSecureContext || !navigator.geolocation) {
            status.textContent = 'Lokasi perangkat memerlukan HTTPS atau localhost dan browser yang mendukung GPS. Ketuk peta atau isi alamat.';
            return;
        }
        const current = selection;
        status.textContent = 'Izinkan akses lokasi jika diminta. Jika permintaan izin belum muncul, ketuk Gunakan lokasi saya.';
        const timedOut = 'Lokasi belum terbaca. Periksa izin lokasi di browser dan pengaturan perangkat, lalu coba lagi atau ketuk peta.';
        function fail(message) {
            if (current !== selection) return;
            stopLocating();
            status.textContent = message;
        }
        // The API's acquisition timeout excludes time spent waiting for permission.
        deadline = setTimeout(() => fail(timedOut), 15000);
        try {
            navigator.geolocation.getCurrentPosition(({ coords }) => {
                if (current !== selection) return;
                stopLocating();
                selectPoint(L.latLng(coords.latitude, coords.longitude), coords.accuracy);
            }, (error) => {
                if (error.code === 1) {
                    fail('Izin lokasi ditolak. Izinkan lokasi di pengaturan situs atau ketuk titik kejadian pada peta.');
                } else {
                    fail(timedOut);
                }
            }, { enableHighAccuracy: false, timeout: 12000, maximumAge: 0 });
        } catch {
            fail(timedOut);
        }
    }
    locate.onclick = () => {
        unlockMap();
        requestLocation();
    };
    window.addEventListener('pagehide', stopLocating);

    // A phone photo can carry GPS metadata: use it as the incident point.
    // It is read in the browser only; the server still strips EXIF before storing the photo.
    const photo = form.elements.photo;
    async function locateFromPhoto(file) {
        try {
            const point = await gps(file);
            if (!point || !Number.isFinite(point.latitude) || !Number.isFinite(point.longitude)) return;
            stopLocating();
            selectPoint(L.latLng(point.latitude, point.longitude), undefined, ' Lokasi diambil dari foto yang Anda pilih.');
        } catch {
            // No EXIF (e.g. PNG) or unreadable metadata: keep the current selection.
        }
    }
    form.addEventListener('photo-selected', ({ detail }) => locateFromPhoto(detail.file));
    // The photo may have been picked before the map finished loading.
    if (photo?.files?.length) locateFromPhoto(photo.files[0]);
}
