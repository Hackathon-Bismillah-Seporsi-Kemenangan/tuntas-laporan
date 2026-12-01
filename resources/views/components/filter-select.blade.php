@props(['name', 'label', 'options', 'value' => null, 'icon' => null])

{{-- Native select styled as a pill; submits its form on change. --}}
<div class="relative">
    @if ($icon)
        <x-icon :name="$icon" class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-gray-600" />
    @endif
    <select name="{{ $name }}" aria-label="{{ $label }}" data-autosubmit
        {{ $attributes->class(['appearance-none rounded-lg border border-gray-200 bg-white py-2.5 pr-9 text-sm hover:border-gray-300 focus:border-brand-500 focus:ring-2 focus:ring-brand-100 focus:outline-none', $icon ? 'pl-10' : 'pl-3.5']) }}>
        @if ($label !== null)
            <option value="">{{ $label }}</option>
        @endif
        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected((string) $value === (string) $optionValue)>{{ $optionLabel }}</option>
        @endforeach
    </select>
    <x-icon name="chevron-down" class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-gray-600" />
</div>
