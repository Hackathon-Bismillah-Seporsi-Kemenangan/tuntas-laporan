import L from 'leaflet';
import { maplibreGL } from '@maplibre/maplibre-gl-leaflet';
import { setWorkerUrl } from 'maplibre-gl';
import 'maplibre-gl/dist/maplibre-gl.css';
import workerUrl from 'maplibre-gl/dist/maplibre-gl-worker.mjs?url';

// Bundling breaks MapLibre's own worker lookup; serve the (self-contained) worker file as a built asset instead.
setWorkerUrl(workerUrl);

// The one map look shared by the dashboard, the report detail mini map and the citizen complaint form.

// OpenFreeMap's Positron: a quiet light-grey vector map, keyless, with street, village and river names up close.
const POSITRON = 'https://tiles.openfreemap.org/styles/positron';
const ATTRIBUTION = '<a href="https://openfreemap.org" target="_blank">OpenFreeMap</a> &copy; <a href="https://www.openmaptiles.org/" target="_blank">OpenMapTiles</a> &copy; <a href="https://www.openstreetmap.org/copyright" target="_blank">OpenStreetMap</a>';
// Fetched once for every map on the page.
let positron;

// Positron draws minor roads 88% grey on a 95% background, which vanishes at street zoom. Darker road lines (and a
// grey edge on the white main roads) keep streets and turns readable while the map stays quiet.
const ROADS = {
    highway_path: { 'line-color': '#cfd3d8', 'line-opacity': 1 },
    highway_minor: { 'line-color': '#bcc2ca', 'line-opacity': 1 },
    highway_major_casing: { 'line-color': '#a3aab4' },
    highway_motorway_casing: { 'line-color': '#a3aab4' },
    highway_motorway_bridge_casing: { 'line-color': '#a3aab4' },
    tunnel_motorway_casing: { 'line-color': '#b8bec6' },
    highway_major_subtle: { 'line-color': '#c3c8cf' },
    building: { 'fill-color': '#e4e5e1', 'fill-outline-color': '#cfd1cd' },
};

// Panes, bottom to top: kecamatan shapes (overlayPane 400), the dimming veil, the focused edge, then place names,
// so names stay readable above the colors and badges/popups stay on top of everything.
export function basemap(map) {
    [['veil', 410], ['focus', 420], ['labels', 450]].forEach(([name, zIndex]) => {
        Object.assign((map.getPane(name) ?? map.createPane(name)).style, { zIndex, pointerEvents: 'none' });
    });
    // MapLibre needs WebGL2; without it, or if the style cannot load, fall back to Esri's similar raster map.
    if (!document.createElement('canvas').getContext('webgl2')) {
        esri(map);

        return;
    }
    positron ??= fetch(POSITRON).then((response) => (response.ok ? response.json() : Promise.reject(new Error(response.statusText))));
    positron.then((style) => {
        // The style split in two: shapes and roads under our layers, its names in the labels pane above them.
        const layers = style.layers.map((layer) => (ROADS[layer.id] ? { ...layer, paint: { ...layer.paint, ...ROADS[layer.id] } } : layer));
        const part = (keep) => ({ ...style, layers: layers.filter(keep) });
        maplibreGL({ style: part((layer) => layer.type !== 'symbol'), attribution: ATTRIBUTION }).addTo(map);
        maplibreGL({ style: part((layer) => layer.type === 'symbol'), pane: 'labels' }).addTo(map);
    }).catch(() => esri(map));
}

// shortcut: Esri's public basemap services ask for attribution and suit demo/low traffic; only a fallback here, a production launch relying on it needs an ArcGIS plan.
function esri(map) {
    const canvas = (name, options) => L.tileLayer(`https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/${name}/MapServer/tile/{z}/{y}/{x}`, { maxNativeZoom: 16, maxZoom: 19, ...options }).addTo(map);
    canvas('World_Light_Gray_Base', { attribution: 'Peta dasar &copy; Esri, HERE, Garmin, &copy; OpenStreetMap' });
    canvas('World_Light_Gray_Reference', { pane: 'labels' });
}

// Everything outside Jember sits under a light veil so the regency reads as the subject, with a firm outer edge.
export function jemberOutline(map, outline) {
    veil(outline, { fillColor: '#ffffff', fillOpacity: 0.6 }).addTo(map);
    L.geoJSON(outline, { pane: 'focus', interactive: false, style: { color: '#334155', weight: 1.5, opacity: 0.7, fill: false } }).addTo(map);
}

// One focused kecamatan: the rest of the map dims around it and it keeps a crisp brand edge, without paint over its streets.
// Returns the edge layer (for its bounds), or null when there is no such feature.
export function spotlight(group, feature) {
    group.clearLayers();
    if (!feature) return null;
    veil(feature, { fillColor: '#1e293b', fillOpacity: 0.18 }).addTo(group);

    return L.geoJSON(feature, { pane: 'focus', interactive: false, style: { className: 'kecamatan-focus', color: '#d1401f', weight: 2.25, fill: false } }).addTo(group);
}

// A world-sized polygon with the area cut out: dims everything except that area. Works for a Feature or any GeoJSON geometry.
export function veil(geojson, style) {
    const geometries = (geojson.features ?? geojson.geometries ?? [geojson]).map((item) => item.geometry ?? item);
    const holes = geometries.flatMap(({ type, coordinates }) => (type === 'MultiPolygon' ? coordinates : [coordinates]).map((rings) => L.GeoJSON.coordsToLatLngs(rings[0])));

    return L.polygon([[[-90, -360], [90, -360], [90, 360], [-90, 360]], ...holes], { pane: 'veil', interactive: false, stroke: false, ...style });
}
