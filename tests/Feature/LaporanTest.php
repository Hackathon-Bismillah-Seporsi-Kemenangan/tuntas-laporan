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
        'urgency' => Urgency::Rendah, 'likes' => 10, 'posted_at' => now()->subDay()]);

    $this->get('/laporan?hari=0')->assertOk()
        ->assertSeeInOrder(['Video banyak disukai', 'Laporan biasa mendesak'])
        ->assertSee('Ramai')
        ->assertSee('♡ 500');
    $this->get('/laporan?hari=0&urut=mendesak')->assertOk()
        ->assertSeeInOrder(['Laporan biasa mendesak', 'Video banyak disukai']);
    $this->get('/laporan?hari=0&urut=terbaru')->assertOk()
        ->assertSeeInOrder(['Laporan biasa mendesak', 'Video banyak disukai']);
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
    expect(Post::factory()->make(['likes' => $likes])->likesLabel())->toBe($label);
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
