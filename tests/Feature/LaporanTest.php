<?php

use App\Enums\Category;
use App\Enums\PostStatus;
use App\Enums\Urgency;
use App\Models\Post;
use App\Models\RawPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('requires login', function () {
    auth()->logout();

    $this->get('/laporan')->assertRedirect('/login');
});

it('lists reports and filters by kecamatan and category', function () {
    Post::factory()->create(['title' => 'Jalan rusak Ambulu', 'kecamatan' => 'Ambulu', 'category' => Category::JalanJembatan]);
    Post::factory()->create(['title' => 'Banjir Semboro', 'kecamatan' => 'Semboro', 'category' => Category::BanjirBencana]);

    $this->get('/laporan')->assertOk()->assertSee('Jalan rusak Ambulu')->assertSee('Banjir Semboro');

    $this->get('/laporan?kecamatan=Ambulu&kategori=jalan_jembatan')
        ->assertOk()
        ->assertSee('Jalan rusak Ambulu')
        ->assertDontSee('Banjir Semboro');
});

it('hides reports older than the selected period', function () {
    Post::factory()->create(['title' => 'Laporan lama', 'posted_at' => now()->subDays(10)]);

    $this->get('/laporan')->assertDontSee('Laporan lama');
    $this->get('/laporan?hari=30')->assertSee('Laporan lama');
});

it('sorts the most urgent report first', function () {
    Post::factory()->create(['title' => 'Saran taman', 'urgency' => Urgency::Saran, 'posted_at' => now()]);
    Post::factory()->create(['title' => 'Banjir darurat', 'urgency' => Urgency::Darurat, 'posted_at' => now()->subDay()]);

    $this->get('/laporan')->assertSeeInOrder(['Banjir darurat', 'Saran taman']);
});

it('shows trending videos first by default and preserves urgency and newest sorts', function () {
    Post::factory()->create(['title' => 'Laporan biasa mendesak', 'urgency' => Urgency::Darurat,
        'posted_at' => now()]);
    $raw = RawPost::create(['platform' => 'tiktok', 'platform_post_id' => 'liked-video',
        'media_type' => 'video', 'views' => 100, 'likes' => 500, 'comments' => 2, 'shares' => 1]);
    Post::factory()->create(['raw_post_id' => $raw->id, 'title' => 'Video banyak disukai',
        'urgency' => Urgency::Rendah, 'posted_at' => now()->subDay()]);

    $this->get('/laporan?hari=0')->assertOk()
        ->assertSeeInOrder(['Video banyak disukai', 'Laporan biasa mendesak'])
        ->assertSee('Ramai')
        ->assertSee('500');
    $this->get('/laporan?hari=0&urut=mendesak')->assertOk()
        ->assertSeeInOrder(['Laporan biasa mendesak', 'Video banyak disukai']);
    $this->get('/laporan?hari=0&urut=terbaru')->assertOk()
        ->assertSeeInOrder(['Laporan biasa mendesak', 'Video banyak disukai']);
});

it('ranks reports by attention relative to each platform threshold', function () {
    $report = fn (string $title, string $platform, array $metrics, int $daysAgo) => Post::factory()->create([
        'title' => $title, 'urgency' => Urgency::Tinggi, 'posted_at' => now()->subDays($daysAgo),
        'raw_post_id' => RawPost::create(['platform' => $platform, 'platform_post_id' => $title, 'media_type' => 'video', ...$metrics])->id,
    ]);
    $report('Baru tapi sepi', 'tiktok', ['views' => 7_595, 'likes' => 34, 'comments' => 0, 'shares' => 36], 0);
    $report('Video viral lama', 'tiktok', ['views' => 237_700, 'likes' => 3_914, 'comments' => 258, 'shares' => 568], 5);
    // 6,000 Threads views and 200 likes are twice their thresholds, more than the quiet TikTok video's 2.
    $report('Threads ramai', 'threads', ['views' => 6_000, 'likes' => 200], 1);

    $this->get('/laporan?hari=0')->assertOk()
        ->assertSeeInOrder(['Video viral lama', 'Threads ramai', 'Baru tapi sepi']);
    $this->get('/laporan?hari=0&urut=mendesak')->assertOk()
        ->assertSeeInOrder(['Video viral lama', 'Threads ramai', 'Baru tapi sepi']);
});

