<?php

namespace App\Services;

use App\Exceptions\LegalIngestionException;
use App\Services\Analysis\MockProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class LegalIngestionService
{
    /**
     * @var array<string, array{0: string, 1: string}>
     */
    private const DOCUMENT_TYPE_KEYWORDS = [
        'Peraturan Pemerintah' => ['peraturan pemerintah', 'pp no'],
        'Peraturan Presiden' => ['peraturan presiden', 'perpres'],
        'Peraturan Daerah' => ['peraturan daerah', 'perda'],
        'Peraturan Bupati' => ['peraturan bupati', 'perbup'],
        'Peraturan Menteri' => ['peraturan menteri', 'permen'],
    ];

    private readonly JdihManifestService $manifestService;

    public function __construct(
        private readonly EmbeddingService $embeddingService,
        ?JdihManifestService $manifestService = null
    ) {
        $this->manifestService = $manifestService ?? app(JdihManifestService::class);
    }

    /**
     * Proses seluruh dokumen JDIH dan SOP Layanan yang ada di dashboard_records serta berkas PDF resmi
     * yang terdaftar pada jdih_manifest.csv. Bersifat idempotent.
     *
     * @return array{documents_processed: int, jdih_count: int, sop_count: int, chunks_indexed: int}
     */
    public function ingestAll(?string $manifestPath = null, ?string $pdfDir = null): array
    {
        $manifestEntries = $this->manifestService->loadAll($manifestPath);
        $this->syncManifestDocumentsWithLocalPdfs($manifestEntries, $pdfDir);

        $records = DB::table('dashboard_records')
            ->whereIn('collection', ['documents', 'contents'])
            ->orderBy('id')
            ->get();

        return DB::transaction(
            fn (): array => $this->ingestDashboardRecords($records, $manifestEntries, $pdfDir)
        );
    }

    /**
     * Proses ulang satu dokumen JDIH yang dikelola dashboard.
     *
     * @return array{status: 'indexed'|'failed'|'not_found', document_key: string, chunks_indexed: int, message: string}
     */
    public function processDocument(string $documentKey, ?string $manifestPath = null, ?string $pdfDir = null): array
    {
        $documentKey = trim($documentKey);
        if ($documentKey === '' || ! preg_match('/^[A-Za-z0-9_-]{1,80}$/', $documentKey)) {
            throw new \InvalidArgumentException('Kunci dokumen tidak valid.');
        }

        $manifestKey = strtoupper($documentKey);
        $manifestEntries = $this->manifestService->loadAll($manifestPath);
        $this->syncManifestDocumentsWithLocalPdfs($manifestEntries, $pdfDir, $manifestKey);

        $record = DB::table('dashboard_records')
            ->where('collection', 'documents')
            ->where('record_key', $documentKey)
            ->first();

        if (! $record) {
            return [
                'status' => 'not_found',
                'document_key' => $documentKey,
                'chunks_indexed' => 0,
                'message' => 'Dokumen JDIH tidak ditemukan.',
            ];
        }

        try {
            $chunksIndexed = DB::transaction(
                fn (): int => $this->ingestLockedDocument($documentKey, $manifestEntries, $pdfDir),
                3
            );

            return [
                'status' => 'indexed',
                'document_key' => $documentKey,
                'chunks_indexed' => $chunksIndexed,
                'message' => "Dokumen berhasil diekstrak dan {$chunksIndexed} potongan terindeks.",
            ];
        } catch (\Throwable $e) {
            Log::warning('Pemrosesan dokumen JDIH gagal.', [
                'document_key' => $documentKey,
                'error' => $e->getMessage(),
            ]);

            $this->markProcessingFailed($documentKey);

            return [
                'status' => 'failed',
                'document_key' => $documentKey,
                'chunks_indexed' => 0,
                'message' => 'Dokumen belum dapat diproses. Periksa PDF, metadata, dan coba kembali.',
            ];
        }
    }

    /**
     * Proses satu record dokumen JDIH atau SOP menjadi potongan chunk terstruktur beserta metadata sanksi dan status.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>|null  $manifest
     */
    public function ingestRecord(object $record, array $payload, ?array $manifest = null, ?string $pdfDir = null): int
    {
        $meta = $this->resolveRecordMetadata($record, $payload, $manifest);

        $rawText = $this->extractText($record, $payload, $meta['doc_key'], $pdfDir);
        if (trim($rawText) === '') {
            return 0;
        }

        $chunks = $this->chunkDocumentText(
            $rawText,
            $meta['doc_name'],
            $meta['doc_number'],
            (string) ($payload['summary'] ?? '')
        );
        if (empty($chunks)) {
            return 0;
        }

        $now = now();
        $this->persistDocumentChunks($meta, $chunks, $now);
        $this->updateIndexedJdihRecord($meta, $payload, $now);

        return count($chunks);
    }

    /**
     * Ekstrak teks dari berkas PDF resmi (prioritas: storage/app/private/jdih/{doc_key}.pdf,
     * lalu file_path upload admin, lalu field body/summary).
     *
     * @param  array<string, mixed>  $payload
     */
    public function extractText(object $record, array $payload, ?string $docKey = null, ?string $pdfDir = null): string
    {
        $resolvedKey = $docKey ?? (string) ($record->record_key ?? ($payload['id'] ?? ''));
        $officialPdfText = $this->extractOfficialLocalPdfText($resolvedKey, $pdfDir);
        if ($officialPdfText !== '') {
            return $officialPdfText;
        }

        $parts = [];
        $uploadedPdfText = $this->extractUploadedRecordPdfText($record);
        if ($uploadedPdfText !== '') {
            $parts[] = $uploadedPdfText;
        }

        if (! empty($payload['body']) && is_string($payload['body'])) {
            $parts[] = trim($payload['body']);
        }

        if (empty($parts) && ! empty($payload['summary']) && is_string($payload['summary'])) {
            $parts[] = trim($payload['summary']);
        }

        return trim(implode("\n\n", $parts));
    }

    /**
     * Ekstrak metadata hukum terstruktur per potongan pasal:
     * nomor pasal, ayat, penanda ketentuan pidana/sanksi, bunyi sanksi persis, dan rujuk pasal norma.
     *
     * @return array{
     *     pasal_nomor: ?string,
     *     ayat: ?string,
     *     is_ketentuan_pidana: bool,
     *     sanksi_jenis: ?string,
     *     sanksi_teks: ?string,
     *     rujuk_pasal: ?string
     * }
     */
    public function extractChunkLegalMetadata(string $articleLabel, string $content): array
    {
        $pasalNomor = preg_match('/\bPasal\s+(\d+[A-Z]?)\b/iu', $articleLabel, $pm)
            ? strtoupper(trim($pm[1]))
            : null;
        $ayat = $this->extractAyatNumber($articleLabel, $content);
        $sanctionInfo = $this->extractChunkSanction($content);
        $rujukPasal = $this->extractReferencedArticles($content, $pasalNomor);

        return [
            'pasal_nomor' => $pasalNomor,
            'ayat' => $ayat,
            'is_ketentuan_pidana' => $sanctionInfo['has_sanction'],
            'sanksi_jenis' => $sanctionInfo['jenis'],
            'sanksi_teks' => $sanctionInfo['teks'],
            'rujuk_pasal' => $rujukPasal,
        ];
    }

    /**
     * Pecah teks dokumen hukum per Pasal/Ayat sambil melacak nomor halaman PDF bila tersedia.
     * Fallback: pecah per paragraf dengan overlap bila struktur Pasal tidak ditemukan.
     *
     * @return list<array{article_label: string, content: string, pdf_page?: ?int}>
     */
    public function chunkDocumentText(string $text, string $docName = '', string $docNumber = '', string $summary = ''): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", trim($text));
        if ($normalized === '') {
            return [];
        }

        $sections = $this->extractArticleSections($normalized);
        if (! empty($sections)) {
            $chunks = $this->buildChunksFromArticleSections($sections);
            if (! empty($chunks)) {
                return $chunks;
            }
        }

        $cleanNormalized = trim((string) preg_replace('/\[\[PDF_PAGE:\d+\]\]\s*/u', '', $normalized));

        return $this->chunkByParagraphWithOverlap($cleanNormalized, $summary);
    }

    /**
     * Fallback chunking per paragraf dengan overlap.
     *
     * @return list<array{article_label: string, content: string}>
     */
    public function chunkByParagraphWithOverlap(string $text, string $summary = ''): array
    {
        $maxChars = max(200, (int) config('rag.retrieval.chunk_max_chars', 600));
        $overlapChars = max(40, min(250, (int) config('rag.retrieval.chunk_overlap_chars', 120)));

        $paragraphs = preg_split('/\n\s*\n/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [$text];
        $chunks = [];
        $buffer = '';

        foreach ($paragraphs as $rawPara) {
            $para = trim(preg_replace('/\s+/u', ' ', $rawPara) ?? $rawPara);
            if ($para === '') {
                continue;
            }

            if ($buffer !== '' && (mb_strlen($buffer) + 1 + mb_strlen($para)) > $maxChars) {
                $chunks[] = [
                    'article_label' => 'Paragraf '.(count($chunks) + 1),
                    'content' => $buffer,
                ];
                $overlapText = mb_substr($buffer, max(0, mb_strlen($buffer) - $overlapChars));
                $buffer = trim($overlapText.' '.$para);

                continue;
            }

            $buffer = $buffer === '' ? $para : $buffer.' '.$para;
        }

        if ($buffer === '') {
            return $chunks;
        }

        if (empty($chunks) && mb_strlen($buffer) > $maxChars) {
            return $this->chunkSingleLongBuffer($buffer, $maxChars, $overlapChars);
        }

        $chunks[] = [
            'article_label' => 'Paragraf '.(count($chunks) + 1),
            'content' => $buffer,
        ];

        return $chunks;
    }

    /**
     * @param  iterable<object>  $records
     * @param  array<string, array<string, mixed>>  $manifestEntries
     * @return array{documents_processed: int, jdih_count: int, sop_count: int, chunks_indexed: int}
     */
    private function ingestDashboardRecords(iterable $records, array $manifestEntries, ?string $pdfDir): array
    {
        $stats = [
            'documents_processed' => 0,
            'jdih_count' => 0,
            'sop_count' => 0,
            'chunks_indexed' => 0,
        ];
        $activeDocumentKeys = [];

        foreach ($records as $record) {
            $count = $this->processBatchRecord($record, $manifestEntries, $pdfDir);
            if ($count <= 0) {
                continue;
            }

            $stats['documents_processed']++;
            $stats['chunks_indexed'] += $count;
            $activeDocumentKeys[] = $record->record_key;
            $bucket = $record->collection === 'documents' ? 'jdih_count' : 'sop_count';
            $stats[$bucket]++;
        }

        if (! empty($activeDocumentKeys)) {
            DB::table('knowledge_chunks')
                ->whereNotIn('document_key', $activeDocumentKeys)
                ->delete();
        }

        return $stats;
    }

    /**
     * @param  array<string, array<string, mixed>>  $manifestEntries
     */
    private function processBatchRecord(object $record, array $manifestEntries, ?string $pdfDir): int
    {
        $payload = $this->decodeRecordPayload($record);

        if ($record->collection === 'contents' && ($payload['category'] ?? '') !== 'SOP') {
            return 0;
        }

        // Hapus templat sintetis lama (JDIH-026..080 "Seri N") yang tidak memiliki PDF resmi.
        if ($this->isLegacySyntheticTemplate((string) $record->record_key, $payload, $pdfDir)) {
            DB::table('knowledge_chunks')->where('document_key', $record->record_key)->delete();
            DB::table('dashboard_records')->where('id', $record->id)->delete();

            return 0;
        }

        $manifest = $manifestEntries[strtoupper((string) $record->record_key)] ?? null;

        return $this->ingestRecord($record, $payload, $manifest, $pdfDir);
    }

    /**
     * @param  array<string, array<string, mixed>>  $manifestEntries
     */
    private function ingestLockedDocument(string $documentKey, array $manifestEntries, ?string $pdfDir): int
    {
        $lockedRecord = DB::table('dashboard_records')
            ->where('collection', 'documents')
            ->where('record_key', $documentKey)
            ->lockForUpdate()
            ->first();

        if (! $lockedRecord) {
            throw new LegalIngestionException('Dokumen tidak tersedia untuk diproses.');
        }

        $payload = $this->decodeRecordPayload($lockedRecord);
        $payload['status'] = 'Memproses';
        $payload['extraction'] = 'Memproses';
        unset($payload['processing_error']);

        DB::table('dashboard_records')
            ->where('id', $lockedRecord->id)
            ->update([
                'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);

        $manifest = $manifestEntries[strtoupper($documentKey)] ?? null;
        $count = $this->ingestRecord($lockedRecord, $payload, $manifest, $pdfDir);
        if ($count === 0) {
            throw new LegalIngestionException('Tidak ada teks yang dapat diekstrak dari dokumen.');
        }

        return $count;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>|null  $manifest
     * @return array<string, mixed>
     */
    private function resolveRecordMetadata(object $record, array $payload, ?array $manifest): array
    {
        $isJdih = $record->collection === 'documents';
        $category = $isJdih ? 'JDIH' : 'SOP';
        $docKey = (string) ($record->record_key ?: ($payload['id'] ?? 'DOC-'.$record->id));
        $resolvedManifest = $manifest ?? $this->manifestService->find($docKey);

        $docName = trim((string) ($payload['title'] ?? ($resolvedManifest['judul'] ?? 'Dokumen '.$docKey)));
        $fallbackNumber = $isJdih ? $docKey : 'SOP/'.$docKey;
        $docNumber = $this->resolveDocumentNumber($payload, $resolvedManifest, $fallbackNumber);

        $rawType = trim((string) ($payload['type'] ?? ''));
        $docType = ($rawType !== '' && ! in_array(strtolower($rawType), ['daerah', 'umum'], true))
            ? $rawType
            : $this->inferDocumentType($docName, $docNumber, $category);

        $statusBerlaku = strtolower(trim((string) ($payload['status_berlaku'] ?? ($resolvedManifest['status'] ?? 'berlaku'))));
        if (! in_array($statusBerlaku, ['berlaku', 'diubah', 'dicabut'], true)) {
            $statusBerlaku = 'berlaku';
        }

        return [
            'record_id' => $record->id,
            'is_jdih' => $isJdih,
            'category' => $category,
            'doc_key' => $docKey,
            'doc_name' => $docName,
            'doc_number' => $docNumber,
            'doc_year' => $this->resolveDocumentYear($payload, $resolvedManifest),
            'doc_type' => $docType,
            'topic' => trim((string) ($payload['topic'] ?? $payload['category'] ?? ($resolvedManifest['kategori'] ?? 'Umum'))),
            'base_url' => trim((string) ($payload['source_url'] ?? '/rujukan/'.rawurlencode($docKey))),
            'status_berlaku' => $statusBerlaku,
            'diubah_oleh' => trim((string) ($payload['diubah_oleh'] ?? ($resolvedManifest['diubah_oleh'] ?? ''))),
            'dicabut_oleh' => trim((string) ($payload['dicabut_oleh'] ?? ($resolvedManifest['dicabut_oleh'] ?? ''))),
            'source_page_url' => trim((string) ($payload['source_page_url'] ?? ($resolvedManifest['url_halaman'] ?? ''))),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>|null  $manifest
     */
    private function resolveDocumentNumber(array $payload, ?array $manifest, string $fallbackNumber): string
    {
        $fromManifest = ! empty($manifest)
            ? $this->manifestService->formatDocumentNumber($manifest)
            : $fallbackNumber;

        return trim((string) ($payload['number'] ?? $fromManifest));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>|null  $manifest
     */
    private function resolveDocumentYear(array $payload, ?array $manifest): int
    {
        $updatedYear = isset($payload['updated'])
            ? substr((string) $payload['updated'], 0, 4)
            : date('Y');
        $docYear = (int) ($payload['year'] ?? ($manifest['tahun'] ?? $updatedYear));

        if ($docYear < 1900 || $docYear > 2100) {
            return (int) date('Y');
        }

        return $docYear;
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  list<array{article_label: string, content: string, pdf_page?: ?int}>  $chunks
     */
    private function persistDocumentChunks(array $meta, array $chunks, object $now): void
    {
        $hasVerificationColumns = Schema::hasColumn('knowledge_chunks', 'pasal_nomor');
        $rowContext = array_merge($meta, [
            'embedding_model' => (string) config('rag.embedding.model', 'bhima-legal-embed-v1'),
            'now' => $now,
            'has_verification_columns' => $hasVerificationColumns,
        ]);

        $chunkRows = [];
        foreach ($chunks as $index => $chunk) {
            $chunkRows[] = $this->buildKnowledgeChunkRow($rowContext, $index, $chunk);
        }

        $updateColumns = [
            'record_id',
            'chunk_hash',
            'document_name',
            'document_type',
            'document_number',
            'document_year',
            'article_label',
            'source_url',
            'category',
            'topic',
            'content',
            'keywords',
            'embedding',
            'embedding_model',
            'updated_at',
        ];

        if ($hasVerificationColumns) {
            $updateColumns = array_merge($updateColumns, [
                'pasal_nomor',
                'ayat',
                'is_ketentuan_pidana',
                'sanksi_jenis',
                'sanksi_teks',
                'rujuk_pasal',
                'status_berlaku',
                'diubah_oleh',
                'dicabut_oleh',
                'source_page_url',
                'pdf_page',
            ]);
        }

        DB::table('knowledge_chunks')->upsert(
            $chunkRows,
            ['document_key', 'chunk_index'],
            $updateColumns
        );

        DB::table('knowledge_chunks')
            ->where('document_key', $meta['doc_key'])
            ->where('chunk_index', '>=', count($chunks))
            ->delete();
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array{article_label: string, content: string, pdf_page?: ?int}  $chunk
     * @return array<string, mixed>
     */
    private function buildKnowledgeChunkRow(array $ctx, int $index, array $chunk): array
    {
        $articleLabel = $chunk['article_label'];
        $anchor = Str::slug($articleLabel);
        $baseUrl = (string) $ctx['base_url'];
        $sourceUrl = str_contains($baseUrl, '#') ? $baseUrl : $baseUrl.'#'.$anchor;

        $contextForEmbedding = implode(' ', array_filter([
            $ctx['doc_name'],
            $ctx['doc_number'],
            $ctx['topic'],
            $articleLabel,
            $chunk['content'],
        ]));

        $tokens = $this->embeddingService->tokenize($contextForEmbedding);
        $keywords = implode(' ', array_unique($tokens));
        $embedding = $this->embeddingService->embed($contextForEmbedding);
        $chunkHash = hash('sha256', implode('|', [$ctx['doc_key'], $index, $articleLabel, $chunk['content']]));

        $row = [
            'document_key' => $ctx['doc_key'],
            'chunk_index' => $index,
            'record_id' => $ctx['record_id'],
            'chunk_hash' => $chunkHash,
            'document_name' => $ctx['doc_name'],
            'document_type' => $ctx['doc_type'],
            'document_number' => $ctx['doc_number'],
            'document_year' => $ctx['doc_year'],
            'article_label' => $articleLabel,
            'source_url' => $sourceUrl,
            'category' => $ctx['category'],
            'topic' => $ctx['topic'],
            'content' => $chunk['content'],
            'keywords' => $keywords,
            'embedding' => json_encode($embedding),
            'embedding_model' => $ctx['embedding_model'],
            'updated_at' => $ctx['now'],
            'created_at' => $ctx['now'],
        ];

        if ($ctx['has_verification_columns']) {
            $row = array_merge($row, $this->buildVerificationColumns($ctx, $articleLabel, $chunk));
        }

        return $row;
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array{article_label: string, content: string, pdf_page?: ?int}  $chunk
     * @return array<string, mixed>
     */
    private function buildVerificationColumns(array $ctx, string $articleLabel, array $chunk): array
    {
        $legalMeta = $this->extractChunkLegalMetadata($articleLabel, $chunk['content']);

        return [
            'pasal_nomor' => $legalMeta['pasal_nomor'],
            'ayat' => $legalMeta['ayat'],
            'is_ketentuan_pidana' => $legalMeta['is_ketentuan_pidana'],
            'sanksi_jenis' => $legalMeta['sanksi_jenis'],
            'sanksi_teks' => $legalMeta['sanksi_teks'],
            'rujuk_pasal' => $legalMeta['rujuk_pasal'],
            'status_berlaku' => $ctx['status_berlaku'],
            'diubah_oleh' => $ctx['diubah_oleh'] !== '' ? $ctx['diubah_oleh'] : null,
            'dicabut_oleh' => $ctx['dicabut_oleh'] !== '' ? $ctx['dicabut_oleh'] : null,
            'source_page_url' => $ctx['source_page_url'] !== '' ? $ctx['source_page_url'] : null,
            'pdf_page' => $chunk['pdf_page'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, mixed>  $payload
     */
    private function updateIndexedJdihRecord(array $meta, array $payload, object $now): void
    {
        if (! $meta['is_jdih']) {
            return;
        }

        $targetStatus = $meta['status_berlaku'] === 'dicabut' ? 'Dicabut (Arsip)' : 'Terindeks';
        $needsUpdate = ($payload['status'] ?? '') !== $targetStatus
            || ($payload['extraction'] ?? '') !== 'Berhasil'
            || isset($payload['processing_error']);

        if (! $needsUpdate) {
            return;
        }

        $payload['extraction'] = 'Berhasil';
        $payload['status'] = $targetStatus;
        $payload['indexed_at'] = $now->toIso8601String();
        unset($payload['processing_error']);
        $payload['status_berlaku'] = $meta['status_berlaku'];

        foreach (['source_page_url', 'diubah_oleh', 'dicabut_oleh'] as $optionalField) {
            if ($meta[$optionalField] !== '') {
                $payload[$optionalField] = $meta[$optionalField];
            }
        }

        DB::table('dashboard_records')
            ->where('id', $meta['record_id'])
            ->update([
                'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                'updated_at' => $now,
            ]);
    }

    private function extractOfficialLocalPdfText(string $resolvedKey, ?string $pdfDir): string
    {
        if ($resolvedKey === '') {
            return '';
        }

        $officialPdfPath = $this->manifestService->findLocalPdfPath($resolvedKey, $pdfDir);
        if ($officialPdfPath === null || ! is_readable($officialPdfPath)) {
            return '';
        }

        return $this->extractPdfText((string) file_get_contents($officialPdfPath));
    }

    private function extractUploadedRecordPdfText(object $record): string
    {
        if (empty($record->file_path) || ! Storage::disk('local')->exists($record->file_path)) {
            return '';
        }

        $pdfBytes = (string) Storage::disk('local')->get($record->file_path);

        return $this->extractPdfText($pdfBytes);
    }

    private function extractAyatNumber(string $articleLabel, string $content): ?string
    {
        if (preg_match('/\bAyat\s*\((\d+)\)/iu', $articleLabel, $am)) {
            return trim($am[1]);
        }

        if (preg_match('/^\s*\((\d+)\)\s+/u', $content, $am)) {
            return trim($am[1]);
        }

        return null;
    }

    /**
     * @return array{has_sanction: bool, jenis: ?string, teks: ?string}
     */
    private function extractChunkSanction(string $content): array
    {
        $sanction = MockProvider::extractSanctionFromChunkContent($content, '');
        if ($sanction['bunyi_sanksi_ringkas'] !== '') {
            return [
                'has_sanction' => true,
                'jenis' => $sanction['jenis'],
                'teks' => $sanction['bunyi_sanksi_ringkas'],
            ];
        }

        // Tangkap pola denda atau kurungan eksplisit yang belum tercakup regex umum.
        $sentences = preg_split('/\.(?!\d)/u', $content) ?: [$content];
        foreach ($sentences as $sentence) {
            if (preg_match('/(?:pidana\s+kurungan|denda\s+paling\s+(?:banyak|sedikit))/iu', $sentence, $dm, PREG_OFFSET_CAPTURE) === 1) {
                $matched = trim(substr($sentence, $dm[0][1]), ' .;,');
                $jenis = str_contains(mb_strtolower($matched, 'UTF-8'), 'kurungan') ? 'pidana' : 'denda';

                return [
                    'has_sanction' => true,
                    'jenis' => $jenis,
                    'teks' => $matched,
                ];
            }
        }

        return [
            'has_sanction' => false,
            'jenis' => null,
            'teks' => null,
        ];
    }

    private function extractReferencedArticles(string $content, ?string $pasalNomor): ?string
    {
        $referenced = [];
        $refPatterns = [
            '/sebagaimana\s+dimaksud\s+(?:dalam|pada)\s+(Pasal\s+\d+[A-Z]?(?:\s+ayat\s*\(\d+\))?)/iu',
            '/(?:melanggar|ketentuan)\s+(Pasal\s+\d+[A-Z]?(?:\s+ayat\s*\(\d+\))?)/iu',
        ];

        foreach ($refPatterns as $pattern) {
            if (preg_match_all($pattern, $content, $rm)) {
                $this->collectValidArticleReferences($rm[1], $pasalNomor, $referenced);
            }
        }

        if (empty($referenced)) {
            return null;
        }

        return mb_substr(implode('; ', array_values($referenced)), 0, 120);
    }

    /**
     * @param  list<string>  $rawReferences
     * @param  array<string, string>  $referenced
     */
    private function collectValidArticleReferences(array $rawReferences, ?string $pasalNomor, array &$referenced): void
    {
        foreach ($rawReferences as $rawRef) {
            $cleanRef = trim(preg_replace('/\s+/u', ' ', $rawRef) ?? $rawRef);
            if (
                $pasalNomor !== null
                && preg_match('/^Pasal\s+(\d+[A-Z]?)/iu', $cleanRef, $rn)
                && strcasecmp($rn[1], $pasalNomor) === 0
            ) {
                continue;
            }
            $referenced[mb_strtolower($cleanRef, 'UTF-8')] = $cleanRef;
        }
    }

    /**
     * @return list<array{article_label: string, remainder_header: string, body_lines: list<string>, pdf_page: ?int}>
     */
    private function extractArticleSections(string $normalized): array
    {
        $currentPage = str_contains($normalized, '[[PDF_PAGE:') ? 1 : null;
        $sections = [];

        foreach (explode("\n", $normalized) as $rawLine) {
            $line = trim($rawLine);
            if ($line === '') {
                continue;
            }

            if (preg_match('/^\[\[PDF_PAGE:(\d+)\]\]$/', $line, $pm)) {
                $currentPage = (int) $pm[1];

                continue;
            }

            $header = $this->parseArticleHeaderLine($line, $currentPage);
            if ($header !== null) {
                $sections[] = $header;

                continue;
            }

            if (! empty($sections)) {
                $sections[array_key_last($sections)]['body_lines'][] = $line;
            }
        }

        return $sections;
    }

    /**
     * @return ?array{article_label: string, remainder_header: string, body_lines: list<string>, pdf_page: ?int}
     */
    private function parseArticleHeaderLine(string $line, ?int $currentPage): ?array
    {
        if (mb_strlen($line) > 120 || ! preg_match('/^(Pasal\s+\d+[A-Z]?)(\s+.*)?$/iu', $line, $baseMatch)) {
            return null;
        }

        [$articleLabel, $remainder] = $this->splitArticleHeaderTail($baseMatch[1], (string) ($baseMatch[2] ?? ''));
        $looksLikeHeader = $remainder === '' || (mb_strlen($remainder) <= 85 && ! str_ends_with($remainder, '.'));
        if (! $looksLikeHeader) {
            return null;
        }

        return [
            'article_label' => $articleLabel,
            'remainder_header' => $remainder,
            'body_lines' => [],
            'pdf_page' => $currentPage,
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitArticleHeaderTail(string $pasalPrefix, string $tail): array
    {
        $subPatterns = [
            '/^(\s+Ayat\s*\(\d+\))(?:\s+(.*))?$/iu',
            '/^(\s+huruf\s+[a-z])(?:\s+(.*))?$/iu',
        ];

        foreach ($subPatterns as $pattern) {
            if (preg_match($pattern, $tail, $subMatch)) {
                return [
                    trim($pasalPrefix.$subMatch[1]),
                    trim((string) ($subMatch[2] ?? '')),
                ];
            }
        }

        return [trim($pasalPrefix), trim($tail)];
    }

    /**
     * @param  list<array{article_label: string, remainder_header: string, body_lines: list<string>, pdf_page: ?int}>  $sections
     * @return list<array{article_label: string, content: string, pdf_page?: ?int}>
     */
    private function buildChunksFromArticleSections(array $sections): array
    {
        $chunks = [];
        foreach ($sections as $section) {
            foreach ($this->splitSectionIntoAyatChunks($section) as $chunk) {
                $chunks[] = $chunk;
            }
        }

        return $chunks;
    }

    /**
     * @param  array{article_label: string, remainder_header: string, body_lines: list<string>, pdf_page: ?int}  $section
     * @return list<array{article_label: string, content: string, pdf_page: ?int}>
     */
    private function splitSectionIntoAyatChunks(array $section): array
    {
        $articleLabel = $section['article_label'];
        $bodyWithNewlines = $this->resolveSectionBodyText($section);

        // Pecah per Ayat hanya jika penanda berada di awal baris, bukan di tengah kalimat rujukan.
        $subAyat = preg_split('/\n(?=(?:Ayat\s*)?\(\d+\)\s+)/iu', $bodyWithNewlines, -1, PREG_SPLIT_NO_EMPTY);
        if (! is_array($subAyat) || count($subAyat) <= 1) {
            return [[
                'article_label' => $articleLabel,
                'content' => trim(preg_replace('/\s+/u', ' ', $bodyWithNewlines) ?? $bodyWithNewlines),
                'pdf_page' => $section['pdf_page'],
            ]];
        }

        $chunks = [];
        foreach ($subAyat as $idx => $ayatText) {
            $ayatClean = trim(preg_replace('/\s+/u', ' ', $ayatText) ?? $ayatText);
            if ($ayatClean === '') {
                continue;
            }
            $chunks[] = [
                'article_label' => $this->formatSubAyatLabel($articleLabel, $ayatClean, $idx),
                'content' => $ayatClean,
                'pdf_page' => $section['pdf_page'],
            ];
        }

        return $chunks;
    }

    /**
     * @param  array{article_label: string, remainder_header: string, body_lines: list<string>, pdf_page: ?int}  $section
     */
    private function resolveSectionBodyText(array $section): string
    {
        $bodyWithNewlines = trim(implode("\n", $section['body_lines']));
        $remainderHeader = $section['remainder_header'];

        if ($bodyWithNewlines === '') {
            return $remainderHeader !== '' ? $remainderHeader : $section['article_label'];
        }

        if ($remainderHeader !== '' && ! str_starts_with($bodyWithNewlines, $remainderHeader)) {
            return $remainderHeader.': '.$bodyWithNewlines;
        }

        return $bodyWithNewlines;
    }

    private function formatSubAyatLabel(string $articleLabel, string $ayatClean, int $idx): string
    {
        if (preg_match('/^(?:Ayat\s*)?\((\d+)\)/iu', $ayatClean, $am)) {
            return stripos($articleLabel, 'Ayat') === false
                ? $articleLabel.' Ayat ('.$am[1].')'
                : $articleLabel;
        }

        return $idx > 0 ? $articleLabel.' Bagian '.($idx + 1) : $articleLabel;
    }

    /**
     * @return list<array{article_label: string, content: string}>
     */
    private function chunkSingleLongBuffer(string $buffer, int $maxChars, int $overlapChars): array
    {
        $step = max(100, $maxChars - $overlapChars);
        $len = mb_strlen($buffer);
        $chunks = [];

        for ($offset = 0; $offset < $len; $offset += $step) {
            $slice = trim(mb_substr($buffer, $offset, $maxChars));
            if ($slice !== '') {
                $chunks[] = [
                    'article_label' => 'Paragraf '.(count($chunks) + 1),
                    'content' => $slice,
                ];
            }
            if ($offset + $maxChars >= $len) {
                break;
            }
        }

        return $chunks;
    }

    /**
     * Sinkronkan dokumen pada jdih_manifest.csv yang berkas PDF resminya sudah tersedia di storage/app/private/jdih/
     * ke dashboard_records agar langsung terindeks secara otomatis.
     *
     * @param  array<string, array<string, mixed>>  $manifestEntries
     */
    private function syncManifestDocumentsWithLocalPdfs(array $manifestEntries, ?string $pdfDir = null, ?string $onlyDocumentKey = null): void
    {
        if (empty($manifestEntries)) {
            return;
        }

        foreach ($manifestEntries as $docKey => $entry) {
            if ($onlyDocumentKey !== null && strcasecmp($docKey, $onlyDocumentKey) !== 0) {
                continue;
            }

            $pdfPath = $this->manifestService->findLocalPdfPath($docKey, $pdfDir);
            if ($pdfPath !== null) {
                $this->upsertSyncedManifestDocument($docKey, $entry, $pdfPath);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function upsertSyncedManifestDocument(string $docKey, array $entry, string $pdfPath): void
    {
        $now = now();
        $existing = DB::table('dashboard_records')
            ->where('collection', 'documents')
            ->where('record_key', $docKey)
            ->first();

        $existingPayload = $this->decodeRecordPayload($existing);
        $formattedNumber = $this->manifestService->formatDocumentNumber($entry);
        $statusBerlaku = (string) ($entry['status'] ?? 'berlaku');

        $payload = array_merge($existingPayload, [
            'id' => $docKey,
            'title' => (string) ($entry['judul'] ?? $docKey),
            'type' => $this->inferDocumentType((string) ($entry['judul'] ?? ''), $formattedNumber, 'JDIH'),
            'number' => $formattedNumber,
            'year' => (int) ($entry['tahun'] ?? (int) date('Y')),
            'category' => (string) ($entry['kategori'] ?? 'Umum'),
            'source_url' => '/rujukan/'.$docKey,
            'source_page_url' => (string) ($entry['url_halaman'] ?? ''),
            'status_berlaku' => $statusBerlaku,
            'diubah_oleh' => $this->nonEmptyStringOrNull($entry['diubah_oleh'] ?? null),
            'dicabut_oleh' => $this->nonEmptyStringOrNull($entry['dicabut_oleh'] ?? null),
            'filename' => basename($pdfPath),
            'extraction' => 'Menunggu',
            'status' => $statusBerlaku === 'dicabut' ? 'Dicabut (Arsip)' : 'Menunggu',
            'updated' => $now->toDateString(),
        ]);

        DB::table('dashboard_records')->upsert(
            [[
                'collection' => 'documents',
                'record_key' => $docKey,
                'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                'file_path' => $existing?->file_path,
                'created_at' => $existing?->created_at ?? $now,
                'updated_at' => $now,
            ]],
            ['collection', 'record_key'],
            ['payload', 'updated_at']
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeRecordPayload(?object $record): array
    {
        if ($record === null) {
            return [];
        }

        $decoded = json_decode((string) $record->payload, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function nonEmptyStringOrNull(mixed $value): ?string
    {
        $text = (string) ($value ?? '');

        return $text !== '' ? $text : null;
    }

    private function markProcessingFailed(string $documentKey): void
    {
        $record = DB::table('dashboard_records')
            ->where('collection', 'documents')
            ->where('record_key', $documentKey)
            ->first();

        if (! $record) {
            return;
        }

        $payload = $this->decodeRecordPayload($record);
        $payload['status'] = 'Gagal';
        $payload['extraction'] = 'Gagal';
        $payload['processing_error'] = 'Teks PDF tidak dapat diekstrak. Periksa berkas atau gunakan PDF berbasis teks.';

        DB::table('dashboard_records')
            ->where('id', $record->id)
            ->update([
                'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
    }

    /**
     * Deteksi dokumen templat karangan lama (JDIH-026..080 bertajuk "... Seri N") yang tidak memiliki PDF resmi.
     *
     * @param  array<string, mixed>  $payload
     */
    private function isLegacySyntheticTemplate(string $docKey, array $payload, ?string $pdfDir = null): bool
    {
        if (! preg_match('/^JDIH-(\d+)$/i', $docKey, $m)) {
            return false;
        }

        $num = (int) $m[1];
        $title = (string) ($payload['title'] ?? '');
        $isSyntheticRangeAndTitle = $num >= 26
            && $num <= 80
            && preg_match('/\bSeri\s+\d+$/i', $title) === 1;

        return $isSyntheticRangeAndTitle
            && $this->manifestService->findLocalPdfPath($docKey, $pdfDir) === null;
    }

    /**
     * Ekstraksi teks ringan dari berkas PDF per halaman dengan penanda [[PDF_PAGE:N]]
     * tanpa dependensi eksternal berat (mendukung operator Tj dan TJ).
     */
    private function extractPdfText(string $pdfBytes): string
    {
        $pages = [];
        $pageNum = 0;

        if (preg_match_all('/stream[\r\n]+(.*?)[\r\n]+endstream/s', $pdfBytes, $streamMatches)) {
            foreach ($streamMatches[1] as $rawStream) {
                $lines = $this->extractPdfTextOperators($this->decodePdfStream($rawStream));
                if (! empty($lines)) {
                    $pageNum++;
                    $pages[] = "[[PDF_PAGE:{$pageNum}]]\n".implode("\n", $lines);
                }
            }
        }

        if (empty($pages)) {
            $lines = $this->extractPdfTextOperators($pdfBytes);
            if (! empty($lines)) {
                $pages[] = "[[PDF_PAGE:1]]\n".implode("\n", $lines);
            }
        }

        $text = trim(implode("\n\n", $pages));
        $text = preg_replace('/[^\P{C}\n\t]+/u', ' ', $text) ?? '';

        return trim($text);
    }

    private function decodePdfStream(string $rawStream): string
    {
        $decoded = @gzuncompress($rawStream);
        if ($decoded === false) {
            $decoded = @gzinflate($rawStream);
        }

        return is_string($decoded) ? $decoded : $rawStream;
    }

    /**
     * @return list<string>
     */
    private function extractPdfTextOperators(string $stream): array
    {
        $balancedParen1 = '(?<p1>\((?:[^()\\\\]|\\\\.|(?&p1))*\))';
        $balancedParen2 = '(?<p2>\((?:[^()\\\\]|\\\\.|(?&p2))*\))';
        $pattern = '/'.$balancedParen1.'\s*Tj|\[((?:[^\[\]]|'.$balancedParen2.')*)\]\s*TJ/s';

        if (! preg_match_all($pattern, $stream, $matches, PREG_SET_ORDER)) {
            return [];
        }

        $lines = [];
        foreach ($matches as $match) {
            $piece = $this->decodePdfTextMatch($match, $balancedParen1);
            if ($piece !== '') {
                $lines[] = $piece;
            }
        }

        return $lines;
    }

    /**
     * @param  array<int|string, string>  $match
     */
    private function decodePdfTextMatch(array $match, string $balancedParenPattern): string
    {
        if (! empty($match['p1'])) {
            return trim(stripcslashes(substr($match['p1'], 1, -1)));
        }

        if (empty($match[2]) || ! preg_match_all('/'.$balancedParenPattern.'/s', $match[2], $inner)) {
            return '';
        }

        $parts = array_map(
            static fn (string $tok): string => stripcslashes(substr($tok, 1, -1)),
            $inner['p1']
        );

        return trim(implode('', $parts));
    }

    private function inferDocumentType(string $name, string $number, string $category): string
    {
        if ($category === 'SOP' || str_starts_with(strtoupper($number), 'SOP')) {
            return 'SOP Layanan';
        }

        $combined = mb_strtolower($name.' '.$number);

        return (str_contains($combined, 'undang-undang') || str_starts_with($combined, 'uu '))
            ? 'Undang-Undang'
            : $this->matchRegulationTypeByKeyword($combined);
    }

    private function matchRegulationTypeByKeyword(string $combined): string
    {
        foreach (self::DOCUMENT_TYPE_KEYWORDS as $type => $needles) {
            if (str_contains($combined, $needles[0]) || str_contains($combined, $needles[1])) {
                return $type;
            }
        }

        return 'Peraturan Perundang-undangan';
    }
}
