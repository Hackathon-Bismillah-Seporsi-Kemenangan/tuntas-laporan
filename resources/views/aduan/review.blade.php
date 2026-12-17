<x-layouts.app title="Aduan Web">
    <div class="mx-auto max-w-4xl px-5 py-7 lg:px-8">
        <a href="{{ route('review.index') }}" class="text-sm font-medium text-brand-700">← Tinjauan laporan</a>
        <header class="my-5 flex flex-wrap items-end justify-between gap-4 border-b border-gray-200 pb-5">
            <div><h1 class="text-3xl font-semibold">Aduan Web</h1><p class="mt-2 text-sm text-gray-600">Tinjau laporan langsung dari warga dan beri kabar perkembangannya.</p></div>
            <a href="{{ route('aduan.create') }}" class="aduan-secondary">Formulir warga <x-icon name="arrow-up-right" /></a>
        </header>
        <nav aria-label="Status aduan web" class="mb-5 flex flex-wrap gap-2 text-sm">
            <a href="{{ route('aduan.review') }}" @if ($activeStatus === null) aria-current="page" @endif
                @class(['rounded-lg border px-3.5 py-2', 'border-brand-300 bg-brand-50 font-medium text-brand-700' => $activeStatus === null, 'border-gray-200 text-gray-600 hover:border-gray-300' => $activeStatus !== null])>
                Semua ({{ $statusCounts->sum() }})
            </a>
            @foreach (\App\Models\CitizenReport::STATUSES as $status)
                <a href="{{ route('aduan.review', ['status' => $status]) }}" @if ($activeStatus === $status) aria-current="page" @endif
                    @class(['rounded-lg border px-3.5 py-2', 'border-brand-300 bg-brand-50 font-medium text-brand-700' => $activeStatus === $status, 'border-gray-200 text-gray-600 hover:border-gray-300' => $activeStatus !== $status])>
                    {{ ucfirst($status) }} ({{ $statusCounts[$status] ?? 0 }})
                </a>
            @endforeach
        </nav>
        @if (session('notice'))<p role="status" class="mb-4 rounded-xl bg-green-50 p-3 text-sm text-green-800">{{ session('notice') }}</p>@endif
        @if ($errors->any())<p role="alert" class="mb-4 rounded-xl bg-red-50 p-3 text-sm text-red-800">{{ $errors->first() }}</p>@endif
        <div class="space-y-4">
            @forelse ($reports as $report)
                <article class="rounded-xl border border-gray-200 p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                        <span class="font-medium text-gray-500">Aduan #{{ $report->id }} · {{ $report->created_at->timezone('Asia/Jakarta')->format('d/m/Y H.i') }} WIB</span>
                        <span class="rounded-full bg-brand-50 px-3 py-1 text-brand-700">{{ ucfirst($report->status) }}</span>
                    </div>
                    <h2 class="mt-3 break-words text-lg font-semibold">{{ $report->landmark }}</h2>
                    <p class="mt-1 flex items-center gap-1 text-sm text-gray-600"><x-icon name="map-pin" /> {{ $report->kecamatan }}</p>
                    <p class="my-4 whitespace-pre-line break-words text-sm leading-6">{{ $report->description }}</p>
                    @if ($report->photo_path)<a href="{{ route('aduan.photo', $report) }}" target="_blank" rel="noopener" class="aduan-secondary mb-4">Lihat foto <x-icon name="arrow-up-right" /></a>@endif
                    @if ($report->video_path)<a href="{{ route('aduan.video.staff', $report) }}" target="_blank" rel="noopener" class="aduan-secondary mb-4">Lihat video <x-icon name="arrow-up-right" /></a>@endif
                    <details class="border-t border-gray-100 pt-3">
                        <summary class="cursor-pointer py-2 text-sm font-medium text-brand-700">Riwayat dan tindak lanjut</summary>
                        <ol class="my-4 space-y-2 text-sm">
                            @foreach ($report->updates as $entry)
                                <li class="border-l-2 border-brand-200 pl-3"><strong>{{ ucfirst($entry->status) }}</strong> · {{ $entry->created_at->timezone('Asia/Jakarta')->format('d/m H.i') }} WIB
                                    @if ($entry->message)<p class="break-words text-gray-600">{{ $entry->message }}</p>@endif
                                </li>
                            @endforeach
                        </ol>
                        <form method="POST" action="{{ route('aduan.update', $report) }}" class="grid gap-4 sm:grid-cols-2">
                            @csrf @method('PATCH')
                            <input type="hidden" name="last_update" value="{{ $report->updates->last()?->id ?? 0 }}">
                            <label class="text-sm font-medium">Status aduan
                                <select name="status" class="aduan-field">
                                    @foreach (array_slice(\App\Models\CitizenReport::STATUSES, array_search($report->status, \App\Models\CitizenReport::STATUSES)) as $status)
                                        <option value="{{ $status }}">{{ ucfirst($status) }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="text-sm font-medium">Kategori
                                <select name="category" class="aduan-field"><option value="">Belum dipilih</option>
                                    @foreach (\App\Enums\Category::cases() as $option)<option value="{{ $option->value }}" @selected($report->category === $option->value)>{{ $option->label() }}</option>@endforeach
                                </select>
                            </label>
                            <label class="text-sm font-medium">OPD tujuan
                                <select name="opd" class="aduan-field"><option value="">Belum ditentukan</option>
                                    @foreach (config('jember.opd') as $option)<option @selected($report->opd === $option)>{{ $option }}</option>@endforeach
                                </select>
                            </label>
                            <label class="text-sm font-medium">Isu terkait
                                <select name="issue_id" class="aduan-field"><option value="">Belum ditautkan</option>
                                    @foreach ($issues as $issue)<option value="{{ $issue->id }}" @selected($report->issue_id == $issue->id)>{{ $issue->code() }} · {{ $issue->title }}</option>@endforeach
                                </select>
                            </label>
                            <label class="text-sm font-medium sm:col-span-2">Pesan untuk warga (opsional)
                                <textarea name="message" maxlength="500" rows="2" placeholder="Tulis perkembangan yang boleh dilihat pelapor." class="aduan-field"></textarea>
                            </label>
                            <button class="aduan-primary sm:justify-self-start">Simpan pembaruan</button>
                        </form>
                    </details>
                </article>
            @empty
                <div class="rounded-xl border border-dashed border-gray-300 p-8 text-center">
                    <h2 class="font-semibold">{{ $activeStatus ? 'Tidak ada aduan berstatus '.ucfirst($activeStatus) : 'Belum ada aduan web' }}</h2>
                    <p class="mt-2 text-sm text-gray-600">{{ $activeStatus ? 'Pilih status lain untuk melihat aduan lainnya.' : 'Aduan yang dikirim warga akan muncul di sini.' }}</p>
                </div>
            @endforelse
        </div>
        <div class="mt-5">{{ $reports->links() }}</div>
    </div>
</x-layouts.app>
