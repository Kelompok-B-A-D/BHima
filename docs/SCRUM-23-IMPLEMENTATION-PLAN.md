# SCRUM-23 — Implementation Plan Katalog Produk Hukum JDIH

Status: implementasi teknis selesai; visual QA dan dependency 100 dokumen masih terbuka
Disusun: 1 Desember 2026  
Baseline analisis: `Radian_branch@74e5817`, dibandingkan dengan `origin/main@23d1d68`

## 1. Implementation objective

Menyediakan katalog publik JDIH yang memungkinkan pengguna menelusuri produk hukum, mencari berdasarkan kata kunci, memfilter kategori dan nomor peraturan, membuka detail/ringkasan, membaca PDF atau potongan terindeks, serta mengunduh PDF resmi yang tersedia. Implementasi harus memakai lifecycle dokumen existing, tidak membuat data hukum fiktif, dan tidak membuka file private yang belum layak terbit.

Implementasi diotorisasi pada 1 Desember 2026 untuk dikerjakan langsung di `Radian_branch`, tanpa merge `main`. Keputusan ini menggantikan gate sinkronisasi branch pada rencana awal; risiko divergensi branch tetap dicatat.

## 2. Prasyarat dan gate

### Gate A — requirement

- Jira SCRUM-23 diperbarui dengan description dan acceptance criteria, atau product owner menyetujui UR-01 sampai UR-13 pada review.
- Definisi “100 dokumen” dikunci.
- Kebijakan dokumen dicabut dan dokumen tanpa PDF dikunci.

### Gate B — repository

- Branch implementasi dibuat dari atau diselaraskan dengan `origin/main@23d1d68` atau versi yang lebih baru.
- Working tree diverifikasi bersih sebelum integrasi.
- Perubahan anggota tim pada route, header, home, reference, dan app entry dipertahankan.

### Gate C — data

- Minimal satu PDF resmi nonproduksi/fixture tersedia untuk menguji preview/download.
- Untuk klaim target 100, harus tersedia 100 paket provenance yang lengkap; tanpa itu fitur dapat selesai secara teknis tetapi UR-08 tetap blocked.

## 3. Scope

### In scope

- katalog publik produk hukum JDIH;
- pencarian keyword;
- filter kategori dan nomor peraturan;
- pagination dan reset filter;
- informasi dokumen, ringkasan, status berlaku, dan sumber resmi;
- detail dokumen menggunakan chunks existing;
- inline view dan download PDF lokal yang layak terbit;
- state loading, empty, error, dan PDF unavailable;
- update navigasi publik ke katalog;
- tests, build, formatter, dan dokumentasi operasional;
- backward compatibility untuk link `/rujukan/{key}` dari sitasi asisten.

### Out of scope

- membuat, mengarang, atau mengisi otomatis 100 dokumen;
- scraping yang melanggar robots/rate limit/ketentuan sumber;
- menebak status hukum atau isi pasal;
- OCR untuk PDF scan;
- mengubah algoritme RAG/LLM/analisis sanksi;
- refactor dashboard, konsultasi, pengaduan, anggaran, atau katalog layanan;
- redesign global;
- search engine eksternal/Elasticsearch;
- role/permission baru;
- sinkronisasi otomatis dengan API eksternal yang belum disetujui;
- commit, push, merge, deployment, atau PR tanpa instruksi eksplisit.

## 4. Proposed architecture

```text
Browser
  |
  +-- GET /jdih --------------------------> JdihCatalogController::index
  |                                             |
  +-- GET /api/jdih?q=&category=&number= -----> JdihCatalogController::search
  |                                             |
  |                                       JdihCatalogService
  |                                         /      |       \
  |                           dashboard_records  manifest  knowledge_chunks
  |
  +-- GET /jdih/{key} --------------------> detail (reuse reference view/read model)
  +-- GET /jdih/{key}/baca --------------> inline PDF from private storage
  +-- GET /jdih/{key}/unduh -------------> attachment from private storage
```

### Komponen backend

#### `JdihCatalogService`

Tanggung jawab:

- mengambil hanya `dashboard_records.collection = documents`;
- menggabungkan payload dengan manifest dan ringkasan chunk tanpa mengekspos `file_path`;
- menentukan `is_published`, `has_pdf`, `can_read`, dan `can_download`;
- normalisasi keyword, kategori, dan nomor;
- filtering, sorting, dan pagination untuk maksimum 100 dokumen;
- menyediakan detail read model untuk controller katalog dan route rujukan legacy;
- menyediakan lookup file eligible untuk preview/download.

