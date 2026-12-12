// GeoJSON coordinates are [longitude, latitude]. Count crossings of the ray
// to the east, excluding polygons' inner rings (holes).
function inRing(ring, lat, lng) {
    let inside = false;
    for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
        const [x1, y1] = ring[j];
        const [x2, y2] = ring[i];
        if ((y1 > lat) !== (y2 > lat) && lng < x1 + (lat - y1) * (x2 - x1) / (y2 - y1)) {
            inside = !inside;
        }
    }
    return inside;
}

export function districtAtPoint(features, lat, lng) {
    return features.find(({ geometry }) => {
        const polygons = geometry.type === 'MultiPolygon' ? geometry.coordinates : [geometry.coordinates];
        return polygons.some(([outer, ...holes]) =>
            inRing(outer, lat, lng) && !holes.some((hole) => inRing(hole, lat, lng)));
    })?.properties.name;
}
