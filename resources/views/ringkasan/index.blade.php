@php
    use App\Enums\PostStatus;

    $active = $issues->count();
    $urgentIssues = $issues->where('max_urgency', '>=', 4);
    $topIssue = $issues->first();
    $topWater = $issues->firstWhere('category', \App\Enums\Category::AirBersih);
    $peak = max(1, $volume->max());
    $periodLabel = $since->timezone('Asia/Jakarta')->translatedFormat('j M').'–'.now('Asia/Jakarta')->translatedFormat('j M Y');
@endphp

<x-layouts.app title="Ringkasan">
    <header class="border-b border-gray-200 px-6 pt-6 pb-5 lg:px-7">
        <form method="GET" action="{{ route('ringkasan.index') }}" class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-3xl font-semibold">Ringkasan</h1>
                <p class="mt-1.5 text-sm text-gray-600">Gambaran layanan publik Kabupaten Jember, {{ $periodLabel }}.</p>
            </div>
            <div class="flex gap-2">
                <x-filter-select name="hari" :label="null" icon="calendar" :value="$days" :options="[7 => '7 hari terakhir', 30 => '30 hari terakhir']" />
                <a href="{{ request()->fullUrl() }}" class="flex items-center gap-2 rounded-lg border border-gray-200 px-3.5 py-2.5 text-sm hover:border-gray-300">
                    <x-icon name="refresh" /> Perbarui
                </a>
            </div>
        </form>
    </header>

    <div class="space-y-6 px-6 py-6 lg:px-7">
        <section>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-lg font-semibold">Prioritas {{ $days === 7 ? 'minggu ini' : 'bulan ini' }}</h2>
                @if ($lastUpdated)
                    <p class="text-xs text-gray-500">Diperbarui {{ $lastUpdated->diffForHumans() }}</p>
                @endif
            </div>
            <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <a href="{{ route('laporan.index', ['hari' => $days]) }}" class="rounded-xl bg-gray-50 p-5 hover:bg-gray-100">
                    <p class="text-sm text-gray-600">Laporan warga</p>
                    <p class="mt-3 text-4xl font-semibold">{{ $total }}</p>
                    <p class="mt-3 text-xs text-gray-500">{{ $located }} berlokasi · {{ $total - $located }} tanpa lokasi</p>
                </a>
                <a href="{{ route('isu.index', ['hari' => $days]) }}" class="rounded-xl bg-gray-50 p-5 hover:bg-gray-100">
                    <p class="text-sm text-gray-600">Isu aktif</p>
                    <p class="mt-3 text-4xl font-semibold">{{ $active }}</p>
                    <p class="mt-3 text-xs text-gray-500">{{ $urgentIssues->count() }} isu memerlukan perhatian segera</p>
                </a>
                <a href="{{ route('laporan.index', ['hari' => $days]) }}" class="rounded-xl bg-red-50 p-5 hover:bg-red-100/70">
                    <p class="text-sm text-gray-600">Laporan mendesak</p>
                    <p class="mt-3 text-4xl font-semibold">{{ $urgent }}</p>
                    <p class="mt-3 text-xs text-gray-500">Urgensi 4–5 · perlu ditinjau</p>
                </a>
                <a href="{{ route('laporan.index', ['hari' => $days, 'status' => PostStatus::Selesai->value]) }}" class="rounded-xl bg-gray-50 p-5 hover:bg-gray-100">
                    <p class="text-sm text-gray-600">Laporan selesai</p>
                    <p class="mt-3 text-4xl font-semibold">{{ $done }}</p>
                    <p class="mt-3 text-xs text-gray-500">{{ $total ? round($done / $total * 100) : 0 }}% dari laporan periode ini</p>
                </a>
            </div>
        </section>

        <div class="grid gap-6 xl:grid-cols-2">
            {{-- Built from the numbers on this page, not written by the LLM. --}}
            <section class="rounded-xl bg-brand-50 p-6">
                <h2 class="flex items-center gap-2 text-lg font-semibold text-brand-700"><x-icon name="sparkles" class="size-5" /> Ringkasan eksekutif</h2>
                @if ($total === 0)
                    <p class="mt-4 text-gray-700">Belum ada laporan pada periode ini.</p>
                @else
                    <p class="mt-4 text-lg leading-snug text-gray-900">
                        {{ $topCategory?->label() }} menjadi kategori paling banyak dilaporkan.
                        @if ($topIssue)
                            {{ $topIssue->title }} ({{ $topIssue->reports_count }} laporan) {{ $topIssue->max_urgency >= 4 ? 'membutuhkan perhatian segera' : 'menjadi isu teratas' }}.
                        @endif
                        @if ($topWater && $topWater->isNot($topIssue))
                            Gangguan air bersih terpusat di {{ $topWater->kecamatan }}.
                        @endif
                    </p>
                    <p class="mt-4 text-sm text-brand-700">
                        {{ $urgent ? 'Prioritaskan verifikasi lapangan untuk '.$urgent.' laporan mendesak dan koordinasi dengan OPD terkait.' : 'Tidak ada laporan mendesak pada periode ini.' }}
                    </p>
                    <a href="{{ route('laporan.index', ['hari' => $days]) }}" class="mt-5 inline-flex items-center gap-1 text-sm text-brand-700 hover:underline">Lihat laporan {{ $days === 7 ? 'mingguan' : 'bulanan' }} <x-icon name="arrow-right" class="size-3.5" /></a>
                @endif
            </section>

            <section class="rounded-xl border border-gray-200 p-6">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-semibold">Volume laporan</h2>
                    <p class="text-xs text-gray-500">{{ $total }} / {{ $days }} hari</p>
                </div>
                <div class="mt-6 flex h-44 items-end gap-1.5" role="img" aria-label="Jumlah laporan per hari">
                    @foreach ($volume as $day => $count)
                        <div class="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-1.5" title="{{ \Illuminate\Support\Carbon::parse($day)->translatedFormat('j M') }}: {{ $count }} laporan">
                            @if ($days === 7)
                                <span class="text-xs text-gray-600">{{ $count }}</span>
                            @endif
                            <div @class(['w-full rounded-t', 'bg-brand-600' => $loop->last, 'bg-brand-200' => ! $loop->last]) style="height: {{ max(2, $count / $peak * 100) }}%"></div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-2 flex gap-1.5 text-center text-xs text-gray-500">
                    @foreach ($volume as $day => $count)
                        <span class="min-w-0 flex-1 truncate">{{ $days === 7 || $loop->first || $loop->last ? \Illuminate\Support\Carbon::parse($day)->translatedFormat('j M') : '' }}</span>
                    @endforeach
                </div>
            </section>
        </div>

        <div class="grid gap-6 xl:grid-cols-[3fr_2fr]">
            <section>
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-semibold">5 isu prioritas</h2>
                    <a href="{{ route('isu.index', ['hari' => $days]) }}" class="flex items-center gap-1 text-sm text-brand-700 hover:underline">Lihat semua isu <x-icon name="arrow-right" class="size-3.5" /></a>
                </div>
                <ol class="mt-3 divide-y divide-gray-200 border-b border-gray-200">
                    @forelse ($issues->take(5) as $issue)
                        <li>
                            <a href="{{ route('isu.index', ['hari' => $days, 'isu' => $issue->id]) }}" class="flex items-center gap-5 py-4 hover:bg-gray-50">
                                <span class="w-6 text-xl text-gray-500">{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate">{{ $issue->title }}</span>
                                    <span class="mt-1 block truncate text-xs text-gray-500">{{ $issue->kecamatan }}{{ $issue->opd ? ' · '.$issue->opd : '' }} · {{ $issue->reports_count }} laporan</span>
                                </span>
                                <span class="text-sm" style="color: {{ $issue->urgency()->hex() }}">{{ $issue->urgency()->value }} {{ $issue->urgency()->label() }}</span>
                                <x-icon name="chevron-right" class="text-gray-500" />
                            </a>
                        </li>
                    @empty
                        <li class="py-10 text-center text-sm text-gray-600">Belum ada isu pada periode ini.</li>
                    @endforelse
                </ol>
            </section>

            <section class="flex flex-col rounded-xl bg-gray-50 p-6">
                <h2 class="text-lg font-semibold">Sebaran per kecamatan</h2>
                <div class="relative mt-4 min-h-64 flex-1 overflow-hidden rounded-lg">
                    <div id="map" class="absolute inset-0 z-0" data-markers='@json($markers)' data-kecamatan='@json(config('jember.kecamatan'))'
                        data-click-url="{{ route('peta.index', ['hari' => $days]) }}"></div>
                </div>
                <a href="{{ route('peta.index', ['hari' => $days]) }}" class="mt-4 inline-flex items-center gap-1 text-sm text-brand-700 hover:underline">Buka peta lengkap <x-icon name="arrow-right" class="size-3.5" /></a>
            </section>
        </div>
    </div>
</x-layouts.app>
