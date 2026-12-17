# ADUAN WARGA — Dokumentasi Teknis

Kanal aduan langsung dari warga: formulir publik di `/`, pelacakan privat dengan kode, dan tindak lanjut oleh petugas. Warga tidak perlu akun.

File utama:

| Area | File |
|---|---|
| Rute | `routes/web.php` |
| Form & pelacakan | `app/Http/Controllers/CitizenReportController.php`, `resources/views/aduan/{create,receipt,track}.blade.php` |
| Tindak lanjut petugas | `app/Http/Controllers/CitizenReviewController.php`, `resources/views/aduan/review.blade.php` |
| Media | `app/Services/ComplaintPhoto.php`, `app/Services/ComplaintVideo.php` |
| Peta & pilih lokasi | `resources/js/complaint-map.js`, `resources/js/district-at-point.js`, `public/geo/jember-kecamatan.geojson` |
| Skrip form | `resources/js/aduan.js` |
| Email | `app/Mail/CitizenReportReceived.php`, `app/Mail/CitizenReportCompleted.php` |

## 1. Rute dan Akses

| Method | Path | Akses | Fungsi |
|---|---|---|---|
| GET | `/` | Publik | Formulir aduan (halaman utama) |
| GET | `/aduan` | Publik | Redirect ke `/` (tautan lama) |
| POST | `/aduan` | Publik, throttle `8,1` | Simpan aduan |
| GET | `/aduan/diterima` | Publik | Bukti pengiriman + kode dari sesi |
| GET/POST | `/aduan/lacak` | Publik, POST throttle `20,1` | Lacak aduan dengan kode |
| GET | `/aduan/{report}/video` | Publik via **signed URL** 30 menit | Stream video privat |
| GET | `/tinjauan/aduan` | Petugas (`auth`) | Daftar aduan untuk ditinjau |
| PATCH | `/tinjauan/aduan/{report}` | Petugas | Ubah status/kategori/OPD/isu + pesan |
| GET | `/tinjauan/aduan/{report}/foto` | Petugas | Stream foto privat |
| GET | `/tinjauan/aduan/{report}/video` | Petugas | Stream video privat |

## 2. Alur Pengiriman Aduan

1. Warga membuka `/`, mengisi lokasi (peta/GPS/manual), penjelasan, email opsional, dan media opsional (foto/video).
2. `POST /aduan` memvalidasi: `submission` (UUID dari form), `kecamatan` (harus dari daftar resmi), `landmark` ≤200, `description` 10–2.000, `email` opsional, `photo` JPG/PNG ≤6 MB ≤5.500 px, `video` MP4/MOV/3GP/WebM ≤25 MB.
3. **Kode pelacakan** = `TTTT-BBHH-XXXX`: tanggal masuk (WIB) + 4 karakter dari `HMAC-SHA256(token sesi + submission UUID, APP_KEY)` (tanpa `0 O 1 I`). Retry dari form dan sesi yang sama menghasilkan kode yang sama; kalau 4 karakter itu sudah dipakai aduan lain, diambil 4 karakter berikutnya dari HMAC yang sama. Kode lama 20 karakter hex tetap bisa dilacak.
4. `CitizenReport::firstOrCreate` berdasarkan `code_hash = SHA-256(kode)` membuat penyimpanan **idempoten**: satu kode tidak pernah menjadi dua aduan.
5. Foto dan video disimpan di disk privat `local` (`storage/app/private/aduan/`). Video dikompres **sebelum** transaksi DB agar proses ffmpeg tidak menahan lock; media dihapus lagi bila transaksi gagal atau bila retry menemukan aduan yang sudah ada.
6. Kode disimpan di sesi, lalu warga diarahkan ke `/aduan/diterima` (atau menerima JSON `receipt` dari `fetch()`).
7. Bila email diisi dan aduan benar-benar baru dibuat, `CitizenReportReceived` dikirim sekali berisi kode pelacakan.

## 3. Pelacakan

- Kode dinormalisasi (uppercase, buang `-` dan spasi), divalidasi `^[A-F0-9]{20}$`, lalu dicari lewat `code_hash`. Kode asli tidak pernah disimpan.
- Halaman hasil menampilkan status, kecamatan/OPD, tanggal, dan timeline `citizen_report_updates` (terbaru di atas).
- Video diputar lewat signed URL 30 menit yang dibuat server setelah kode yang benar dimasukkan; tanpa tanda tangan route menolak (403).

## 4. Media