Service tidak mengubah data, tidak melakukan ingestion, dan tidak memanggil sumber eksternal pada request publik.

#### `JdihCatalogController`

Tanggung jawab:

- validasi input;
- render katalog/detail;
- respons JSON API;
- response file inline/attachment;
- mapping exception ke 404/422/503 yang aman;
- logging error teknis tanpa mengekspos path atau stack trace.

### Komponen frontend

- Blade merender shell, filter, initial data, dan progressive fallback;
- JavaScript page-scoped menangani fetch, URL query string, loading, results, pagination, empty, retry, serta abort request lama;
- seluruh nilai dari API di-escape sebelum masuk `innerHTML`, atau dibangun melalui DOM text nodes;
- header/footer dan token desain existing digunakan kembali.

## 5. User flow

1. Pengguna membuka `/jdih`.
2. Server menampilkan daftar awal dokumen yang layak terbit, kategori dinamis, total, dan pagination.
3. Pengguna mengetik kata kunci atau memilih kategori/nomor.
4. Frontend menyinkronkan filter ke URL dan meminta `/api/jdih`.
5. UI menampilkan skeleton saat menunggu.
6. Jika berhasil, UI menampilkan kartu hasil; jika kosong, empty state dan tombol reset; jika gagal, error state dan retry.
7. Pengguna membuka detail `/jdih/{key}`.
8. Detail menampilkan metadata, status hukum, ringkasan, sumber resmi, dan potongan pasal terindeks.
9. Jika PDF lokal layak terbit tersedia, pengguna memilih “Baca PDF” atau “Unduh PDF”.
10. Jika tidak tersedia, UI menjelaskan dependency tanpa menawarkan file placeholder/fiktif.

## 6. Database design

### Keputusan yang direkomendasikan

Tidak ada migration baru.

### Read model

| Sumber | Field yang dipakai |
| --- | --- |
| `dashboard_records` | `record_key`, `payload`, `file_path`, timestamps |
| Payload dokumen | `title`, `number`, `year`, `category`, `summary`, `filename`, `status`, `extraction`, `updated` |
| `knowledge_chunks` | nama/jenis/nomor/tahun/topik/status, source URL, isi/chunk, halaman PDF |
| `jdih_manifest.csv` | jenis, nomor, tahun, judul, kategori, status, perubahan/pencabutan, URL halaman/PDF, verifikasi |

### Publication eligibility sementara

Kebijakan final menunggu keputusan owner. Default aman yang direkomendasikan:

- record harus `collection = documents`;
- record harus memiliki metadata dasar valid;
- untuk katalog aktif, `payload.status = Terindeks` dan setidaknya satu chunk tersedia;
- `dicabut` boleh tampil hanya sebagai arsip dengan badge dan tidak masuk default active-only bila owner memilih demikian;
- `has_pdf = true` hanya bila `file_path` ada dan file tersedia pada disk `local`;
- file availability tidak boleh ditentukan dari nama file pada payload saja.

### Alasan tanpa migration

- kapasitas existing maksimum 100;
- filter in-memory atas paling banyak 100 read model dapat diprediksi dan mudah diuji;
- menghindari perbedaan fungsi JSON MySQL/SQLite;
- tidak menduplikasi metadata antara tabel domain baru dan `dashboard_records`;
- perubahan schema dapat dipertimbangkan kemudian jika skala dan kebutuhan versioning bertambah.

## 7. API specification

### `GET /jdih`

Render halaman katalog. Query params yang didukung sama dengan API agar URL dapat dibagikan dan tetap berfungsi tanpa JavaScript.

### `GET /api/jdih`

Query parameters:

| Parameter | Aturan |
| --- | --- |
| `q` | opsional, string trim, maksimum 100 karakter |
| `category` | opsional, string maksimum 100, harus cocok dengan kategori tersedia |
| `number` | opsional, string maksimum 100 |
| `page` | integer minimum 1 |
| `per_page` | enum `12`, `24`; default 12 |

Response 200:

