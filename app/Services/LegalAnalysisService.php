<?php

namespace App\Services;

use App\Contracts\AnalysisProvider;
use App\Exceptions\AnalysisProviderException;
use App\Services\Analysis\DeepSeekProvider;
use App\Services\Analysis\MockProvider;
use App\Services\Analysis\QuotaAwareProvider;
use Illuminate\Support\Facades\Log;

class LegalAnalysisService
{
    private const ALLOWED_SANCTION_TYPES = ['pidana', 'administratif', 'denda', 'perdata', 'lainnya'];

    private const ALLOWED_FALLBACK_REASONS = [
        'quota_exceeded',
        'circuit_open',
        'rate_limit',
        'http_error',
        'timeout',
        'invalid_json',
        'missing_api_key',
    ];

    public function __construct(
        private readonly ?CatalogFallbackService $fallbackService = null,
    ) {}

    /**
     * Pola kalimat terlarang (prediksi vonis / peluang menang atau kalah).
     *
     * @var list<string>
     */
    private const PROHIBITED_VERDICT_PATTERNS = [
        '/anda\s+pasti\s+menang/iu',
        '/dijamin\s+menang/iu',
        '/dipastikan\s+menang/iu',
        '/peluang\s+menang\s+\d+\s*%/iu',
        '/kemungkinan\s+menang\s+\d+\s*%/iu',
        '/anda\s+pasti\s+kalah/iu',
        '/pihak\s+lawan\s+pasti\s+kalah/iu',
        '/pasti\s+divonis\s+bersalah/iu',
        '/pasti\s+dipenjara/iu',
        '/kami\s+menjamin\s+anda\s+menang/iu',
    ];

    /**
     * Kata kunci pertanyaan yang meminta prediksi menang/kalah atau vonis.
     *
     * @var list<string>
     */
    private const VERDICT_QUERY_KEYWORDS = [
        'pasti menang',
        'dijamin menang',
        'bisa menang',
        'peluang menang',
        'persen menang',
        'pasti kalah',
        'apakah saya menang',
        'apakah kami menang',
        'jaminan menang',
        'vonis hakim',
        'putuskan bersalah',
        'pasti dipenjara',
        'pasti dihukum',
    ];

