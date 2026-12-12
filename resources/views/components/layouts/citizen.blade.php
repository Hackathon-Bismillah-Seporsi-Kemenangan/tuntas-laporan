@props(['title'])
<x-layouts.base :title="$title" script="resources/js/aduan.js">
    <div lang="id" class="min-h-dvh bg-white sm:bg-stone-50">
        <header class="border-b border-gray-200 bg-white">
            <div class="mx-auto flex max-w-3xl items-center justify-between gap-3 px-5 py-3 sm:px-8">
                <a href="{{ route('aduan.create') }}" class="flex items-center gap-2 font-semibold tracking-tight">
                    <span class="grid size-9 place-items-center rounded-xl bg-brand-600 text-white"><x-icon name="logo" class="size-5" /></span>
                    Tuntas Laporan
                </a>
                <a href="{{ auth()->check() ? route('aduan.review') : route('login') }}" class="inline-flex min-h-11 items-center gap-1 text-xs font-medium text-brand-700">{{ auth()->check() ? 'Ruang petugas' : 'Masuk petugas' }} <x-icon name="arrow-up-right" /></a>
            </div>
        </header>
        <main class="mx-auto max-w-xl px-5 py-6 sm:py-10">
            <nav aria-label="Layanan warga" class="mb-6 grid grid-cols-2 gap-1 rounded-xl bg-stone-100 p-1 text-sm font-medium">
                @foreach (['aduan.create' => 'Buat aduan', 'aduan.track' => 'Lacak aduan'] as $route => $label)
                    @php($active = request()->is($route === 'aduan.track' ? 'aduan/lacak' : 'aduan') || ($route === 'aduan.create' && request()->routeIs('aduan.receipt')))
                    <a href="{{ route($route) }}" @if ($active) aria-current="page" @endif @class(['flex min-h-11 items-center justify-center gap-2 rounded-lg', 'bg-white text-brand-700 shadow-sm' => $active, 'text-gray-600' => !$active])>
                        <x-icon :name="$route === 'aduan.track' ? 'search' : 'message-circle'" /> {{ $label }}
                    </a>
                @endforeach
            </nav>
            <div class="sm:rounded-2xl sm:border sm:border-gray-200 sm:bg-white sm:p-7">{{ $slot }}</div>
        </main>
    </div>
</x-layouts.base>
