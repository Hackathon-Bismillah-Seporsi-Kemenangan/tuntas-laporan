@props(['filters', 'placeholder'])

@php
    use App\Enums\Category;
    use App\Enums\PostStatus;
    use App\Enums\Urgency;
@endphp

{{-- Report filters shared by Laporan and Peta. Must sit inside a GET form. --}}
<div {{ $attributes->class(['flex flex-wrap gap-2']) }}>
    <div class="relative w-full sm:w-72">
        <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-gray-600" />
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ $placeholder }}" aria-label="{{ $placeholder }}"
            class="w-full rounded-lg border border-gray-200 py-2.5 pr-3 pl-10 text-sm focus:border-brand-500 focus:ring-2 focus:ring-brand-100 focus:outline-none">
    </div>
    <x-filter-select name="kategori" label="Kategori" :value="$filters['kategori'] ?? null"
        :options="collect(Category::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])" />
    <x-filter-select name="kecamatan" label="Kecamatan" :value="$filters['kecamatan'] ?? null"
        :options="array_combine(array_keys(config('jember.kecamatan')), array_keys(config('jember.kecamatan')))" />
    <x-filter-select name="urgensi" label="Urgensi" :value="$filters['urgensi'] ?? null"
        :options="collect(Urgency::cases())->mapWithKeys(fn ($u) => [$u->value => $u->value.' '.$u->label()])" />
    <x-filter-select name="platform" label="Platform" :value="$filters['platform'] ?? null" :options="config('jember.platforms')" />
    <x-filter-select name="status" label="Status" :value="$filters['status'] ?? null"
        :options="collect(PostStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])" />
</div>
