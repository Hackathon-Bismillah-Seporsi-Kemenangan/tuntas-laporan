<x-layouts.citizen title="Buat aduan">
    <h1 class="text-2xl font-semibold tracking-tight">Buat aduan</h1>
    <p class="mt-2 text-sm leading-6 text-gray-600">Ceritakan masalah layanan publik yang Anda temui di Jember.</p>
    <form id="citizen-form" method="POST" action="{{ route('aduan.store') }}" enctype="multipart/form-data" class="mt-6 space-y-5">
        @csrf
        <input type="hidden" name="submission" value="{{ old('submission', $nonce) }}">
        <div id="submission-error" role="alert" tabindex="-1" @if (!$errors->any()) hidden @endif class="rounded-xl bg-red-50 p-3 text-sm text-red-800">{{ $errors->first() }}</div>
        <section hidden id="complaint-location" data-boundaries="{{ asset('geo/jember-kecamatan.geojson') }}" aria-labelledby="location-heading" class="space-y-3">
            <h2 id="location-heading" class="text-base font-semibold">Lokasi kejadian</h2>
            <div data-map role="region" aria-label="Peta lokasi kejadian di Kabupaten Jember" class="relative isolate h-56 overflow-hidden rounded-xl border border-gray-200 bg-stone-100"></div>
            <button type="button" data-locate class="aduan-secondary w-full disabled:opacity-60"><x-icon name="map-pin" /> Gunakan lokasi saya</button>
            <p role="status" aria-live="polite" data-location-status class="text-xs leading-5 text-gray-600">Ketuk peta atau gunakan lokasi perangkat untuk mengisi alamat. Anda juga bisa mengisinya secara manual.</p>
        </section>
        <label class="block text-sm font-medium">Kecamatan
            <select name="kecamatan" required class="aduan-field">
                <option value="">Pilih kecamatan</option>
                @foreach (array_keys(config('jember.kecamatan')) as $district)
                    <option @selected(old('kecamatan') === $district)>{{ $district }}</option>
                @endforeach
            </select>
        </label>
        <label class="block text-sm font-medium">Patokan lokasi atau alamat
            <input name="landmark" required maxlength="200" value="{{ old('landmark') }}" placeholder="Contoh, depan pintu timur Pasar Ambulu" class="aduan-field">
        </label>
        <label class="block text-sm font-medium">Apa yang terjadi?
            <textarea name="description" required minlength="10" maxlength="2000" rows="4" placeholder="Ceritakan kondisi dan dampaknya bagi warga sekitar." class="aduan-field">{{ old('description') }}</textarea>
        </label>
        <label class="block text-sm font-medium">Email <span class="font-normal text-gray-500">(opsional)</span>
            <input name="email" type="email" maxlength="255" autocomplete="email" value="{{ old('email') }}" placeholder="nama@contoh.com" class="aduan-field">
            <span class="mt-1 block text-xs text-gray-600">Kami kabari lewat email saat aduan selesai ditangani.</span>
        </label>
        <fieldset class="rounded-xl border border-dashed border-gray-300 bg-stone-50 p-4">
            <legend class="px-1 text-sm font-medium">Foto lokasi <span class="font-normal text-gray-500">(opsional)</span></legend>
            <p id="photo-hint" class="mb-3 text-xs text-gray-600">Satu foto JPG atau PNG, maksimal 6 MB.</p>
            <input id="report-photo" name="photo" type="file" aria-label="Pilih foto lokasi" aria-describedby="photo-hint" accept="image/jpeg,image/png" class="block max-w-full text-sm file:mr-2 file:rounded-lg file:border file:border-gray-200 file:bg-white file:px-3 file:py-2">
            <div id="photo-controls" hidden class="flex flex-wrap gap-2">
                <button class="aduan-secondary" type="button" data-camera>Ambil foto</button>
                <button class="aduan-secondary" type="button" data-gallery>Pilih galeri</button>
                <input hidden id="report-camera" type="file" accept="image/*" capture="environment">
            </div>
            <div id="photo-preview" hidden class="mt-3 flex items-center gap-3">
                <img alt="Pratinjau foto lokasi" class="size-16 rounded-lg object-cover">
                <button type="button" class="aduan-secondary" data-remove>Hapus foto</button>
            </div>
        </fieldset>
        <p class="flex items-start gap-2 text-xs leading-5 text-gray-600"><x-icon name="shield-check" class="mt-0.5 text-brand-700" /> Hindari nama lengkap, nomor pribadi, dan wajah orang dalam cerita atau foto.</p>
        <div class="sticky bottom-0 z-10 border-t border-gray-100 bg-white pt-3 pb-[max(.75rem,env(safe-area-inset-bottom))]">
            <button type="submit" class="aduan-primary w-full">Kirim aduan <x-icon name="arrow-right" /></button>
        </div>
    </form>
    <dialog id="send-confirm" aria-labelledby="confirm-title" class="m-auto w-[calc(100%-2.5rem)] max-w-sm rounded-2xl p-5 shadow-xl backdrop:bg-gray-900/45">
        <h2 id="confirm-title" class="text-xl font-semibold">Kirim aduan ini?</h2>
        <p class="mt-2 text-sm leading-6 text-gray-600">Petugas akan meninjau lokasi dan cerita Anda. Simpan kode yang muncul setelah pengiriman.</p>
        <div class="mt-5 grid grid-cols-2 gap-2"><button type="button" class="aduan-secondary" data-edit>Kembali</button><button type="button" class="aduan-primary" data-send>Ya, kirim</button></div>
    </dialog>
    <dialog id="camera-capture" aria-labelledby="camera-title" class="m-auto w-[calc(100%-2.5rem)] max-w-sm rounded-2xl p-5 shadow-xl backdrop:bg-gray-900/45">
        <h2 id="camera-title" class="text-xl font-semibold">Ambil foto</h2>
        <video autoplay playsinline muted class="mt-3 aspect-[4/3] w-full rounded-xl bg-stone-900 object-cover"></video>
        <div class="mt-5 grid grid-cols-2 gap-2"><button type="button" class="aduan-secondary" data-camera-cancel>Batal</button><button type="button" class="aduan-primary" data-camera-shoot>Jepret</button></div>
    </dialog>
</x-layouts.citizen>
