<?php

return [

    // Salt for hashing author handles in posts.author_hash. Must be set and kept secret.
    'author_hash_salt' => env('AUTHOR_HASH_SALT'),

    // Lali aku
    'opd' => [
        'Dinas PU Bina Marga dan Sumber Daya Air',
        'Dinas PU Cipta Karya',
        'BPBD',
        'Perumda Air Minum Tirta Pandalungan',
        'Dinas Lingkungan Hidup',
        'Dinas Kesehatan',
        'Dinas Pendidikan',
        'Dinas Sosial',
        'Dinas Perhubungan',
        'Dispendukcapil',
        'Satpol PP',
        'Dinas Pariwisata dan Kebudayaan',
        'Dinas Tanaman Pangan, Hortikultura dan Perkebunan',
        'Diskominfo',
    ],

    'platforms' => [
        'tiktok' => 'TikTok',
        'instagram' => 'Instagram',
        'threads' => 'Threads',
        'x' => 'X',
    ],

    // A video qualifies when any one available metric reaches its platform threshold.
    // Review these local heuristics against real crawl results before using them as a policy.
    'video_trending' => [
        'tiktok' => ['views' => 10_000, 'likes' => 500, 'comments' => 25, 'shares' => 30],
        'instagram' => ['views' => 10_000, 'likes' => 500, 'comments' => 25, 'shares' => 30],
        'threads' => ['views' => 3_000, 'likes' => 100, 'comments' => 10, 'shares' => 10],
        'x' => ['views' => 3_000, 'likes' => 100, 'comments' => 10, 'shares' => 10],
    ],

    // After the LLM says a video is a complaint, only urgent and sufficiently certain results publish automatically.
    // A video with attention at viral_multiplier x its trending threshold is evidence enough for viral_min_urgency.
    // "Perbarui" runs per day (Asia/Jakarta), counted when a run starts, so stopped runs count too: each one already paid Apify.
    'refresh_daily_limit' => 3,

    'video_auto_approval' => ['min_urgency' => 4, 'min_confidence' => 0.75, 'viral_multiplier' => 3, 'viral_min_urgency' => 3],

    /*
    |--------------------------------------------------------------------------
    | Kecamatan
    |--------------------------------------------------------------------------
    |
    | The 31 kecamatan of Kabupaten Jember with a map center point [lat, lng].
    |
    */

    // shortcut: approximate centers typed by hand (±a few km), replace with OSM/BIG boundary data before the map needs polygons.
    'kecamatan' => [
        'Ajung' => [-8.230, 113.660],
        'Ambulu' => [-8.345, 113.605],
        'Arjasa' => [-8.105, 113.740],
        'Balung' => [-8.265, 113.535],
        'Bangsalsari' => [-8.200, 113.535],
        'Gumukmas' => [-8.315, 113.405],
        'Jelbuk' => [-8.080, 113.765],
        'Jenggawah' => [-8.255, 113.645],
        'Jombang' => [-8.255, 113.335],
        'Kalisat' => [-8.130, 113.810],
        'Kaliwates' => [-8.183, 113.683],
        'Kencong' => [-8.285, 113.375],
        'Ledokombo' => [-8.150, 113.900],
        'Mayang' => [-8.190, 113.810],
        'Mumbulsari' => [-8.250, 113.740],
        'Pakusari' => [-8.170, 113.770],
        'Panti' => [-8.160, 113.620],
        'Patrang' => [-8.150, 113.705],
        'Puger' => [-8.370, 113.470],
        'Rambipuji' => [-8.205, 113.605],
        'Semboro' => [-8.225, 113.450],
        'Silo' => [-8.230, 113.870],
        'Sukorambi' => [-8.170, 113.660],
        'Sukowono' => [-8.060, 113.835],
        'Sumberbaru' => [-8.140, 113.400],
        'Sumberjambe' => [-8.060, 113.930],
        'Sumbersari' => [-8.175, 113.715],
        'Tanggul' => [-8.165, 113.455],
        'Tempurejo' => [-8.300, 113.700],
        'Umbulsari' => [-8.265, 113.440],
        'Wuluhan' => [-8.330, 113.540],
    ],

];
