<x-layouts.citizen title="Lacak aduan">
    <h1 class="text-2xl font-semibold tracking-tight">Lacak aduan</h1>
    <p class="mt-2 text-sm leading-6 text-gray-600">Gunakan kode yang Anda terima setelah mengirim aduan.</p>
    <form method="POST" action="{{ route('aduan.track') }}" class="mt-6">
        @csrf
        <label class="block text-sm font-medium">Kode pelacakan
            <input name="code" required maxlength="40" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="{{ now('Asia/Jakarta')->format('Y-md') }}-XXXX" class="aduan-field font-mono">
        </label>
        <button class="aduan-primary mt-4 w-full"><x-icon name="search" /> Cek status</button>
    </form>
    @if ($report)
        <section class="mt-6 border-t border-gray-200 pt-5" aria-label="Hasil pelacakan">
            <div class="flex items-center justify-between gap-2"><h2 class="text-lg font-semibold">Riwayat aduan</h2><span class="rounded-full bg-brand-50 px-3 py-1 text-xs font-medium text-brand-700">{{ ucfirst($report->status) }}</span></div>
            <p class="mt-2 text-sm font-medium text-gray-800">{{ $report->landmark }}</p>
            <p class="mt-1 text-sm text-gray-600">{{ $report->kecamatan }} @if ($report->opd) · {{ $report->opd }} @endif · {{ $report->created_at->timezone('Asia/Jakarta')->format('d/m/Y') }}</p>
            @if ($videoUrl)
                <video controls preload="metadata" src="{{ $videoUrl }}" class="mt-4 aspect-video w-full rounded-xl bg-stone-900"></video>
            @endif
            <ol class="mt-5 ml-2 border-l border-brand-200">
                @foreach ($report->updates->reverse() as $entry)
                    <li class="relative pb-5 pl-5 last:pb-0">
                        <span class="absolute top-1.5 -left-1.5 size-3 rounded-full border-2 border-white bg-brand-600"></span>
                        <p class="font-medium">{{ ucfirst($entry->status) }}</p>
                        <time class="text-xs text-gray-500">{{ $entry->created_at->timezone('Asia/Jakarta')->format('d/m/Y · H.i') }} WIB</time>
                        @if ($entry->message)<p class="mt-1 break-words text-sm text-gray-700">{{ $entry->message }}</p>@endif
                    </li>
                @endforeach
            </ol>
        </section>
    @elseif ($searched)
        <p role="alert" class="mt-5 rounded-xl bg-brand-50 p-4 text-sm text-brand-700">Kode belum ditemukan. Periksa kembali atau salin kode dari bukti pengiriman.</p>
    @endif
</x-layouts.citizen>