it('puts the newer report first when attention is equal', function () {
    foreach (['Video kemarin' => 1, 'Video hari ini' => 0, 'Video minggu lalu' => 6] as $title => $daysAgo) {
        Post::factory()->create(['title' => $title, 'urgency' => Urgency::Tinggi, 'posted_at' => now()->subDays($daysAgo),
            'raw_post_id' => RawPost::create(['platform' => 'tiktok', 'platform_post_id' => $title, 'media_type' => 'video', 'views' => 20_000])->id]);
    }

    $this->get('/laporan?hari=0')->assertSeeInOrder(['Video hari ini', 'Video kemarin', 'Video minggu lalu']);
});

it('places a liked video on the first page before paginating ordinary reports', function () {
    $first = null;
    for ($index = 0; $index < 20; $index++) {
        $post = Post::factory()->create(['title' => "Laporan biasa {$index}",
            'urgency' => Urgency::Darurat, 'posted_at' => now()]);
        $first ??= $post;
    }
    $raw = RawPost::create(['platform' => 'tiktok', 'platform_post_id' => 'liked-page-video',
        'media_type' => 'video', 'likes' => 500]);
    $video = Post::factory()->create(['raw_post_id' => $raw->id, 'title' => 'Video ramai di halaman pertama',
        'urgency' => Urgency::Rendah, 'posted_at' => now()->subDay()]);

    $response = $this->get('/laporan?hari=0')->assertOk()->assertSee('Video ramai di halaman pertama');
    $visibleIds = collect($response->viewData('posts')->items())->pluck('id')->all();

    expect($visibleIds)->toContain($video->id)
        ->not->toContain($first->id);
});

it('rejects unknown filter values', function () {
    $this->get('/laporan?kecamatan=Bukan')->assertSessionHasErrors('kecamatan');
});

it('counts reports without location for the map', function () {
    Post::factory()->withoutLocation()->count(2)->create();
    Post::factory()->create(['kecamatan' => 'Ambulu']);

    $this->get('/laporan')->assertSee('2 laporan tanpa lokasi');
});

it('shows the detail panel without exposing the source url', function () {
    $raw = RawPost::create(['platform' => 'tiktok', 'platform_post_id' => '1', 'url' => 'https://www.tiktok.com/@warga/video/1']);
    $post = Post::factory()->create(['raw_post_id' => $raw->id, 'text_masked' => 'Jalan bolong parah',
        'summary' => 'Warga melaporkan jalan berlubang yang perlu diperbaiki.']);

    $this->get("/laporan?laporan={$post->id}")
        ->assertOk()
        ->assertSee('Detail laporan')
        ->assertSee('Jalan bolong parah')
        ->assertSee('Warga melaporkan jalan berlubang yang perlu diperbaiki.')
        ->assertSee(route('laporan.source', $post))
        ->assertDontSee('@warga');
});

it('shows one validation score: the weaker of AI confidence and content authenticity', function () {
    $doubtful = Post::factory()->create(['confidence' => 0.9, 'authenticity' => 0.25]);
    $unchecked = Post::factory()->create(['confidence' => 0.8, 'authenticity' => null]);
    $unscored = Post::factory()->create(['confidence' => null, 'authenticity' => null]);

    expect($doubtful->validationScore())->toBe(0.25)
        ->and($unchecked->validationScore())->toBe(0.8)
        ->and($unscored->validationScore())->toBeNull();

    $this->get("/laporan?laporan={$doubtful->id}")
        ->assertSeeInOrder(['Skor validasi', '25%', 'Diragukan'])
        ->assertDontSee('Keaslian konten');
    $this->get("/laporan?laporan={$unchecked->id}")
        ->assertSeeInOrder(['Skor validasi', '80%', 'Layak ditindaklanjuti']);
    $this->get("/laporan?laporan={$unscored->id}")
        ->assertDontSee('Skor validasi');
});