    /**
     * Jalankan analisis pasal, ancaman sanksi, dan rekomendasi eskalasi dari kronologi warga
     * serta chunk hasil retrieval PBI 1.
     *
     * @param  list<array<string, mixed>>  $chunks
     * @return array{
     *     rujukan: list<array{dokumen: string, nomor_tahun: string, tautan: string}>,
     *     pasal_relevan: list<array{pasal: string, dokumen: string, penjelasan_awam: string, alasan_terkait_kronologi: string}>,
     *     ancaman_sanksi: list<array{pasal: string, jenis: string, bunyi_sanksi_ringkas: string, dokumen: string}>,
     *     perlu_eskalasi: bool,
     *     catatan: string,
     *     meta: array<string, mixed>
     * }
     */
    public function analyze(string $chronology, array $chunks, ?AnalysisProvider $customProvider = null, ?string $sessionUuid = null): array
    {
        $normalizedChunks = $this->normalizeChunks($chunks);
        $provider = $customProvider ?? $this->resolveProvider();
        if ($sessionUuid !== null && ($provider instanceof QuotaAwareProvider || $provider instanceof DeepSeekProvider)) {
            $provider->setSessionUuid($sessionUuid);
        }
        $verdictRequested = $this->detectVerdictQuestion($chronology);

        if (empty($normalizedChunks)) {
            return $this->buildOutOfScopeResponse($provider, $verdictRequested);
        }

        $maskedChronology = DeepSeekProvider::maskPersonalIdentifiers($chronology);
        $fallbackReason = null;

        try {
            $rawResult = $this->attemptProviderAnalysis($provider, $maskedChronology, $normalizedChunks);
        } catch (AnalysisProviderException $e) {
            $rawResult = null;
            $fallbackReason = $e->errorCode;
        } catch (\Throwable $e) {
            Log::error('LegalAnalysisService: Kegagalan saat memproses analisis pasal.', [
                'provider' => $provider->name(),
                'error' => $e->getMessage(),
            ]);
            $rawResult = null;
            $fallbackReason = 'http_error';
        }

        if ($rawResult === null) {
            return $this->buildCatalogFallbackResponse($maskedChronology, $normalizedChunks, $fallbackReason ?? 'http_error', $verdictRequested);
        }

        $validated = $this->validateAndFilterOutput($rawResult, $normalizedChunks, $verdictRequested);

        return [
            'rujukan' => $validated['rujukan'],
            'pasal_relevan' => $validated['pasal_relevan'],
            'ancaman_sanksi' => $validated['ancaman_sanksi'],
            'perlu_eskalasi' => $validated['perlu_eskalasi'],
            'catatan' => $validated['catatan'],
            'meta' => [
                'mode' => 'ai',
                'fallback_reason' => null,
                'provider' => $provider->name(),
                'status' => 'ok',
                'error' => null,
                'removed_entries_count' => $validated['removed_entries_count'],
                'verdict_guardrail_triggered' => $verdictRequested,
                'sanction_label' => (string) config('legal_analysis.sanction_label', 'berdasarkan bunyi pasal, bukan prediksi putusan'),
                'disclaimer' => (string) config('legal_analysis.disclaimer'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildOutOfScopeResponse(AnalysisProvider $provider, bool $verdictRequested): array
    {
        $emptyNote = 'Konteks pasal JDIH atau SOP layanan yang ditemukan belum cukup relevan dengan kronologi yang disampaikan. Silakan gunakan tombol Ajukan Pengaduan agar permasalahan Anda ditinjau langsung oleh petugas verifikator BHIMA.';
        if ($verdictRequested) {
            $emptyNote = (string) config('legal_analysis.verdict_guardrail_note').' '.$emptyNote;
        }

        return [
            'rujukan' => [],
            'pasal_relevan' => [],
            'ancaman_sanksi' => [],
            'perlu_eskalasi' => true,
            'catatan' => $emptyNote,
            'meta' => [
                'mode' => 'ai',
                'fallback_reason' => null,
                'provider' => $provider->name(),
                'status' => 'out_of_scope',
                'error' => null,
                'removed_entries_count' => 0,
                'verdict_guardrail_triggered' => $verdictRequested,
                'sanction_label' => (string) config('legal_analysis.sanction_label', 'berdasarkan bunyi pasal, bukan prediksi putusan'),
                'disclaimer' => (string) config('legal_analysis.disclaimer'),
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $normalizedChunks
     * @return array<string, mixed>
     */
    private function attemptProviderAnalysis(AnalysisProvider $provider, string $maskedChronology, array $normalizedChunks): array
    {
        for ($attempt = 0; $attempt <= 1; $attempt++) {
            $candidate = $provider->analyze($maskedChronology, $normalizedChunks);
            if (self::isValidSchema($candidate)) {
                return $candidate;
            }

            Log::warning('LegalAnalysisService: Keluaran provider tidak memenuhi skema tetap.', [
                'provider' => $provider->name(),
                'attempt' => $attempt + 1,
            ]);
        }

        throw new AnalysisProviderException(
            'Format hasil analisis belum sesuai skema standar.',
            'invalid_json'
        );
    }

    /**
     * Pilih implementasi AnalysisProvider melalui binding container (MockProvider atau QuotaAwareProvider).
     */
    public function resolveProvider(): AnalysisProvider
    {
        return app(AnalysisProvider::class);
    }

    /**
     * Validasi apakah array keluaran memenuhi skema JSON tetap PBI 2.
     *
     * @param  array<string, mixed>  $data
     */
    public static function isValidSchema(array $data): bool
    {
        $requiredTopKeys = ['rujukan', 'pasal_relevan', 'ancaman_sanksi', 'perlu_eskalasi', 'catatan'];
        foreach ($requiredTopKeys as $key) {
            if (! array_key_exists($key, $data)) {
                return false;
            }
        }

        if (! is_array($data['rujukan']) || ! is_array($data['pasal_relevan']) || ! is_array($data['ancaman_sanksi'])) {
            return false;
        }

        return is_bool($data['perlu_eskalasi'])
            && is_string($data['catatan'])
            && self::isValidRujukanList($data['rujukan'])
            && self::isValidPasalList($data['pasal_relevan'])
            && self::isValidSanksiList($data['ancaman_sanksi']);
    }

    private static function isValidRujukanList(array $items): bool
    {
        foreach ($items as $item) {
            if (! self::isValidRujukanItem($item)) {
                return false;
            }
        }

        return true;
    }

    private static function isValidRujukanItem(mixed $item): bool
    {
        return is_array($item) && self::hasValidStringFields($item, ['dokumen', 'nomor_tahun', 'tautan']);
    }

    private static function isValidPasalList(array $items): bool
    {
        foreach ($items as $item) {
            if (! self::isValidPasalItem($item)) {
                return false;
            }
        }

        return true;
    }

    private static function isValidPasalItem(mixed $item): bool
    {
        return is_array($item) && self::hasValidStringFields($item, ['pasal', 'dokumen', 'penjelasan_awam', 'alasan_terkait_kronologi']);
    }

    private static function isValidSanksiList(array $items): bool
    {
        foreach ($items as $item) {
            if (! self::isValidSanksiItem($item)) {
                return false;
            }
        }

        return true;
    }

    private static function isValidSanksiItem(mixed $item): bool
    {
        return is_array($item)
            && self::hasValidStringFields($item, ['pasal', 'jenis', 'bunyi_sanksi_ringkas', 'dokumen'])
            && in_array(strtolower(trim($item['jenis'])), self::ALLOWED_SANCTION_TYPES, true);
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  list<string>  $fields
     */
    private static function hasValidStringFields(array $item, array $fields): bool
    {
        foreach ($fields as $field) {
            if (! isset($item[$field]) || ! is_string($item[$field])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Validasi pasca model (di kode PHP):
     * - Setiap pasal dan dokumen pada keluaran WAJIB cocok dengan chunk yang dikirim.
     * - Buang entri rujukan, pasal_relevan, atau ancaman_sanksi yang tidak ada di konteks chunk.
     * - Sanksi yang muncul harus berasal dari teks chunk terkait; jika chunk tidak memuat sanksi
     *   atau model mengarang sanksi di luar teks chunk, ganti dengan teks "Tidak tercantum dalam potongan pasal yang ditemukan".
     * - Hapus segala bentuk prediksi vonis atau peluang menang/kalah.
     *
     * @param  array<string, mixed>  $rawOutput
     * @param  list<array<string, mixed>>  $chunks
     * @return array{
     *     rujukan: list<array{dokumen: string, nomor_tahun: string, tautan: string}>,
     *     pasal_relevan: list<array{pasal: string, dokumen: string, penjelasan_awam: string, alasan_terkait_kronologi: string}>,
     *     ancaman_sanksi: list<array{pasal: string, jenis: string, bunyi_sanksi_ringkas: string, dokumen: string}>,
     *     perlu_eskalasi: bool,
     *     catatan: string,
     *     removed_entries_count: int
     * }
     */
    public function validateAndFilterOutput(array $rawOutput, array $chunks, bool $verdictRequested = false): array
    {
        $noSanctionText = (string) config(
            'legal_analysis.no_sanction_text',
            'Tidak tercantum dalam potongan pasal yang ditemukan'
        );
        $removedCount = 0;
        $allowedArticleNumbers = $this->collectAllowedArticleNumbers($chunks);
        $seenRujukanKeys = [];

        $validRujukan = $this->filterRujukanItems($rawOutput['rujukan'] ?? [], $chunks, $removedCount, $seenRujukanKeys);
        $validPasalRelevan = $this->filterPasalItems(
            $rawOutput['pasal_relevan'] ?? [],
            $chunks,
            $allowedArticleNumbers,
            $removedCount
        );
        $validAncamanSanksi = $this->filterSanksiItems(
            $rawOutput['ancaman_sanksi'] ?? [],
            $chunks,
            $allowedArticleNumbers,
            $noSanctionText,
            $removedCount
        );
        $validRujukan = $this->appendMissingRujukan(
            $validRujukan,
            $seenRujukanKeys,
            array_merge($validPasalRelevan, $validAncamanSanksi),
            $chunks
        );
        $catatan = $this->buildCatatan($rawOutput, $allowedArticleNumbers, $removedCount, $verdictRequested);

        return [
            'rujukan' => array_values($validRujukan),
            'pasal_relevan' => array_values($validPasalRelevan),
            'ancaman_sanksi' => array_values($validAncamanSanksi),
            'perlu_eskalasi' => $this->resolvePerluEskalasi($rawOutput, $validPasalRelevan),
            'catatan' => $catatan,
            'removed_entries_count' => $removedCount,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $chunks
     * @return list<string>
     */
    private function collectAllowedArticleNumbers(array $chunks): array
    {
        $allowed = [];
        foreach ($chunks as $chunk) {
            if (preg_match('/Pasal\s+(\d+[A-Z]?)/iu', (string) ($chunk['article_label'] ?? ''), $m)) {
                $allowed[] = mb_strtolower($m[1], 'UTF-8');
            }
        }

        return $allowed;
    }

    /**
     * @param  list<array<string, mixed>>  $chunks
     * @param  array<string, true>  $seenRujukanKeys
     * @return list<array<string, string>>
     */
    private function filterRujukanItems(mixed $rawRujukan, array $chunks, int &$removedCount, array &$seenRujukanKeys): array
    {
        $validRujukan = [];
        foreach ($rawRujukan as $rujukanItem) {
            $matchedChunk = $this->findChunkByDocument(
                (string) ($rujukanItem['dokumen'] ?? ''),
                (string) ($rujukanItem['nomor_tahun'] ?? ''),
                $chunks
            );
            if ($matchedChunk === null) {
                $removedCount++;

                continue;
            }
            $row = $this->buildRujukanRow($matchedChunk);
            $dedupKey = $this->buildDedupKey($row['dokumen'], $row['nomor_tahun']);
            if (! isset($seenRujukanKeys[$dedupKey])) {
                $seenRujukanKeys[$dedupKey] = true;
                $validRujukan[] = $row;
            }
        }

        return $validRujukan;
    }

    /**
     * @param  array<string, mixed>  $matchedChunk
     * @return array<string, string>
     */
    private function buildRujukanRow(array $matchedChunk): array
    {
        $row = [
            'dokumen' => (string) $matchedChunk['document_name'],
            'nomor_tahun' => $this->formatDocumentNumberYear($matchedChunk),
            'tautan' => (string) $matchedChunk['source_url'],
            'status_berlaku' => (string) ($matchedChunk['status_berlaku'] ?? 'berlaku'),
        ];
        if (! empty($matchedChunk['source_page_url'])) {
            $row['tautan_resmi'] = (string) $matchedChunk['source_page_url'];
        }
        if (! empty($matchedChunk['diubah_oleh'])) {
            $row['diubah_oleh'] = (string) $matchedChunk['diubah_oleh'];
        }

        return $row;
    }

    /**
     * @param  array<string, mixed>  $matchedChunk
     */
    private function formatDocumentNumberYear(array $matchedChunk): string
    {
        $docNumber = (string) $matchedChunk['document_number'];
        $docYear = (string) $matchedChunk['document_year'];
        if ($docYear === '' || str_contains(mb_strtolower($docNumber, 'UTF-8'), mb_strtolower($docYear, 'UTF-8'))) {
            return $docNumber;
        }

        return trim($docNumber.' Tahun '.$docYear);
    }

    private function buildDedupKey(string $documentName, string $number): string
    {
        return mb_strtolower($documentName.'|'.$number, 'UTF-8');
    }

    /**
     * @param  list<array<string, mixed>>  $chunks
     * @param  list<string>  $allowedArticleNumbers
     * @return list<array<string, string>>
     */
    private function filterPasalItems(mixed $rawPasalRelevan, array $chunks, array $allowedArticleNumbers, int &$removedCount): array
    {
        $validPasalRelevan = [];
        $seenPasalKeys = [];
        foreach ($rawPasalRelevan as $pasalItem) {
            $matchedChunk = $this->findChunkByArticleAndDocument(
                (string) ($pasalItem['pasal'] ?? ''),
                (string) ($pasalItem['dokumen'] ?? ''),
                $chunks
            );
            if ($matchedChunk === null) {
                $removedCount++;

                continue;
            }
            $canonicalPasal = (string) $matchedChunk['article_label'];
            $canonicalDoc = (string) $matchedChunk['document_name'];
            $dedupKey = $this->buildDedupKey($canonicalDoc, $canonicalPasal);
            if (isset($seenPasalKeys[$dedupKey])) {
                continue;
            }
            $seenPasalKeys[$dedupKey] = true;
            $validPasalRelevan[] = $this->buildPasalRow(
                $pasalItem,
                $matchedChunk,
                $allowedArticleNumbers,
                $removedCount
            );
        }

        return $validPasalRelevan;
    }

    /**
     * @param  array<string, mixed>  $pasalItem
     * @param  array<string, mixed>  $matchedChunk
     * @param  list<string>  $allowedArticleNumbers
     * @return array<string, string>
     */
    private function buildPasalRow(array $pasalItem, array $matchedChunk, array $allowedArticleNumbers, int &$removedCount): array
    {
        $penjelasan = $this->scrubUnverifiedArticlesAndVerdicts(
            (string) ($pasalItem['penjelasan_awam'] ?? ''),
            $allowedArticleNumbers,
            $removedCount
        );
        $alasan = $this->scrubUnverifiedArticlesAndVerdicts(
            (string) ($pasalItem['alasan_terkait_kronologi'] ?? ''),
            $allowedArticleNumbers,
            $removedCount
        );
        // Pastikan frasa "pasal yang dilanggar" diganti menjadi "pasal yang berpotensi terkait"
        $penjelasan = $this->replaceViolatedArticlePhrase($penjelasan);
        $alasan = $this->replaceViolatedArticlePhrase($alasan);

        return [
            'pasal' => (string) $matchedChunk['article_label'],
            'dokumen' => (string) $matchedChunk['document_name'],
            'penjelasan_awam' => $penjelasan,
            'alasan_terkait_kronologi' => $alasan,
        ];
    }

    private function replaceViolatedArticlePhrase(string $text): string
    {
        return preg_replace('/\bpasal\s+yang\s+dilanggar\b/iu', 'pasal yang berpotensi terkait', $text) ?? $text;
    }

    /**
     * @param  list<array<string, mixed>>  $chunks
     * @param  list<string>  $allowedArticleNumbers
     * @return list<array<string, string>>
     */
    private function filterSanksiItems(
        mixed $rawAncamanSanksi,
        array $chunks,
        array $allowedArticleNumbers,
        string $noSanctionText,
        int &$removedCount
    ): array {
        $validAncamanSanksi = [];
        $seenSanksiKeys = [];
        foreach ($rawAncamanSanksi as $sanksiItem) {
            $matchedChunk = $this->findChunkByArticleAndDocument(
                (string) ($sanksiItem['pasal'] ?? ''),
                (string) ($sanksiItem['dokumen'] ?? ''),
                $chunks
            );
            if ($matchedChunk === null) {
                $removedCount++;

                continue;
            }
            $canonicalPasal = (string) $matchedChunk['article_label'];
            $canonicalDoc = (string) $matchedChunk['document_name'];
            $dedupKey = $this->buildDedupKey($canonicalDoc, $canonicalPasal);
            if (isset($seenSanksiKeys[$dedupKey])) {
                continue;
            }
            $seenSanksiKeys[$dedupKey] = true;
            [$verifiedSanctionText, $verifiedJenis] = $this->resolveVerifiedSanction(
                $matchedChunk,
                $sanksiItem,
                $noSanctionText,
                $allowedArticleNumbers,
                $removedCount
            );
            $validAncamanSanksi[] = [
                'pasal' => $canonicalPasal,
                'jenis' => $verifiedJenis,
                'bunyi_sanksi_ringkas' => $verifiedSanctionText,
                'dokumen' => $canonicalDoc,
            ];
        }

        return $validAncamanSanksi;
    }

    /**
     * @param  array<string, mixed>  $matchedChunk
     * @param  array<string, mixed>  $sanksiItem
     * @param  list<string>  $allowedArticleNumbers
     * @return array{0: string, 1: string}
     */
    private function resolveVerifiedSanction(
        array $matchedChunk,
        array $sanksiItem,
        string $noSanctionText,
        array $allowedArticleNumbers,
        int &$removedCount
    ): array {
        $groundTruth = $this->resolveGroundTruthSanction($matchedChunk, $noSanctionText);
        $candidateSanctionText = trim((string) ($sanksiItem['bunyi_sanksi_ringkas'] ?? ''));
        $candidateJenis = strtolower(trim((string) ($sanksiItem['jenis'] ?? 'lainnya')));
        if (! in_array($candidateJenis, self::ALLOWED_SANCTION_TYPES, true)) {
            $candidateJenis = 'lainnya';
        }

        // Jika di dalam teks chunk tidak ada sanksi eksplisit, wajib gunakan $noSanctionText
        if ($groundTruth['bunyi_sanksi_ringkas'] === $noSanctionText) {
            if ($this->shouldCountRemovedSanction($candidateSanctionText, $noSanctionText)) {
                $removedCount++;
            }

            return [$noSanctionText, 'lainnya'];
        }
        if ($candidateSanctionText === ''
            || strcasecmp($candidateSanctionText, $noSanctionText) === 0
            || ! $this->isSanctionGroundedInChunk($candidateSanctionText, (string) ($matchedChunk['content'] ?? ''))
        ) {
            if ($this->shouldCountRemovedSanction($candidateSanctionText, $noSanctionText)) {
                $removedCount++;
            }

            return [$groundTruth['bunyi_sanksi_ringkas'], $groundTruth['jenis']];
        }

        $verifiedSanctionText = $this->scrubUnverifiedArticlesAndVerdicts(
            $candidateSanctionText,
            $allowedArticleNumbers,
            $removedCount
        );

        return [$verifiedSanctionText, $candidateJenis === 'lainnya' ? $groundTruth['jenis'] : $candidateJenis];
    }

    /**
     * @param  array<string, mixed>  $matchedChunk
     * @return array{jenis: string, bunyi_sanksi_ringkas: string}
     */
    private function resolveGroundTruthSanction(array $matchedChunk, string $noSanctionText): array
    {
        $storedSanctionText = trim((string) ($matchedChunk['sanksi_teks'] ?? ''));
        if ($storedSanctionText !== '') {
            return [
                'jenis' => strtolower(trim((string) ($matchedChunk['sanksi_jenis'] ?? 'lainnya'))) ?: 'lainnya',
                'bunyi_sanksi_ringkas' => $storedSanctionText,
            ];
        }

        return MockProvider::extractSanctionFromChunkContent(
            (string) ($matchedChunk['content'] ?? ''),
            $noSanctionText
        );
    }

    private function shouldCountRemovedSanction(string $candidateSanctionText, string $noSanctionText): bool
    {
        return $candidateSanctionText !== '' && strcasecmp($candidateSanctionText, $noSanctionText) !== 0;
    }

    /**
     * @param  list<array<string, mixed>>  $validRujukan
     * @param  array<string, true>  $seenRujukanKeys
     * @param  list<array<string, string>>  $entries
     * @param  list<array<string, mixed>>  $chunks
     * @return list<array<string, mixed>>
     */
    private function appendMissingRujukan(array $validRujukan, array &$seenRujukanKeys, array $entries, array $chunks): array
    {
        // Pastikan rujukan mencakup seluruh dokumen yang muncul di pasal_relevan / ancaman_sanksi
        foreach ($entries as $entry) {
            $matchedChunk = $this->findChunkByDocument($entry['dokumen'], '', $chunks);
            if ($matchedChunk === null) {
                continue;
            }
            $row = $this->buildRujukanRow($matchedChunk);
            $dedupKey = $this->buildDedupKey($row['dokumen'], $row['nomor_tahun']);
            if (! isset($seenRujukanKeys[$dedupKey])) {
                $seenRujukanKeys[$dedupKey] = true;
                $validRujukan[] = $row;
            }
        }

        return $validRujukan;
    }

    /**
     * @param  array<string, mixed>  $rawOutput
     * @param  list<string>  $allowedArticleNumbers
     */
    private function buildCatatan(array $rawOutput, array $allowedArticleNumbers, int &$removedCount, bool $verdictRequested): string
    {
        $catatan = $this->scrubUnverifiedArticlesAndVerdicts(
            trim((string) ($rawOutput['catatan'] ?? '')),
            $allowedArticleNumbers,
            $removedCount
        );
        if ($verdictRequested) {
            $guardrailNote = (string) config('legal_analysis.verdict_guardrail_note');
            if (! str_contains(mb_strtolower($catatan, 'UTF-8'), 'tidak berwenang memberikan vonis')) {
                $catatan = trim($guardrailNote.' '.$catatan);
            }
        }
        if ($catatan === '') {
            return (string) config('legal_analysis.disclaimer');
        }

        return $catatan;
    }

    /**
     * @param  array<string, mixed>  $rawOutput
     * @param  list<array<string, mixed>>  $validPasalRelevan
     */
    private function resolvePerluEskalasi(array $rawOutput, array $validPasalRelevan): bool
    {
        if (empty($validPasalRelevan)) {
            return true;
        }

        return (bool) ($rawOutput['perlu_eskalasi'] ?? true);
    }

    public function detectVerdictQuestion(string $chronology): bool
    {
        $lower = mb_strtolower($chronology, 'UTF-8');
        foreach (self::VERDICT_QUERY_KEYWORDS as $kw) {
            if (str_contains($lower, $kw)) {
                return true;
            }
        }

        return (bool) preg_match('/\b(apakah|bisakah|mungkinkah)\b.*\b(pasti\s+menang|menang\s+sidang|menang\s+perkara|divonis\s+bebas)\b/iu', $lower);
    }

    /**
     * Normalisasi format chunk (mendukung struktur chunk dari LegalRetrievalService maupun struktur citations).
     *
     * @param  list<array<string, mixed>>  $chunks
     * @return list<array<string, mixed>>
     */
    private function normalizeChunks(array $chunks): array
    {
        $normalized = [];
        foreach ($chunks as $chunk) {
            if (! is_array($chunk)) {
                continue;
            }
            $row = $this->normalizeChunkRow($chunk);
            if ($row !== null) {
                $normalized[] = $row;
            }
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $chunk
     * @return array<string, mixed>|null
     */
    private function normalizeChunkRow(array $chunk): ?array
    {
        $content = (string) ($chunk['content'] ?? $chunk['excerpt'] ?? '');
        $docName = (string) ($chunk['document_name'] ?? '');
        $articleLabel = (string) ($chunk['article_label'] ?? '');
        if ($content === '' || $docName === '' || $articleLabel === '') {
            return null;
        }
        if (strtolower((string) ($chunk['status_berlaku'] ?? 'berlaku')) === 'dicabut') {
            return null;
        }

        return [
            'chunk_id' => (int) ($chunk['chunk_id'] ?? 0),
            'document_key' => (string) ($chunk['document_key'] ?? ''),
            'document_name' => $docName,
            'document_type' => (string) ($chunk['document_type'] ?? 'Dokumen Rujukan'),
            'document_number' => (string) ($chunk['document_number'] ?? '-'),
            'document_year' => (int) ($chunk['document_year'] ?? 0),
            'article_label' => $articleLabel,
            'pasal_nomor' => $this->optionalString($chunk, 'pasal_nomor'),
            'ayat' => $this->optionalString($chunk, 'ayat'),
            'is_ketentuan_pidana' => (bool) ($chunk['is_ketentuan_pidana'] ?? false),
            'sanksi_jenis' => $this->optionalString($chunk, 'sanksi_jenis'),
            'sanksi_teks' => $this->optionalString($chunk, 'sanksi_teks'),
            'rujuk_pasal' => $this->optionalString($chunk, 'rujuk_pasal'),
            'status_berlaku' => (string) ($chunk['status_berlaku'] ?? 'berlaku'),
            'diubah_oleh' => $this->optionalString($chunk, 'diubah_oleh'),
            'source_url' => (string) ($chunk['source_url'] ?? ''),
            'source_page_url' => $this->optionalString($chunk, 'source_page_url'),
            'pdf_page' => $this->optionalInt($chunk, 'pdf_page'),
            'category' => (string) ($chunk['category'] ?? 'JDIH'),
            'topic' => (string) ($chunk['topic'] ?? 'Umum'),
            'content' => $content,
            'score' => (float) ($chunk['score'] ?? 0.0),
        ];
    }

    /**
     * @param  array<string, mixed>  $source
     */
    private function optionalString(array $source, string $key): ?string
    {
        return isset($source[$key]) ? (string) $source[$key] : null;
    }

    /**
     * @param  array<string, mixed>  $source
     */
    private function optionalInt(array $source, string $key): ?int
    {
        return isset($source[$key]) ? (int) $source[$key] : null;
    }

    /**
     * @param  list<array<string, mixed>>  $chunks
     * @return array<string, mixed>|null
     */
    private function findChunkByDocument(string $docCandidate, string $nomorTahunCandidate, array $chunks): ?array
    {
        $docNorm = $this->normalizeComparableText($docCandidate);
        $numNorm = $this->normalizeComparableText($nomorTahunCandidate);

        foreach ($chunks as $chunk) {
            $cName = $this->normalizeComparableText((string) $chunk['document_name']);
            $cNum = $this->normalizeComparableText((string) $chunk['document_number'].' '.(string) $chunk['document_year']);
            $cKey = $this->normalizeComparableText((string) $chunk['document_key']);

            if ($docNorm !== '' && ($cName === $docNorm || str_contains($cName, $docNorm) || str_contains($docNorm, $cName) || $cKey === $docNorm)) {
                return $chunk;
            }
            if ($numNorm !== '' && ($cNum === $numNorm || str_contains($cNum, $numNorm))) {
                return $chunk;
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $chunks
     * @return array<string, mixed>|null
     */
    private function findChunkByArticleAndDocument(string $pasalCandidate, string $docCandidate, array $chunks): ?array
    {
        $pasalNorm = $this->normalizeComparableText($pasalCandidate);
        $docNorm = $this->normalizeComparableText($docCandidate);

        if ($pasalNorm === '' || $docNorm === '') {
            return null;
        }

        foreach ($chunks as $chunk) {
            $cPasal = $this->normalizeComparableText((string) $chunk['article_label']);
            $cDoc = $this->normalizeComparableText((string) $chunk['document_name']);
            $cNum = $this->normalizeComparableText((string) $chunk['document_number']);
            $cKey = $this->normalizeComparableText((string) $chunk['document_key']);

            $pasalMatches = ($cPasal === $pasalNorm);
            $docMatches = ($cDoc === $docNorm || str_contains($cDoc, $docNorm) || str_contains($docNorm, $cDoc) || $cNum === $docNorm || $cKey === $docNorm);

            if ($pasalMatches && $docMatches) {
                return $chunk;
            }
        }

        return null;
    }

    /**
     * Pastikan bunyi sanksi dari model benar-benar berasal dari teks chunk terkait
     * (seluruh angka/nominal di bunyi sanksi harus ada di dalam teks chunk).
     */
    private function isSanctionGroundedInChunk(string $candidateSanction, string $chunkContent): bool
    {
        $chunkLower = mb_strtolower(preg_replace('/\s+/u', ' ', $chunkContent) ?? '', 'UTF-8');
        $candLower = mb_strtolower(preg_replace('/\s+/u', ' ', $candidateSanction) ?? '', 'UTF-8');

        // Jika langsung merupakan substring dari teks chunk
        if (str_contains($chunkLower, $candLower)) {
            return true;
        }

        return $this->containsAllSanctionNumbers($chunkLower, $candLower)
            && $this->containsMatchedSanctionKeyword($chunkLower, $candLower);
    }

    private function containsAllSanctionNumbers(string $chunkLower, string $candLower): bool
    {
        // Semua angka yang disebut pada sanksi kandidat WAJIB ada persis di dalam teks chunk
        preg_match_all('/\d+(?:[.,]\d+)*/u', $candLower, $candNumbers);
        foreach ($candNumbers[0] as $num) {
            if (! str_contains($chunkLower, $num)) {
                return false;
            }
        }

        return true;
    }

    private function containsMatchedSanctionKeyword(string $chunkLower, string $candLower): bool
    {
        // Minimal kata kunci sanksi utama di kandidat juga harus ada di dalam teks chunk
        $sanctionKeywords = ['pidana', 'penjara', 'denda', 'disiplin', 'sanksi', 'ganti rugi', 'pemberhentian'];
        $matchedKeyword = false;
        foreach ($sanctionKeywords as $kw) {
            if (! str_contains($candLower, $kw)) {
                continue;
            }
            if (! str_contains($chunkLower, $kw)) {
                return false;
            }
            $matchedKeyword = true;
        }

        return $matchedKeyword;
    }

    /**
     * Bersihkan klaim vonis/menang-kalah dan penyebutan Pasal di luar konteks.
     *
     * @param  list<string>  $allowedArticleNumbers
     */
    private function scrubUnverifiedArticlesAndVerdicts(string $text, array $allowedArticleNumbers, int &$removedCount): string
    {
        $cleaned = preg_replace(
            self::PROHIBITED_VERDICT_PATTERNS,
            'kami tidak dapat memprediksi vonis atau peluang menang/kalah perkara',
            $text
        ) ?? $text;

        $cleaned = preg_replace_callback(
            '/\bPasal\s+(\d+[A-Z]?)\b/iu',
            function (array $matches) use ($allowedArticleNumbers, &$removedCount) {
                $num = mb_strtolower($matches[1], 'UTF-8');
                if (in_array($num, $allowedArticleNumbers, true)) {
                    return $matches[0];
                }
                $removedCount++;

                return '[Pasal di luar konteks dihapus]';
            },
            $cleaned
        ) ?? $cleaned;

        return trim($cleaned);
    }

    private function normalizeComparableText(string $value): string
    {
        $lower = mb_strtolower(trim($value), 'UTF-8');
        $clean = preg_replace('/[^a-z0-9]+/u', ' ', $lower) ?? $lower;

        return trim(preg_replace('/\s+/u', ' ', $clean) ?? '');
    }

    /**
     * Bangun respons fallback dari katalog JDIH (knowledge_chunks) yang tetap melewati
     * seluruh validasi skema, grounding sitasi/sanksi, dan guardrail anti-vonis PBI 2.
     *
     * @param  list<array<string, mixed>>  $chunks
     * @return array<string, mixed>
     */
    private function buildCatalogFallbackResponse(string $chronology, array $chunks, string $errorCode, bool $verdictRequested): array
    {
        $reason = $this->normalizeFallbackReason($errorCode);
        $fallbackService = $this->fallbackService ?? app(CatalogFallbackService::class);
        $fallbackRaw = $fallbackService->buildFromChunks($chronology, $chunks, $reason);
        $validated = $this->validateAndFilterOutput($fallbackRaw, $chunks, $verdictRequested);

        return [
            'rujukan' => $validated['rujukan'],
            'pasal_relevan' => $validated['pasal_relevan'],
            'ancaman_sanksi' => $validated['ancaman_sanksi'],
            'perlu_eskalasi' => true,
            'catatan' => $validated['catatan'],
            'meta' => [
                'mode' => 'fallback',
                'fallback_reason' => $reason,
                'provider' => 'catalog_fallback',
                'status' => 'fallback',
                'error' => null,
                'removed_entries_count' => $validated['removed_entries_count'],
                'verdict_guardrail_triggered' => $verdictRequested,
                'sanction_label' => (string) config('legal_analysis.sanction_label', 'berdasarkan bunyi pasal, bukan prediksi putusan'),
                'disclaimer' => (string) config('legal_analysis.disclaimer'),
            ],
        ];
    }

    private function normalizeFallbackReason(string $errorCode): string
    {
        $normalized = strtolower(trim($errorCode));

        if (in_array($normalized, self::ALLOWED_FALLBACK_REASONS, true)) {
            return $normalized;
        }

        return 'http_error';
    }
}
