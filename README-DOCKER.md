# Tuntas Laporan — Nginx, Docker & CI/CD

Overlay untuk repository:
https://github.com/Hackathon-Bismillah-Seporsi-Kemenangan/tuntas-laporan

Salin seluruh isi paket ke root repository, termasuk .github, docker, dan deploy.
Konfigurasi ini menggantikan versi Apache sebelumnya. Tidak perlu memasang PHP,
Composer, Node.js atau PostgreSQL langsung pada VPS.

## 1. Stack

- Nginx: HTTP gateway dan aset statis dari build Vite.
- PHP-FPM 8.4: Laravel 13. Port 9000 hanya di jaringan internal Compose.
- PostgreSQL 16: volume persisten, tanpa port database publik.
- Worker menggunakan image Laravel yang sama, timeout 3700s dan retry_after 3900s.
- Migrasi database dijalankan sebelum app. Di VPS migrasi dijalankan sekali melalui script release.
- PHP 8.4 dipilih karena Pest dan PHPUnit yang terkunci membutuhkan PHP >=8.4.1;
  Vite memakai Node 22.
- Storage/app menyimpan berkas citizen report dan bersifat privat; Nginx hanya
  membawa public/ dalam image-nya, tidak memasang volume berkas laporan.
- APP_KEY, salt, token, dan password tidak disalin ke image.
- Tidak ada Redis, AI container atau scheduler tambahan karena belum diperlukan
  oleh konfigurasi project saat ini.

## 2. Menjalankan di lokal

Prasyarat: Docker Engine/Desktop dan Docker Compose v2 modern.

```sh
cp .env.example .env
```

PowerShell: Copy-Item .env.example .env

Isi nilai berikut pada .env; jangan menggandakan baris yang sudah ada:

```dotenv
APP_NAME="Tuntas Laporan"
APP_ENV=local
APP_DEBUG=false
APP_URL=http://localhost:8000
APP_KEY=
DB_CONNECTION=pgsql
DB_HOST=db
DB_PORT=5432
DB_DATABASE=tuntas_laporan
DB_USERNAME=tuntas
DB_PASSWORD=GANTI_DENGAN_PASSWORD_ACAK
QUEUE_CONNECTION=database
DB_QUEUE_RETRY_AFTER=3900
SESSION_DRIVER=database
CACHE_STORE=database
AUTHOR_HASH_SALT=GANTI_DENGAN_SALT_ACAK
```

Ganti dua placeholder dengan dua nilai rahasia berbeda, misalnya masing-masing
dari openssl rand -hex 32. Pertahankan pengaturan lain dari .env.example.

```sh
docker compose build app nginx
docker compose run --rm -T --no-deps app php artisan key:generate --show
```

Salin hasil base64:... ke APP_KEY. Jangan membagikan atau mengubah kunci setelah
aplikasi memiliki data.

```sh
docker compose up -d --no-build
docker compose ps -a
docker compose logs -f nginx app worker
```

Akses http://localhost:8000; health check http://localhost:8000/up.
Migrate yang exited (0) normal pada Compose lokal. Seeder demo hanya untuk
database lokal baru: docker compose exec app php artisan db:seed

Ollama/LM Studio pada host: ganti LLM_BASE_URL menjadi
http://host.docker.internal:11434/v1 atau port 1234 untuk LM Studio. Pastikan
layanan dapat diakses jaringan Docker tanpa mengeksposnya bebas ke internet.
Jika memakai AI API, isi LLM_BASE_URL, LLM_MODEL, LLM_API_KEY, dan APIFY_TOKEN
sesuai .env.example. Jangan memasukkan token nyata pada workflow.

## 3. Setup VPS sekali (Linux amd64)

Asumsi VPS Ubuntu/Debian dengan akses SSH dari GitHub-hosted runner dan
Docker Engine serta Docker Compose v2 modern sudah terinstal. Install
sesuai panduan distribusi resmi Docker. Image CI dibuat untuk linux/amd64;
VPS ARM64 membutuhkan perubahan pipeline multi-architecture.

Pastikan SSH key-only, firewall yang sesuai, dan gunakan user deploy khusus,
bukan SSH root. Akses Docker group pada dasarnya setara hak root; lindungi user
dan key tersebut, batasi akses repository, dan gunakan VPS khusus.

Contoh sebagai admin VPS (ganti deploy dengan nama user deployment sendiri):

```sh
sudo adduser --disabled-password --gecos "" deploy
sudo usermod -aG docker deploy
sudo install -d -m 0750 -o deploy -g deploy /opt/tuntas-laporan
sudo install -d -m 0700 -o deploy -g deploy /opt/tuntas-laporan/releases
sudo install -d -m 0700 -o deploy -g deploy /opt/tuntas-laporan/backups
```

Jika user sudah ada, lewati adduser. Login ulang setelah penambahan grup agar
permission Docker berlaku. Verifikasi docker version, docker compose version,
dan flock tersedia sebagai user deploy.

### Environment VPS

