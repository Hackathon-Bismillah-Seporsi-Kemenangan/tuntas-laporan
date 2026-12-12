@php
    use App\Enums\Category;
    use App\Enums\ReviewStatus;
    use App\Enums\Urgency;
@endphp

<x-layouts.app title="Tinjauan laporan">
    <div class="mx-auto max-w-6xl px-5 py-7 lg:px-8">
        <header class="flex flex-wrap items-end justify-between gap-4 border-b border-gray-200 pb-6">
            <div>
                <h1 class="text-3xl font-semibold">Tinjauan laporan</h1>
                <p class="mt-2 max-w-2xl text-sm leading-6 text-gray-600">Periksa hasil AI sebelum laporan ditampilkan di Ringkasan, Peta, Laporan, dan Isu. Video mendesak diputuskan otomatis oleh sistem. Identitas penulis tidak ditampilkan.</p>
                <ol aria-label="Asal data tinjauan" class="mt-4 flex flex-wrap items-center gap-2 text-xs text-gray-600">
                    <li class="rounded-full bg-gray-100 px-3 py-1">1. Crawler mengambil postingan publik TikTok, Instagram, dan Threads</li>
                    <li aria-hidden="true"><x-icon name="arrow-right" class="size-3.5 text-gray-400" /></li>
                    <li class="rounded-full bg-gray-100 px-3 py-1">2. AI memilah keluhan</li>
                    <li aria-hidden="true"><x-icon name="arrow-right" class="size-3.5 text-gray-400" /></li>
                    <li class="rounded-full bg-brand-50 px-3 py-1 font-medium text-brand-700">3. Petugas meninjau di sini</li>
                </ol>
            </div>
            <p class="rounded-lg bg-brand-50 px-4 py-2 text-sm font-medium text-brand-700">{{ $pendingCount }} menunggu tinjauan</p>
        </header>

        <nav aria-label="Status tinjauan" class="mt-6 flex flex-wrap gap-2 text-sm">
            <a href="{{ route('aduan.review') }}" class="aduan-secondary"><x-icon name="messages" /> Aduan Web <x-icon name="arrow-right" /></a>
            @foreach (ReviewStatus::cases() as $option)
                <a href="{{ route('review.index', ['status' => $option->value]) }}" @if ($status === $option) aria-current="page" @endif
                    @class(['rounded-lg border px-4 py-2', 'border-brand-300 bg-brand-50 font-medium text-brand-700' => $status === $option, 'border-gray-200 text-gray-600 hover:border-gray-300' => $status !== $option])>
                    {{ $option->label() }}
                </a>
            @endforeach
        </nav>

        @if ($errors->any())
            <div role="alert" class="mt-6 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                <p class="font-medium">Periksa data tinjauan:</p>
                <ul class="mt-2 list-inside list-disc">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="mt-6 space-y-5">
            @forelse ($posts as $post)
                @php($useOld = (int) old('review_post_id') === $post->id)
                <article class="overflow-hidden rounded-xl border border-gray-200 bg-white">
                    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-gray-100 px-5 py-4 sm:px-6">
                        <div>
                            <p class="inline-flex items-center gap-1.5 rounded-full border border-gray-200 px-2.5 py-0.5 text-xs font-medium text-gray-700">
                                <x-icon name="search" class="size-3.5" />
                                Hasil crawler · {{ config('jember.platforms')[$post->platform] ?? $post->platform }} · {{ match ($post->rawPost?->media_type) { 'video' => 'Video', 'comment' => 'Komentar', default => 'Postingan' } }}
                            </p>
                            <h2 class="mt-2 text-lg font-semibold">{{ $post->title }}</h2>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($post->trending_video)
                                <span class="rounded-full bg-brand-100 px-3 py-1 text-xs font-medium text-brand-700">Video ramai dibahas</span>
                            @endif
                            <span class="rounded-full px-3 py-1 text-xs font-medium" style="background-color: {{ $post->urgency->hex() }}20; color: {{ $post->urgency->hex() }}">
                                {{ $post->urgency->value }} {{ $post->urgency->label() }}
                            </span>
                        </div>
                    </div>

                    <div class="grid gap-5 p-5 sm:p-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                        <div class="space-y-4 text-sm">
                            <section class="rounded-lg border border-gray-200 p-4">
                                <h3 class="flex items-center gap-1.5 font-medium text-gray-900"><x-icon name="messages" class="text-gray-500" /> Data asli dari {{ config('jember.platforms')[$post->platform] ?? $post->platform }}</h3>
                                <p class="mt-1 text-xs text-gray-500">
                                    Diposting {{ $post->posted_at->timezone('Asia/Jakarta')->translatedFormat('j M Y, H.i') }} WIB
                                    @if ($post->rawPost?->crawled_at)
                                        · diambil crawler {{ $post->rawPost->crawled_at->timezone('Asia/Jakarta')->translatedFormat('j M Y, H.i') }} WIB
                                    @endif
                                </p>
                                <blockquote class="mt-3 rounded-lg bg-gray-50 p-4 leading-6 text-gray-800">{{ $post->text_masked }}</blockquote>
                                <p class="mt-2 text-xs text-gray-500">Username, nomor HP, dan NIK sudah disamarkan.</p>
                                @if ($post->rawPost?->url)
                                    <a href="{{ route('review.source', $post) }}" target="_blank" rel="noopener noreferrer" class="mt-3 inline-flex items-center gap-1.5 rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                                        {{ match ($post->rawPost->media_type) { 'video' => 'Tonton video asli', 'comment' => 'Lihat komentar asli', default => 'Buka postingan asli' } }} di {{ config('jember.platforms')[$post->platform] ?? $post->platform }}
                                        <x-icon name="arrow-up-right" class="size-3.5" />
                                        <span class="sr-only">(tab baru)</span>
                                    </a>
                                @endif
                                @if ($post->rawPost?->media_type === 'video')
                                    <div class="mt-3 rounded-lg border border-brand-100 bg-brand-50 p-3 text-xs text-gray-700">
                                        <p class="font-medium">Perhatian pada video saat diambil</p>
                                        <p class="mt-1">{{ $post->rawPost->views === null ? '—' : \Illuminate\Support\Number::format($post->rawPost->views, locale: 'id') }} tayangan · {{ $post->rawPost->likes === null ? '—' : \Illuminate\Support\Number::format($post->rawPost->likes, locale: 'id') }} suka · {{ $post->rawPost->comments === null ? '—' : \Illuminate\Support\Number::format($post->rawPost->comments, locale: 'id') }} komentar · {{ $post->rawPost->shares === null ? '—' : \Illuminate\Support\Number::format($post->rawPost->shares, locale: 'id') }} dibagikan</p>
                                    </div>
                                @endif
                            </section>
                            <section class="rounded-lg border border-gray-200 p-4">
                                <h3 class="flex items-center gap-1.5 font-medium text-gray-900"><x-icon name="sparkles" class="text-gray-500" /> Hasil klasifikasi AI</h3>
                                <p class="mt-2 leading-6 text-gray-800">{{ $post->summary ?: $post->title }}</p>
                                <div class="mt-3 flex flex-wrap gap-2 text-xs text-gray-600">
                                    <span class="rounded-full bg-gray-100 px-3 py-1">{{ $post->category->label() }}</span>
                                    <span class="rounded-full bg-gray-100 px-3 py-1">{{ $post->kecamatan ?: 'Lokasi belum diketahui' }}</span>
                                    <span class="rounded-full bg-gray-100 px-3 py-1">Keyakinan AI: {{ $post->confidence === null ? 'tidak tersedia' : round($post->confidence * 100).'%' }}</span>
                                </div>
                            </section>
                            @if ($status === ReviewStatus::Pending)
                                <p class="text-xs text-brand-700">{{ $post->rawPost?->media_type === 'video' ? 'Menunggu keputusan otomatis.' : (($post->urgency->value >= 4 ? 'Prioritas tinggi · ' : '').($post->kecamatan ? '' : 'Lokasi perlu diperiksa · ').'Belum diverifikasi petugas.') }}</p>
                            @elseif ($post->reviewed_at)
                                <p class="text-xs text-gray-500">{{ $post->reviewer?->name ?? 'Sistem' }} · {{ $post->reviewed_at->timezone('Asia/Jakarta')->translatedFormat('j M Y, H.i') }} WIB{{ $post->review_note ? ' · '.$post->review_note : '' }}</p>
                            @endif
                            @if ($status !== ReviewStatus::Pending && $post->rawPost?->media_type !== 'video')
                                <form method="POST" action="{{ route('review.reopen', $post) }}" onsubmit="return confirm('Kembalikan laporan ini ke antrean tinjauan? Laporan akan disembunyikan dari dashboard sampai diputuskan lagi.')">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">Buka ulang untuk ditinjau</button>
                                </form>
                            @endif
                        </div>

                        @if ($status === ReviewStatus::Pending && $post->rawPost?->media_type !== 'video')
                            <form method="POST" action="{{ route('review.update', $post) }}" class="grid gap-4 text-sm">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="review_post_id" value="{{ $post->id }}">
                                <h3 class="flex items-center gap-1.5 font-medium text-gray-900"><x-icon name="shield-check" class="text-gray-500" /> Keputusan petugas <span class="font-normal text-gray-500">· koreksi hasil AI bila perlu</span></h3>
                                <label class="grid gap-1.5">Judul
                                    <input name="title" type="text" maxlength="150" required value="{{ $useOld ? old('title') : $post->title }}" class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:border-brand-500 focus:outline-none">
                                </label>
                                <label class="grid gap-1.5">Ringkasan
                                    <textarea name="summary" rows="2" maxlength="500" class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:border-brand-500 focus:outline-none">{{ $useOld ? old('summary') : $post->summary }}</textarea>
                                </label>
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <label class="grid gap-1.5">Kategori
                                        <select name="category" class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:border-brand-500 focus:outline-none">
                                            @foreach (Category::cases() as $category)
                                                <option value="{{ $category->value }}" @selected(($useOld ? old('category') : $post->category->value) === $category->value)>{{ $category->label() }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label class="grid gap-1.5">Urgensi
                                        <select name="urgency" class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:border-brand-500 focus:outline-none">
                                            @foreach (Urgency::cases() as $urgency)
                                                <option value="{{ $urgency->value }}" @selected((string) ($useOld ? old('urgency') : $post->urgency->value) === (string) $urgency->value)>{{ $urgency->value }} {{ $urgency->label() }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                </div>
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <label class="grid gap-1.5">Kecamatan
                                        <select name="kecamatan" class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:border-brand-500 focus:outline-none">
                                            <option value="">Tidak diketahui</option>
                                            @foreach (array_keys(config('jember.kecamatan')) as $kecamatan)
                                                <option value="{{ $kecamatan }}" @selected(($useOld ? old('kecamatan') : $post->kecamatan) === $kecamatan)>{{ $kecamatan }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label class="grid gap-1.5">OPD
                                        <select name="opd" class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:border-brand-500 focus:outline-none">
                                            <option value="">Belum ditentukan</option>
                                            @foreach (config('jember.opd') as $opd)
                                                <option value="{{ $opd }}" @selected(($useOld ? old('opd') : $post->opd) === $opd)>{{ $opd }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                </div>
                                <label class="grid gap-1.5">Catatan keputusan <span class="text-xs text-gray-500">Wajib jika ditolak</span>
                                    <textarea name="note" rows="2" maxlength="1000" class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:border-brand-500 focus:outline-none">{{ $useOld ? old('note') : '' }}</textarea>
                                </label>
                                <div class="flex flex-wrap gap-2">
                                    <button type="submit" name="decision" value="approved" class="rounded-lg bg-brand-600 px-4 py-2.5 font-medium text-white hover:bg-brand-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">Setujui dan tampilkan</button>
                                    <button type="submit" name="decision" value="rejected" class="rounded-lg border border-gray-300 px-4 py-2.5 font-medium text-gray-700 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gray-700">Tolak laporan</button>
                                </div>
                            </form>
                        @endif
                    </div>
                </article>
            @empty
                <div class="rounded-xl border border-dashed border-gray-300 px-6 py-16 text-center text-sm text-gray-600">
                    <p class="font-medium text-gray-900">Tidak ada laporan {{ strtolower($status->label()) }}.</p>
                    <p class="mt-2">Laporan baru akan muncul di sini setelah klasifikasi AI selesai.</p>
                </div>
            @endforelse
        </div>

        @if ($posts->hasPages())
            <div class="mt-6">{{ $posts->links() }}</div>
        @endif
    </div>
</x-layouts.app>
