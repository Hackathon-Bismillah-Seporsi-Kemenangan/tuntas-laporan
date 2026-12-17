// Chaikin corner cutting for drawing only: the simplified boundary data has hard corners.
// Each segment yields the same two points whichever way it is walked, so a border two
// kecamatan share stays one line. Point lookups (district-at-point.js) keep the raw data.
function smoothRing(ring, iterations) {
    // GeoJSON rings repeat their first point at the end.
    let points = ring.slice(0, -1);
    for (let n = 0; n < iterations; n++) {
        points = points.flatMap(([x1, y1], i) => {
            const [x2, y2] = points[(i + 1) % points.length];

            return [
                [0.75 * x1 + 0.25 * x2, 0.75 * y1 + 0.25 * y2],
                [0.25 * x1 + 0.75 * x2, 0.25 * y1 + 0.75 * y2],
            ];
        });
    }

    return [...points, points[0]];
}

export function smoothBoundaries(geojson, iterations = 2) {
    return {
        ...geojson,
        features: geojson.features.map((feature) => {
            const { type, coordinates } = feature.geometry;
            const polygons = (type === 'MultiPolygon' ? coordinates : [coordinates]).map((rings) => rings.map((ring) => smoothRing(ring, iterations)));

            return { ...feature, geometry: { type, coordinates: type === 'MultiPolygon' ? polygons : polygons[0] } };
        }),
    };
}
