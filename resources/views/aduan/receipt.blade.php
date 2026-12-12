<x-layouts.citizen title="Aduan diterima">
    <div class="py-3 text-center">
        <span class="mx-auto mb-4 grid size-14 place-items-center rounded-full bg-brand-50 text-brand-700"><x-icon name="shield-check" class="size-7" /></span>
        <h1 class="text-2xl font-semibold">Aduan diterima</h1>
        <p class="mt-2 text-sm leading-6 text-gray-600">Aduan Anda masuk ke antrean tinjauan petugas.</p>
    </div>
    <div class="my-5 rounded-xl border border-brand-100 bg-brand-50 p-4 text-center">
        <p class="text-xs font-medium text-brand-700">Kode pelacakan pribadi</p>
        <p id="receipt-code" class="mt-2 select-all break-all font-mono text-lg font-semibold">{{ $code }}</p>
        <button hidden id="copy-receipt" type="button" class="aduan-secondary mt-3" aria-live="polite">Salin kode</button>
    </div>
    <p class="text-sm leading-6 text-gray-600">Simpan kode ini. Siapa pun yang memegangnya bisa melihat perkembangan aduan.</p>
    <form method="POST" action="{{ route('aduan.track') }}" class="mt-5">
        @csrf <input type="hidden" name="code" value="{{ $code }}">
        <button class="aduan-primary w-full">Cek status aduan <x-icon name="arrow-right" /></button>
    </form>
</x-layouts.citizen>
