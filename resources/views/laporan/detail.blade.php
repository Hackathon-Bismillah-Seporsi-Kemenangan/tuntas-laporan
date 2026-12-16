@php
    use App\Enums\PostStatus;
@endphp

<aside class="fixed inset-y-0 right-0 z-[1000] flex w-full max-w-[480px] flex-col overflow-y-auto overscroll-contain border-l border-gray-200 bg-white px-7 py-6 shadow-2xl" aria-label="Detail laporan">
    <div class="flex items-center justify-between">
        <h2 class="text-lg font-semibold">Detail laporan</h2>
        <a href="{{ request()->fullUrlWithoutQuery('laporan') }}" class="rounded p-1 text-gray-500 hover:text-gray-900" aria-label="Tutup detail"><x-icon name="x" class="size-5" /></a>
    </div>

    <div class="mt-4 flex flex-wrap items-center gap-3 text-sm">
        <span class="flex items-center gap-2 rounded-lg px-3 py-2 {{ $post->category->color() }}">
            <x-icon :name="$post->category->icon()" /> {{ $post->category->label() }}
        </span>
        <span class="flex items-center gap-1.5 font-medium" style="color: {{ $post->urgency->hex() }}">
            <span class="size-2 rounded-full" style="background: {{ $post->urgency->hex() }}"></span> {{ $post->urgency->value }} {{ $post->urgency->label() }}
        </span>
        <form method="POST" action="{{ route('laporan.status', $post) }}">
            @csrf
            @method('PATCH')
            <x-filter-select name="status" :label="null" :value="$post->status->value" aria-label="Status tindak lanjut"
                :options="collect(PostStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])" />
        </form>
    </div>

    <h3 class="mt-5 text-2xl leading-snug font-semibold">{{ $post->title }}</h3>

    @if ($post->summary)
        <section class="mt-4 text-sm">
            <p class="text-gray-600">Ringkasan masalah</p>
            <p class="mt-2 leading-relaxed">{{ $post->summary }}</p>
        </section>
    @endif

    <figure class="mt-5 rounded-lg bg-gray-50 p-4">
        <figcaption class="text-[11px] tracking-wide text-gray-500 uppercase">Teks asli · dianonimkan</figcaption>
        <blockquote class="mt-2 text-sm text-gray-800">“{{ $post->text_masked }}”</blockquote>
    </figure>

    <section class="mt-6 text-sm">
        <p class="text-gray-600">Lokasi</p>
        @if ($post->kecamatan)
            <p class="mt-2 text-base">{{ $post->desa ? 'Desa '.$post->desa.', ' : 'Kecamatan ' }}{{ $post->kecamatan }}</p>
            <p class="mt-2 flex items-center gap-1.5 text-xs text-brand-700"><x-icon name="map-pin" class="size-3.5" /> Lokasi perkiraan (tingkat {{ $post->location_precision }})</p>
            <div class="mt-4 flex h-24 items-center justify-center rounded-lg bg-slate-100">
                <span class="flex h-16 w-36 items-center justify-center rounded-full border-2 border-dashed border-brand-500 bg-brand-100/60">
                    <span class="size-3 rounded-full border-2 border-white bg-red-600"></span>
                </span>
            </div>
        @else
            <p class="mt-2 text-base text-gray-500">Lokasi tidak diketahui</p>
        @endif
    </section>

    @if ($post->opd || $post->issue_id)
        <section class="mt-6 border-b border-gray-100 pb-5 text-sm">
            @if ($post->opd)
                <p class="text-gray-600">OPD terkait</p>
                <p class="mt-2">{{ $post->opd }}</p>
            @endif
            @if ($post->issue_id)
                <a href="{{ route('isu.index', ['isu' => $post->issue_id, 'hari' => 0]) }}" class="mt-3 inline-flex items-center gap-1 text-brand-700 hover:underline">
                    Lihat isu terkait <x-icon name="arrow-right" class="size-3.5" />
                </a>
            @endif
        </section>
    @endif

    <section class="mt-5 border-b border-gray-100 pb-5 text-sm">
        <p class="text-gray-600">Sumber laporan</p>
        <p class="mt-2">Sumber: {{ config('jember.platforms')[$post->platform] ?? $post->platform }} · {{ $post->posted_at->timezone('Asia/Jakarta')->translatedFormat('j M Y, H.i') }} WIB</p>
        <p class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-600">
            @foreach (['views' => ['eye', 'tayangan'], 'likes' => ['heart', 'suka'], 'comments' => ['message-circle', 'komentar'], 'shares' => ['share', 'dibagikan']] as $metric => [$icon, $label])
                @if ($count = $post->countLabel($metric))
                    <span class="flex items-center gap-1"><x-icon :name="$icon" class="size-3.5" /> {{ $count }} {{ $label }}</span>
                @endif
            @endforeach
        </p>
        @if ($post->rawPost?->url)
            <a href="{{ route('laporan.source', $post) }}" target="_blank" rel="noopener noreferrer" class="mt-3 inline-flex items-center gap-1 text-brand-700 hover:underline">
                Buka postingan asli <x-icon name="arrow-up-right" class="size-3.5" />
            </a>
        @endif
    </section>

    @if ($post->confidence !== null || $post->authenticity !== null)
        <section class="mt-6 rounded-lg bg-brand-50 p-4 text-sm">
            @if ($post->confidence !== null)
                <div class="flex items-center justify-between">
                    <p class="text-xs text-gray-600">Keyakinan klasifikasi AI</p>
                    <p class="text-lg text-brand-700">{{ round($post->confidence * 100) }}%</p>
                </div>
                <div class="mt-3 h-1 rounded-full bg-brand-100">
                    <div class="h-1 rounded-full bg-brand-600" style="width: {{ round($post->confidence * 100) }}%"></div>
                </div>
            @endif

            @if ($post->authenticity !== null)
                @php
                    [$verdict, $text, $bar] = match (true) {
                        $post->authenticity >= 0.7 => ['Kemungkinan asli', 'text-green-700', 'bg-green-600'],
                        $post->authenticity >= 0.4 => ['Perlu dicek', 'text-amber-700', 'bg-amber-500'],
                        default => ['Diragukan, kemungkinan hoaks', 'text-red-700', 'bg-red-600'],
                    };
                @endphp
                <div class="mt-4 flex items-center justify-between">
                    <p class="text-xs text-gray-600">Keaslian konten</p>
                    <p class="text-lg {{ $text }}">{{ round($post->authenticity * 100) }}%</p>
                </div>
                <div class="mt-3 h-1 rounded-full bg-gray-200">
                    <div class="h-1 rounded-full {{ $bar }}" style="width: {{ round($post->authenticity * 100) }}%"></div>
                </div>
                <p class="mt-2 text-xs font-medium {{ $text }}">{{ $verdict }}</p>
                <p class="mt-1 text-xs text-gray-500">Perkiraan AI dari isi teks, bukan cek fakta.</p>
            @endif

            <p class="mt-4 text-gray-400" title="Segera hadir">Koreksi klasifikasi →</p>
        </section>
    @endif

    <p class="mt-6 flex items-center gap-2 text-xs text-gray-500"><x-icon name="shield-check" class="size-3.5" /> Identitas penulis dilindungi.</p>
</aside>
