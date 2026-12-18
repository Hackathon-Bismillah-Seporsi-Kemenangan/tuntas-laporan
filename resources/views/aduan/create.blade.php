<x-layouts.citizen title="Buat aduan">
    <div class="flex items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold tracking-tight">Buat aduan</h1>
        <a href="{{ route('aduan.track') }}" class="inline-flex min-h-11 items-center gap-1 text-[13px] font-medium text-brand-700">Aduan saya <x-icon name="chevron-right" class="size-[15px]" /></a>
    </div>
    <p class="mt-2 text-sm leading-6 text-gray-600">Foto, jelaskan lokasi dan masalahnya.</p>

    <form id="citizen-form" method="POST" action="{{ route('aduan.store') }}" enctype="multipart/form-data" class="mt-6 space-y-5">
        @csrf
        <input type="hidden" name="submission" value="{{ old('submission', $nonce) }}">
        <div id="submission-error" role="alert" tabindex="-1" @if (!$errors->any()) hidden @endif class="rounded-xl bg-red-50 p-3 text-sm text-red-800">{{ $errors->first() }}</div>

        {{-- Lampiran: pilih foto atau video dulu, lalu kamera atau galeri. Tanpa JS kedua input tampil apa adanya. --}}
        <fieldset class="space-y-2">
            <legend class="text-[13px] text-gray-900">Foto atau video (opsional)</legend>
            <div class="space-y-3 rounded-lg border border-dashed border-gray-200 bg-slate-50 p-3">
                <div id="media-choice" hidden class="grid grid-cols-2 gap-2">
                    <button class="inline-flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2.5 text-sm text-brand-700 justify-center aria-pressed:border-brand-700 aria-pressed:bg-brand-50" type="button" data-media="photo" aria-pressed="false"><x-icon name="camera" class="size-[18px]" /> Foto</button>
                    <button class="inline-flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2.5 text-sm text-brand-700 justify-center aria-pressed:border-brand-700 aria-pressed:bg-brand-50" type="button" data-media="video" aria-pressed="false"><x-icon name="video" class="size-[18px]" /> Video</button>
                </div>

                <div data-media-panel="photo" class="space-y-2">
                    <input id="report-photo" name="photo" type="file" aria-label="Pilih foto lokasi" aria-describedby="photo-hint" accept="image/jpeg,image/png" class="block max-w-full text-sm file:mr-2 file:rounded-lg file:border file:border-gray-200 file:bg-white file:px-3 file:py-2">
                    <div id="photo-controls" hidden class="flex flex-wrap gap-2">
                        <button class="inline-flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2.5 text-sm text-brand-700" type="button" data-camera><x-icon name="camera" class="size-[18px]" /> Ambil foto</button>
                        <button class="inline-flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2.5 text-sm text-brand-700" type="button" data-gallery><x-icon name="image" class="size-[18px]" /> Pilih dari galeri</button>
                        <input hidden id="report-camera" type="file" accept="image/*" capture="environment">
                    </div>
                    <div id="photo-preview" hidden class="flex items-center gap-3">
                        <img alt="Pratinjau foto lokasi" class="size-16 rounded-lg object-cover">
                        <button type="button" class="aduan-secondary" data-remove>Hapus foto</button>
                    </div>
                    <p id="photo-hint" class="text-xs text-gray-500">Satu foto JPG atau PNG, maksimal 6 MB. Lokasi dari foto (jika ada) otomatis dipakai di peta.</p>
                </div>

                {{-- Video dikompres otomatis di server sebelum disimpan. --}}
                <div data-media-panel="video" class="space-y-2">
                    <input id="report-video" name="video" type="file" aria-label="Pilih video lokasi" aria-describedby="video-hint" accept="video/mp4,video/quicktime,video/3gpp,video/webm" class="block max-w-full text-sm file:mr-2 file:rounded-lg file:border file:border-gray-200 file:bg-white file:px-3 file:py-2">
                    <div id="video-controls" hidden class="flex flex-wrap gap-2">
                        <button class="inline-flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2.5 text-sm text-brand-700" type="button" data-video-camera><x-icon name="video" class="size-[18px]" /> Rekam video</button>
                        <button class="inline-flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2.5 text-sm text-brand-700" type="button" data-video-gallery><x-icon name="image" class="size-[18px]" /> Pilih dari galeri</button>
                        <input hidden id="report-video-camera" type="file" accept="video/*" capture="environment">
                    </div>
                    <div id="video-preview" hidden class="flex items-center gap-3">
                        <video data-video-thumb muted playsinline preload="metadata" class="size-16 shrink-0 rounded-lg bg-stone-900 object-cover"></video>
                        <span class="min-w-0 flex-1 truncate text-sm text-gray-700" data-video-name></span>
                        <button type="button" class="aduan-secondary" data-video-remove>Hapus video</button>
                    </div>
                    <p data-video-error hidden role="alert" class="text-xs text-red-700"></p>
                    <p id="video-hint" class="text-xs text-gray-500">MP4, MOV, 3GP, atau WebM, maksimal 25 MB dan 60 detik (rekam ±10 detik saja). Video dikompres otomatis.</p>
                </div>
            </div>
        </fieldset>

        <div class="space-y-3">
            <h2 id="location-heading" class="text-[13px] text-gray-900">Di mana masalahnya? <span class="text-brand-700" aria-hidden="true">*</span></h2>
            <input type="hidden" name="latitude" value="{{ old('latitude') }}">
            <input type="hidden" name="longitude" value="{{ old('longitude') }}">
            <section hidden id="complaint-location" data-boundaries="{{ asset('geo/jember-kecamatan.geojson') }}" data-outline="{{ asset('geo/jember-batas.geojson') }}" aria-labelledby="location-heading" class="space-y-3">
                <div data-map role="region" aria-label="Peta lokasi kejadian di Kabupaten Jember" class="relative isolate h-56 overflow-hidden rounded-lg border border-gray-200 bg-stone-100"></div>
                <button type="button" data-locate class="aduan-secondary w-full disabled:opacity-60"><x-icon name="map-pin" /> Gunakan lokasi saya</button>
                <p role="status" aria-live="polite" data-location-status class="text-xs leading-5 text-gray-500">Tekan Gunakan lokasi saya untuk membuka peta, atau isi alamat secara manual.</p>
            </section>
            <label class="block text-[13px]">Kecamatan
                <select name="kecamatan" required class="aduan-field">
                    <option value="">Pilih kecamatan</option>
                    @foreach (array_keys(config('jember.kecamatan')) as $district)
                        <option @selected(old('kecamatan') === $district)>{{ $district }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block text-[13px]">Patokan lokasi atau alamat
                <input name="landmark" required maxlength="200" value="{{ old('landmark') }}" placeholder="Contoh, depan pintu timur Pasar Ambulu" class="aduan-field">
            </label>
            <p class="text-xs text-gray-500">Tuliskan patokan dan kecamatan di Jember.</p>
        </div>

        <div>
            <label class="block text-[13px]">Apa masalahnya dan mengapa perlu ditangani? <span class="text-brand-700" aria-hidden="true">*</span>
                <textarea name="description" required minlength="10" maxlength="2000" rows="4" placeholder="Jelaskan kondisi masalah dan alasan perlu ditangani." class="aduan-field">{{ old('description') }}</textarea>
            </label>
            {{-- Suara ke teks: direkam di browser, diubah jadi teks oleh server Whisper kita. --}}
            <div id="voice-input" hidden data-url="{{ route('aduan.transcribe') }}" class="mt-2 flex items-center gap-3">
                <button type="button" class="aduan-secondary shrink-0 aria-pressed:border-brand-700 aria-pressed:bg-brand-50" data-voice aria-pressed="false"><x-icon name="mic" /> <span data-voice-label>Bicara</span></button>
                <p role="status" aria-live="polite" class="text-xs leading-5 text-gray-500" data-voice-status>Tekan Bicara untuk mengisi penjelasan dengan suara.</p>
            </div>
            <p class="mt-2 text-xs text-gray-500">Jangan sertakan data pribadi pada foto atau penjelasan.</p>
        </div>

        <label class="block text-[13px]">Email <span class="text-gray-500">(opsional)</span>
            <input name="email" type="email" maxlength="255" autocomplete="email" value="{{ old('email') }}" placeholder="nama@contoh.com" class="aduan-field">
            <span class="mt-2 block text-xs text-gray-500">Kami kirim kode pelacakan dan kabar saat aduan selesai ditangani.</span>
        </label>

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