### Foto — `ComplaintPhoto::store()`
- Wajib ekstensi GD (`imagecreatefromstring`), jika tidak ada → pesan validasi, bukan crash.
- Piksel di-decode ulang, diputar sesuai EXIF orientation (`exif`), diperkecil maks 1600 px sisi terpanjang (tidak memperbesar), lalu di-encode **WebP q80** (fallback **JPEG q82**).
- Karena hanya piksel yang ditulis ulang, nama file asli, EXIF, dan GPS tidak pernah masuk storage.

### Video — `ComplaintVideo::store()`
- Durasi dibaca `ffprobe`; > 60 detik ditolak dengan pesan validasi.
- `ffmpeg`: skala maks 1280×720 (aspek tetap, tidak memperbesar), H.264 `crf 28` preset `veryfast`, audio AAC 96k, `+faststart` (bisa diputar sebelum unduh selesai), `-map_metadata -1` (metadata/GPS dibuang).
- Hasil `aduan/{uuid}.mp4` disimpan privat; file temp selalu dihapus.
- ffmpeg tidak tersedia/gagal → hanya video itu yang ditolak, aduan tetap bisa dikirim tanpa video.

### Peta & Lokasi — `complaint-map.js`
- Batas 31 kecamatan dari GeoJSON; titik peta dipetakan ke kecamatan dengan `districtAtPoint`.
- Peta **terkunci** saat halaman dibuka (drag, zoom, klik, kontrol zoom mati). Tombol **Gunakan lokasi saya** membuka interaksi dan meminta GPS perangkat.
- Saat foto dipilih, GPS EXIF dibaca di browser dengan `exifr` (event `photo-selected`): marker ditempel, kecamatan dan alamat diisi otomatis. Metadata ini tidak ikut terkirim; server tetap menghapusnya.
- Mengklik peta (setelah unlock) atau memilih kecamatan manual juga memperbarui titik.

## 5. Tindak Lanjut Petugas

- Daftar di `/tinjauan/aduan`, filter per status. Detail ditampilkan di halaman yang sama.
- `update()` memakai row lock + `last_update` (id timeline terakhir) untuk mencegah dua petugas saling menimpa; status hanya boleh maju: `diterima → ditinjau → ditangani → selesai`.
- Pesan untuk warga disamarkan `Privacy::mask` sebelum disimpan.
- Saat status pertama kali menjadi `selesai`, `CitizenReportCompleted` dikirim sekali ke email (bila ada). Kegagalan email tidak membatalkan pembaruan.

## 6. Privasi dan Keamanan

- `code_hash` (SHA-256), bukan kode asli; `email` disimpan terenkripsi (`encrypted` cast) dan `$hidden`.
- Teks aduan dan pesan petugas melewati `Privacy::mask` (`@username`, nomor HP, NIK).
- Media hanya ada di disk privat; akses lewat route yang dijaga (`auth` untuk petugas, signed URL untuk warga) dengan `Cache-Control: private, no-store`.
- CSRF aktif di semua form, rate limit di endpoint kirim/lacak/login.
- Video dan foto selalu di-encode ulang sehingga EXIF/GPS tidak ikut tersimpan.

## 7. Notifikasi Email

| Mailable | Kapan | Isi |
|---|---|---|
| `CitizenReportReceived` | Saat aduan baru dibuat dan email diisi | Kode pelacakan + tautan `/aduan/lacak` |
| `CitizenReportCompleted` | Saat status menjadi `selesai` | Kabar aduan selesai + tautan lacak |

Email dikirim sinkron setelah transaksi commit; error mail dilaporkan ke log (`report()`), tidak menggagalkan aksi warga/petugas. `MAIL_MAILER=log` pada demo menulis email ke `storage/logs/laravel.log`.

## 8. Kebutuhan Server

- Ekstensi PHP: `gd` (foto), `exif` (orientation foto), `fileinfo` (validasi MIME).
- `ffmpeg` dan `ffprobe` tersedia di `PATH` (kompresi video).
- `php.ini`: `upload_max_filesize` ≥ 25M dan `post_max_size` ≥ 32M agar video maksimal bisa masuk.
- Jalankan `php artisan migrate` (tabel aduan, `email`, `video_path`).
- SMTP dikonfigurasi di `.env` bila email ingin benar-benar terkirim.

## 9. Pengujian

```bash
vendor/bin/pest tests/Feature/CitizenReportTest.php   # alur aduan, email, video
vendor/bin/pint --test
npm run build
```

Test kompresi video otomatis di-skip bila `ffmpeg` tidak tersedia; test foto membutuhkan ekstensi GD. Di environment pengembangan tanpa GD/ffmpeg, jalankan bagian test tersebut di server demo.
