import assert from 'node:assert/strict';
import test from 'node:test';
import { smoothBoundaries } from '../../resources/js/smooth-boundaries.js';

const polygon = (name, ring) => ({ type: 'Feature', properties: { name }, geometry: { type: 'Polygon', coordinates: [ring] } });

test('keeps rings closed, names and geometry types while cutting corners', () => {
    const multi = { type: 'Feature', properties: { name: 'Pulau' }, geometry: { type: 'MultiPolygon', coordinates: [[[[0, 0], [0, 1], [1, 1], [0, 0]]]] } };
    const { features } = smoothBoundaries({ type: 'FeatureCollection', features: [polygon('Kotak', [[0, 0], [0, 2], [2, 2], [2, 0], [0, 0]]), multi] });
    const ring = features[0].geometry.coordinates[0];

    assert.equal(features[0].properties.name, 'Kotak');
    assert.equal(features[1].geometry.type, 'MultiPolygon');
    assert.equal(ring.length, 4 * 4 + 1);
    assert.deepEqual(ring.at(-1), ring[0]);
    assert.ok(!ring.some(([x, y]) => (x === 0 || x === 2) && (y === 0 || y === 2)), 'corners are cut');
});

test('a border two neighbours share yields the same points on both sides', () => {
    // Left and right squares share the edge x = 1, walked in opposite directions.
    const { features } = smoothBoundaries({
        type: 'FeatureCollection',
        features: [polygon('Kiri', [[0, 0], [0, 3], [1, 3], [1, 0], [0, 0]]), polygon('Kanan', [[1, 0], [1, 3], [2, 3], [2, 0], [1, 0]])],
    }, 1);
    const onShared = (ring) => ring.slice(0, -1).filter(([x, y]) => x === 1 && y > 0 && y < 3).map(String).sort();

    assert.deepEqual(onShared(features[0].geometry.coordinates[0]), onShared(features[1].geometry.coordinates[0]));
});
