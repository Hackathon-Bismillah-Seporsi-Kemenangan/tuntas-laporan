<x-layouts.base title="Masuk">
    <div class="grid min-h-screen lg:grid-cols-[520px_1fr]">
        <section class="hidden flex-col border-r border-brand-100 bg-brand-50 p-12 lg:flex">
            <div class="flex items-center gap-3">
                <span class="flex size-9 items-center justify-center rounded-lg bg-brand-100 text-brand-600"><x-icon name="logo" class="size-5" /></span>
                <span class="text-xl font-semibold">Tuntas Laporan</span>
            </div>

            <div class="my-auto">
                <p class="text-xs tracking-wide text-brand-700 uppercase">Pemerintah Kabupaten Jember</p>
                <h1 class="mt-12 text-5xl leading-tight font-semibold">Dari suara warga, menuju tindakan nyata.</h1>
                <p class="mt-6 text-gray-600">Satu ruang kerja untuk memahami laporan warga dan mengawal tindak lanjut layanan publik.</p>

                <ul class="mt-12 space-y-6 text-sm">
                    <li class="flex gap-4">
                        <x-icon name="map-pin" class="size-5 text-brand-600" />
                        <div><p class="font-semibold">Terhubung dengan wilayah</p><p class="mt-1 text-xs text-gray-600">Pantau laporan di 31 kecamatan Jember.</p></div>
                    </li>
                    <li class="flex gap-4">
                        <x-icon name="layers" class="size-5 text-brand-600" />
                        <div><p class="font-semibold">Fokus pada prioritas</p><p class="mt-1 text-xs text-gray-600">Temukan isu yang paling perlu ditangani.</p></div>
                    </li>
                    <li class="flex gap-4">
                        <x-icon name="shield-check" class="size-5 text-brand-600" />
                        <div><p class="font-semibold">Privasi tetap terjaga</p><p class="mt-1 text-xs text-gray-600">Informasi warga ditampilkan secara anonim.</p></div>
                    </li>
                </ul>
            </div>

            <p class="text-xs tracking-wide text-brand-700 uppercase">Tuntas Laporan / Pemkab Jember</p>
        </section>

        <section class="flex flex-col px-6 py-10 sm:px-16">
            <p class="flex items-center justify-end gap-2 text-xs text-gray-500"><x-icon name="lock" class="size-3.5 text-brand-600" /> Ruang kerja internal</p>

            <div class="mx-auto my-auto w-full max-w-sm">
                <h2 class="text-3xl font-semibold">Selamat datang kembali</h2>
                <p class="mt-3 text-sm text-gray-600">Masuk untuk memantau dan menindaklanjuti laporan warga.</p>

                <form method="POST" action="{{ url('/login') }}" class="mt-8 space-y-5">
                    @csrf

                    <div>
                        <label for="email" class="text-sm">Email instansi</label>
                        <div class="relative mt-2">
                            <x-icon name="mail" class="pointer-events-none absolute top-1/2 left-4 -translate-y-1/2 text-gray-500" />
                            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username" placeholder="nama@jemberkab.go.id"
                                class="w-full rounded-lg border border-gray-300 py-3 pr-4 pl-11 text-sm focus:border-brand-500 focus:ring-2 focus:ring-brand-100 focus:outline-none">
                        </div>
                        @error('email')
                            <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="password" class="text-sm">Kata sandi</label>
                        <div class="relative mt-2">
                            <x-icon name="lock" class="pointer-events-none absolute top-1/2 left-4 -translate-y-1/2 text-gray-500" />
                            <input id="password" name="password" type="password" required autocomplete="current-password" placeholder="Masukkan kata sandi"
                                class="w-full rounded-lg border border-gray-300 py-3 pr-12 pl-11 text-sm focus:border-brand-500 focus:ring-2 focus:ring-brand-100 focus:outline-none">
                            <button type="button" data-toggle-password="password" aria-label="Tampilkan kata sandi" aria-pressed="false" class="absolute top-1/2 right-3 -translate-y-1/2 rounded p-1 text-gray-500 hover:text-gray-800">
                                <x-icon name="eye" />
                            </button>
                        </div>
                    </div>

                    <label class="flex items-center gap-2 text-xs text-gray-600">
                        <input type="checkbox" name="remember" class="size-4 rounded border-gray-300 accent-brand-600"> Ingat saya di perangkat ini
                    </label>

                    <button type="submit" class="w-full rounded-lg bg-brand-600 py-3 text-sm font-medium text-white hover:bg-brand-700 focus:ring-2 focus:ring-brand-200 focus:outline-none">Masuk ke dashboard</button>
                </form>

                <div class="mt-8 text-center text-xs text-gray-600">
                    <div class="mb-5 flex flex-wrap items-center justify-center gap-2">
                        <a href="{{ route('aduan.create') }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-brand-50 px-4 text-sm font-medium text-brand-700 hover:bg-brand-100">Buat aduan warga <x-icon name="arrow-right" /></a>
                        <a href="{{ route('aduan.track') }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-gray-200 px-4 text-sm font-medium text-gray-700 hover:bg-gray-50">Lacak aduan</a>
                    </div>
                    <p>Belum memiliki akun atau kesulitan masuk?</p>
                    <p class="mt-2 text-sm text-brand-700">Hubungi administrator</p>
                    <p class="mt-2 text-gray-500">Akun disediakan oleh administrator instansi.</p>
                </div>
            </div>

            <p class="flex items-center justify-center gap-2 text-xs text-gray-500"><x-icon name="shield-check" class="size-3.5" /> Akses aman. Identitas warga tetap terlindungi.</p>
        </section>
    </div>
</x-layouts.base>
