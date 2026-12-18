import L from 'leaflet';
import { maplibreGL } from '@maplibre/maplibre-gl-leaflet';
import { setWorkerUrl } from 'maplibre-gl';
import 'maplibre-gl/dist/maplibre-gl.css';
import workerUrl from 'maplibre-gl/dist/maplibre-gl-worker.mjs?url';

// Bundling breaks MapLibre's own worker lookup; serve the (self-contained) worker file as a built asset instead.
// ?v=2: browsers cached this file for a year when nginx still sent it with the wrong type; a new URL skips that copy.
setWorkerUrl(`${workerUrl}?v=2`);

// The one map look shared by the dashboard, the report detail mini map and the citizen complaint form.

// OpenFreeMap's Positron: a quiet light-grey vector map, keyless, with street, village and river names up close.
const POSITRON = 'https://tiles.openfreemap.org/styles/positron';
const ATTRIBUTION = '<a href="https://openfreemap.org" target="_blank">OpenFreeMap</a> &copy; <a href="https://www.openmaptiles.org/" target="_blank">OpenMapTiles</a> &copy; <a href="https://www.openstreetmap.org/copyright" target="_blank">OpenStreetMap</a>';
// Fetched once for every map on the page.
let positron;

// Changes to Positron's own layers, by layer id (paint is merged, the rest replaces). Positron draws minor roads 88% grey
// on a 95% background and keeps main roads near-invisible below zoom 11, which reads as an empty map; darker road lines
// keep streets readable while the base stays a quiet grey. Water turns a soft blue-grey, parks a soft green.
const CHANGES = {
    highway_path: { paint: { 'line-color': '#cfd3d8', 'line-opacity': 1 } },
    highway_minor: { paint: { 'line-color': '#bcc2ca', 'line-opacity': 1 } },
    highway_major_casing: { paint: { 'line-color': '#a3aab4' } },
    highway_motorway_casing: { paint: { 'line-color': '#a3aab4' } },
    highway_motorway_bridge_casing: { paint: { 'line-color': '#a3aab4' } },
    tunnel_motorway_casing: { paint: { 'line-color': '#b8bec6' } },
    highway_major_subtle: { paint: { 'line-color': '#adb4bd', 'line-width': ['interpolate', ['linear'], ['zoom'], 8, 1, 11, 2.2] } },
    building: { paint: { 'fill-color': '#e4e5e1', 'fill-outline-color': '#cfd1cd' } },
    park: { paint: { 'fill-color': '#dfe9d7' } },
    water: { paint: { 'fill-color': '#bcd0db' } },
    waterway: { paint: { 'line-color': '#a7c1d0' } },
    // Street names one zoom level earlier than Positron, so a street can be found before zooming all the way in.
    'highway-name-major': { minzoom: 11 },
    'highway-name-minor': { minzoom: 14 },
};

// Soft land colors under the roads, in place of Positron's grey wood layer: forest gets a tree-dot texture, wetland a
// dash texture. All muted so the report dots and kecamatan colors stay the loudest thing on the map.
const LAND = [
    { kind: 'grass', color: '#e2ebdb' },
    { kind: 'farmland', color: '#eeebd6' },
    { kind: 'sand', color: '#f0eadb' },
    { kind: 'wetland', color: '#d9e7e3', texture: 'land-dash' },
    { kind: 'wood', color: '#d2e2cb', texture: 'land-trees' },
];
const landLayers = () => LAND.flatMap(({ kind, color, texture }) => {
    const base = { type: 'fill', source: 'openmaptiles', 'source-layer': 'landcover', filter: ['==', ['get', 'class'], kind] };

    return [
        { ...base, id: `land_${kind}`, paint: { 'fill-color': color, 'fill-opacity': ['interpolate', ['linear'], ['zoom'], 6, 0.6, 11, 1] } },
        ...(texture ? [{ ...base, id: `land_${kind}_texture`, minzoom: 9, paint: { 'fill-pattern': texture, 'fill-opacity': ['interpolate', ['linear'], ['zoom'], 9, 0, 11, 1] } }] : []),
    ];
});

// Textures drawn on demand when the map asks for them (no sprite file to fetch): a 2x canvas, 12px tile on screen.
const TEXTURES = {
    'land-trees': (ctx) => {
        ctx.fillStyle = '#a9c4a0';
        [[6, 6], [18, 18]].forEach(([x, y]) => {
            ctx.beginPath();
            ctx.arc(x, y, 2.6, 0, Math.PI * 2);
            ctx.fill();
        });
    },
    'land-dash': (ctx) => {
        ctx.fillStyle = '#a9c6c2';
        ctx.fillRect(3, 7, 8, 2);
        ctx.fillRect(15, 19, 8, 2);
    },
};
function addTexture(map, id) {
    if (!TEXTURES[id]) return;
    const ctx = Object.assign(document.createElement('canvas'), { width: 24, height: 24 }).getContext('2d');
    TEXTURES[id](ctx);
    map.addImage(id, ctx.getImageData(0, 0, 24, 24), { pixelRatio: 2 });
}

// Names of the places people point to when describing a spot (school, mosque, market, hospital, offices), close up only.
// Zoom levels in these styles count 512px tiles: MapLibre zoom 15 is Leaflet zoom 16.
const PLACES = {
    id: 'place_name',
    type: 'symbol',
    source: 'openmaptiles',
    'source-layer': 'poi',
    minzoom: 15,
    filter: ['all', ['has', 'name'], ['any',
        ['match', ['get', 'class'], ['school', 'college', 'hospital', 'place_of_worship', 'police', 'fire_station', 'town_hall', 'post', 'grocery'], true, false],
        ['match', ['get', 'subclass'], ['government', 'mall'], true, false],
    ]],
    layout: { 'text-field': ['get', 'name'], 'text-font': ['Noto Sans Regular'], 'text-size': 11, 'text-max-width': 8 },
    paint: { 'text-color': '#5b6470', 'text-halo-color': '#ffffff', 'text-halo-width': 1.2 },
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
        const layers = style.layers.flatMap((layer) => {
            if (layer.id === 'landcover_wood') return landLayers();
            const change = CHANGES[layer.id];

            return change ? { ...layer, ...change, paint: { ...layer.paint, ...change.paint } } : layer;
        });
        const part = (keep) => ({ ...style, layers: layers.filter(keep) });
        const shapes = maplibreGL({ style: part((layer) => layer.type !== 'symbol'), attribution: ATTRIBUTION }).addTo(map);
        shapes.getMaplibreMap().on('styleimagemissing', ({ id }) => addTexture(shapes.getMaplibreMap(), id));
        const names = part((layer) => layer.type === 'symbol');
        maplibreGL({ style: { ...names, layers: [...names.layers, PLACES] }, pane: 'labels' }).addTo(map);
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
