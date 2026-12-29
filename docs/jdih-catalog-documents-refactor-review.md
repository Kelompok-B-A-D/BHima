# Review refactor `JdihCatalogService::documents()`

## Ringkasan

`documents()` (`app/Services/JdihCatalogService.php:107-158`) berisi sekitar 52 baris dan menjalankan beberapa tanggung jawab sekaligus: memuat manifest, mengambil dua kelompok data dari database, menggabungkan metadata dengan aturan fallback, memvalidasi lokasi PDF, membentuk data katalog, lalu mengurutkannya. Bagian terpadat adalah callback `map()` pada baris 120-154. Komentar bos tentang *method extract* paling masuk akal berarti teknik **Extract Method**: memindahkan blok logika yang memiliki satu tujuan ke method privat dengan nama yang menjelaskan tugasnya. Ini berbeda dari ekstraksi isi PDF yang sudah ditangani `LegalIngestionService::extractText()`.

**Rekomendasi:** pecah `documents()` sebagai orkestrator singkat, tanpa mengubah kontrak public `search()`, `detail()`, dan `downloadable()`. Ini refactor struktur, bukan perubahan aturan bisnis.

**Re-review 16 Desember 2026:** isi `JdihCatalogService.php` dan `JdihCatalogTest.php` pada branch kerja sama dengan `origin/main` yang baru di-fetch (`ce474cf`); tidak ada perubahan upstream pada dua file tersebut yang perlu diserap ke rancangan ini.

## Peta kerja saat ini

| Lokasi | Tanggung jawab | Catatan review |
| --- | --- | --- |
| 109 | Memuat seluruh manifest | Sumber fallback metadata; tidak menentukan sendiri dokumen yang tampil. |
| 110-118 | Mengambil `dashboard_records` dan `knowledge_chunks`, lalu mengindeks per kunci huruf besar | Hanya grup chunk berkategori `JDIH` yang diubah menjadi dokumen katalog. Record/manifest tanpa chunk tidak tampil. |
| 120-128 | Membaca payload dan menentukan nomor dokumen | Ada aturan khusus: nomor `-` atau kosong memakai format manifest jika entri tersedia. |
| 129-133 | Memeriksa path PDF pada disk `local` | Menentukan `has_pdf` dan `file_path`; path harus di bawah `jdih/`, tanpa `..` atau backslash, dan berkas harus ada. |
| 135-153 | Menyusun field dokumen dari payload, manifest, dan chunk pertama | Aturan prioritas tersebar pada banyak field. `source_page_url` melalui `safeExternalUrl()`. |
| 154-157 | Mengurutkan katalog | Dokumen `dicabut` di belakang; lalu tahun menurun, judul menaik. |

## Rancangan Extract Method

Struktur yang disarankan, dengan nama akhir menyesuaikan konvensi tim:

```php
private function documents(): Collection
{
    $manifest = $this->manifestService->loadAll();
    $records = $this->dashboardRecordsByKey();

    return $this->jdihChunksByDocument()
        ->map(fn (Collection $chunks, string $key) =>
            $this->catalogDocument($key, $chunks, $records->get($key), $manifest[$key] ?? [])
        )
        ->sort(fn (array $a, array $b) => $this->compareDocuments($a, $b))
        ->values();
}
```

Method privat yang diusulkan:

1. `dashboardRecordsByKey(): Collection` — membungkus query `dashboard_records` dan normalisasi `record_key` (baris 110-113).
2. `jdihChunksByDocument(): Collection` — membungkus query chunk JDIH, urutan `chunk_index`, dan pengelompokan berdasarkan kunci (baris 114-118).
3. `catalogDocument(string $key, Collection $chunks, ?object $record, array $entry): array` — menyusun satu dokumen; decode payload sekali, pilih chunk pertama, lalu buat field keluaran (baris 121-153). Batasi method ini pada perakitan field dan panggil helper nomor/PDF di bawah; ukur kembali panjang dan keterbacaannya setelah implementasi agar callback panjang tidak hanya berpindah nama.
4. `documentNumber(array $payload, ?object $firstChunk, array $entry): mixed` — menamai aturan fallback nomor (baris 125-128). Tipe hasil dapat dipersempit menjadi `string` bila ada normalisasi yang memang disetujui sebagai perubahan perilaku.
5. `availablePdfPath(?object $record): ?string` — memusatkan pemeriksaan path dan `Storage::disk('local')->exists()` (baris 129-133); `catalogDocument()` mengisi `has_pdf` dari hasil `!== null` dan `file_path` dari hasil yang sama.
6. `compareDocuments(array $a, array $b): int` — menamai prioritas urutan (baris 154-156).