it('shows views, likes and shares of the source post', function () {
    $raw = RawPost::create(['platform' => 'tiktok', 'platform_post_id' => 'metrics', 'media_type' => 'video',
        'views' => 237_700, 'likes' => 3_914, 'comments' => 258, 'shares' => 568]);
    $post = Post::factory()->create(['raw_post_id' => $raw->id]);
    $commentRaw = RawPost::create(['platform' => 'instagram', 'platform_post_id' => 'comment-metrics', 'media_type' => 'comment', 'likes' => 12]);
    $comment = Post::factory()->create(['raw_post_id' => $commentRaw->id]);

    $this->get('/laporan?hari=0')
        ->assertSeeInOrder(['tayangan', '237,7 rb', 'suka', '3,9 rb', 'dibagikan', '568']);
    $this->get("/laporan?hari=0&laporan={$post->id}")
        ->assertSeeInOrder(['237,7 rb tayangan', '3,9 rb suka', '258 komentar', '568 dibagikan']);
    // Comments carry no views or shares, so they are hidden instead of shown as 0.
    $this->view('laporan.detail', ['post' => $comment->load('rawPost')])
        ->assertSee('12 suka')
        ->assertDontSee('tayangan')
        ->assertDontSee('dibagikan');
});

it('redirects to the original post', function () {
    $raw = RawPost::create(['platform' => 'tiktok', 'platform_post_id' => '1', 'url' => 'https://www.tiktok.com/@warga/video/1']);
    $post = Post::factory()->create(['raw_post_id' => $raw->id]);

    $this->get(route('laporan.source', $post))->assertRedirect('https://www.tiktok.com/@warga/video/1');
});

it('returns 404 when a report has no source', function () {
    $this->get(route('laporan.source', Post::factory()->create()))->assertNotFound();
});

it('updates the follow-up status', function () {
    $post = Post::factory()->create();

    $this->patch(route('laporan.status', $post), ['status' => 'ditangani'])->assertRedirect();

    expect($post->fresh()->status)->toBe(PostStatus::Ditangani);
});

it('rejects an invalid status', function () {
    $post = Post::factory()->create();

    $this->patch(route('laporan.status', $post), ['status' => 'hilang'])->assertSessionHasErrors('status');
});

it('formats likes in Indonesian short form', function (int $likes, string $label) {
    expect(Post::factory()->make()->setRelation('rawPost', new RawPost(['likes' => $likes]))->countLabel('likes'))->toBe($label);
})->with([
    [428, '428'],
    [1200, '1,2 rb'],
    [2000, '2 rb'],
    [3_400_000, '3,4 jt'],
]);

it('shows all reports with the all-time period', function () {
    Post::factory()->create(['title' => 'Laporan tahun lalu', 'posted_at' => now()->subYear()]);

    $this->get('/laporan?hari=0')->assertSee('Laporan tahun lalu');
});

it('gives the map one point per report, at its own location when it has one', function () {
    $located = Post::factory()->create(['kecamatan' => 'Patrang', 'latitude' => -8.14321, 'longitude' => 113.70123, 'location_precision' => 'titik', 'confidence' => 0.9, 'authenticity' => 0.6]);
    $nearby = Post::factory()->create(['kecamatan' => 'Patrang', 'latitude' => null, 'longitude' => null]);
    Post::factory()->withoutLocation()->create();

    $points = Post::mapPoints(Post::approved())->keyBy('id');

    expect($points)->toHaveCount(2)
        ->and($points[$located->id]['latlng'])->toBe([-8.14321, 113.70123])
        ->and($points[$located->id]['precision'])->toBe('Titik lokasi dari data laporan')
        ->and($points[$located->id]['score'])->toBe(60)
        ->and($points[$nearby->id]['latlng'])->toBeNull()
        ->and($points[$nearby->id]['precision'])->toBe('Lokasi perkiraan (tingkat kecamatan)');

    $this->actingAs(User::factory()->create())->get('/peta?hari=0')->assertOk()->assertSee('data-points', false);
});

it('focuses the map on the open report, at its own point when it has one', function () {
    $post = Post::factory()->create(['kecamatan' => 'Patrang', 'latitude' => -8.14321, 'longitude' => 113.70123]);

    $this->actingAs(User::factory()->create())->get("/laporan?hari=0&laporan={$post->id}")
        ->assertOk()
        ->assertViewHas('selectedPoint', ['latlng' => [-8.14321, 113.70123], 'kecamatan' => 'Patrang', 'exact' => true])
        ->assertSee('data-selected=', false);
});
