@php
    use App\Enums\Urgency;
@endphp

<x-layouts.app title="Peta Laporan">
    <div class="flex min-h-0 flex-1 flex-col lg:h-screen lg:flex-none">
        <form method="GET" action="{{ route('peta.index') }}">
            <header class="flex flex-wrap items-start justify-between gap-4 border-b border-gray-200 px-6 pt-6 pb-5 lg:px-7">
                <div>
                    <h1 class="text-3xl font-semibold">Peta Laporan</h1>
                    <p class="mt-1.5 text-sm text-gray-600">Jelajahi sebaran laporan di {{ count(config('jember.kecamatan')) }} kecamatan Kabupaten Jember.</p>
                </div>
                <div class="flex gap-2">
                    <x-filter-select name="hari" :label="null" icon="calendar" :value="$filters['hari'] ?? 7"
                        :options="[1 => '24 jam terakhir', 7 => '7 hari terakhir', 30 => '30 hari terakhir', 0 => 'Semua waktu']" />
                    <x-refresh-button />
                </div>
            </header>
            <div class="border-b border-gray-200 px-6 py-4 lg:px-7">
                <x-report-filters :filters="$filters" placeholder="Cari lokasi atau laporan..." />
            </div>
        </form>

        <section class="relative min-h-[480px] flex-1 bg-gray-100 lg:min-h-0">
            <div id="map" class="absolute inset-0 z-0" data-markers='@json($markers)' data-points='@json($points)' data-complaints='@json($complaints)' data-kecamatan='@json(config('jember.kecamatan'))'
                data-detail-url="{{ route('laporan.index') }}" data-click-url="{{ route('laporan.index', $filters) }}" data-boundaries-url="{{ asset('geo/jember-kecamatan.geojson') }}" data-outline-url="{{ asset('geo/jember-batas.geojson') }}"></div>

            @if ($withoutLocation)
                <p class="absolute top-5 left-5 z-[400] flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2 text-xs shadow-sm">
                    <x-icon name="info" /> {{ $withoutLocation }} laporan tanpa lokasi
                </p>
            @endif

            <div class="absolute top-5 right-16 z-[400] flex rounded-lg border border-gray-200 bg-white p-1 text-xs shadow-sm">
                <button type="button" data-map-mode="titik" aria-pressed="true" class="rounded-md px-3 py-1.5 aria-pressed:bg-brand-50 aria-pressed:text-brand-700">Titik</button>
                <button type="button" data-map-mode="kepadatan" aria-pressed="false" class="rounded-md px-3 py-1.5 aria-pressed:bg-brand-50 aria-pressed:text-brand-700">Kepadatan</button>
            </div>

            <div data-map-legend="titik" class="absolute bottom-5 left-5 z-[400] rounded-lg border border-gray-200 bg-white p-4 text-xs shadow-sm">
                <p class="mb-2 text-sm">Urgensi laporan</p>
                <ul class="space-y-1.5">
                    @foreach (Urgency::cases() as $urgency)
                        <li class="flex items-center gap-2"><span class="size-2 rounded-full" style="background: {{ $urgency->hex() }}"></span> {{ $urgency->value }} {{ $urgency->label() }}</li>
                    @endforeach
                </ul>
                <p class="mt-2 max-w-36 text-[11px] text-gray-500">Satu titik = satu laporan media sosial; angka = tingkat urgensinya.</p>
                <p class="mt-3 flex items-center gap-2 border-t border-gray-100 pt-3 text-sm"><span class="complaint-pin legend-pin" aria-hidden="true"></span> Aduan warga</p>
                <p class="mt-1 max-w-36 text-[11px] text-gray-500">Titik persis dari form aduan.</p>
            </div>

            <x-density-legend />

            <button type="button" data-map-reset class="absolute right-5 bottom-8 z-[400] flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3.5 py-2.5 text-sm shadow-sm hover:border-gray-300">
                <x-icon name="maximize" /> Reset tampilan
            </button>
        </section>

        <footer class="flex flex-wrap justify-between gap-2 border-t border-gray-200 px-6 py-3 text-xs lg:px-7">
            <p class="text-gray-600">{{ $total }} laporan · {{ $total - $withoutLocation }} berlokasi · {{ $withoutLocation }} tanpa lokasi</p>
            <p class="text-brand-700">Laporan tanpa titik lokasi ditaruh di sekitar pusat kecamatannya</p>
        </footer>
    </div>
</x-layouts.app>