Upload/copy template .env.example dari repository ke /opt/tuntas-laporan/.env
sebagai user deploy, lalu chmod 600 /opt/tuntas-laporan/.env dan edit secara lokal
di VPS. Isi field yang sama seperti bagian 2 dengan secret VPS berbeda:

- APP_ENV=production
- APP_DEBUG=false
- APP_URL=https://DOMAIN_KAMU (atau http://localhost:8000 untuk tes via tunnel)
- APP_PORT=8000 (atau port lain yang tidak terpakai)
- APP_KEY=base64:<kunci Laravel 32 byte>; buat sekali dengan perintah berikut
  di VPS: printf 'base64:%s\n' "$(openssl rand -base64 32)"
- DB_PASSWORD dan AUTHOR_HASH_SALT: masing-masing openssl rand -hex 32
- DB_USERNAME=tuntas, DB_DATABASE=tuntas_laporan, DB_HOST=db
- SESSION_SECURE_COOKIE=true jika memakai HTTPS
- APIFY_TOKEN, LLM_BASE_URL, LLM_MODEL, LLM_API_KEY serta fallback dari provider
  yang benar jika digunakan.

Jangan commit .env atau letakkan secret di GitHub Actions log. Jangan mengganti
APP_KEY, AUTHOR_HASH_SALT atau password DB pada instalasi yang sudah berisi data
tanpa prosedur migrasi/rotasi yang sesuai. Password role PostgreSQL tidak berubah
hanya karena nilai .env diganti. Konfigurasi awal PostgreSQL memakai role bootstrap;
untuk lingkungan produksi yang mengandung data nyata, gunakan role aplikasi
non-superuser yang di-provision terpisah dan prosedur backup yang sesuai.

### GHCR

Ada dua package:
- ghcr.io/hackathon-bismillah-seporsi-kemenangan/tuntas-laporan:<commit-sha>
- ghcr.io/hackathon-bismillah-seporsi-kemenangan/tuntas-laporan-nginx:<commit-sha>

Jika packages bersifat private, login sebagai user deploy sebelum deployment
pertama memakai personal access token yang punya read:packages dan akses ke kedua
package. Jika organisasi mewajibkan SSO, otorisasi token sesuai kebijakannya.

```sh
docker login ghcr.io
```

Gunakan token sebagai password. Untuk public package, login VPS tidak diperlukan.
CI sendiri memakai GITHUB_TOKEN dengan packages:write. Pastikan organisasi
mengizinkan workflow membuat atau memperbarui kedua package.

### GitHub Actions secrets

Buka Settings > Environments > New environment > production pada repository
GitHub. Tambahkan secrets berikut di environment tersebut:

| Secret | Nilai |
| --- | --- |
| VPS_HOST | IP publik / hostname VPS (IPv4 atau DNS) |
| VPS_USER | deploy atau user deployment |
| VPS_PORT | Port SSH; opsional, default 22 |
| VPS_SSH_KEY | Private key khusus untuk deploy |
| VPS_KNOWN_HOSTS | Baris known_hosts dengan public host key VPS yang telah diverifikasi |

Tambahkan public key pasangan VPS_SSH_KEY ke ~/.ssh/authorized_keys milik user
deploy. Sebaiknya gunakan key Ed25519 khusus CI yang dapat digunakan tanpa prompt
passphrase; simpan private key hanya di environment secret. Jangan meminta atau
mengirim private key ke chat.

VPS_KNOWN_HOSTS bukan public key user deploy. Ini adalah host key server SSH,
misalnya format `SERVER_IP ssh-ed25519 AAAA...` untuk port 22 atau
`[SERVER_IP]:2222 ssh-ed25519 AAAA...` untuk port custom. Dapatkan host public key
dan cocokkan fingerprint dari console VPS yang sudah dipercaya, bukan menerima
hasil ssh-keyscan internet tanpa verifikasi. Workflow menggunakan strict checking.

Batasi environment production hanya untuk main. Jika required reviewer diaktifkan,
deploy membutuhkan approval; bila ingin otomatis penuh, jangan aktifkan gate itu.
Aktifkan branch protection dan required CI checks pada main agar kode yang punya
akses deployment ditinjau. Workflow tidak menjalankan deploy dari PR/fork.

### Domain/HTTPS (recommended sebelum menerima laporan warga)

Nginx container dipublikasikan hanya pada 127.0.0.1:8000. Tidak ada HTTPS
otomatis karena domain dan sertifikat belum diketahui. Gunakan host Nginx sebagai
reverse proxy TLS, atau reverse proxy yang sudah dimiliki.

Contoh konfigurasi host tersedia di deploy/nginx-vps.conf.example. Salin ke
konfigurasi site Nginx host, ganti example.com dan port bila berbeda, arahkan
DNS ke VPS, validasi nginx -t, lalu pasang sertifikat TLS dan redirect HTTP ke
HTTPS menggunakan prosedur hosting/Certbot yang sesuai. Header X-Forwarded-Proto
harus ditimpa proxy yang dipercaya. Jika aplikasi mempunyai rate limiting
berdasarkan IP, konfigurasikan trusted proxies Laravel untuk jaringan proxy
yang benar sebelum menerima trafik publik; jangan percaya sembarang forwarded IP.
Jangan expose database atau PHP-FPM ke internet.

