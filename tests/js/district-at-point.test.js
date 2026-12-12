import { readFileSync } from 'node:fs';
import assert from 'node:assert/strict';
import test from 'node:test';
import { districtAtPoint } from '../../resources/js/district-at-point.js';

const { features } = JSON.parse(readFileSync(new URL('../../public/geo/jember-kecamatan.geojson', import.meta.url)));

test('matches Jember district boundaries and leaves outside locations unmatched', () => {
    assert.equal(districtAtPoint(features, -8.345, 113.605), 'Ambulu');
    assert.equal(districtAtPoint(features, -8.230, 113.660), 'Ajung');
    assert.equal(districtAtPoint(features, -7.25, 112.75), undefined);
});

test('respects holes and disconnected parts of a district', () => {
    const square = (a, b) => [[a, a], [a, b], [b, b], [b, a], [a, a]];
    const regions = [{
        properties: { name: 'Test' },
        geometry: { type: 'MultiPolygon', coordinates: [[square(0, 4), square(1, 3)], [square(5, 7)]] },
    }];
    assert.equal(districtAtPoint(regions, 2, 2), undefined);
    assert.equal(districtAtPoint(regions, 0.5, 0.5), 'Test');
    assert.equal(districtAtPoint(regions, 6, 6), 'Test');
});
