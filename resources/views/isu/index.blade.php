@php
    use App\Enums\Category;
    use App\Enums\PostStatus;

    $statusColors = [
        'baru' => 'text-brand-700',
        'diteruskan' => 'text-blue-700',
        'ditangani' => 'text-amber-700',
        'selesai' => 'text-green-700',
    ];
    $statusCounts = $active->countBy(fn ($issue) => $issue->status->value);
@endphp

<x-layouts.app title="Isu Prioritas">
    <form method="GET" action="{{ route('isu.index') }}">
        <header class="flex flex-wrap items-start justify-between gap-4 border-b border-gray-200 px-6 pt-6 pb-5 lg:px-7">
            <div>
                <h1 class="text-3xl font-semibold">Isu Prioritas</h1>
                <p class="mt-1.5 text-sm text-gray-600">Kelompok laporan serupa untuk memudahkan koordinasi dan tindak lanjut.</p>
            </div>
            <div class="flex gap-2">
                <x-filter-select name="hari" :label="null" icon="calendar" :value="$days" :options="[7 => '7 hari terakhir', 30 => '30 hari terakhir', 0 => 'Semua waktu']" />
                <a href="{{ request()->fullUrl() }}" class="flex items-center gap-2 rounded-lg border border-gray-200 px-3.5 py-2.5 text-sm hover:border-gray-300">
                    <x-icon name="refresh" /> Perbarui
                </a>
            </div>
        </header>

        <div class="flex flex-wrap gap-2 border-b border-gray-200 px-6 py-4 lg:px-7">
            <div class="relative w-full sm:w-72">
                <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-gray-600" />
                <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Cari isu..." aria-label="Cari isu"
                    class="w-full rounded-lg border border-gray-200 py-2.5 pr-3 pl-10 text-sm focus:border-brand-500 focus:ring-2 focus:ring-brand-100 focus:outline-none">
            </div>
            <x-filter-select name="status" label="Semua status" :value="$filters['status'] ?? null"
                :options="collect(PostStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])" />
            <x-filter-select name="opd" label="Semua OPD" :value="$filters['opd'] ?? null" :options="array_combine(config('jember.opd'), config('jember.opd'))" class="max-w-56" />
            <x-filter-select name="kategori" label="Kategori" :value="$filters['kategori'] ?? null"
                :options="collect(Category::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])" />
            <x-filter-select name="kecamatan" label="Kecamatan" :value="$filters['kecamatan'] ?? null"
                :options="array_combine(array_keys(config('jember.kecamatan')), array_keys(config('jember.kecamatan')))" />
        </div>
    </form>

    <div class="px-6 py-6 lg:px-7">
        <div class="grid gap-4 md:grid-cols-3">
            <div class="rounded-xl bg-gray-50 p-5">
                <p class="text-sm text-gray-600">Isu aktif</p>
                <p class="mt-3 text-4xl font-semibold">{{ $active->count() }}</p>
                <p class="mt-3 text-xs text-gray-500">{{ $statusCounts['baru'] ?? 0 }} baru · {{ $statusCounts['diteruskan'] ?? 0 }} diteruskan · {{ $statusCounts['ditangani'] ?? 0 }} ditangani</p>
            </div>
            <div class="rounded-xl bg-red-50 p-5">
                <p class="text-sm text-gray-600">Perlu perhatian segera</p>
                <p class="mt-3 text-4xl font-semibold">{{ $urgentCount }}</p>
                <p class="mt-3 text-xs text-gray-500">Isu dengan urgensi 4–5</p>
            </div>
            <div class="rounded-xl bg-gray-50 p-5">
                <p class="text-sm text-gray-600">Isu selesai</p>
                <p class="mt-3 text-4xl font-semibold">{{ $doneCount }}</p>
                <p class="mt-3 text-xs text-gray-500">Dalam periode yang dipilih</p>
            </div>
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,460px)_minmax(0,1fr)]">
            <section aria-label="Daftar isu">
                <p class="font-medium">{{ $issues->count() }} isu <span class="float-right text-xs font-normal text-gray-500">Prioritas tertinggi</span></p>
                <div class="mt-3 space-y-3">
                    @forelse ($issues as $issue)
                        @php($isSelected = $selected?->is($issue))
                        <a href="{{ request()->fullUrlWithQuery(['isu' => $issue->id]) }}" @if ($isSelected) aria-current="true" @endif
                            @class(['block rounded-xl border p-4 transition hover:shadow-sm', 'border-brand-200 bg-brand-50' => $isSelected, 'border-gray-200 bg-white' => ! $isSelected])>
                            <div class="flex items-center justify-between text-xs">
                                <span class="flex items-center gap-1.5" style="color: {{ $issue->urgency()->hex() }}">
                                    <span class="size-2 rounded-full" style="background: {{ $issue->urgency()->hex() }}"></span> {{ $issue->urgency()->value }} {{ $issue->urgency()->label() }}
                                </span>
                                <span class="{{ $statusColors[$issue->status->value] }}">{{ $issue->status->label() }}</span>
                            </div>
                            <p class="mt-2.5 font-semibold">{{ $issue->title }}</p>
                            <p class="mt-2 text-xs text-gray-500">{{ $issue->kecamatan }} · {{ $issue->category->label() }}</p>
                            <p class="mt-3 flex justify-between text-xs text-gray-600">
                                <span>{{ $issue->reports_count }} laporan · {{ $issue->platforms_count }} platform</span>
                                <span>{{ \Illuminate\Support\Carbon::parse($issue->last_posted_at)->diffForHumans() }}</span>
                            </p>
                        </a>
                    @empty
                        <div class="rounded-xl border border-dashed border-gray-200 px-4 py-16 text-center text-sm text-gray-600">
                            <p class="font-medium text-gray-800">Tidak ada isu</p>
                            <p class="mt-1">Coba ubah filter atau periode waktu.</p>
                        </div>
                    @endforelse
                </div>
            </section>

            @if ($selected)
                <section class="border-gray-200 lg:border-l lg:pl-6" aria-label="Detail isu">
                    <div class="flex items-start justify-between gap-4">
                        <p class="pt-2 text-xs text-gray-500">ISU #{{ $selected->code() }}</p>
                        <form method="POST" action="{{ route('isu.notes.store', $selected) }}">
                            @csrf
                            <x-filter-select name="status" :label="null" :value="$selected->status->value" aria-label="Status isu"
                                :options="collect(PostStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])" class="bg-brand-50" />
                        </form>
                    </div>

                    <h2 class="mt-3 text-3xl font-semibold">{{ $selected->title }}</h2>
                    <p class="mt-4">
                        {{ $selected->reports_count }} laporan dari {{ $selected->platforms_count }} platform tentang {{ str($selected->category->label())->lower() }} di Kecamatan {{ $selected->kecamatan }}.
                        {{ $selected->max_urgency >= 4 ? 'Verifikasi lapangan serta koordinasi penanganan menjadi prioritas.' : 'Pantau perkembangan dan teruskan ke OPD terkait bila perlu.' }}
                    </p>
                    <p class="mt-4 flex flex-wrap gap-5 text-sm">
                        <span style="color: {{ $selected->urgency()->hex() }}">{{ $selected->urgency()->value }} {{ $selected->urgency()->label() }}</span>
                        <span class="text-blue-700">{{ $selected->category->label() }}</span>
                        <span class="text-gray-600">{{ $selected->kecamatan }}</span>
                    </p>

                    <div class="mt-5 rounded-xl bg-gray-50 p-4">
                        <p class="text-xs text-gray-500">OPD terkait</p>
                        <p class="mt-2">{{ $selected->opd ?? 'Belum ditentukan' }}</p>
                        <p class="mt-2 text-xs text-gray-500">
                            Pertama terdeteksi {{ $selected->posts()->min('posted_at') ? \Illuminate\Support\Carbon::parse($selected->posts()->min('posted_at'))->timezone('Asia/Jakarta')->translatedFormat('j M') : '-' }}
                            · diperbarui {{ \Illuminate\Support\Carbon::parse($selected->last_posted_at)->timezone('Asia/Jakarta')->translatedFormat('j M') }}
                        </p>
                    </div>

                    @if ($example)
                        <div class="mt-6 border-b border-gray-200 pb-5">
                            <h3 class="font-semibold">Contoh laporan warga</h3>
                            <blockquote class="mt-3 text-sm text-gray-800">“{{ str($example->text_masked)->limit(280) }}”</blockquote>
                            <p class="mt-2 text-xs text-gray-500">Sumber: {{ config('jember.platforms')[$example->platform] ?? $example->platform }} · {{ $example->posted_at->diffForHumans() }}</p>
                            <a href="{{ route('laporan.index', ['hari' => $days, 'kecamatan' => $selected->kecamatan, 'kategori' => $selected->category->value]) }}"
                                class="mt-3 inline-flex items-center gap-1 text-sm text-brand-700 hover:underline">Lihat {{ $selected->reports_count }} laporan terkait <x-icon name="arrow-right" class="size-3.5" /></a>
                        </div>
                    @endif

                    <div class="mt-5">
                        <h3 class="font-semibold">Riwayat tindak lanjut</h3>
                        <ol class="mt-3 space-y-4 text-sm">
                            @forelse ($selected->notes as $note)
                                <li>
                                    <p class="flex items-center gap-2 text-xs">
                                        @if ($note->status)
                                            <span class="size-2 rounded-full bg-current {{ $statusColors[$note->status->value] }}"></span>
                                            <span class="{{ $statusColors[$note->status->value] }}">{{ $note->status->label() }}</span> ·
                                        @endif
                                        <span class="text-gray-500">{{ $note->created_at->timezone('Asia/Jakarta')->translatedFormat('j M, H.i') }} WIB · {{ $note->user?->name ?? 'Sistem' }}</span>
                                    </p>
                                    @if ($note->body)
                                        <p class="mt-1 text-gray-800">{{ $note->body }}</p>
                                    @endif
                                </li>
                            @empty
                                <li class="text-gray-500">Belum ada tindak lanjut.</li>
                            @endforelse
                        </ol>

                        <details class="group mt-4">
                            <summary class="flex cursor-pointer list-none items-center justify-center gap-2 rounded-lg border border-gray-200 py-2.5 text-sm hover:border-gray-300 group-open:hidden [&::-webkit-details-marker]:hidden">
                                <x-icon name="plus" /> Tambah catatan
                            </summary>
                            <form method="POST" action="{{ route('isu.notes.store', $selected) }}" class="space-y-2">
                                @csrf
                                <textarea name="body" rows="3" required maxlength="1000" placeholder="Contoh: Tim berkoordinasi untuk asesmen lapangan." aria-label="Catatan tindak lanjut"
                                    class="w-full rounded-lg border border-gray-200 p-3 text-sm focus:border-brand-500 focus:ring-2 focus:ring-brand-100 focus:outline-none"></textarea>
                                <button type="submit" class="rounded-lg bg-brand-600 px-4 py-2 text-sm text-white hover:bg-brand-700">Simpan catatan</button>
                            </form>
                        </details>
                    </div>
                </section>
            @endif
        </div>
    </div>
</x-layouts.app>
