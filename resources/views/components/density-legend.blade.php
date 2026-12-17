@php
    // Single source for the "Kepadatan" color scale; app.js reads it from data-density-scale.
    $scale = [
        ['min' => 1, 'label' => '1–5', 'color' => '#fed7b5'],
        ['min' => 6, 'label' => '6–12', 'color' => '#fdb47c'],
        ['min' => 13, 'label' => '13–24', 'color' => '#f98b47'],
        ['min' => 25, 'label' => '25–36', 'color' => '#e8611f'],
        ['min' => 37, 'label' => '37+', 'color' => '#c2410c'],
    ];
@endphp

<div data-map-legend="kepadatan" data-density-scale='@json($scale)' hidden
    class="absolute bottom-5 left-5 z-[400] rounded-lg border border-gray-200 bg-white p-4 text-xs shadow-sm">
    <p class="mb-3 text-sm">Jumlah laporan per kecamatan</p>
    <div class="flex">
        @foreach ($scale as $step)
            <div class="w-11">
                <span class="block h-3" style="background: {{ $step['color'] }}"></span>
                <span class="mt-2 block text-[10px] text-gray-500">{{ $step['label'] }}</span>
            </div>
        @endforeach
    </div>
    <p class="mt-3 text-[11px] text-gray-500">Klik kecamatan untuk memperbesar wilayahnya.</p>
</div>
