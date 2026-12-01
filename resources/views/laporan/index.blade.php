@php
    use App\Enums\Category;
    use App\Enums\PostStatus;
    use App\Enums\Urgency;

    $kecamatanCoordinates = config('jember.kecamatan');
    $platforms = config('jember.platforms');
    $statusStyles = [
        'baru' => 'bg-gray-100 text-gray-700',
        'diteruskan' => 'bg-blue-50 text-blue-700',
        'ditangani' => 'bg-amber-50 text-amber-700',
        'selesai' => 'bg-green-50 text-green-700',
    ];
    $activeFilters = collect([
        isset($filters['kategori']) ? Category::from($filters['kategori'])->label() : 'Semua kategori',
        $filters['kecamatan'] ?? count($kecamatanCoordinates).' kecamatan',
    ]);
@endphp

<x-layouts.app title="Laporan Warga" :report-count="$posts->total()">
    <div class="flex h-screen flex-col">
        <header class="border-b border-gray-200 px-6 pt-6 pb-4 lg:px-7">
            <form method="GET" action="{{ route('laporan.index') }}">
                <input type="hidden" name="urut" value="{{ $filters['urut'] ?? '' }}">

                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 class="text-3xl font-semibold">Laporan Warga</h1>
                        <p class="mt-1.5 text-sm text-gray-600">Dengarkan, petakan, dan tindak lanjut suara warga Jember.</p>
                    </div>
                    <div class="flex gap-2">
                        <x-filter-select name="hari" :label="null" icon="calendar" :value="$filters['hari'] ?? 7"
                            :options="[1 => '24 jam terakhir', 7 => '7 hari terakhir', 30 => '30 hari terakhir', 0 => 'Semua waktu']" />
                        <a href="{{ request()->fullUrl() }}" class="flex items-center gap-2 rounded-lg border border-gray-200 px-3.5 py-2.5 text-sm hover:border-gray-300">
                            <x-icon name="refresh" /> Perbarui
                        </a>
                    </div>
                </div>

                <div class="mt-5 flex flex-wrap gap-2">
                    <div class="relative w-full sm:w-72">
                        <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-gray-600" />
                        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Cari laporan..." aria-label="Cari laporan"
                            class="w-full rounded-lg border border-gray-200 py-2.5 pr-3 pl-10 text-sm focus:border-brand-500 focus:ring-2 focus:ring-brand-100 focus:outline-none">
                    </div>
                    <x-filter-select name="kategori" label="Kategori" :value="$filters['kategori'] ?? null"
                        :options="collect(Category::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])" />
                    <x-filter-select name="kecamatan" label="Kecamatan" :value="$filters['kecamatan'] ?? null"
                        :options="array_combine(array_keys($kecamatanCoordinates), array_keys($kecamatanCoordinates))" />
                    <x-filter-select name="urgensi" label="Urgensi" :value="$filters['urgensi'] ?? null"
                        :options="collect(Urgency::cases())->mapWithKeys(fn ($u) => [$u->value => $u->value.' '.$u->label()])" />
                    <x-filter-select name="platform" label="Platform" :value="$filters['platform'] ?? null" :options="$platforms" />
                    <x-filter-select name="status" label="Status" :value="$filters['status'] ?? null"
                        :options="collect(PostStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])" />
                </div>
            </form>

            <div class="mt-4 flex flex-wrap items-center justify-between gap-2 text-xs text-gray-600">
                <p>
                    {{ $activeFilters->join(' · ') }}
                    @if (array_filter(\Illuminate\Support\Arr::except($filters, ['hari', 'urut', 'laporan'])))
                        · <a href="{{ route('laporan.index') }}" class="text-brand-700 hover:underline">Hapus filter</a>
                    @endif
                </p>
                @if ($lastUpdated)
                    <p class="flex items-center gap-1.5 text-brand-700"><span class="size-1.5 rounded-full bg-brand-600"></span> Diperbarui {{ \Illuminate\Support\Carbon::parse($lastUpdated)->diffForHumans() }}</p>
                @endif
            </div>
        </header>

        <div class="flex min-h-0 flex-1 flex-col lg:flex-row">
            {{-- Report list --}}
            <section class="flex min-h-0 flex-col border-gray-200 lg:w-[420px] lg:border-r">
                <div class="flex items-center justify-between px-5 pt-5">
                    <p class="font-medium">{{ $posts->total() }} laporan</p>
                    <form method="GET" action="{{ route('laporan.index') }}">
                        @foreach (\Illuminate\Support\Arr::except($filters, ['urut', 'laporan']) as $key => $value)
                            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                        @endforeach
                        <select name="urut" data-autosubmit aria-label="Urutkan" class="appearance-none bg-transparent text-right text-xs text-gray-600 focus:outline-none">
                            <option value="mendesak" @selected(($filters['urut'] ?? 'mendesak') === 'mendesak')>Paling mendesak ˅</option>
                            <option value="terbaru" @selected(($filters['urut'] ?? null) === 'terbaru')>Terbaru ˅</option>
                        </select>
                    </form>
                </div>
                <label class="flex items-center gap-2 px-5 pt-3 pb-3 text-xs text-gray-600">
                    <input type="checkbox" data-only-in-view class="size-4 rounded border-gray-300 accent-brand-600"> Hanya di area peta
                </label>

                <div class="min-h-0 flex-1 space-y-3 overflow-y-auto px-3 pb-4">
                    @forelse ($posts as $post)
                        @php($isSelected = $selected?->is($post))
                        <a href="{{ request()->fullUrlWithQuery(['laporan' => $post->id]) }}" data-report-kecamatan="{{ $post->kecamatan }}"
                            style="border-left-color: {{ $post->urgency->hex() }}"
                            @class(['block rounded-lg border border-l-4 p-4 transition hover:shadow-sm', 'border-brand-200 bg-brand-50' => $isSelected, 'border-gray-200 bg-white' => ! $isSelected])>
                            <div class="flex items-center justify-between gap-2 text-xs">
                                <span @class(['flex items-center gap-1.5', explode(' ', $post->category->color())[0]])>
                                    <x-icon :name="$post->category->icon()" /> {{ $post->category->label() }}
                                </span>
                                <span class="rounded px-2 py-0.5 {{ $statusStyles[$post->status->value] }}">{{ $post->status->label() }}</span>
                            </div>
                            <p class="mt-2.5 text-[15px] leading-snug font-medium">{{ $post->title }}</p>
                            <p class="mt-2 flex items-center gap-1.5 text-xs text-gray-600">
                                <x-icon name="map-pin" class="size-3.5" />
                                @if ($post->kecamatan)
                                    {{ $post->kecamatan }} · {{ $post->desa ? 'Desa '.$post->desa : 'tingkat kecamatan' }}
                                @else
                                    Lokasi tidak diketahui
                                @endif
                            </p>
                            <div class="mt-3 flex items-end justify-between text-xs">
                                <div class="text-gray-600">
                                    <p class="text-gray-800">Sumber: {{ $platforms[$post->platform] ?? $post->platform }}</p>
                                    <p class="mt-0.5">{{ $post->posted_at->diffForHumans() }} · ♡ {{ $post->likesLabel() }}</p>
                                </div>
                                <span class="flex items-center gap-1.5 font-medium" style="color: {{ $post->urgency->hex() }}">
                                    <span class="size-1.5 rounded-full" style="background: {{ $post->urgency->hex() }}"></span>
                                    {{ $post->urgency->value }} {{ $post->urgency->label() }}
                                </span>
                            </div>
                        </a>
                    @empty
                        <div class="px-4 py-16 text-center text-sm text-gray-600">
                            <p class="font-medium text-gray-800">Tidak ada laporan</p>
                            <p class="mt-1">Coba ubah filter atau periode waktu.</p>
                        </div>
                    @endforelse

                    @if ($posts->hasPages())
                        <div class="pt-2">{{ $posts->onEachSide(1)->links() }}</div>
                    @endif
                </div>
            </section>

            {{-- Map --}}
            <section class="relative min-h-[480px] flex-1 bg-gray-100">
                <div id="map" class="absolute inset-0 z-0"
                    data-markers='@json($markers)'
                    data-kecamatan='@json($kecamatanCoordinates)'
                    @if ($selected?->kecamatan) data-selected='@json(['latlng' => $kecamatanCoordinates[$selected->kecamatan]])' @endif></div>

                @if ($withoutLocation)
                    <p class="absolute top-5 left-5 z-[400] flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2 text-xs shadow-sm">
                        <x-icon name="info" /> {{ $withoutLocation }} laporan tanpa lokasi
                    </p>
                @endif

                <div class="absolute top-5 right-5 z-[400] flex rounded-lg border border-gray-200 bg-white p-1 text-xs shadow-sm">
                    <button type="button" data-map-mode="titik" aria-pressed="true" class="rounded-md px-3 py-1.5 aria-pressed:bg-brand-50 aria-pressed:text-brand-700">Titik</button>
                    <button type="button" data-map-mode="kepadatan" aria-pressed="false" class="rounded-md px-3 py-1.5 aria-pressed:bg-brand-50 aria-pressed:text-brand-700">Kepadatan</button>
                </div>

                <div class="absolute bottom-5 left-5 z-[400] rounded-lg border border-gray-200 bg-white p-4 text-xs shadow-sm">
                    <p class="mb-2 text-sm">Urgensi laporan</p>
                    <ul class="space-y-1.5">
                        @foreach (Urgency::cases() as $urgency)
                            <li class="flex items-center gap-2"><span class="size-2 rounded-full" style="background: {{ $urgency->hex() }}"></span> {{ $urgency->value }} {{ $urgency->label() }}</li>
                        @endforeach
                    </ul>
                    <p class="mt-2 max-w-36 text-[11px] text-gray-500">Titik = jumlah laporan per kecamatan, warna = urgensi tertinggi.</p>
                </div>

                <button type="button" data-map-reset class="absolute right-5 bottom-8 z-[400] flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3.5 py-2.5 text-sm shadow-sm hover:border-gray-300">
                    <x-icon name="maximize" /> Reset tampilan
                </button>
            </section>
        </div>
    </div>

    @if ($selected)
        <template id="selected-popup">
            <p class="flex items-center gap-2 text-xs {{ explode(' ', $selected->category->color())[0] }}">
                {{ $selected->category->label() }}
                <span style="color: {{ $selected->urgency->hex() }}">{{ $selected->urgency->value }} {{ $selected->urgency->label() }}</span>
            </p>
            <p class="mt-2 text-sm font-medium text-gray-900">{{ $selected->title }}</p>
            <p class="mt-2 text-xs text-gray-600">{{ $selected->kecamatan }}{{ $selected->desa ? ' · Desa '.$selected->desa : '' }}</p>
            <p class="mt-1 text-xs text-gray-600">Lokasi perkiraan (tingkat {{ $selected->location_precision }})</p>
        </template>

        @include('laporan.detail', ['post' => $selected])
    @endif
</x-layouts.app>
