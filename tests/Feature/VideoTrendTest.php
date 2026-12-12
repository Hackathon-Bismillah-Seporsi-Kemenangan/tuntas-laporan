<?php

use App\Services\VideoTrend;

it('accepts videos with enough views, likes, comments, or shares for their platform', function () {
    $trend = new VideoTrend;

    expect($trend->qualifies('tiktok', 10_000, 0, 0))->toBeTrue()
        ->and($trend->qualifies('tiktok', 500, 25, 0))->toBeTrue()
        ->and($trend->qualifies('instagram', null, 0, 30))->toBeTrue()
        ->and($trend->qualifies('instagram', null, null, null, 500))->toBeTrue()
        ->and($trend->qualifies('threads', 3_000, 0, 0))->toBeTrue()
        ->and($trend->qualifies('threads', null, 10, null))->toBeTrue()
        ->and($trend->qualifies('threads', null, null, null, 100))->toBeTrue()
        ->and($trend->qualifies('x', null, null, 10))->toBeTrue();
});

it('waits when video engagement is below every threshold or unavailable', function () {
    $trend = new VideoTrend;

    expect($trend->qualifies('tiktok', 9_999, 24, 29, 499))->toBeFalse()
        ->and($trend->qualifies('instagram', null, null, null))->toBeFalse()
        ->and($trend->qualifies('threads', 2_999, 9, 9))->toBeFalse()
        ->and($trend->qualifies('unknown', 1_000_000, 1_000, 1_000))->toBeFalse();
});

it('scales every threshold by a factor, for viral attention', function () {
    $trend = new VideoTrend;

    expect($trend->qualifies('tiktok', 30_000, 0, 0, factor: 3))->toBeTrue()
        ->and($trend->qualifies('tiktok', 29_999, 74, 89, 1_499, factor: 3))->toBeFalse()
        ->and($trend->qualifies('threads', null, 30, null, factor: 3))->toBeTrue();
});
