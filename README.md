<div align="center">

# QA Assistant

**Uji website lebih cepat. Temukan masalah lebih jelas.**

MVP otomasi QA yang merayapi website, memeriksa halaman dan resource, lalu menyusun laporan web dan PDF yang mudah dibaca.

![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)
![Node.js](https://img.shields.io/badge/Node.js-22%2B-339933?logo=node.js&logoColor=white)
![Playwright](https://img.shields.io/badge/Browser-Playwright-2EAD33?logo=playwright&logoColor=white)
![Database](https://img.shields.io/badge/Database-MySQL-4479A1?logo=mysql&logoColor=white)

</div>

---

## Tentang

QA Assistant membantu tim menguji website secara manual sesuai kebutuhan tanpa harus membuka setiap halaman satu per satu. Buat project dengan base URL, atur batas crawl, lalu jalankan pemeriksaan dari dashboard.

Crawler mengikuti link internal dengan batas halaman, kedalaman, dan jeda request. Hasil tiap run mencakup status halaman, link rusak, error JavaScript, request gagal, serta screenshot.

## Fitur

- **Manajemen project** — simpan base URL dan konfigurasi crawl.
- **Crawl terkendali** — batasi jumlah halaman, kedalaman, jeda request, dan aturan `robots.txt`.
- **Login otomatis** — dukung form username/password serta alur login Google dengan sesi Playwright terenkripsi.
- **Pemeriksaan website** — temukan broken link, HTTP error, redirect loop, console error, dan request gagal.
- **Issue yang mudah ditindaklanjuti** — lihat severity, penjelasan, expected vs actual, dan saran perbaikan.
- **Bantuan Gemini opsional** — buat penjelasan issue lebih spesifik dengan batas penggunaan per run dan cache.
- **Screenshot halaman** — simpan hasil visual untuk tiap halaman yang dicrawl.
- **Laporan PDF** — unduh ringkasan, issue, dan lampiran screenshot. PDF untuk run besar dibuat melalui queue.
- **Worker terpisah** — jalankan Playwright Chromium sebagai proses Node.js yang mengambil pekerjaan dari database.

## Gambaran arsitektur

```mermaid
flowchart LR
    A[Dashboard Laravel] -->|Buat run| B[Database MySQL]
    B -->|Queue job| C[Laravel queue worker]
    C -->|Buat worker job| B
    D[Node.js + Playwright] -->|Ambil job dan simpan hasil| B
    B -->|Polling status| A
    A --> E[Laporan HTML / PDF]
```

## Teknologi

| Bagian | Teknologi |
| --- | --- |
| Backend dan dashboard | Laravel 13, Blade, Alpine.js, Tailwind CSS 4 |
| Browser automation | Node.js 22+, Playwright, Chromium |
| Database | MySQL |
| Queue | Laravel database queue |
| Laporan PDF | `barryvdh/laravel-dompdf` |
| Test | PHPUnit dan Node.js test runner |

## Persyaratan

- PHP 8.3 atau lebih baru dan Composer
- Node.js 22 atau lebih baru dan npm
- MySQL 8+
- Chromium yang dipasang melalui Playwright

## Menjalankan secara lokal

### 1. Siapkan Laravel

Buat database MySQL bernama `hayqa`, lalu siapkan environment:

```powershell
Copy-Item .env.example .env
composer install
php artisan key:generate
```

Atur koneksi MySQL dan `QA_WORKER_TOKEN` di `.env`. Token yang sama dipakai Laravel dan worker; jangan commit file `.env`.

Jalankan migration dan siapkan asset:

```powershell
php artisan migrate
npm install
npm run build
```

### 2. Siapkan Playwright

Untuk menyimpan browser Playwright di drive D:, atur variabel environment **sebelum** memasang Chromium:

```powershell
[Environment]::SetEnvironmentVariable('PLAYWRIGHT_BROWSERS_PATH', 'D:\PlaywrightBrowsers', 'User')
```

Tutup dan buka kembali VS Code atau terminal agar variabel tersebut terbaca. Lalu pasang dependency worker dan Chromium:

```powershell
cd worker
npm ci
npx playwright install chromium
```

### 3. Jalankan proses aplikasi

Buka tiga terminal di folder project:

```powershell
# Terminal 1: aplikasi Laravel
php artisan serve
```

```powershell
# Terminal 2: Laravel database queue
php artisan queue:work --tries=1
```

```powershell
# Terminal 3: Node.js Playwright worker
cd worker
node --env-file=../.env src/index.js
```

Buka `http://127.0.0.1:8000` di browser. Di VS Code, worker juga bisa dijalankan lewat **Terminal → Run Task → QA Assistant: Jalankan Worker**.

## Pengaturan opsional

Tambahkan nilai berikut ke `.env` untuk memakai saran Gemini:

```dotenv
GEMINI_API_KEY=
GEMINI_MODEL=gemini-3.5-flash-lite
```

Tanpa API key, dashboard dan pemeriksaan QA tetap bisa digunakan dengan template issue bawaan.

## Test

Jalankan test Laravel dari root project:

```powershell
php artisan test
```

Jalankan test worker dari folder `worker`:

```powershell
npm test
```

`npm test` mengecek Chromium lebih dahulu. Jika browser belum terpasang, jalankan `npx playwright install chromium`.

## Catatan keamanan dan batasan

- Uji hanya website yang kamu miliki atau yang secara eksplisit mengizinkan pengujian.
- Kredensial login project dienkripsi oleh Laravel dan tidak ditampilkan dalam laporan.
- Worker membatasi crawl sesuai pengaturan project dan menyamarkan parameter URL sensitif.
- Login Google dapat memerlukan CAPTCHA atau verifikasi dua langkah; langkah tersebut belum diotomasi.
- Autentikasi multi-user, permission, penjadwalan, visual regression, serta audit aksesibilitas/performa belum termasuk MVP ini.
- Screenshot yang banyak dapat memperbesar PDF, meski gambar dikompresi sebelum di-embed.

## Struktur folder

```text
app/                 Backend Laravel, model, service, dan queue job
database/migrations/ Skema database
resources/views/     Dashboard Blade dan template PDF
routes/              Route aplikasi
tests/               Test Laravel
worker/src/          Worker Node.js dan crawler Playwright
worker/test/         Test worker
```

---

<div align="center">
  Dibuat untuk membantu tim QA menemukan masalah sebelum pengguna menemukannya.
</div>