```json
{
  "filters": {
    "q": "kesehatan",
    "category": "Pelayanan Kesehatan",
    "number": "17"
  },
  "data": [
    {
      "key": "JDIH-006",
      "title": "Undang-Undang tentang Kesehatan",
      "document_number": "UU No. 17 Tahun 2023",
      "year": 2023,
      "category": "Pelayanan Kesehatan",
      "summary": "...",
      "legal_status": "berlaku",
      "has_pdf": false,
      "detail_url": "/jdih/JDIH-006",
      "read_url": null,
      "download_url": null,
      "official_source_url": "https://..."
    }
  ],
  "meta": {
    "current_page": 1,
    "per_page": 12,
    "total": 1,
    "last_page": 1
  },
  "options": {
    "categories": ["Pelayanan Kesehatan"]
  }
}
```

Response error:

- 422 untuk filter invalid;
- 429 dari throttle;
- 503 dengan pesan publik generik bila query gagal;
- detail error dicatat server-side.

### `GET /jdih/{key}`

- key dibatasi regex `[A-Za-z0-9_-]{1,80}`;
- 200 untuk dokumen yang boleh tampil;
- 404 untuk record non-JDIH, draft/tidak eligible, atau tidak ada;
- render metadata, summary, status, chunks, dan availability actions.

### `GET /jdih/{key}/baca`

- lookup record server-side;
- 404 bila tidak eligible/file tidak ada;
- `Content-Type: application/pdf`;
- `Content-Disposition: inline`;
- `X-Content-Type-Options: nosniff`;
- tidak menerima URL/path dari client.

### `GET /jdih/{key}/unduh`

Sama dengan preview, tetapi `Content-Disposition: attachment` dan nama file aman dibangun dari nomor/judul, bukan mempercayai raw client filename.

## 8. Frontend component structure

```text
resources/views/jdih/index.blade.php
  liquid-header
  catalog hero/summary
  search form
    keyword input
    category select
    regulation number input
    reset button
  catalog state region (aria-live)
    loading skeleton
    results grid
      document card
    empty state
    error state + retry
  pagination
  liquid-footer

resources/views/consultation/reference.blade.php
  existing metadata/status/summary
  add back-to-catalog
  add read/download/unavailable actions
  existing indexed chunks
```

Accessibility requirements:

- setiap input memiliki label;
- status loading/error menggunakan `aria-live` yang tidak berisik;
- fokus dikembalikan ke heading hasil setelah fetch bila sesuai;
- tombol disabled tidak dipakai sebagai satu-satunya penjelasan unavailable;
- focus-visible existing dipertahankan;
- target sentuh minimum 44px;
- reduced motion dihormati.

## 9. Search and filtering mechanism

### Normalisasi

- trim dan collapse whitespace;
- lowercase Unicode untuk perbandingan;
- nomor mempertahankan slash, dash, dan titik yang lazim tetapi tidak diteruskan ke raw SQL;
- keyword tidak dieksekusi sebagai regex;
- q kosong berarti semua dokumen eligible.

### Field pencarian

Keyword dicocokkan terhadap:

- `record_key`;
- judul;
- nomor terformat;
- tahun;
- kategori;
- ringkasan;
- isi chunks terindeks untuk perluasan recall.

Kategori adalah exact match setelah normalisasi. Nomor adalah partial match terhadap nomor mentah dan nomor terformat. Kombinasi filter memakai logika AND; keyword internal memakai OR antarfield.

### Sorting

Default yang direkomendasikan:

1. status aktif sebelum arsip;
2. tahun terbaru;
3. judul alfabetis;
4. key sebagai tie-breaker stabil.

Search result dapat memberi prioritas exact number/title match tanpa memperkenalkan dependency search baru.

### Performance

- service hanya mengambil collection `documents` dan batas kapasitas 100;
- chunks diringkas per document key dalam satu query, menghindari N+1;
- response tidak mengirim isi seluruh chunks;
- API diberi throttle;
- frontend menggunakan `AbortController` dan debounce sekitar 250–350 ms untuk input teks;
- server tetap menjadi sumber validasi dan filter final.

## 10. Document viewing and download mechanism

1. Admin mengunggah PDF ke disk `local` private melalui lifecycle existing.
2. Ingestion memvalidasi dan mengindeks dokumen.
3. Catalog service menentukan eligibility dan keberadaan file.
4. Preview/download controller melakukan lookup ulang pada setiap request; keputusan frontend tidak dipercaya.
5. File dikirim melalui response framework; path absolut tidak pernah masuk JSON/HTML.
6. Bila PDF hilang setelah katalog dirender, endpoint mengembalikan 404 dan halaman menyediakan pesan “dokumen belum tersedia”.
7. URL PDF eksternal hanya boleh menjadi link langsung ke host resmi yang telah diverifikasi. Aplikasi tidak melakukan fetch/proxy untuk mencegah SSRF dan ketergantungan runtime.

