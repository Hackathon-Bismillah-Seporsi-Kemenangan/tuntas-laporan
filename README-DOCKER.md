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

Flow sama dengan CariAmbulan: GitHub Actions self-hosted runner berjalan di
VPS, menyalin source ke direktori app, lalu build image di VPS itu sendiri.
Tidak ada GHCR, SSH key CI, user deploy terpisah, atau GitHub secret.

### Cek dulu stack yang sudah jalan

Default direktori app adalah /var/www/tuntas-laporan (ganti lewat repository
variable APP_DIR di Settings > Secrets and variables > Actions > Variables).
Sebelum memasang runner, periksa stack lama di direktori itu:

```sh
cd /var/www/tuntas-laporan
docker compose ls
docker volume ls | grep -i tuntas
grep -E '^(APP_PORT|DB_DATABASE|DB_USERNAME)=' .env
```

compose.yaml memakai project tuntas-laporan dengan volume
tuntas-laporan_postgres-data dan tuntas-laporan_app-storage. Jika data lama ada
di volume atau nama project lain, pindahkan dulu (pg_dump/restore dan salin
foto) sebelum deploy pertama; kalau tidak, stack baru jalan dengan database
kosong. Jangan jalankan docker compose down -v.

### .env di direktori app

.env tidak pernah ditimpa deploy (rsync mengecualikannya). Pastikan berisi:
APP_ENV=production, APP_DEBUG=false, APP_URL=https://DOMAIN, APP_PORT=8000,
APP_KEY, DB_PASSWORD, AUTHOR_HASH_SALT, DB_DATABASE=tuntas_laporan,
DB_USERNAME=tuntas, SESSION_SECURE_COOKIE=true, serta APIFY_TOKEN dan LLM_*.
chmod 600 .env. Jangan mengganti APP_KEY, AUTHOR_HASH_SALT atau DB_PASSWORD pada
instalasi yang sudah berisi data.

### Pasang self-hosted runner

1. GitHub repo > Settings > Actions > Runners > New self-hosted runner > Linux x64.
2. Di VPS, sebagai user non-root yang ada di grup docker dan punya hak tulis ke
   APP_DIR, jalankan perintah download, ./config.sh dan
   sudo ./svc.sh install && sudo ./svc.sh start dari halaman tersebut.
3. Pastikan rsync, curl dan flock terpasang.

Runner di VPS menjalankan kode dari main dengan akses Docker (setara root).
Lindungi main dengan branch protection dan review. Job deploy hanya berjalan
untuk push ke main, tidak untuk PR/fork.

### Domain/HTTPS

Nginx container hanya dipublikasikan pada 127.0.0.1:APP_PORT. Nginx host (yang
memegang 80/443 dan Let's Encrypt) menjadi reverse proxy; contoh ada di
deploy/nginx-vps.conf.example. Header X-Forwarded-Proto harus ditimpa proxy
yang dipercaya.

## 4. CI/CD otomatis

1. Semua push dan PR: build Vite, JS tests, Pint, Pest/PHPUnit, lalu build
   container dan smoke test (PostgreSQL, migrate, /up, /login, nginx -t).
2. Push ke main: job deploy di runner VPS
   - rsync checkout ke APP_DIR (.env, storage/, backups/ tidak disentuh);
   - deploy/release.sh: lock, build app+nginx, cek secret, stop worker,
     pg_dump ke APP_DIR/backups, migrate, recreate app, nginx, worker;
   - health check http://127.0.0.1:APP_PORT/up.

Jika backup gagal, migrasi tidak dijalankan. Jika gagal setelah migrasi,
workflow gagal dan path backup dicetak; tidak ada rollback schema otomatis.

### Operasi di VPS

```sh
cd /var/www/tuntas-laporan
docker compose ps -a
docker compose logs -f nginx app worker
bash deploy/release.sh   # deploy manual dari isi direktori saat ini
```

Rollback: git revert commit bermasalah lalu push ke main (image dibangun ulang),
setelah memastikan schema database kompatibel. Backup di backups/ berisi data
sensitif; kelola retensi dan salinan offsite sendiri.

## 5. Batasan dan kompatibilitas

- Job RefreshData di repo memeriksa keberadaan PID melalui posix_kill(). Worker
  berbagi PID namespace PHP-FPM agar pengecekan itu bekerja pada satu host.
  Isolasi kedua service berkurang; perubahan app memerlukan recreate worker.
  Untuk multi-host, perbaiki aplikasi agar memakai heartbeat database/cache.
- Image web hanya memuat public/ dan aset build. Foto laporan privat tetap
  dilayani PHP melalui controller yang memeriksa akses.
- CI tidak mengeksekusi crawler berbayar atau LLM nyata. Integrasi provider
  membutuhkan konfigurasi secret dan pengujian terpisah.
- Referensi resmi: https://docs.docker.com/reference/cli/docker/compose/up/
  dan https://docs.github.com/en/actions/hosting-your-own-runners