Tidak perlu membuat kelas, tabel, atau lapisan repository baru untuk refactor ini. Bila batas panjang method yang diminta bos lebih ketat, bagian pemetaan field pada `catalogDocument()` bisa dipisah menurut kelompok metadata, tetapi sebaiknya dilakukan hanya jika nama dan batas tanggung jawabnya benar-benar jelas; memindahkan seluruh array ke helper lain tanpa menyederhanakan logika hanya memindahkan masalah.

## Perilaku yang harus dipertahankan

- Keanggotaan katalog berasal dari `knowledge_chunks` berkategori `JDIH`, bukan dari manifest atau semua `dashboard_records`. Ini terkait tes `test_catalog_only_lists_indexed_jdih_documents_and_renders_states()`.
- Kunci record dan chunk dicocokkan dengan `strtoupper()`. Menghapus normalisasi bisa menghilangkan metadata atau PDF dari dokumen yang kuncinya berbeda kapitalisasi.
- `chunk_index` diurutkan sebelum `first()` dan penggabungan `content`. Jika query diubah, chunk pertama menentukan beberapa fallback metadata dan ringkasan, sedangkan semua chunk harus tetap masuk ke `searchable_content` dan `chunk_count`.
- Prioritas `??` untuk setiap field tetap sama: payload → manifest → chunk pertama → default (sesuai field). Jangan mengganti `??` dengan `?:`/`empty()` secara umum karena string kosong dan `null` diperlakukan berbeda. Pengecualian nomor dokumen pada baris 126-128 harus tetap eksplisit.
- `json_decode(..., true) ?: []` mempertahankan fallback untuk payload kosong/tidak valid. Perubahan cara decode atau normalisasi tipe payload memerlukan tes tersendiri.
- Validasi path PDF tetap dilakukan sebelum mengeluarkan URL baca/unduh. `publicDocument()` tetap menghapus `file_path` dan `searchable_content` dari respons publik; pencarian masih memakai `searchable_content` internal.
- Urutan katalog, `chunk_count`, ringkasan dari chunk pertama, `source_page_url` yang tervalidasi, dan hasil `values()` setelah sort tetap sama. Pencarian, halaman detail, dan unduhan semuanya memanggil `documents()`.

## Risiko dan pengujian saat implementasi

Tes `tests/Feature/JdihCatalogTest.php` sudah mencakup dokumen tanpa indeks, pencarian, paginasi, detail, PDF privat, dan 404 untuk berkas yang tidak tersedia. Jalankan file tes ini setelah refactor. Tambahkan kasus terarah bila perubahan nanti menyentuh aturan yang belum diuji: prioritas metadata payload/manifest/chunk, fallback nomor `-`/kosong, kunci beda kapitalisasi, path PDF tidak aman/tidak ada, serta urutan `dicabut` dan tahun. Tes tersebut memeriksa perilaku, bukan jumlah helper atau bentuk implementasi.

Tes yang ada memakai satu chunk per dokumen dan hampir selalu menyediakan record lengkap. Karena itu, tes tersebut belum membuktikan bahwa pengurutan chunk, `chunk_count`, pencarian pada chunk kedua, serta fallback ketika record tidak ada atau payload tidak valid tetap sama. Tambahkan fixture kecil untuk jalur-jalur ini ketika refactor dilakukan. Periksa juga bahwa `source_page_url` yang bukan HTTP(S) tetap tidak masuk respons.

Ada kemungkinan pekerjaan performa terpisah: setiap pemanggilan `documents()` membaca semua chunk JDIH dan menggabungkan seluruh `content` sebelum filter/paginasi. Extract Method tidak menyelesaikan biaya ini; optimasi query atau cache perlu keputusan dan pengujian tersendiri karena dapat mengubah hasil pencarian atau kesegaran katalog.

Pada re-review ini, percobaan menjalankan `php artisan test tests/Feature/JdihCatalogTest.php` tidak menghasilkan keluaran selama lebih dari satu menit dan dihentikan; tidak ada hasil lulus/gagal yang dapat disimpulkan. Kode aplikasi tidak diubah pada review ini.

## Hasil implementasi

Refactor telah diterapkan pada `Radian_branch` setelah persetujuan pengguna. `documents()` sekarang mengorkestrasi helper untuk query record, pengelompokan chunk, pembentukan dokumen, fallback nomor, validasi PDF, dan pengurutan. Aturan pemilihan data serta bentuk respons tidak sengaja diubah. Tes regresi baru memeriksa pencarian pada chunk kedua dan fallback metadata saat record dashboard tidak ada.

Verifikasi setelah implementasi: `JdihCatalogTest` lulus (6 tes, 50 assertions) dengan `APP_KEY` sementara pada proses tes; `php -l`, Pint, dan `git diff --check` juga lulus. Tidak ada PR yang dibuat.
