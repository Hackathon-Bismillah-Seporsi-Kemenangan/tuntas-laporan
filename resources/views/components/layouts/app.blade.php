@props(['title' => null, 'reportCount' => null])

<x-layouts.base :title="$title">
    <div class="flex min-h-screen">
        <aside class="sticky top-0 hidden h-screen w-52 shrink-0 flex-col border-r border-gray-200 px-4 py-6 lg:flex">
            <a href="{{ route('laporan.index') }}" class="flex items-center gap-2 px-2">
                <span class="flex size-8 items-center justify-center rounded-lg bg-brand-600 text-white"><x-icon name="logo" /></span>
                <span class="text-[15px] font-semibold whitespace-nowrap">Tuntas Laporan</span>
            </a>
            <p class="mt-8 px-2 text-xs tracking-wide text-gray-500 uppercase">Pemkab Jember</p>

            <nav class="mt-4 space-y-1 text-sm">
                {{-- Only Laporan is built; the others are planned pages. --}}
                <span class="flex cursor-not-allowed items-center gap-3 rounded-lg px-3 py-2.5 text-gray-400" title="Segera hadir"><x-icon name="grid" class="size-5" /> Ringkasan</span>
                <a href="{{ route('laporan.index') }}" class="flex items-center gap-3 rounded-lg bg-brand-50 px-3 py-2.5 font-medium text-brand-700" aria-current="page">
                    <x-icon name="messages" class="size-5" /> Laporan
                    @if ($reportCount !== null)
                        <span class="ml-auto text-xs">{{ $reportCount }}</span>
                    @endif
                </a>
                <span class="flex cursor-not-allowed items-center gap-3 rounded-lg px-3 py-2.5 text-gray-400" title="Segera hadir"><x-icon name="map" class="size-5" /> Peta</span>
                <span class="flex cursor-not-allowed items-center gap-3 rounded-lg px-3 py-2.5 text-gray-400" title="Segera hadir"><x-icon name="layers" class="size-5" /> Isu</span>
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

        <main class="min-w-0 flex-1">
            {{ $slot }}
        </main>
    </div>
</x-layouts.base>