Untuk pengujian tanpa domain, dari komputer lokal gunakan SSH tunnel:
ssh -L 8000:127.0.0.1:8000 deploy@VPS_HOST
kemudian buka http://localhost:8000. Jangan menerima data warga lewat HTTP publik.

## 4. CI/CD otomatis

Push file ke branch main setelah setup di atas.

1. Semua push dan PR ke main: build Vite, JS tests, Laravel Pint dan Pest/PHPUnit
   dengan SQLite in-memory.
2. Untuk PR/branch non-main dan manual run: build PHP-FPM dan Nginx, start
   PostgreSQL, migrate, cek /up, /login dan nginx -t pada runner.
3. Untuk push main: setelah tes lulus, build dan smoke-test kedua image.
   Publish image yang sama persis dari runner (bukan rebuild ulang) ke GHCR
   dengan tag SHA commit. Tag merupakan identitas versi; jangan overwrite tag
   release secara manual (registry tags secara teknis masih mutable).
4. Deploy runner melakukan SSH dengan pinned host key dan mentransfer hanya compose
   manifest dan script deployment. Source, private .env dan database tidak diupload.
5. VPS menarik kedua image, mengecek secret, menghentikan worker lama secara
   graceful, menghentikan HTTP service, membuat pg_dump sebelum migrasi,
   menjalankan migrasi, menyalakan PHP-FPM dan Nginx, verifikasi HTTP,
   lalu menyalakan worker. Pointer current diganti hanya setelah sukses.

Deployment tidak berjalan untuk push branch lain, pull request, atau manual run.
Workflow main serial dan deploy lock di VPS mencegah dua release berjalan bersamaan.
Jika database backup gagal, migrasi tidak dijalankan. Jika deployment gagal setelah
migrasi mulai, workflow gagal, layanan release baru dihentikan, pointer previous
dipertahankan, dan operator harus memeriksa kondisi schema. Tidak ada rollback
schema otomatis yang berisiko menghapus data. Ini deployment satu VPS dengan
downtime singkat saat migrasi; worker dapat perlu waktu hingga 3700 detik untuk
menyelesaikan job aktif sebelum fase downtime dimulai.

### Operasi di VPS

```sh
cd /opt/tuntas-laporan
ls -l current
docker compose --project-name tuntas-laporan --env-file .env --env-file current/images.env -f current/compose.yaml ps -a
docker compose --project-name tuntas-laporan --env-file .env --env-file current/images.env -f current/compose.yaml logs -f nginx app worker
```

Database dump ada di backups/; tiap deployment menyimpan dump baru. Backup
mengandung data sensitif. Lindungi direktori, buat backup offsite terenkripsi
untuk database DAN volume storage/app, serta backup .env secara aman. Kelola
retensi dan disk secara eksplisit. Script tidak menghapus backup lama atau
volume database. Jangan menjalankan compose down --volumes pada VPS.

### Rollback image (manual, setelah memeriksa schema)

```sh
ls -1 /opt/tuntas-laporan/releases
bash /opt/tuntas-laporan/releases/ID_RELEASE/rollback.sh \
  /opt/tuntas-laporan/releases/ID_RELEASE --schema-compatible
```

Pilih ID_RELEASE lama yang valid. Hanya jalankan jika database masih kompatibel
dengan versi aplikasi tersebut. Rollback tidak membatalkan migrasi atau
mengembalikan database secara otomatis. Jika schema tidak kompatibel, DBA harus
menentukan strategi pemulihan (termasuk keputusan mengenai data yang hilang
setelah waktu backup).

Jika deployment pertama gagal setelah membuat app dan belum ada pointer current,
periksa failed release dan log langsung pada VPS; bersihkan container app/nginx/
worker yang gagal (tanpa menghapus volume) atau lakukan recovery manual sebelum
menjalankan deployment lagi. Untuk akses layanan pada failed release, gunakan
compose file dan images.env di direktori releases/ID_RELEASE aktual.

## 5. Batasan dan kompatibilitas

- Job RefreshData di repo memeriksa keberadaan PID melalui posix_kill(). Worker
  berbagi PID namespace PHP-FPM agar pengecekan itu bekerja pada satu host.
  Isolasi kedua service berkurang; perubahan app memerlukan recreate worker.
  Untuk multi-host, perbaiki aplikasi agar memakai heartbeat database/cache.
- Image web hanya memuat public/ dan aset build. Foto laporan privat tetap
  dilayani PHP melalui controller yang memeriksa akses.
- CI tidak mengeksekusi crawler berbayar atau LLM nyata. Integrasi provider
  membutuhkan konfigurasi secret dan pengujian terpisah.
- Belum menjalankan Docker build, nginx -t aktual, GitHub workflow, atau akses VPS
  di lingkungan pembuat paket. YAML, shell syntax dan alur script diuji statis
  serta simulasi command.
- Referensi resmi: https://docs.docker.com/reference/cli/docker/compose/up/
  dan https://docs.github.com/en/actions/use-cases-and-examples/publishing-packages/publishing-docker-images
