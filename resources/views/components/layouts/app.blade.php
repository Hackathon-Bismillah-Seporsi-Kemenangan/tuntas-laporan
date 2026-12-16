@props(['title' => null, 'reportCount' => null])
@php($navItems = [['ringkasan.index', 'grid', 'Ringkasan'], ['laporan.index', 'messages', 'Laporan'], ['peta.index', 'map', 'Peta'], ['isu.index', 'layers', 'Isu'], ['review.index', 'shield-check', 'Tinjauan']])

<x-layouts.base :title="$title">
    <div class="flex min-h-screen">
        <aside class="sticky top-0 hidden h-screen w-52 shrink-0 flex-col border-r border-gray-200 px-4 py-6 lg:flex">
            <a href="{{ route('ringkasan.index') }}" class="flex items-center gap-2 px-2">
                <span class="flex size-8 items-center justify-center rounded-lg bg-brand-600 text-white"><x-icon name="logo" /></span>
                <span class="text-[15px] font-semibold whitespace-nowrap">Tuntas Laporan</span>
            </a>
            <p class="mt-8 px-2 text-xs tracking-wide text-gray-500 uppercase">Pemkab Jember</p>

            <nav class="mt-4 space-y-1 text-sm">
                @foreach ($navItems as [$route, $icon, $label])
                    @php($active = request()->routeIs($route) || ($route === 'review.index' && request()->routeIs('aduan.review')))
                    <a href="{{ route($route) }}" @if ($active) aria-current="page" @endif
                        @class(['flex items-center gap-3 rounded-lg px-3 py-2.5', 'bg-brand-50 font-medium text-brand-700' => $active, 'text-gray-700 hover:bg-gray-50' => ! $active])>
                        <x-icon :name="$icon" class="size-5" /> {{ $label }}
                        @if ($route === 'laporan.index' && $reportCount !== null)
                            <span class="ml-auto text-xs">{{ $reportCount }}</span>
                        @endif
                    </a>
                @endforeach
            </nav>

            <div class="mt-auto px-2 text-xs">
                <x-icon name="shield-check" class="size-5 text-brand-600" />
                <p class="mt-3 font-medium text-gray-800">Mendengar warga, menjaga privasi.</p>
                <p class="mt-2 text-gray-500">Identitas penulis selalu dianonimkan.</p>
            </div>

            <details class="group relative mt-6">
                <summary class="flex cursor-pointer list-none items-center gap-3 rounded-lg px-2 py-2 hover:bg-gray-50 group-open:bg-brand-50 [&::-webkit-details-marker]:hidden">
                    <span class="flex size-9 items-center justify-center rounded-lg bg-gray-100 text-xs font-semibold">{{ str(auth()->user()->name)->substr(0, 2)->upper() }}</span>
                    <span class="min-w-0 text-xs">
                        <span class="block truncate font-medium">{{ auth()->user()->name }}</span>
                        <span class="block text-gray-500">Administrator</span>
                    </span>
                    <x-icon name="chevron-up" class="ml-auto hidden text-gray-500 group-open:block" />
                </summary>
                <div class="absolute bottom-full left-0 mb-2 w-60 rounded-xl border border-gray-200 bg-white p-2 shadow-lg">
                    <div class="border-b border-gray-100 px-3 py-2">
                        <p class="text-sm font-medium">{{ auth()->user()->name }}</p>
                        <p class="text-xs text-gray-500">Administrator instansi</p>
                    </div>
                    <form method="POST" action="{{ route('logout') }}" class="mt-2">
                        @csrf
                        <button type="submit" class="flex w-full items-center gap-2 rounded-lg bg-brand-50 px-3 py-2.5 text-sm text-brand-700 hover:bg-brand-100">
                            <x-icon name="log-out" /> Keluar dari akun
                        </button>
                    </form>
                </div>
            </details>
        </aside>

        <main class="flex min-w-0 flex-1 flex-col">
            <header class="border-b border-gray-200 px-5 py-3 lg:hidden">
                <div class="flex items-center justify-between gap-3">
                    <a href="{{ route('ringkasan.index') }}" class="flex items-center gap-2 text-sm font-semibold">
                        <span class="flex size-8 items-center justify-center rounded-lg bg-brand-600 text-white"><x-icon name="logo" /></span>
                        Tuntas Laporan
                    </a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="rounded-lg px-3 py-2 text-xs text-gray-600 hover:bg-gray-50">Keluar</button>
                    </form>
                </div>
                <nav aria-label="Navigasi utama" class="mt-3 flex flex-wrap gap-1 text-sm sm:flex-nowrap sm:overflow-x-auto">
                    @foreach ($navItems as [$route, $icon, $label])
                        @php($active = request()->routeIs($route) || ($route === 'review.index' && request()->routeIs('aduan.review')))
                        <a href="{{ route($route) }}" @if ($active) aria-current="page" @endif
                            @class(['flex shrink-0 items-center gap-1.5 rounded-lg px-3 py-2', 'bg-brand-50 font-medium text-brand-700' => $active, 'text-gray-700 hover:bg-gray-50' => ! $active])>
                            <x-icon :name="$icon" class="size-4" /> {{ $label }}
                        </a>
                    @endforeach
                </nav>
            </header>
            {{ $slot }}
        </main>
    </div>

    <form id="refresh-form" method="POST" action="{{ route('refresh.store') }}" data-status-url="{{ route('refresh.show') }}"
        data-status='@json(\App\Jobs\RefreshData::current())'>
        @csrf
    </form>

    <dialog id="refresh-dialog" aria-labelledby="refresh-title" class="m-auto w-full max-w-md rounded-xl p-0 shadow-2xl backdrop:bg-gray-900/40">
        <div class="p-6">
            <div class="flex items-center gap-3">
                <span data-refresh-spinner class="size-6 animate-spin rounded-full border-2 border-brand-100 border-t-brand-600"></span>
                <h2 id="refresh-title" class="text-lg font-semibold">Memperbarui data</h2>
            </div>
            <p class="mt-4 text-sm text-gray-800" data-refresh-label aria-live="polite">Memulai...</p>
            <div class="mt-3 h-1.5 rounded-full bg-gray-100">
                <div class="h-1.5 rounded-full bg-brand-600 transition-all" style="width: 0%" data-refresh-bar></div>
            </div>
            <p class="mt-3 text-xs text-gray-500" data-refresh-hint>Mengambil data TikTok, Instagram dan Threads lalu mengklasifikasi dengan AI. Bisa 10–40 menit. Sembunyikan untuk tetap bekerja; proses jalan terus di latar.</p>
            <ul class="mt-3 space-y-1 text-xs text-red-700" data-refresh-errors></ul>
            <div class="mt-5 flex justify-end gap-2">
                <button type="button" data-refresh-stop class="mr-auto rounded-lg px-4 py-2 text-sm text-red-700 hover:bg-red-50">Hentikan proses</button>
                <button type="button" data-refresh-close class="rounded-lg border border-gray-200 px-4 py-2 text-sm hover:border-gray-300">Sembunyikan</button>
                <button type="button" data-refresh-reload hidden class="rounded-lg bg-brand-600 px-4 py-2 text-sm text-white hover:bg-brand-700">Muat ulang halaman</button>
            </div>
        </div>
    </dialog>
</x-layouts.base>
