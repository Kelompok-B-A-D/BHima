# SCRUM-23 — Repository Review dan Gap Analysis Katalog Produk Hukum JDIH

Tanggal analisis: 1 Desember 2026  
Repository: `Kelompok-B-A-D/BHima`  
Branch aktif: `Radian_branch` pada `74e5817`  
Baseline remote: `origin/main` pada `23d1d68`  
Jira: [SCRUM-23](https://hafidzkelompok.atlassian.net/browse/SCRUM-23)

## 1. Executive summary

SCRUM-23 belum tersedia sebagai katalog JDIH publik yang lengkap. Repository sudah memiliki fondasi yang kuat: penyimpanan metadata dan PDF privat untuk admin, indeks `knowledge_chunks`, pencarian cepat berbasis retrieval, halaman detail rujukan, ringkasan, status berlaku, serta loading/empty/error state pada pencarian beranda. Namun implementasi yang ada belum menyediakan halaman katalog mandiri, filter kategori dan nomor peraturan, pagination katalog, maupun baca/unduh PDF untuk pengguna publik.

Kesenjangan paling besar adalah data, bukan UI. Manifest saat audit memuat 39 metadata peraturan, tetapi seluruh kolom `url_pdf` kosong dan tidak ada PDF di `storage/app/private/jdih`. Seeder dan tes saat ini hanya mengharapkan 25 dokumen JDIH terindeks ditambah 20 SOP. Dengan demikian, klaim README tentang korpus 100 dokumen tidak sama dengan keadaan aktual. Target 100 dokumen resmi tidak boleh ditutup dengan data sintetis dan menjadi dependency terpisah yang membutuhkan pengadaan PDF resmi, verifikasi status hukum, dan review manusia.

Rekomendasi teknis adalah menambah modul katalog tipis di atas `dashboard_records`, `knowledge_chunks`, `JdihManifestService`, dan private storage yang sudah ada. Untuk batas maksimum 100 dokumen, tidak diperlukan tabel atau dependency baru. Implementasi harus dilakukan setelah branch aktif diselaraskan dengan `origin/main`, karena branch aktif tertinggal 44 commit dan file yang akan disentuh telah berubah di `main`.

## 2. Klasifikasi bukti

Dokumen ini membedakan tiga jenis informasi:

- **Fakta**: ditemukan langsung pada source code, data repository, Git, hasil tes, Jira, atau sumber resmi yang ditautkan.
- **Asumsi kerja**: diperlukan karena acceptance criteria Jira tidak tersedia; harus dikonfirmasi sebelum implementasi.
- **Rekomendasi**: rancangan teknis yang belum diimplementasikan dan masih menunggu persetujuan.

## 3. PBI overview dan validasi Jira

### 3.1 Fakta Jira

Hasil pembacaan langsung issue SCRUM-23 pada 1 Desember 2026:

| Atribut | Nilai di Jira |
| --- | --- |
| Key | `SCRUM-23` |
| Summary | `Pusat Bantuan Hukum` |
| Issue type | Task |
| Status | In Progress |
| Priority | Medium |
| Assignee | Rafania Chindy Lamria S. |
| Description | Tidak tersedia |
| Acceptance criteria | Tidak tersedia |
| Story points | Tidak dikembalikan oleh Jira |
| Comments | 0 |
| Issue links | Tidak ada |
| Development | Menyatakan 1 pull request merged, tetapi metadata bertanda stale dan URL PR tidak tersedia |

Pencarian Jira untuk istilah JDIH/produk hukum hanya menemukan SCRUM-23. Git history lokal dan seluruh remote ref yang sudah di-fetch tidak memiliki commit dengan pesan `SCRUM-23`, `Pusat Bantuan Hukum`, atau `katalog` yang dapat dipetakan secara pasti ke issue ini.

### 3.2 Konsekuensi requirement

Acceptance criteria resmi tidak dapat dijadikan sumber utama karena field tersebut kosong. Oleh sebab itu:

- kebutuhan katalog, pencarian, filter, ringkasan, baca/unduh, 100 dokumen, dan state UI dalam task ini diperlakukan sebagai **kebutuhan yang diberikan pengguna**;
- priority Medium tervalidasi dari Jira;
- story points 3 hanya berasal dari brief pengguna dan belum tervalidasi dari Jira;
- summary Jira `Pusat Bantuan Hukum` lebih luas daripada judul PBI pada brief, sehingga scope perlu dikunci sebelum coding.

## 4. Repository analysis

### 4.1 Git dan kondisi workspace

| Pemeriksaan | Hasil |
| --- | --- |
| Branch aktif | `Radian_branch` |
| HEAD | `74e5817 feat(SCRUM-10): add admin document indexing` |
| Working tree sebelum dokumentasi | Bersih |
| Divergensi terhadap `origin/main` | 0 commit ahead, 44 commit behind |
| Merge base | Sama dengan HEAD (`74e5817`) |
| Remote main terbaru | `23d1d68` |
| Aturan `AGENTS.md` | Tidak ditemukan pada repository/parent yang diperiksa |

`origin/main` menambahkan atau mengubah banyak area yang relevan, termasuk `routes/web.php`, `ConsultationController`, `DashboardDataController`, halaman beranda/detail rujukan, header publik, JavaScript konsultasi/dashboard, serta fitur katalog layanan. Implementasi SCRUM-23 langsung di atas branch lama berisiko konflik dan mengabaikan pola terbaru.

### 4.2 Technology stack

| Layer | Implementasi aktual |
| --- | --- |
| Backend | PHP `^8.2`, Laravel `^12.0` |
| Frontend | Blade, JavaScript ES modules, Tailwind CSS 4 |
| Asset build | Vite 7, `laravel-vite-plugin` |
| HTTP client | Axios tersedia; modul publik juga menggunakan `fetch` |
| Database | Koneksi Laravel; tes menggunakan SQLite in-memory, runtime dapat memakai koneksi yang dikonfigurasi |
| Authentication | Session authentication Laravel |
| Authorization | `DashboardAccess`, role `admin` dan `verifikator` |
| Test | PHPUnit 11 melalui `php artisan test` |
| Formatter | Laravel Pint |

Tidak ada framework SPA, search engine eksternal, OCR library, atau PDF viewer khusus.

### 4.3 Routing

Routing berada di `routes/web.php`.

Route publik yang relevan:

- `GET /` dan `/beranda` → beranda portal;
- `GET /api/beranda/cari` → pencarian cepat dokumen/SOP, throttle 30 per menit;
- `GET /konsultasi` dan API konsultasi;
- `GET /rujukan/{key}` → detail dokumen dan potongan terindeks.

Route internal yang relevan, semuanya di bawah `DashboardAccess`:

- `GET /internal/data`;
- `POST /internal/data/documents` untuk metadata/PDF;
- `GET /internal/files/{key}` untuk unduh admin;
- `POST /internal/documents/{key}/process` untuk indeksasi;
- halaman `/admin/jdih` melalui route dashboard generik.

Belum ada route publik `/jdih`, API katalog terdedikasi, preview PDF publik, atau download PDF publik.

### 4.4 Database schema dan model data

Repository memakai Query Builder secara dominan untuk domain JDIH dan belum memiliki model `LegalDocument`.

#### `dashboard_records`

Tabel generik dengan kolom:

- `collection`;
- `record_key`;
- `payload` JSON;
- `assigned_to`;
- `file_path`;
- timestamps;
- unique `(collection, record_key)`.

Dokumen JDIH memakai `collection = documents`. Payload dokumen saat ini berisi sekurangnya `id`, `title`, `number`, `year`, `category`, `summary`, `filename`, `status`, `extraction`, dan `updated`. PDF disimpan pada disk `local` dengan path `jdih/...`.

#### `knowledge_chunks`

Menyimpan indeks potongan per dokumen: identitas dokumen, nomor/tahun/jenis, topik, pasal, isi, keyword, embedding, URL sumber, status berlaku, metadata perubahan/pencabutan, metadata sanksi, dan halaman PDF. Unique `(document_key, chunk_index)` mencegah duplikasi pada indeksasi ulang.

#### Manifest CSV

`database/data/jdih_manifest.csv` memiliki kolom:

`doc_key, jenis, nomor, tahun, judul, kategori, status, diubah_oleh, dicabut_oleh, url_halaman, url_pdf, tanggal_verifikasi, verifikator`.

Profil aktual:

| Metrik | Nilai |
| --- | ---: |
| Entri manifest | 39 |
| Memiliki `url_halaman` | 39 |
| Memiliki `url_pdf` | 0 |
| PDF lokal di `storage/app/private/jdih` | 0 |
| Status `berlaku` | 24 |
| Status `diubah` | 13 |
| Status `dicabut` | 2 |
| Sumber halaman BPK | 38 |
| Sumber halaman JDIHN | 1 |

Seluruh entri masih menandai pekerjaan lanjutan: 22 perlu PDF dan review dua orang, 14 menunggu unduh PDF resmi, 1 perlu verifikasi JDIH pemda, dan 2 statusnya telah dicek tetapi masih memerlukan PDF.

### 4.5 Seeder dan sumber data aktual

`LegalKnowledgeSeeder` memasukkan:

- 25 record JDIH (`JDIH-001` sampai `JDIH-025`) dengan ringkasan/potongan teks yang ditulis di source code;
- 20 SOP (`SOP-001` sampai `SOP-020`);
- menghapus templat sintetis lama `JDIH-026` sampai `JDIH-080`.

Tes ingestion secara eksplisit mengharapkan 45 dokumen berbeda: 25 JDIH + 20 SOP. Sebanyak 14 entri tambahan di manifest belum menjadi dokumen terindeks karena PDF lokal tidak tersedia. Ini membuktikan README yang menyebut 80 JDIH + 20 SOP belum sesuai implementasi aman terkini.

### 4.6 Services dan business logic yang dapat digunakan ulang

| Komponen | Kemampuan yang sudah ada | Relevansi SCRUM-23 |
| --- | --- | --- |
| `JdihManifestService` | Membaca manifest, mencari entry, format nomor, mencari PDF lokal | Enrichment metadata dan resolusi PDF resmi |
| `LegalIngestionService` | Sinkronisasi manifest/PDF, ekstraksi, chunking, indexing idempotent | Dependency kesiapan dokumen, bukan query katalog |
| `LegalRetrievalService` | Hybrid semantic/keyword retrieval dari chunks | Pencarian berbasis isi pada beranda; tidak ideal sebagai satu-satunya katalog dokumen |
| `LegalAssistantService` | Sanitasi input, jawaban dan validasi sitasi | Sanitasi pencarian existing dapat direuse terbatas |
| `ConsultationController::searchPortal` | Pencarian cepat, deduplikasi dokumen, error 503 | Implementasi parsial pencarian publik |
| `ConsultationController::reference` | Detail metadata + seluruh chunks | Basis halaman detail/ringkasan/baca potongan |
| `DashboardDataController` | CRUD dokumen, upload PDF, batas 100, private download, proses indeks | Sumber data dan lifecycle admin |

### 4.7 Frontend dan design system

Design system tertulis pada `DESIGN (1).md`: liquid glass, warna portal biru/teal/amber, Manrope/Newsreader, komponen rounded, fokus keyboard yang jelas, responsif, dan reduced-motion support.

Komponen reusable:

- `resources/views/partials/liquid-header.blade.php`;
- `resources/views/partials/liquid-footer.blade.php`;
- pola kartu, badge, search field, empty state, skeleton, panel, dan responsive breakpoints di `resources/css/app.css`;
- `resources/views/consultation/reference.blade.php` untuk detail dokumen;
- state pencarian beranda pada `resources/js/consultation/app.js`.

Header sudah memiliki label “Peraturan JDIH”, tetapi tautannya hanya menuju anchor beranda atau panel rujukan konsultasi, bukan katalog mandiri.

### 4.8 Storage, viewing, dan download

Disk `local` berakar pada `storage/app/private`. Upload admin:

- wajib PDF untuk dokumen baru;
- validasi ekstensi/MIME PDF;
- maksimum 10 MB;
- nama storage diacak oleh Laravel;
- path tidak diekspos langsung;
- unduh saat ini hanya untuk admin melalui controller.

Halaman `/rujukan/{key}` membaca potongan pasal hasil indeks dan menampilkan tautan sumber resmi bila ada. Halaman ini belum menawarkan preview/inline PDF atau download PDF publik. Tidak ada PDF lokal pada workspace saat audit, sehingga mekanisme publik tidak dapat diverifikasi dengan dokumen produksi.

### 4.9 Authentication dan authorization

Katalog dan detail JDIH diharapkan publik sehingga tidak membutuhkan login. Pengelolaan dokumen tetap admin-only. Verifikator tidak dapat mengelola atau mengunduh dokumen JDIH melalui endpoint admin saat ini.

Public document delivery harus melakukan lookup server-side berdasarkan `record_key`; tidak boleh menerima path storage dari request. Hanya record `collection = documents` yang layak terbit dan file yang benar-benar ada yang boleh disajikan.

### 4.10 Dokumentasi dan baseline verification

Dokumentasi relevan:

- `README.md`;
- `struktur.md`;
- `DESIGN (1).md`;
- `jdih pengambilan data.md`;
- `docs/DASHBOARD.md`;
- pada `origin/main`: `docs/SCRUM-5-6.md` dan `docs/PBI-16-17.md`.

Baseline test JDIH/RAG dijalankan dengan `APP_KEY` sementara hanya di process environment, tanpa membuat `.env`:

- 15 tests;
- 1.309 assertions;
- tidak ada failure;
- seluruh test dilaporkan sebagai warning karena kode mencoba membaca file `.env` yang tidak ada.

Run pertama tanpa `APP_KEY` menghasilkan 7 failure `MissingAppKeyException`; ini masalah setup environment, bukan regression SCRUM-23. Build tidak dijalankan pada fase ini agar tidak menulis ulang tracked build artifacts.

## 5. Existing architecture

Alur data saat ini:

```text
Admin upload metadata + PDF
        |
        v
dashboard_records (documents) + storage/app/private/jdih/*
        |
        v
LegalIngestionService ---> knowledge_chunks
        |                       |
        |                       +--> retrieval/asisten hukum
        |                       +--> /api/beranda/cari
        |                       +--> /rujukan/{key}
        v
jdih_manifest.csv (metadata/status/sumber resmi)
```

Katalog SCRUM-23 sebaiknya menjadi consumer read-only baru di atas sumber yang sama, bukan membuat salinan data atau corpus kedua.

## 6. Current implementation terhadap kebutuhan

| Kebutuhan | Kondisi saat ini | Status |
| --- | --- | --- |
| Katalog produk hukum | Hanya kartu statis beranda dan hasil pencarian maksimal 6 dokumen | Sebagian |
| Pencarian | `/api/beranda/cari` memakai retrieval dan punya input sanitization/throttle | Sebagian |
| Filter kategori | Tidak ada filter katalog publik | Belum ada |
| Filter nomor peraturan | Tidak ada filter khusus nomor | Belum ada |
| Informasi/ringkasan | `/rujukan/{key}` menampilkan metadata, summary bila tersedia, dan chunks | Sebagian besar ada |
| Baca dokumen | Bisa membaca chunks, belum PDF resmi | Sebagian |
| Unduh dokumen | Hanya admin | Belum ada untuk publik |
| 100 dokumen resmi | 25 JDIH terindeks; 39 metadata; 0 PDF resmi lokal | Belum terpenuhi |
| Loading state | Ada pada pencarian beranda | Ada pada fitur parsial |
| Empty state | Ada pada pencarian beranda dan detail chunks | Ada pada fitur parsial |
| Error state | Ada pada pencarian beranda/API 503 | Ada pada fitur parsial |
| Responsif | Pola UI dan breakpoint tersedia | Fondasi ada, katalog belum dibuat |

## 7. Functional requirements

Karena Jira tidak memiliki acceptance criteria, requirement berikut berasal dari brief pengguna dan menjadi baseline sementara:

1. pengguna dapat membuka katalog produk hukum JDIH;
2. pengguna dapat mencari produk hukum;
3. pengguna dapat memfilter berdasarkan kategori dan nomor peraturan;
4. pengguna dapat melihat metadata serta ringkasan;
5. pengguna dapat membaca atau mengunduh dokumen resmi yang tersedia;
6. sistem mendukung 100 dokumen resmi tanpa data/dokumen fiktif;
7. UI memiliki loading, empty, dan error state yang relevan;
8. halaman konsisten, responsif, aman, dan tidak merusak fitur PBI lain.

### Asumsi kerja yang perlu disetujui

- “kategori” berarti `payload.category`/manifest `kategori`, bukan bentuk peraturan (`UU`, `PP`, `Perpres`).
- “nomor peraturan” dicari sebagai teks parsial pada `payload.number` atau nomor terformat dari manifest.
- katalog dapat menampilkan dokumen terindeks walaupun PDF belum tersedia, tetapi tombol baca/unduh PDF wajib berstatus “dokumen belum tersedia”; dokumen tersebut tidak boleh dihitung sebagai dokumen resmi tersedia.
- target 100 berarti 100 produk hukum JDIH, tidak termasuk 20 SOP. Ini mengikuti kata-kata task, tetapi berbeda dari klaim README 80 JDIH + 20 SOP.
- hanya dokumen berstatus operasional `Terindeks` yang ditampilkan sebagai katalog aktif; peraturan dicabut boleh ditampilkan sebagai arsip dengan badge jelas dan tidak menjadi rujukan utama.

## 8. Gap analysis

### 8.1 Fitur yang sudah tersedia

- penyimpanan metadata dan PDF privat;
- batas admin maksimum 100 dokumen;
- validasi upload PDF 10 MB;
- ingestion dan indeksasi idempotent;
- metadata status berlaku/diubah/dicabut;
- pencarian cepat berbasis keyword/semantic;
- halaman detail dan ringkasan;
- state loading/empty/error pada pencarian beranda;
- role dan audit untuk pengelolaan internal;
- feature tests JDIH/RAG yang luas.

### 8.2 Fitur yang tersedia sebagian

- pencarian hanya mengembalikan maksimum 6 dokumen dan menggunakan retrieval chunks, bukan query katalog lengkap;
- daftar awal memakai whitelist delapan key dan limit enam;
- detail membaca chunks, bukan file PDF;
- sumber resmi berupa halaman sumber, sebagian besar URL pencarian BPK, bukan selalu halaman detail;
- status dokumen tersedia di chunks/manifest tetapi belum menjadi filter katalog;
- UI katalog tersirat di beranda, belum punya route dan pagination sendiri.

### 8.3 Fitur yang belum tersedia

- halaman `/jdih`;
- API/endpoint katalog dengan query, filter, dan pagination;
- filter kategori dan nomor;
- daftar kategori dinamis;
- preview PDF publik;
- download PDF publik yang aman;
- state “PDF tidak tersedia” yang konsisten;
- tes fitur katalog;
- 100 PDF dan metadata resmi yang terverifikasi.

### 8.4 Kebutuhan perubahan database

**Rekomendasi: tidak ada migration baru untuk SCRUM-23.** Batas dataset hanya 100 dokumen, dan metadata/file/chunks sudah tersedia. Query dapat mengambil maksimum 100 record `documents`, melakukan normalisasi dan filter pada service, lalu paginate hasil. Ini menjaga kompatibilitas SQLite/MySQL dan tidak memperluas skema generik di luar scope.

Migration/model domain baru baru layak bila product owner menaikkan skala jauh di atas 100, membutuhkan sort/filter database kompleks, versioning naskah, atau relasi kategori formal.

### 8.5 Integrasi frontend/backend

Backend perlu menyediakan DTO katalog stabil dan hanya mengekspos metadata aman. Frontend perlu halaman mandiri dengan progressive enhancement: katalog awal dapat dirender server, sedangkan pencarian/filter berikutnya menggunakan API untuk loading/empty/error tanpa reload penuh.

### 8.6 Potensi masalah keamanan

- path traversal bila endpoint file menerima path alih-alih `record_key`;
- publikasi dokumen `Menunggu`, gagal ekstrak, atau record non-JDIH;
- PDF polyglot/mime spoofing; validasi upload existing perlu dipertahankan;
- stored XSS dari metadata/ringkasan jika output tidak di-escape;
- external link harus memakai `rel="noopener noreferrer"`;
- nama file download harus dibangun/sanitasi server-side;
- enumeration record key dapat diterima untuk katalog publik, tetapi tidak boleh membuka file draft/private;
- pencarian tanpa batas dapat menyebabkan query berat; input length, page size, dan throttle perlu dibatasi;
- remote PDF tidak boleh di-proxy dari URL arbitrer karena risiko SSRF;
- status hukum dapat basi; job pengecekan bulanan belum menggantikan review manusia.

## 9. Requirement traceability matrix

Karena acceptance criteria Jira kosong, kolom AC menggunakan ID sementara `UR` (User Requirement). ID ini harus diganti bila Jira diperbarui.

| ID | Requirement | Bukti saat ini | Status | Rencana implementasi | Verifikasi yang direncanakan |
| --- | --- | --- | --- | --- | --- |
| UR-01 | Katalog produk hukum JDIH | Hanya hasil pencarian/kartu beranda | Sebagian | Tambah `/jdih`, service katalog, pagination | Feature test daftar dan pagination; browser desktop/mobile |
| UR-02 | Pencarian produk hukum | `/api/beranda/cari`, max 6, retrieval chunks | Sebagian | Search metadata + ringkasan + isi terindeks dengan input tervalidasi | Tes keyword title/nomor/ringkasan/isi dan no-result |
| UR-03 | Filter kategori | Belum ada | Belum | Kategori dinamis dari data aktif | Tes satu dan kombinasi filter |
| UR-04 | Filter nomor peraturan | Belum ada | Belum | Filter teks nomor ter-normalisasi | Tes nomor parsial, spasi, dan karakter tidak valid |
| UR-05 | Informasi dan ringkasan | `/rujukan/{key}` | Sebagian besar | Reuse detail; tambahkan navigasi katalog dan availability state | Tes metadata, summary, status berlaku |
| UR-06 | Membaca dokumen | Hanya chunks/pasal | Sebagian | Inline response untuk PDF privat yang layak terbit; fallback ke chunks/sumber resmi | Tes content type/disposition, missing file |
| UR-07 | Mengunduh dokumen | Admin-only | Belum | Endpoint download publik berbasis record key, bukan path | Storage fake, header, binary content, unauthorized state |
| UR-08 | 100 dokumen resmi | 25 JDIH terindeks; 39 manifest; 0 PDF lokal | Belum/blocked | Data onboarding terpisah; jangan seed fiktif | Audit count hanya dokumen dengan sumber + PDF + review |
| UR-09 | Loading state | Ada pada search beranda | Sebagian | Reuse pola skeleton/loading pada katalog async | Browser interaction dan DOM assertion |
| UR-10 | Empty state | Ada pada search beranda | Sebagian | Empty initial/no-result/filter state | Feature/browser tests |
| UR-11 | Error state | API search mengembalikan 503 | Sebagian | Error panel + retry; log detail server, pesan generik publik | Fake service failure dan browser test |
| UR-12 | Responsif dan konsisten | Design system serta partial tersedia | Fondasi | Reuse header/footer/tokens/breakpoint | Visual QA 390px, 768px, 1440px |
| UR-13 | Data tidak fiktif | Templat palsu 026–080 sudah dihapus | Sebagian | Tidak mengubah seeder/manifest tanpa artefak resmi | Review diff dan provenance checklist |

## 10. Dependencies

### Wajib sebelum implementasi kode

1. Sinkronkan `Radian_branch` dengan `origin/main` melalui strategi Git yang disetujui tim.
2. Product owner memperjelas scope SCRUM-23 dan memperbarui Jira dengan acceptance criteria.
3. Putuskan definisi target 100: 100 JDIH atau 80 JDIH + 20 SOP.
4. Tentukan kebijakan publikasi dokumen: hanya `Terindeks`, atau metadata boleh tampil sebelum PDF tersedia.

### Wajib untuk mencapai target data 100

1. Daftar 100 peraturan yang disetujui owner/domain expert.
2. Halaman detail resmi dan PDF resmi untuk setiap dokumen.
3. Verifikasi status berlaku/perubahan/pencabutan.
4. Review manusia dua orang, khususnya pasal sanksi.
5. Penyimpanan PDF pada private storage dan ingestion berhasil.
6. Rekonsiliasi manifest, dashboard record, chunks, dan jumlah file.

Database Peraturan JDIH BPK menyatakan produk hukum pada databasenya berasal dari website resmi dan menyediakan metadata, status, serta file peraturan. JDIHN juga menyediakan halaman metadata dan URL asal dokumen. Keduanya layak menjadi sumber prioritas, tetapi pengambilan otomatis harus mengikuti kebijakan situs dan tidak menembus pembatasan akses: [Database Peraturan JDIH BPK](https://peraturan.bpk.go.id/), [JDIHN](https://jdihn.go.id/tentang/dasar-hukum).

## 11. Risks dan blockers

| Risiko/blocker | Level | Dampak | Mitigasi |
| --- | --- | --- | --- |
| Jira tidak memiliki AC/deskripsi | Tinggi | Salah scope dan klaim selesai tidak sah | Minta PO memperbarui Jira; gunakan UR sementara |
| Branch tertinggal 44 commit | Tinggi | Konflik dan implementasi di baseline lama | Sync `origin/main` sebelum coding |
| 0 PDF resmi tersedia lokal | Kritis untuk UR-06/07/08 | Preview/download dan target 100 tidak dapat dipenuhi | Data onboarding resmi |
| Hanya 25 JDIH terindeks | Tinggi | Katalog jauh di bawah target | Tambah dokumen hanya dari sumber resmi |
| Seeder berisi teks ringkasan manual | Tinggi untuk validitas hukum | Bukan pengganti naskah resmi | Tandai sebagai data pengembangan; jangan hitung sebagai PDF resmi |
| URL manifest mayoritas halaman pencarian | Sedang | Provenance kurang presisi | Ganti dengan halaman detail resmi saat onboarding |
| Status hukum berubah | Tinggi | Informasi hukum basi | Review berkala + tanggal verifikasi + badge status |
| Konflik dengan PBI admin/konten | Sedang | Perubahan route/header/controller tumpang tindih | Modul read-only terpisah; minimalkan perubahan existing |
| Public PDF delivery | Sedang | Kebocoran draft/path atau content sniffing | Server-side eligibility, storage private, MIME/header aman |
| Tidak ada OCR | Sedang | PDF scan gagal dibaca/diindeks | Jadikan OCR dependency terpisah; jangan klaim dokumen readable |

## 12. Recommended technical approach

### Fakta yang menjadi dasar

- kapasitas maksimal dokumen sudah 100;
- data dokumen, file, dan chunks sudah memiliki satu lifecycle;
- katalog layanan pada `origin/main` menunjukkan pola repository: controller khusus, query server-side, Blade, JS kecil, storage private, tanpa dependency baru;
- dataset 100 tidak membutuhkan search engine atau schema baru.

### Rekomendasi

1. Buat `JdihCatalogService` sebagai read model dari `dashboard_records`, manifest, dan `knowledge_chunks`.
2. Buat `JdihCatalogController` untuk index/API/detail/preview/download.
3. Pertahankan `/rujukan/{key}` sebagai backward-compatible alias atau delegasi ke detail katalog.
4. Render initial catalog server-side; gunakan API untuk pencarian/filter/pagination agar state UI eksplisit.
5. Tampilkan hanya record JDIH yang memenuhi kebijakan publikasi; tampilkan status peraturan secara terpisah dari status proses indexing.
6. Sajikan file lokal dari private storage melalui controller. Jangan proxy URL PDF eksternal.
7. Bila PDF tidak ada, detail/chunks dan tautan sumber resmi tetap dapat ditampilkan, tetapi tombol baca/unduh dinonaktifkan dan dokumen tidak dihitung sebagai “PDF resmi tersedia”.
8. Gunakan kategori dinamis dan filter nomor ter-normalisasi; jangan hardcode daftar kategori/dokumen.
9. Tidak menambah dependency atau migration pada scope awal.
10. Tambahkan feature tests khusus katalog dan jalankan seluruh suite/build/Pint setelah implementasi.

## 13. Pertanyaan yang membutuhkan keputusan manusia

1. Apakah SCRUM-23 memang katalog JDIH, walaupun summary Jira hanya “Pusat Bantuan Hukum” dan tidak memiliki AC?
2. Apakah target 100 berarti 100 peraturan JDIH, atau 80 JDIH + 20 SOP seperti klaim lama README?
3. Bolehkah metadata dokumen tampil di katalog sebelum PDF resmi tersedia, atau katalog hanya boleh menampilkan dokumen dengan PDF terverifikasi?
4. Apakah peraturan berstatus `dicabut` harus tampil sebagai arsip yang dapat dicari, atau disembunyikan dari katalog publik?
5. Apakah “baca dokumen” harus berupa inline PDF browser, potongan pasal HTML, atau keduanya?
6. Siapa pemilik data/domain expert yang menyetujui daftar 100, status hukum, tanggal verifikasi, dan review dua orang?
7. Apakah perubahan form pengelolaan JDIH admin untuk menambah URL sumber/status verifikasi termasuk SCRUM-23 atau harus ditangani PBI admin terpisah?
8. Strategi sinkronisasi branch apa yang disetujui tim sebelum coding: merge `origin/main` ke branch ini atau membuat branch fitur baru dari `origin/main`?