Caching file publik perlu diputuskan owner. Default aman: `Cache-Control: private, no-store` sampai kebijakan legal/versioning tersedia. Bila nanti cache publik diaktifkan, ETag/version harus terkait hash file dan status hukum.

## 11. Data sourcing strategy

### Prinsip

- tidak ada dokumen dihitung sebagai resmi hanya karena memiliki judul/nomor;
- tidak ada teks ringkasan/seeder menggantikan PDF resmi;
- setiap dokumen harus dapat ditelusuri ke halaman detail sumber dan file resmi;
- status hukum serta tanggal verifikasi wajib disimpan;
- dokumen dicabut tetap diberi label arsip;
- pasal sanksi memerlukan review manusia.

### Prioritas sumber

1. Database Peraturan JDIH BPK untuk halaman detail, metadata, status, dan file;
2. JDIHN untuk metadata nasional dan URL asal dokumen;
3. JDIH kementerian/lembaga pembentuk;
4. JDIH pemerintah daerah untuk Perda/Perkada;
5. situs resmi instansi untuk SOP.

Referensi resmi: [Database Peraturan JDIH BPK](https://peraturan.bpk.go.id/) dan [dasar hukum JDIHN](https://jdihn.go.id/tentang/dasar-hukum).

### Paket provenance minimum per dokumen

- `doc_key` stabil;
- jenis, nomor, tahun, judul resmi;
- kategori BHIMA yang disetujui;
- status berlaku/diubah/dicabut;
- relasi diubah/dicabut oleh;
- URL halaman detail resmi;
- URL PDF resmi;
- PDF lokal dengan checksum SHA-256;
- tanggal pengambilan dan tanggal verifikasi;
- nama/ID dua reviewer;
- hasil ingestion dan jumlah chunks;
- catatan OCR bila ada.

### Rekonsiliasi target 100

Sebelum target dinyatakan selesai, buat laporan yang membandingkan:

- jumlah manifest;
- jumlah dashboard record JDIH;
- jumlah PDF lokal unik;
- jumlah checksum unik;
- jumlah dokumen terindeks;
- jumlah dokumen lolos review;
- jumlah aktif/diubah/dicabut;
- item yang gagal atau belum lengkap.

Hanya irisan yang lengkap dan lolos kebijakan publikasi yang dihitung sebagai tersedia.

## 12. Files to create

Daftar ini berlaku setelah sinkronisasi dengan `origin/main`; nama akhir dapat menyesuaikan baseline terbaru.

| File | Alasan |
| --- | --- |
| `app/Http/Controllers/JdihCatalogController.php` | Endpoint katalog/detail/preview/download publik yang terisolasi dari controller konsultasi |
| `app/Services/JdihCatalogService.php` | Read model, filter, pagination, eligibility, dan lookup file reusable |
| `resources/views/jdih/index.blade.php` | Halaman katalog mandiri dan seluruh UI states |
| `resources/js/jdih/catalog.js` | Progressive search/filter, loading, empty, error, retry, pagination |
| `tests/Feature/JdihCatalogTest.php` | Cakupan acceptance requirements dan keamanan file |

Tidak direncanakan membuat migration, model Eloquent baru, seed data hukum baru, atau dependency package baru.

## 13. Files to modify

| File | Perubahan | Alasan |
| --- | --- | --- |
| `routes/web.php` | Tambah route `/jdih`, API, detail, baca, unduh sebelum route dashboard generik | Routing publik dan menghindari collision |
| `app/Http/Controllers/ConsultationController.php` | Delegasikan detail legacy ke read model atau arahkan link secara kompatibel | Hindari duplikasi data detail dan jaga sitasi lama |
| `resources/views/consultation/reference.blade.php` | Tambah kembali ke katalog, action PDF, unavailable state | Reuse detail existing |
| `resources/views/partials/liquid-header.blade.php` | Tautkan “Peraturan JDIH” ke route katalog dan active state | Navigasi konsisten di seluruh portal |
| `resources/views/consultation/home.blade.php` | Ubah CTA/arsip regulasi ke katalog dinamis | Menghapus dead-end anchor sebagai entry point utama |
| `resources/js/app.js` | Import modul katalog page-scoped | Mengikuti pola bundle existing tanpa entry Vite baru |
| `README.md` | Dokumentasikan route dan koreksi klaim count berdasarkan data nyata | Operasional dan mencegah klaim 100 yang menyesatkan |

### File conditional, bukan default scope

| File | Hanya diubah bila |
| --- | --- |
| `database/data/jdih_manifest.csv` | Tim memberikan metadata dan sumber resmi yang sudah diverifikasi |
| `database/seeders/LegalKnowledgeSeeder.php` | Ada keputusan eksplisit mengganti fixture pengembangan dengan artefak resmi; tidak untuk mengejar angka |
| `app/Http/Controllers/DashboardDataController.php` | Owner memasukkan penambahan metadata provenance ke scope SCRUM-23 |
| `resources/js/dashboard/app.js` | Form admin harus menangkap URL/status/reviewer sebagai bagian scope yang disetujui |
| `resources/css/app.css` | Utility Tailwind existing tidak cukup; hindari CSS global yang tidak diperlukan |

## 14. Reason for each change

- Controller khusus menjaga controller konsultasi tidak semakin besar dan memisahkan concern katalog.
- Service khusus mencegah query/eligibility logic tersebar antara HTML, API, dan file endpoints.
- Reuse reference view menghindari duplikasi halaman detail dan mempertahankan link sitasi existing.
- Modul JS terpisah menjaga `consultation/app.js` tidak menampung fitur yang tidak terkait.
- Feature test baru memungkinkan pengujian kombinasi filter dan kontrol akses file tanpa menyentuh RAG.
- Tanpa migration/dependency mengurangi risiko integrasi dan sesuai skala 100 dokumen.

## 15. Implementation sequence

1. Dapatkan keputusan manusia dan update traceability matrix dengan AC final.
2. Sinkronkan baseline dengan `origin/main`; audit ulang diff relevan.
3. Tambah feature tests gagal untuk daftar, filter, detail, file, dan security.
4. Implementasikan `JdihCatalogService` dan unit/read-model behavior melalui feature tests.
5. Implementasikan controller dan route katalog/API.
6. Implementasikan preview/download dengan `Storage::fake` tests lebih dahulu.
7. Buat Blade katalog menggunakan header/footer/design tokens existing.
8. Tambah JS progressive enhancement dan UI states.
9. Integrasikan detail reference dan navigasi beranda/header.
10. Uji kombinasi filter, status hukum, missing PDF, missing chunks, dan service failure.
11. Jalankan formatter, syntax checks, build, targeted tests, lalu seluruh test suite.
12. Lakukan visual QA desktop/tablet/mobile dan keyboard.
13. Audit provenance/count data; tandai UR-08 blocked bila dataset belum lengkap.
14. Perbarui README dan kedua dokumen berdasarkan hasil nyata.
15. Berhenti tanpa commit/push/merge kecuali ada instruksi eksplisit.

## 16. Acceptance criteria checklist

Checklist sementara berdasarkan brief pengguna; harus direkonsiliasi dengan Jira:

- [x] `/jdih` menampilkan daftar dari data aktual, tanpa kartu dokumen hardcoded.
- [x] Keyword search menemukan judul, nomor, ringkasan, dan isi terindeks yang relevan.
- [x] Filter kategori bekerja sendiri dan bersama filter lain.
- [x] Filter nomor peraturan bekerja sendiri dan bersama filter lain.
- [x] Filter tersimpan pada URL dan dapat di-reset.
- [x] Hasil dipaginasi stabil dan tidak menduplikasi dokumen.
- [x] Detail menampilkan judul, nomor, tahun, kategori, ringkasan, status, dan sumber resmi.
- [x] Peraturan diubah/dicabut diberi peringatan yang jelas.
- [x] PDF eligible dapat dibaca inline.
- [x] PDF eligible dapat diunduh dengan nama aman.
- [x] Draft/unindexed/non-JDIH/missing file tidak dapat diambil melalui endpoint publik.
- [x] Path private tidak pernah terekspos.
- [x] Loading state tersedia saat request katalog berlangsung.
- [x] Empty state tersedia untuk data kosong/no-result.
- [x] Error state tersedia dengan retry dan tanpa detail teknis.
- [ ] Layout berfungsi pada 390px, 768px, dan 1440px tanpa horizontal overflow.
- [x] Navigasi JDIH pada header/beranda menuju katalog.
- [x] Link sitasi `/rujukan/{key}` tetap berfungsi.
- [x] Tidak ada dependency atau migration baru tanpa persetujuan.
- [x] Tidak ada dokumen/data hukum fiktif ditambahkan.
- [ ] Jumlah 100 hanya dicentang bila 100 paket provenance lengkap tersedia.

## 17. Verification plan

### Automated

- `php artisan test tests/Feature/JdihCatalogTest.php`;
- `php artisan test tests/Feature/JdihAccuracyTest.php tests/Feature/ConsultationRagTest.php`;
- `php artisan test` seluruh suite;
- `vendor/bin/pint --test`;
- `node --check resources/js/jdih/catalog.js`;
- `npm run build`;
- `php artisan route:list --path=jdih`;
- `git diff --check`.

APP_KEY test boleh diberikan melalui process environment dan tidak disimpan ke `.env`/repository.

### Backend scenarios

- empty database;
- 1, 12, 13, dan 100 dokumen;
- kombinasi keyword/category/number;
- Unicode dan whitespace;
- invalid page/per-page/input terlalu panjang;
- record non-JDIH;
- status Menunggu/Memproses/Gagal/Terindeks;
- berlaku/diubah/dicabut;
- file ada/hilang/MIME salah;
- metadata berbahaya di-escape;
- throttle dan simulated exception;
- legacy reference link.

### Browser/visual

- Chrome/Edge pada 390×844, 768×1024, dan 1440×1000;
- keyboard-only navigation;
- focus visible;
- screen reader announcements untuk state;
- no horizontal overflow;
- long title/number/category;
- loading, no-result, error, retry, PDF unavailable;
- prefers-reduced-motion.

### Data/provenance

- URL halaman resmi dapat dibuka;
- URL PDF berasal dari host resmi;
- checksum lokal cocok dengan file yang direview;
- status dan relasi perubahan diverifikasi;
- tidak ada duplicate nomor/tahun/jenis tanpa alasan versioning;
- count manifest/record/file/index/review direkonsiliasi.

Tidak boleh mengklaim keberhasilan MySQL, browser, 100 dokumen, atau sumber resmi sebelum masing-masing pemeriksaan benar-benar dijalankan.

## 18. Definition of Done

SCRUM-23 secara teknis selesai bila:

- seluruh AC final memiliki test/evidence dan status pass;
- katalog, filter, detail, preview/download, dan semua UI states bekerja;
- private storage dan publication eligibility diuji;
- tidak ada regression pada JDIH/RAG/katalog layanan/dashboard;
- Pint, build, targeted tests, dan full suite lulus;
- visual/responsive/accessibility checks selesai;
- dokumentasi route, data policy, dan batasan diperbarui;
- tidak ada data fiktif atau credential masuk diff;
- perubahan ditinjau terhadap baseline `main` terbaru.

Target 100 dokumen hanya selesai bila, selain syarat teknis di atas:

- 100 produk hukum yang definisinya telah disetujui tersedia;
- setiap produk memiliki provenance, PDF resmi, checksum, status, dan review;
- seluruhnya lolos ingestion/availability audit;
- bukti count disimpan dalam laporan verifikasi.

Jika dataset belum tersedia, implementasi teknis dapat berstatus selesai sementara UR-08 tetap **blocked by data dependency**; status issue tidak boleh dinyatakan Done tanpa keputusan product owner.

## 19. Hasil implementasi dan verifikasi (1 Desember 2026)

Implementasi menambahkan read model katalog, controller publik, lima route JDIH, Blade responsif, progressive enhancement JavaScript, integrasi detail lama, akses PDF private terkontrol, dan feature test. Tidak ada migration atau package baru.

Verifikasi yang benar-benar dijalankan:

- `php -l` untuk controller/service terkait: lulus;
- `php artisan route:list --name=jdih`: lima route terdaftar;
- `vendor/bin/pint --test` untuk file PHP baru dan test: lulus;
- `npm run build`: lulus;
- `php artisan test tests/Feature/JdihCatalogTest.php`: 5 test, 42 assertions, tanpa failure;
- `php artisan test`: 43 test, 1.722 assertions, tanpa failure;
- `git diff --check`: lulus.

Seluruh test feature dilaporkan sebagai warning karena repository tidak memiliki `.env`; `APP_KEY` diberikan hanya lewat process environment. Ini adalah kondisi baseline, bukan failure test.

Visual QA melalui browser lokal belum dapat diselesaikan karena browser access host pada lingkungan automation tidak tersedia. Karena itu checklist viewport 390/768/1440 tetap terbuka. UR-08 juga tetap blocked: repository hanya memiliki 25 dokumen JDIH terindeks, 39 metadata manifest, dan tidak memiliki korpus 100 PDF resmi yang telah direview.
