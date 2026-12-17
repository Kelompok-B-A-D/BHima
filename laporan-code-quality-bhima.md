# Laporan Hasil Scan Code Quality Lab — `Kelompok-B-A-D/BHima`

> [!NOTE]
> Laporan ini disusun berdasarkan hasil scan di [Code Quality Lab](https://code-quality-lab.vercel.app/scans/d48f0a87-680c-4777-a951-05d48d377eb2) dengan fokus lengkap pada **134 temuan kategori Bloaters** dan **137 temuan kategori Di luar katalog**.

## 1. Informasi & Ringkasan Scan

| Informasi | Detail |
| --- | --- |
| **Repositori** | `Kelompok-B-A-D/BHima` |
| **Branch / Commit** | `main` · `851a9b1` (`851a9b1fc3e4cf4df803282347b0ac15448b17fb`) |
| **Waktu Scan** | `2026-12-16T10:03:22.444623+00:00` |
| **Pemindai** | `Hafidz` (`@Apiz03`) |
| **Status** | `Selesai` |
| **URL Scan** | https://code-quality-lab.vercel.app/scans/d48f0a87-680c-4777-a951-05d48d377eb2 |

### Metrik Keseluruhan

- **Maintainability Rating**: `A`
- **Total Technical Debt**: `6 hari 42 mnt`
- **Code Smells (Katalog Fowler)**: `203` temuan total (`100` dari SonarQube = `2 hari 7 jam` debt; `103` kandidat dari analisis struktur PHP dan riwayat git 37 commit terakhir, tidak masuk perhitungan debt)
- **Di Luar Katalog**: `137` temuan (`3 hari 1 jam` debt)
- **Lines of Code**: `11.334 baris kode` (file test dikecualikan)
- **Perbandingan dengan Scan Sebelumnya** (`main · 851a9b1`, `/scans/cb84c56f-68ff-4fa4-a399-9413e39bab56`): `6 hari 42 mnt` → `6 hari 42 mnt` (`Debt tidak berubah`, `0 smell hilang`, `0 smell baru`)

### Ringkasan Temuan per Kategori

| Kategori | Cakupan | Jumlah Temuan | Estimasi Debt |
| --- | --- | ---: | --- |
| **Bloaters** | Long Method, Long Parameter List, Large Class, Primitive Obsession | **134** | `2 hari 4 jam` |
| Dispensables | Duplicate Code, Dead Code, Comments, Speculative Generality | 35 | `3 jam 4 mnt` |
| Change Preventers | Shotgun Surgery, Divergent Change | 25 | `0 mnt` |
| Couplers | Feature Envy | 7 | `0 mnt` |
| Object-Orientation Abusers | Switch Statements | 2 | `0 mnt` |
| **Di luar katalog** | Aturan SonarQube lain, HTML & aksesibilitas, CSS | **137** | `3 hari 1 jam` |

### Ringkasan Keamanan (Trivy)

- **Ringkasan**: `0 Kritis` · `2 Tinggi` · `19 Sedang` · `3 Rendah` (tampilan awal menampilkan 4 temuan teratas dari daftar; terdapat 30 temuan lainnya di balik tombol muat ulang):
  - `Tinggi` · `Dependency` — *Numeric validation can exhaust resources via extreme exponent input* (`laravel/framework v12.70.2 → perbaiki ke 12.74.0`)
  - `Tinggi` · `Dependency` — *Denial of service via crafted JSON request body* (`laravel/framework v12.70.2 → perbaiki ke 12.74.0`)
  - `Sedang` · `Dependency` — *Empty array key validation bypass* (`laravel/framework v12.70.2 → perbaiki ke 12.73.0`)
  - `Sedang` · `Dependency` — *Unbounded $ref chain resolution in Illuminate\JsonSchema\Deserializer allows denial of service* (`laravel/framework v12.70.2 → perbaiki ke 12.73.0`)

---

## 2. Kategori Bloaters (134 Temuan · `2 hari 4 jam`)

| Sub-kategori | Jumlah Temuan | Debt / Keterangan |
| --- | ---: | --- |
| Long Method | 96 | `2 hari 4 jam` · 6 rule |
| Long Parameter List | 10 | `20 mnt` · `php:S107`, `kandidat:long-parameter-list` |
| Large Class | 14 | Kandidat (tanpa debt) · `kandidat:large-class` |
| Primitive Obsession | 14 | Kandidat (tanpa debt) · `kandidat:primitive-obsession` |
| **Total Bloaters** | **134** | **`2 hari 4 jam`** |

### 2.1 Long Method (96 Temuan · `2 hari 4 jam` · 6 rule)

| No | Lokasi File & Baris | Pesan / Temuan | Tingkat / Prioritas | Debt / Sumber |
| ---: | --- | --- | --- | --- |
| 1 | `app/Services/LegalRetrievalService.php:556` | Refactor this function to reduce its Cognitive Complexity from 110 to the 15 allowed. | Tinggi | `1 jam 40 mnt` |
| 2 | `app/Http/Controllers/DashboardDataController.php:39` | Refactor this function to reduce its Cognitive Complexity from 97 to the 15 allowed. | Tinggi | `1 jam 27 mnt` |
| 3 | `app/Services/LegalRetrievalService.php:946` | Refactor this function to reduce its Cognitive Complexity from 82 to the 15 allowed. | Tinggi | `1 jam 12 mnt` |
| 4 | `app/Services/LegalRetrievalService.php:213` | Refactor this function to reduce its Cognitive Complexity from 81 to the 15 allowed. | Tinggi | `1 jam 11 mnt` |
| 5 | `app/Services/LegalAnalysisService.php:265` | Refactor this function to reduce its Cognitive Complexity from 73 to the 15 allowed. | Tinggi | `1 jam 3 mnt` |
| 6 | `app/Services/LegalAssistantService.php:272` | Refactor this function to reduce its Cognitive Complexity from 65 to the 15 allowed. | Tinggi | `55 mnt` |
| 7 | `app/Services/LegalIngestionService.php:482` | Refactor this function to reduce its Cognitive Complexity from 62 to the 15 allowed. | Tinggi | `52 mnt` |
| 8 | `app/Http/Controllers/PublicComplaintController.php:256` | Refactor this function to reduce its Cognitive Complexity from 50 to the 15 allowed. | Tinggi | `40 mnt` |
| 9 | `resources/js/dashboard/app.js:166` | Refactor this function to reduce its Cognitive Complexity from 42 to the 15 allowed. | Tinggi | `32 mnt` |
| 10 | `app/Services/LegalRetrievalService.php:458` | Refactor this function to reduce its Cognitive Complexity from 39 to the 15 allowed. | Tinggi | `29 mnt` |
| 11 | `app/Services/LegalIngestionService.php:186` | Refactor this function to reduce its Cognitive Complexity from 38 to the 15 allowed. | Tinggi | `28 mnt` |
| 12 | `app/Http/Controllers/PublicComplaintController.php:58` | Refactor this function to reduce its Cognitive Complexity from 36 to the 15 allowed. | Tinggi | `26 mnt` |
| 13 | `app/Console/Commands/CheckJdihStatus.php:19` | Refactor this function to reduce its Cognitive Complexity from 31 to the 15 allowed. | Tinggi | `21 mnt` |
| 14 | `app/Http/Controllers/DashboardDataController.php:39` | This function "save" has 163 lines, which is greater than the 150 lines authorized. Split it into smaller functions. | Sedang | `20 mnt` |
| 15 | `app/Http/Controllers/PublicComplaintController.php:58` | This function "store" has 161 lines, which is greater than the 150 lines authorized. Split it into smaller functions. | Sedang | `20 mnt` |
| 16 | `app/Services/LegalRetrievalService.php:556` | This function "isChunkCompatibleWithChronology" has 191 lines, which is greater than the 150 lines authorized. Split it into smaller functions. | Sedang | `20 mnt` |
| 17 | `app/Services/LegalRetrievalService.php:213` | This function "retrieve" has 196 lines, which is greater than the 150 lines authorized. Split it into smaller functions. | Sedang | `20 mnt` |
| 18 | `app/Services/LegalIngestionService.php:186` | This function "ingestRecord" has 154 lines, which is greater than the 150 lines authorized. Split it into smaller functions. | Sedang | `20 mnt` |
| 19 | `app/Services/LegalAnalysisService.php:265` | This function "validateAndFilterOutput" has 197 lines, which is greater than the 150 lines authorized. Split it into smaller functions. | Sedang | `20 mnt` |
| 20 | `app/Services/LegalAssistantService.php:272` | This function "generateFromContext" has 155 lines, which is greater than the 150 lines authorized. Split it into smaller functions. | Sedang | `20 mnt` |
| 21 | `app/Services/Analysis/MockProvider.php:26` | Refactor this function to reduce its Cognitive Complexity from 28 to the 15 allowed. | Tinggi | `18 mnt` |
| 22 | `app/Services/LegalAssistantService.php:183` | Refactor this function to reduce its Cognitive Complexity from 27 to the 15 allowed. | Tinggi | `17 mnt` |
| 23 | `app/Services/LegalIngestionService.php:599` | Refactor this function to reduce its Cognitive Complexity from 27 to the 15 allowed. | Tinggi | `17 mnt` |
| 24 | `app/Services/LegalIngestionService.php:417` | Refactor this function to reduce its Cognitive Complexity from 26 to the 15 allowed. | Tinggi | `16 mnt` |
| 25 | `resources/js/dashboard/app.js:137` | Refactor this function to reduce its Cognitive Complexity from 24 to the 15 allowed. | Tinggi | `14 mnt` |
| 26 | `app/Services/LegalAnalysisService.php:516` | Refactor this function to reduce its Cognitive Complexity from 24 to the 15 allowed. | Tinggi | `14 mnt` |
| 27 | `resources/js/consultation/app.js:408` | Refactor this function to reduce its Cognitive Complexity from 23 to the 15 allowed. | Tinggi | `13 mnt` |
| 28 | `app/Services/LegalIngestionService.php:29` | Refactor this function to reduce its Cognitive Complexity from 22 to the 15 allowed. | Tinggi | `12 mnt` |
| 29 | `app/Services/LegalAssistantService.php:449` | Refactor this function to reduce its Cognitive Complexity from 20 to the 15 allowed. | Tinggi | `10 mnt` |
| 30 | `app/Services/LegalIngestionService.php:813` | Refactor this function to reduce its Cognitive Complexity from 20 to the 15 allowed. | Tinggi | `10 mnt` |
| 31 | `app/Services/LegalRetrievalService.php:849` | Refactor this function to reduce its Cognitive Complexity from 20 to the 15 allowed. | Tinggi | `10 mnt` |
| 32 | `resources/js/dashboard/app.js:83` | Refactor this function to reduce its Cognitive Complexity from 20 to the 15 allowed. | Tinggi | `10 mnt` |
| 33 | `app/Services/Analysis/DeepSeekProvider.php:38` | Refactor this function to reduce its Cognitive Complexity from 19 to the 15 allowed. | Tinggi | `9 mnt` |
| 34 | `app/Services/LegalAnalysisService.php:190` | Refactor this function to reduce its Cognitive Complexity from 19 to the 15 allowed. | Tinggi | `9 mnt` |
| 35 | `app/Services/LegalIngestionService.php:664` | Refactor this function to reduce its Cognitive Complexity from 18 to the 15 allowed. | Tinggi | `8 mnt` |
| 36 | `app/Http/Controllers/ConsultationController.php:190` | Refactor this function to reduce its Cognitive Complexity from 18 to the 15 allowed. | Tinggi | `8 mnt` |
| 37 | `app/Providers/AppServiceProvider.php:156` | Refactor this function to reduce its Cognitive Complexity from 17 to the 15 allowed. | Tinggi | `7 mnt` |
| 38 | `app/Http/Controllers/ConsultationController.php:242` | Refactor this function to reduce its Cognitive Complexity from 17 to the 15 allowed. | Tinggi | `7 mnt` |
| 39 | `app/Console/Commands/TestRagScenarios.php:16` | Refactor this function to reduce its Cognitive Complexity from 16 to the 15 allowed. | Tinggi | `6 mnt` |
| 40 | `app/Http/Controllers/ServiceContentController.php:34` | Refactor this function to reduce its Cognitive Complexity from 16 to the 15 allowed. | Tinggi | `6 mnt` |
| 41 | `app/Services/EmbeddingService.php:164` | Refactor this function to reduce its Cognitive Complexity from 16 to the 15 allowed. | Tinggi | `6 mnt` |
| 42 | `resources/js/dashboard/app.js:10` | Refactor this function to reduce its Cognitive Complexity from 16 to the 15 allowed. | Tinggi | `6 mnt` |
| 43 | `app/Services/LlmQuotaService.php:174` | Refactor this function to reduce its Cognitive Complexity from 16 to the 15 allowed. | Tinggi | `6 mnt` |
| 44 | `app/Services/ComplaintService.php:202` | Refactor this function to reduce its Cognitive Complexity from 16 to the 15 allowed. | Tinggi | `6 mnt` |
| 45 | `app/Http/Controllers/PublicComplaintController.php:303` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 46 | `app/Http/Controllers/ConsultationController.php:502` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 47 | `app/Http/Controllers/ConsultationController.php:215` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 48 | `resources/js/consultation/app.js:675` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 49 | `resources/js/dashboard/app.js:159` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 50 | `resources/js/dashboard/app.js:159` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 51 | `resources/js/dashboard/app.js:165` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 52 | `resources/js/dashboard/app.js:165` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 53 | `resources/js/dashboard/app.js:63` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 54 | `resources/js/dashboard/app.js:165` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 55 | `resources/js/dashboard/app.js:165` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 56 | `resources/js/jdih/catalog.js:91` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 57 | `resources/js/jdih/catalog.js:92` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 58 | `resources/js/jdih/catalog.js:95` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 59 | `resources/js/dashboard/app.js:22` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 60 | `resources/js/dashboard/app.js:44` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 61 | `resources/js/dashboard/app.js:44` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 62 | `resources/js/dashboard/app.js:63` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 63 | `resources/js/dashboard/app.js:154` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 64 | `app/Http/Controllers/ComplaintController.php:31` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 65 | `resources/js/dashboard/app.js:63` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 66 | `resources/js/dashboard/app.js:63` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 67 | `resources/js/dashboard/app.js:44` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 68 | `app/Services/LegalAnalysisService.php:395` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 69 | `app/Services/JdihCatalogService.php:149` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 70 | `app/Services/LegalIngestionService.php:194` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 71 | `resources/js/dashboard/app.js:22` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 72 | `resources/js/dashboard/app.js:159` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 73 | `app/Services/ComplaintService.php:41` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 74 | `app/Services/LegalIngestionService.php:688` | Extract this nested ternary operation into an independent statement. | Sedang | `5 mnt` |
| 75 | `app/Services/LegalAssistantService.php:272` | LegalAssistantService: 5 long methods, longest 154 SLOC, max CC 32 (generateFromContext: 154 SLOC, CC 32, nesting 7) | P2 Tinggi | kandidat · struktur PHP |
| 76 | `app/Console/Commands/TestRagScenarios.php:16` | TestRagScenarios: 1 long methods, longest 84 SLOC, max CC 13 (handle: 84 SLOC, CC 13, nesting 2) | P3 Sedang | kandidat · struktur PHP |
| 77 | `app/Providers/AppServiceProvider.php:193` | AppServiceProvider: 4 long methods, longest 54 SLOC, max CC 15 (ensureSqliteDatabaseInitialized: 48 SLOC, CC 15, nesting 4) | P3 Sedang | kandidat · struktur PHP |
| 78 | `app/Services/Analysis/DeepSeekProvider.php:38` | DeepSeekProvider: 3 long methods, longest 102 SLOC, max CC 21 (analyze: 102 SLOC, CC 16, nesting 2) | P3 Sedang | kandidat · struktur PHP |
| 79 | `app/Services/EmbeddingService.php:312` | EmbeddingService: 4 long methods, longest 43 SLOC, max CC 18 (stemToken: 28 SLOC, CC 18, nesting 2) | P3 Sedang | kandidat · struktur PHP |
| 80 | `app/Services/JdihManifestService.php:48` | JdihManifestService: 1 long methods, longest 56 SLOC, max CC 23 (loadAll: 56 SLOC, CC 23, nesting 3) | P3 Sedang | kandidat · struktur PHP |
| 81 | `app/Services/LlmQuotaService.php:279` | LlmQuotaService: 5 long methods, longest 105 SLOC, max CC 15 (status: 105 SLOC, CC 15, nesting 1) | P3 Sedang | kandidat · struktur PHP |
| 82 | `app/Console/Commands/IngestLegalKnowledge.php:18` | IngestLegalKnowledge: 1 long methods, longest 33 SLOC, max CC 6 (handle: 33 SLOC, CC 6, nesting 2) | P4 Rendah | kandidat · struktur PHP |
| 83 | `app/Console/Commands/QuotaStatus.php:16` | QuotaStatus: 1 long methods, longest 44 SLOC, max CC 11 (handle: 44 SLOC, CC 11, nesting 1) | P4 Rendah | kandidat · struktur PHP |
| 84 | `app/Http/Controllers/ComplaintController.php:52` | ComplaintController: 2 long methods, longest 31 SLOC, max CC 8 (store: 31 SLOC, CC 4, nesting 1) | P4 Rendah | kandidat · struktur PHP |
| 85 | `app/Http/Controllers/ServiceContentController.php:91` | ServiceContentController: 2 long methods, longest 49 SLOC, max CC 12 (store: 49 SLOC, CC 12, nesting 3) | P4 Rendah | kandidat · struktur PHP |
| 86 | `app/Services/Analysis/QuotaAwareProvider.php:40` | QuotaAwareProvider: 1 long methods, longest 40 SLOC, max CC 8 (analyze: 40 SLOC, CC 8, nesting 2) | P4 Rendah | kandidat · struktur PHP |
| 87 | `app/Http/Controllers/DashboardDataController.php:39` | DashboardDataController: 1 long methods, longest 162 SLOC, max CC 47 (save: 162 SLOC, CC 47, nesting 6) | P1 Mendesak | kandidat · struktur PHP |
| 88 | `app/Http/Controllers/PublicComplaintController.php:256` | PublicComplaintController: 2 long methods, longest 160 SLOC, max CC 47 (resolvePrefillData: 114 SLOC, CC 47, nesting 3) | P1 Mendesak | kandidat · struktur PHP |
| 89 | `app/Services/LegalAnalysisService.php:265` | LegalAnalysisService: 6 long methods, longest 196 SLOC, max CC 62 (validateAndFilterOutput: 196 SLOC, CC 62, nesting 4) | P1 Mendesak | kandidat · struktur PHP |
| 90 | `app/Services/LegalIngestionService.php:186` | LegalIngestionService: 11 long methods, longest 153 SLOC, max CC 51 (ingestRecord: 153 SLOC, CC 51, nesting 2) | P1 Mendesak | kandidat · struktur PHP |
| 91 | `app/Services/LegalRetrievalService.php:213` | LegalRetrievalService: 8 long methods, longest 195 SLOC, max CC 95 (retrieve: 195 SLOC, CC 70, nesting 4) | P1 Mendesak | kandidat · struktur PHP |
| 92 | `app/Console/Commands/CheckJdihStatus.php:19` | CheckJdihStatus: 1 long methods, longest 104 SLOC, max CC 30 (handle: 104 SLOC, CC 30, nesting 3) | P2 Tinggi | kandidat · struktur PHP |
| 93 | `app/Http/Controllers/ConsultationController.php:242` | ConsultationController: 7 long methods, longest 138 SLOC, max CC 29 (send: 138 SLOC, CC 24, nesting 3) | P2 Tinggi | kandidat · struktur PHP |
| 94 | `app/Services/Analysis/MockProvider.php:26` | MockProvider: 2 long methods, longest 97 SLOC, max CC 28 (analyze: 97 SLOC, CC 28, nesting 4) | P2 Tinggi | kandidat · struktur PHP |
| 95 | `app/Services/ComplaintService.php:274` | ComplaintService: 6 long methods, longest 57 SLOC, max CC 26 (trackByTicket: 53 SLOC, CC 26, nesting 2) | P2 Tinggi | kandidat · struktur PHP |
| 96 | `app/Services/JdihCatalogService.php:147` | JdihCatalogService: 2 long methods, longest 44 SLOC, max CC 31 (catalogDocument: 24 SLOC, CC 31, nesting 0) | P2 Tinggi | kandidat · struktur PHP |

### 2.2 Long Parameter List (10 Temuan · `20 mnt` · `php:S107`, `kandidat:long-parameter-list`)

| No | Lokasi File & Baris | Pesan / Temuan | Tingkat / Prioritas | Debt / Sumber |
| ---: | --- | --- | --- | --- |
| 97 | `app/Services/LlmQuotaService.php:174` | This function has 8 parameters, which is greater than the 7 authorized. | Sedang | `20 mnt` |
| 98 | `app/Services/LlmQuotaService.php:174` | LlmQuotaService: max 8 parameters, 3 methods with >= 4 (recordError(8 params)) | P2 Tinggi | kandidat · struktur PHP |
| 99 | `app/Services/Analysis/DeepSeekProvider.php:232` | DeepSeekProvider: max 5 parameters, 1 methods with >= 4 (sendChatCompletion(5 params)) | P3 Sedang | kandidat · struktur PHP |
| 100 | `app/Services/Analysis/MockProvider.php:236` | MockProvider: max 5 parameters, 1 methods with >= 4 (buildRelevanceReason(5 params)) | P3 Sedang | kandidat · struktur PHP |
| 101 | `app/Services/ComplaintService.php:146` | ComplaintService: max 5 parameters, 2 methods with >= 4 (buildComplaintPayLoad(5 params)) | P3 Sedang | kandidat · struktur PHP |
| 102 | `app/Services/LegalAssistantService.php:272` | LegalAssistantService: max 5 parameters, 3 methods with >= 4 (generateFromContext(5 params)) | P3 Sedang | kandidat · struktur PHP |
| 103 | `app/Services/LegalRetrievalService.php:899` | LegalRetrievalService: max 6 parameters, 3 methods with >= 4 (buildChunkArray(6 params)) | P3 Sedang | kandidat · struktur PHP |
| 104 | `app/Services/JdihCatalogService.php:147` | JdihCatalogService: max 4 parameters, 1 methods with >= 4 (catalogDocument(4 params)) | P4 Rendah | kandidat · struktur PHP |
| 105 | `app/Services/LegalAnalysisService.php:83` | LegalAnalysisService: max 4 parameters, 2 methods with >= 4 (analyze(4 params)) | P4 Rendah | kandidat · struktur PHP |
| 106 | `app/Services/LegalIngestionService.php:186` | LegalIngestionService: max 4 parameters, 3 methods with >= 4 (ingestRecord(4 params)) | P4 Rendah | kandidat · struktur PHP |

### 2.3 Large Class (14 Temuan · Kandidat, tanpa debt · `kandidat:large-class`)

| No | Lokasi File & Baris | Pesan / Temuan | Prioritas | Sumber |
| ---: | --- | --- | --- | --- |
| 107 | `app/Http/Controllers/ConsultationController.php:21` | ConsultationController: SLOC 559 / NOM 15 / WMC 125 (SLOC 559, 15 methods (11 public), 0 fields, WMC 125, LCOM4 1) | P2 Tinggi | kandidat · struktur PHP |
| 108 | `app/Http/Controllers/DashboardDataController.php:16` | DashboardDataController: SLOC 293 / NOM 12 / WMC 90 (SLOC 293, 12 methods (7 public), 0 fields, WMC 90, LCOM4 0) | P3 Sedang | kandidat · struktur PHP |
| 109 | `app/Http/Controllers/PublicComplaintController.php:16` | PublicComplaintController: SLOC 324 / NOM 5 / WMC 84 (SLOC 324, 5 methods (3 public), 0 fields, WMC 84, LCOM4 1) | P3 Sedang | kandidat · struktur PHP |
| 110 | `app/Providers/AppServiceProvider.php:16` | AppServiceProvider: SLOC 198 / NOM 7 / WMC 58 (SLOC 198, 7 methods (2 public), 1 fields, WMC 58, LCOM4 1) | P3 Sedang | kandidat · struktur PHP |
| 111 | `app/Services/Analysis/DeepSeekProvider.php:14` | DeepSeekProvider: SLOC 248 / NOM 9 / WMC 59 (SLOC 248, 9 methods (6 public), 1 fields, WMC 59, LCOM4 1) | P3 Sedang | kandidat · struktur PHP |
| 112 | `app/Services/Analysis/MockProvider.php:7` | MockProvider: SLOC 212 / NOM 8 / WMC 59 (SLOC 212, 8 methods (3 public), 0 fields, WMC 59, LCOM4 0) | P3 Sedang | kandidat · struktur PHP |
| 113 | `app/Services/ComplaintService.php:11` | ComplaintService: SLOC 300 / NOM 11 / WMC 99 (SLOC 300, 11 methods (6 public), 0 fields, WMC 99, LCOM4 0) | P3 Sedang | kandidat · struktur PHP |
| 114 | `app/Services/EmbeddingService.php:8` | EmbeddingService: SLOC 272 / NOM 7 / WMC 61 (SLOC 272, 7 methods (6 public), 0 fields, WMC 61, LCOM4 0) | P3 Sedang | kandidat · struktur PHP |
| 115 | `app/Services/JdihCatalogService.php:10` | JdihCatalogService: SLOC 169 / NOM 13 / WMC 77 (SLOC 169, 13 methods (4 public), 0 fields, WMC 77, LCOM4 1) | P3 Sedang | kandidat · struktur PHP |
| 116 | `app/Services/LlmQuotaService.php:10` | LlmQuotaService: SLOC 355 / NOM 11 / WMC 62 (SLOC 355, 11 methods (6 public), 0 fields, WMC 62, LCOM4 0) | P3 Sedang | kandidat · struktur PHP |
| 117 | `app/Services/LegalRetrievalService.php:7` | LegalRetrievalService: SLOC 891 / NOM 13 / WMC 299 (SLOC 891, 13 methods (4 public), 0 fields, WMC 299, LCOM4 1) | P1 Mendesak | kandidat · struktur PHP |
| 118 | `app/Services/LegalAnalysisService.php:12` | LegalAnalysisService: SLOC 552 / NOM 14 / WMC 179 (SLOC 552, 14 methods (6 public), 0 fields, WMC 179, LCOM4 1) | P2 Tinggi | kandidat · struktur PHP |
| 119 | `app/Services/LegalAssistantService.php:10` | LegalAssistantService: SLOC 530 / NOM 11 / WMC 113 (SLOC 530, 11 methods (5 public), 0 fields, WMC 113, LCOM4 1) | P2 Tinggi | kandidat · struktur PHP |
| 120 | `app/Services/LegalIngestionService.php:12` | LegalIngestionService: SLOC 675 / NOM 14 / WMC 213 (SLOC 675, 14 methods (8 public), 1 fields, WMC 213, LCOM4 1) | P2 Tinggi | kandidat · struktur PHP |

### 2.4 Primitive Obsession (14 Temuan · Kandidat, tanpa debt · `kandidat:primitive-obsession`)

| No | Lokasi File & Baris | Pesan / Temuan | Prioritas | Sumber |
| ---: | --- | --- | --- | --- |
| 121 | `app/Http/Controllers/ConsultationController.php:21` | ConsultationController: 69 string-key array reads (send: 24 array-key reads) | P3 Sedang | kandidat · struktur PHP |
| 122 | `app/Http/Controllers/DashboardDataController.php:16` | DashboardDataController: 73 string-key array reads (save: 50 array-key reads) | P3 Sedang | kandidat · struktur PHP |
| 123 | `app/Services/ComplaintService.php:11` | ComplaintService: 69 string-key array reads (trackByTicket: 22 array-key reads) | P3 Sedang | kandidat · struktur PHP |
| 124 | `app/Services/LegalAnalysisService.php:12` | LegalAnalysisService: 132 string-key array reads (validateAndFilterOutput: 50 array-key reads) | P3 Sedang | kandidat · struktur PHP |
| 125 | `app/Services/LegalAssistantService.php:10` | LegalAssistantService: 131 string-key array reads (synthesizeGroundedAnswer: 48 array-key reads) | P3 Sedang | kandidat · struktur PHP |
| 126 | `app/Services/LegalIngestionService.php:12` | LegalIngestionService: 94 string-key array reads (ingestRecord: 56 array-key reads) | P3 Sedang | kandidat · struktur PHP |
| 127 | `app/Services/LegalRetrievalService.php:7` | LegalRetrievalService: 63 string-key array reads (retrieve: 38 array-key reads) | P3 Sedang | kandidat · struktur PHP |
| 128 | `app/Http/Controllers/PublicComplaintController.php:16` | PublicComplaintController: 40 string-key array reads (store: 21 array-key reads) | P4 Rendah | kandidat · struktur PHP |
| 129 | `app/Services/JdihCatalogService.php:10` | JdihCatalogService: 59 string-key array reads (catalogDocument: 20 array-key reads) | P4 Rendah | kandidat · struktur PHP |
| 130 | `app/Console/Commands/QuotaStatus.php:8` | QuotaStatus: 22 string-key array reads (handle: 22 array-key reads) | P5 Minor | kandidat · struktur PHP |
| 131 | `app/Console/Commands/TestRagScenarios.php:10` | TestRagScenarios: 13 string-key array reads (handle: 13 array-key reads) | P5 Minor | kandidat · struktur PHP |
| 132 | `app/Services/Analysis/DeepSeekProvider.php:14` | DeepSeekProvider: 16 string-key array reads (buildRequestPayload: 12 array-key reads) | P5 Minor | kandidat · struktur PHP |
| 133 | `app/Services/Analysis/MockProvider.php:7` | MockProvider: 18 string-key array reads (analyze: 18 array-key reads) | P5 Minor | kandidat · struktur PHP |
| 134 | `app/Services/JdihManifestService.php:5` | JdihManifestService: 17 string-key array reads (loadAll: 13 array-key reads) | P5 Minor | kandidat · struktur PHP |

---

## 3. Kategori Di Luar Katalog (137 Temuan · `3 hari 1 jam`)

| Sub-kategori | Jumlah Temuan | Debt / Keterangan |
| --- | ---: | --- |
| Aturan SonarQube lain | 123 | `2 hari 7 jam` · 16 rule |
| HTML & aksesibilitas | 11 | `55 mnt` · `Web:S6819`, `Web:S9379` |
| CSS | 3 | `15 mnt` · `css:S7924` |
| **Total Di Luar Katalog** | **137** | **`3 hari 1 jam`** |

### 3.1 Aturan SonarQube Lain (123 Temuan · `2 hari 7 jam` · 16 rule)

| No | Lokasi File & Baris | Pesan / Temuan | Tingkat | Debt |
| ---: | --- | --- | --- | --- |
| 1 | `app/Services/Analysis/DeepSeekProvider.php:305` | Simplify this regular expression to reduce its complexity from 51 to the 20 allowed. | Sedang | `1 jam 10 mnt` |
| 2 | `app/Services/Analysis/DeepSeekProvider.php:293` | Simplify this regular expression to reduce its complexity from 37 to the 20 allowed. | Sedang | `42 mnt` |
| 3 | `app/Services/Analysis/MockProvider.php:179` | Simplify this regular expression to reduce its complexity from 33 to the 20 allowed. | Sedang | `34 mnt` |
| 4 | `app/Services/LegalIngestionService.php:846` | This method has 8 returns, which is more than the 3 allowed. | Sedang | `20 mnt` |
| 5 | `app/Services/Analysis/MockProvider.php:145` | This method has 6 returns, which is more than the 3 allowed. | Sedang | `20 mnt` |
| 6 | `app/Services/Analysis/MockProvider.php:171` | Simplify this regular expression to reduce its complexity from 26 to the 20 allowed. | Sedang | `20 mnt` |
| 7 | `app/Services/Analysis/MockProvider.php:217` | This method has 5 returns, which is more than the 3 allowed. | Sedang | `20 mnt` |
| 8 | `app/Services/LegalIngestionService.php:753` | This method has 4 returns, which is more than the 3 allowed. | Sedang | `20 mnt` |
| 9 | `app/Services/Analysis/QuotaAwareProvider.php:87` | This method has 4 returns, which is more than the 3 allowed. | Sedang | `20 mnt` |
| 10 | `app/Services/LegalAnalysisService.php:622` | This method has 4 returns, which is more than the 3 allowed. | Sedang | `20 mnt` |
| 11 | `app/Services/JdihCatalogService.php:27` | This function has 4 returns, which is more than the 3 allowed. | Sedang | `20 mnt` |
| 12 | `app/Http/Controllers/ConsultationController.php:129` | This method has 4 returns, which is more than the 3 allowed. | Sedang | `20 mnt` |
| 13 | `resources/js/consultation/app.js:143` | Simplify this regular expression to reduce its runtime, as it has super-linear performance due to backtracking. | Sedang | `20 mnt` |
| 14 | `app/Services/LlmQuotaService.php:24` | This method has 5 returns, which is more than the 3 allowed. | Sedang | `20 mnt` |
| 15 | `app/Http/Controllers/ConsultationController.php:540` | This method has 4 returns, which is more than the 3 allowed. | Sedang | `20 mnt` |
| 16 | `app/Services/LegalRetrievalService.php:556` | This method has 34 returns, which is more than the 3 allowed. | Sedang | `20 mnt` |
| 17 | `app/Http/Controllers/PublicComplaintController.php:58` | This method has 4 returns, which is more than the 3 allowed. | Sedang | `20 mnt` |
| 18 | `app/Services/LegalRetrievalService.php:458` | This method has 4 returns, which is more than the 3 allowed. | Sedang | `20 mnt` |
| 19 | `app/Providers/AppServiceProvider.php:54` | This method has 5 returns, which is more than the 3 allowed. | Sedang | `20 mnt` |
| 20 | `app/Providers/AppServiceProvider.php:118` | This method has 5 returns, which is more than the 3 allowed. | Sedang | `20 mnt` |
| 21 | `app/Services/EmbeddingService.php:312` | This method has 5 returns, which is more than the 3 allowed. | Sedang | `20 mnt` |
| 22 | `app/Services/JdihManifestService.php:10` | This method has 4 returns, which is more than the 3 allowed. | Sedang | `20 mnt` |
| 23 | `app/Services/LegalAnalysisService.php:83` | This method has 4 returns, which is more than the 3 allowed. | Sedang | `20 mnt` |
| 24 | `app/Services/LegalIngestionService.php:151` | Define and throw a dedicated exception instead of using a generic one. | Sedang | `20 mnt` |
| 25 | `app/Services/LegalIngestionService.php:133` | Define and throw a dedicated exception instead of using a generic one. | Sedang | `20 mnt` |
| 26 | `app/Services/LegalAnalysisService.php:190` | This method has 7 returns, which is more than the 3 allowed. | Sedang | `20 mnt` |
| 27 | `app/Services/ComplaintService.php:15` | This method has 4 returns, which is more than the 3 allowed. | Sedang | `20 mnt` |
| 28 | `app/Services/ComplaintService.php:337` | This function has 4 returns, which is more than the 3 allowed. | Sedang | `20 mnt` |
| 29 | `app/Services/LegalIngestionService.php:509` | Simplify this regular expression to reduce its complexity from 24 to the 20 allowed. | Sedang | `16 mnt` |
| 30 | `resources/js/dashboard/app.js:154` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 31 | `resources/js/dashboard/app.js:22` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 32 | `resources/js/dashboard/app.js:22` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 33 | `resources/js/dashboard/app.js:22` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 34 | `resources/js/dashboard/app.js:22` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 35 | `resources/js/dashboard/app.js:22` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 36 | `resources/js/dashboard/app.js:22` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 37 | `resources/js/dashboard/app.js:44` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 38 | `resources/js/dashboard/app.js:44` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 39 | `resources/js/dashboard/app.js:44` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 40 | `resources/js/dashboard/app.js:48` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 41 | `resources/js/dashboard/app.js:48` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 42 | `resources/js/dashboard/app.js:48` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 43 | `resources/js/dashboard/app.js:48` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 44 | `resources/js/dashboard/app.js:57` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 45 | `resources/js/dashboard/app.js:57` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 46 | `resources/js/dashboard/app.js:57` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 47 | `resources/js/dashboard/app.js:57` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 48 | `resources/js/dashboard/app.js:57` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 49 | `resources/js/dashboard/app.js:57` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 50 | `resources/js/dashboard/app.js:60` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 51 | `resources/js/dashboard/app.js:60` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 52 | `resources/js/dashboard/app.js:63` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 53 | `resources/js/dashboard/app.js:63` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 54 | `resources/js/dashboard/app.js:63` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 55 | `resources/js/dashboard/app.js:63` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 56 | `resources/js/dashboard/app.js:63` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 57 | `resources/js/dashboard/app.js:63` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 58 | `resources/js/dashboard/app.js:63` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 59 | `resources/js/dashboard/app.js:63` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 60 | `resources/js/dashboard/app.js:63` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 61 | `resources/js/dashboard/app.js:63` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 62 | `resources/js/dashboard/app.js:63` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 63 | `resources/js/dashboard/app.js:94` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 64 | `resources/js/dashboard/app.js:94` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 65 | `resources/js/dashboard/app.js:135` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 66 | `resources/js/dashboard/app.js:135` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 67 | `resources/js/dashboard/app.js:135` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 68 | `resources/js/dashboard/app.js:141` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 69 | `resources/js/dashboard/app.js:141` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 70 | `resources/js/dashboard/app.js:141` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 71 | `resources/js/dashboard/app.js:141` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 72 | `resources/js/dashboard/app.js:144` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 73 | `resources/js/dashboard/app.js:150` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 74 | `resources/js/dashboard/app.js:150` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 75 | `resources/js/dashboard/app.js:150` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 76 | `resources/js/dashboard/app.js:154` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 77 | `resources/js/dashboard/app.js:155` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 78 | `resources/js/dashboard/app.js:155` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 79 | `resources/js/dashboard/app.js:155` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 80 | `resources/js/dashboard/app.js:159` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 81 | `resources/js/dashboard/app.js:159` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 82 | `resources/js/dashboard/app.js:159` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 83 | `resources/js/dashboard/app.js:159` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 84 | `resources/js/dashboard/app.js:159` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 85 | `resources/js/dashboard/app.js:159` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 86 | `resources/js/dashboard/app.js:159` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 87 | `resources/js/dashboard/app.js:159` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 88 | `resources/js/dashboard/app.js:159` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 89 | `resources/js/dashboard/app.js:159` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 90 | `resources/js/dashboard/app.js:165` | Refactor this code to not use nested template literals. | Sedang | `10 mnt` |
| 91 | `resources/js/dashboard/app.js:99` | This statement will not be executed conditionally; only the first statement will be. The rest will execute unconditionally. | Sedang | `5 mnt` |
| 92 | `app/Services/Analysis/DeepSeekProvider.php:305` | Use concise character class syntax '\d' instead of '[0-9]'. | Rendah | `5 mnt` |
| 93 | `app/Http/Controllers/ServiceContentController.php:165` | Merge this if statement with the enclosing one. | Sedang | `5 mnt` |
| 94 | `app/Services/LegalRetrievalService.php:769` | Merge this if statement with the enclosing one. | Sedang | `5 mnt` |
| 95 | `resources/js/dashboard/app.js:110` | This statement will not be executed conditionally; only the first statement will be. The rest will execute unconditionally. | Sedang | `5 mnt` |
| 96 | `resources/js/components/confirm-dialog.js:36` | Prefer using an optional chain expression instead, as it's more concise and easier to read. | Rendah | `5 mnt` |
| 97 | `resources/js/components/confirm-dialog.js:39` | Prefer `.dataset` over `hasAttribute(…)`. | Tinggi | `5 mnt` |
| 98 | `resources/js/components/confirm-dialog.js:40` | Prefer `.dataset` over `setAttribute(…)`. | Tinggi | `5 mnt` |
| 99 | `resources/js/components/confirm-dialog.js:50` | Prefer `.dataset` over `hasAttribute(…)`. | Tinggi | `5 mnt` |
| 100 | `resources/js/components/confirm-dialog.js:51` | Prefer `.dataset` over `removeAttribute(…)`. | Tinggi | `5 mnt` |
| 101 | `resources/js/components/confirm-dialog.js:116` | Prefer `.dataset` over `removeAttribute(…)`. | Tinggi | `5 mnt` |
| 102 | `resources/js/components/motion.js:22` | Prefer `.dataset` over `setAttribute(…)`. | Tinggi | `5 mnt` |
| 103 | `resources/js/components/motion.js:31` | Prefer `.dataset` over `hasAttribute(…)`. | Tinggi | `5 mnt` |
| 104 | `resources/js/components/motion.js:32` | Prefer `.dataset` over `removeAttribute(…)`. | Tinggi | `5 mnt` |
| 105 | `resources/js/components/motion.js:39` | Prefer `.dataset` over `removeAttribute(…)`. | Tinggi | `5 mnt` |
| 106 | `resources/js/consultation/app.js:23` | Prefer `.dataset` over `hasAttribute(…)`. | Tinggi | `5 mnt` |
| 107 | `resources/js/consultation/app.js:112` | Move function 'isMessageFallback' to the outer scope. | Sedang | `5 mnt` |
| 108 | `resources/js/consultation/app.js:130` | Move function 'formatTime' to the outer scope. | Sedang | `5 mnt` |
| 109 | `resources/js/consultation/app.js:142` | Move function 'formatAssistantBody' to the outer scope. | Sedang | `5 mnt` |
| 110 | `resources/js/consultation/app.js:392` | Move function 'getBubbleSizingClasses' to the outer scope. | Sedang | `5 mnt` |
| 111 | `resources/js/dashboard/app.js:123` | This statement will not be executed conditionally; only the first statement will be. The rest will execute unconditionally. | Sedang | `5 mnt` |
| 112 | `resources/js/dashboard/app.js:132` | This statement will not be executed conditionally; only the first statement will be. The rest will execute unconditionally. | Sedang | `5 mnt` |
| 113 | `resources/js/dashboard/app.js:13` | Prefer `.findLast(…)` over `.filter(…).at(-1)`. | Sedang | `5 mnt` |
| 114 | `resources/js/dashboard/app.js:31` | This statement will not be executed conditionally; only the first statement will be. The rest will execute unconditionally. | Sedang | `5 mnt` |
| 115 | `resources/js/dashboard/app.js:31` | This statement will not be executed conditionally; only the first statement will be. The rest will execute unconditionally. | Sedang | `5 mnt` |
| 116 | `resources/js/dashboard/app.js:34` | This statement will not be executed conditionally; only the first statement will be. The rest will execute unconditionally. | Sedang | `5 mnt` |
| 117 | `resources/js/dashboard/app.js:199` | The empty object is useless. | Rendah | `5 mnt` |
| 118 | `resources/js/jdih/catalog.js:41` | The catch parameter `problem` should be named `error_`. | Rendah | `5 mnt` |
| 119 | `resources/js/dashboard/app.js:9` | Prefer top-level await over an async function `initialize` call. | Sedang | `5 mnt` |
| 120 | `resources/js/consultation/app.js:1038` | Prefer `.dataset` over `getAttribute(…)`. | Tinggi | `5 mnt` |
| 121 | `resources/js/dashboard/app.js:22` | Spread an array literal in array literal is unnecessary. | Rendah | `5 mnt` |
| 122 | `app/Services/LegalAnalysisService.php:88` | Merge this if statement with the enclosing one. | Sedang | `5 mnt` |
| 123 | `app/Services/LegalIngestionService.php:453` | Merge this if statement with the enclosing one. | Sedang | `5 mnt` |

### 3.2 HTML & Aksesibilitas (11 Temuan · `55 mnt` · `Web:S6819`, `Web:S9379`)

| No | Lokasi File & Baris | Pesan / Temuan | Tingkat | Debt |
| ---: | --- | --- | --- | --- |
| 124 | `resources/views/complaint/track.blade.php:93` | Use `<output>` instead of the status role to ensure accessibility across all devices. | Sedang | `5 mnt` |
| 125 | `resources/views/complaint/track.blade.php:451` | Use `<output>` instead of the status role to ensure accessibility across all devices. | Sedang | `5 mnt` |
| 126 | `resources/views/consultation/complaint-form.blade.php:47` | Use `<output>` instead of the status role to ensure accessibility across all devices. | Sedang | `5 mnt` |
| 127 | `resources/views/consultation/home.blade.php:300` | Use `<output>` instead of the status role to ensure accessibility across all devices. | Sedang | `5 mnt` |
| 128 | `resources/views/consultation/index.blade.php:150` | Use `<output>` instead of the status role to ensure accessibility across all devices. | Sedang | `5 mnt` |
| 129 | `resources/views/consultation/index.blade.php:165` | Use `<output>` instead of the status role to ensure accessibility across all devices. | Sedang | `5 mnt` |
| 130 | `resources/views/dashboard/index.blade.php:14` | Use `<output>` instead of the status role to ensure accessibility across all devices. | Sedang | `5 mnt` |
| 131 | `resources/views/dashboard/login.blade.php:27` | Remove this "autofocus" attribute, as it can reduce usability and accessibility for users. | Rendah | `5 mnt` |
| 132 | `resources/views/services/form.blade.php:68` | Use `<output>` instead of the status role to ensure accessibility across all devices. | Sedang | `5 mnt` |
| 133 | `resources/views/services/form.blade.php:81` | Use `<output>` instead of the status role to ensure accessibility across all devices. | Sedang | `5 mnt` |
| 134 | `resources/views/services/layout.blade.php:133` | Use `<output>` instead of the status role to ensure accessibility across all devices. | Sedang | `5 mnt` |

### 3.3 CSS (3 Temuan · `15 mnt` · `css:S7924`)

| No | Lokasi File & Baris | Pesan / Temuan | Tingkat | Debt |
| ---: | --- | --- | --- | --- |
| 135 | `resources/css/app.css:289` | Text does not meet the minimal contrast requirement with its background. | Sedang | `5 mnt` |
| 136 | `resources/css/app.css:1231` | Text does not meet the minimal contrast requirement with its background. | Sedang | `5 mnt` |
| 137 | `resources/css/app.css:1254` | Text does not meet the minimal contrast requirement with its background. | Sedang | `5 mnt` |
