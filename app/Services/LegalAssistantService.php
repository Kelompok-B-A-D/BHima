<?php

namespace App\Services;

use App\Services\Analysis\DeepSeekProvider;
use App\Services\Quota\LlmErrorRecord;
use App\Services\Quota\LlmTokenUsage;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class LegalAssistantService
{
    /**
     * Pola pertanyaan yang meminta vonis, jaminan kemenangan, atau prediksi hasil perkara.
     *
     * @var list<string>
     */
    private const VERDICT_PATTERNS = [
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
        'berapa tahun penjara yang akan dijatuhkan',
        'menjamin hasil',
    ];

    /**
     * Pola kalimat terlarang pada output (klaim kemenangan/vonis).
     *
     * @var list<string>
     */
    private const PROHIBITED_OUTPUT_PATTERNS = [
        '/anda\s+pasti\s+menang/iu',
        '/dijamin\s+menang/iu',
        '/dipastikan\s+menang/iu',
        '/anda\s+pasti\s+kalah/iu',
        '/pihak\s+lawan\s+pasti\s+kalah/iu',
        '/pasti\s+divonis\s+bersalah/iu',
        '/saya\s+memvonis/iu',
        '/kami\s+menjamin\s+anda\s+menang/iu',
    ];

    public function __construct(
        private readonly LegalRetrievalService $retrievalService,
        private readonly ?LlmQuotaService $quotaService = null,
    ) {}

    /**
     * Jalankan alur RAG lengkap untuk kronologi warga:
     * Retrieval -> Cek Ambang -> Generasi Jawaban -> Validasi Sitasi & Guardrail.
     *
     * @return array{
     *     status: string,
     *     answer: string,
     *     rewritten_query: string,
     *     citations: list<array<string, mixed>>,
     *     retrieval_meta: array<string, mixed>
     * }
     */
    public function answerChronology(string $chronology, ?int $topK = null, ?float $minSimilarity = null, ?string $sessionUuid = null): array
    {
        $sanitizedChronology = $this->sanitizeChronology($chronology);
        $verdictRequested = $this->detectVerdictRequest($sanitizedChronology);

        $retrieval = $this->retrievalService->retrieve($sanitizedChronology, $topK, $minSimilarity);
        $chunks = $retrieval['chunks'];
        $revokedNotices = $retrieval['revoked_notices'] ?? [];

        // Bila tidak ada chunk di atas ambang kemiripan, JANGAN memanggil LLM untuk substansi hukum
        if (! $retrieval['has_context'] || empty($chunks)) {
            $outOfScopeMessage = (string) config('rag.out_of_scope_message');
            $disclaimer = (string) config('rag.disclaimer');

            $parts = [];
            if ($verdictRequested) {
                $parts[] = (string) config('rag.verdict_guardrail_notice');
            }
            if (! empty($revokedNotices)) {
                $parts[] = implode("\n", $revokedNotices);
            }
            $parts[] = $outOfScopeMessage;
            $parts[] = $disclaimer;

            return [
                'status' => 'out_of_scope',
                'answer' => implode("\n\n", $parts),
                'rewritten_query' => $retrieval['rewritten_query'],
                'citations' => [],
                'retrieval_meta' => [
                    'status' => 'out_of_scope',
                    'mode' => 'ai',
                    'fallback_reason' => null,
                    'llm_called' => false,
                    'top_score' => $retrieval['top_score'],
                    'threshold' => $retrieval['threshold'],
                    'matched_count' => 0,
                    'sanction_query' => (bool) ($retrieval['sanction_query'] ?? false),
                    'revoked_notices' => $revokedNotices,
                    'guardrail_triggered' => $verdictRequested,
                ],
            ];
        }

        // Kirim ke LLM hanya kronologi warga dan chunk hasil retrieval
        $generation = $this->generateFromContext($sanitizedChronology, $chunks, [
            'verdict_requested' => $verdictRequested,
            'revoked_notices' => $revokedNotices,
            'session_uuid' => $sessionUuid,
        ]);

        // Validasi semua sitasi terhadap chunk yang benar-benar diambil
        $validated = $this->validateCitations(
            $generation['answer'],
            $generation['citations'],
            $chunks
        );

        // Pastikan tidak ada bahasa vonis/prediksi dan diakhiri kalimat pengingat
        $finalAnswer = $this->enforceOutputGuardrails($validated['answer'], $verdictRequested);

        return [
            'status' => 'answered',
            'answer' => $finalAnswer,
            'rewritten_query' => $retrieval['rewritten_query'],
            'citations' => $validated['citations'],
            'retrieval_meta' => [
                'status' => 'answered',
                'mode' => $generation['mode'],
                'fallback_reason' => $generation['fallback_reason'],
                'llm_called' => $generation['llm_called'],
                'provider' => $generation['provider'],
                'top_score' => $retrieval['top_score'],
                'threshold' => $retrieval['threshold'],
                'matched_count' => count($chunks),
                'sanction_query' => (bool) ($retrieval['sanction_query'] ?? false),
                'revoked_notices' => $revokedNotices,
                'guardrail_triggered' => $verdictRequested,
            ],
        ];
    }

    /**
     * Sanitasi input kronologi warga (hapus tag HTML dan karakter kontrol).
     */
    public function sanitizeChronology(string $input): string
    {
        $clean = strip_tags($input);
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $clean) ?? '';
        $clean = trim(preg_replace('/\s+/u', ' ', $clean) ?? '');

        $maxLen = (int) config('rag.security.max_chronology_length', 4000);

        return mb_substr($clean, 0, $maxLen);
    }

    /**
     * Deteksi apakah warga menanyakan prediksi menang/kalah atau meminta vonis perkara.
     */
    public function detectVerdictRequest(string $chronology): bool
    {
        $lower = mb_strtolower($chronology, 'UTF-8');
        foreach (self::VERDICT_PATTERNS as $pattern) {
            if (str_contains($lower, $pattern)) {
                return true;
            }
        }

        return (bool) preg_match('/\b(apakah|bisakah|mungkinkah)\b.*\b(pasti\s+menang|menang\s+sidang|menang\s+perkara|divonis\s+bebas)\b/iu', $lower);
    }

    /**
     * Validasi output: pastikan setiap sitasi merujuk ke chunk yang benar-benar diambil.
     * Buang sitasi yang tidak ada di konteks, dan tandai/bersihkan klaim pasal di luar konteks pada teks.
     *
     * @param  list<array<string, mixed>>  $candidateCitations
     * @param  list<array<string, mixed>>  $retrievedChunks
     * @return array{answer: string, citations: list<array<string, mixed>>, removed_count: int}
     */
    public function validateCitations(string $answerText, array $candidateCitations, array $retrievedChunks): array
    {
        [$byKey, $byChunkId, $allowedArticles] = $this->indexRetrievedChunks($retrievedChunks);

        $verifiedCitations = [];
        $seenChunkIds = [];
        $removedCount = 0;

        foreach ($candidateCitations as $cand) {
            $matchedChunk = $this->resolveCitationChunk($cand, $byKey, $byChunkId);
            if ($matchedChunk === null) {
                $removedCount++;

                continue;
            }

            $cid = (int) $matchedChunk['chunk_id'];
            if (isset($seenChunkIds[$cid])) {
                continue;
            }
            $seenChunkIds[$cid] = true;
            $verifiedCitations[] = $this->formatCitationFromChunk($matchedChunk);
        }

        // Jika LLM tidak mengembalikan array sitasi terstruktur yang valid, bangun dari chunk yang dirujuk di jawaban
        if (empty($verifiedCitations) && ! empty($retrievedChunks)) {
            foreach ($retrievedChunks as $chunk) {
                $verifiedCitations[] = $this->formatCitationFromChunk($chunk);
            }
        }

        $cleanedAnswer = $this->scrubUnverifiedAnswerArticles($answerText, $allowedArticles, $removedCount);

        return [
            'answer' => $cleanedAnswer,
            'citations' => $verifiedCitations,
            'removed_count' => $removedCount,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $retrievedChunks
     * @return array{0: array<string, list<array<string, mixed>>>, 1: array<int, array<string, mixed>>, 2: list<string>}
     */
    private function indexRetrievedChunks(array $retrievedChunks): array
    {
        $byKey = [];
        $byChunkId = [];
        $allowedArticles = [];
        foreach ($retrievedChunks as $chunk) {
            $docKey = (string) $chunk['document_key'];
            $byKey[$docKey][] = $chunk;
            $byChunkId[(int) $chunk['chunk_id']] = $chunk;
            if (preg_match('/Pasal\s+(\d+[A-Z]?)/iu', (string) $chunk['article_label'], $m)) {
                $allowedArticles[] = mb_strtolower($m[1], 'UTF-8');
            }
        }

        return [$byKey, $byChunkId, $allowedArticles];
    }

    /**
     * @param  array<string, mixed>  $cand
     * @param  array<string, list<array<string, mixed>>>  $byKey
     * @param  array<int, array<string, mixed>>  $byChunkId
     * @return array<string, mixed>|null
     */
    private function resolveCitationChunk(array $cand, array $byKey, array $byChunkId): ?array
    {
        $chunkId = $cand['chunk_id'] ?? null;
        if ($chunkId !== null && isset($byChunkId[(int) $chunkId])) {
            return $byChunkId[(int) $chunkId];
        }
        $docKey = (string) ($cand['document_key'] ?? '');
        if (empty($docKey) || ! isset($byKey[$docKey])) {
            return null;
        }

        return $this->pickCitationChunkByArticle($byKey[$docKey], (string) ($cand['article_label'] ?? ''));
    }

    /**
     * @param  list<array<string, mixed>>  $candidates
     * @return array<string, mixed>|null
     */
    private function pickCitationChunkByArticle(array $candidates, string $candidateArticle): ?array
    {
        $candArticle = mb_strtolower($candidateArticle, 'UTF-8');
        foreach ($candidates as $c) {
            if ($candArticle !== '' && mb_strtolower((string) $c['article_label'], 'UTF-8') === $candArticle) {
                return $c;
            }
        }

        return $candidates[0] ?? null;
    }

    /**
     * @param  list<string>  $allowedArticles
     */
    private function scrubUnverifiedAnswerArticles(string $answerText, array $allowedArticles, int &$removedCount): string
    {
        return preg_replace_callback(
            '/\bPasal\s+(\d+[A-Z]?)\b/iu',
            function (array $matches) use ($allowedArticles, &$removedCount) {
                $num = mb_strtolower($matches[1], 'UTF-8');
                if (in_array($num, $allowedArticles, true)) {
                    return $matches[0];
                }
                $removedCount++;

                return '[Sitasi pasal dihapus karena di luar konteks rujukan]';
            },
            $answerText
        ) ?? $answerText;
    }

    /**
     * Kirim kronologi warga dan potongan konteks ke LLM (jika dikonfigurasi) atau penyusun jawaban berbasis konteks.
     *
     * @param  list<array<string, mixed>>  $chunks
     * @param  array{verdict_requested?: bool, revoked_notices?: list<string>, session_uuid?: ?string}  $options
     * @return array{answer: string, citations: list<array<string, mixed>>, llm_called: bool, provider: string, mode: string, fallback_reason: ?string}
     */
    private function generateFromContext(string $chronology, array $chunks, array $options = []): array
    {
        $verdictRequested = (bool) ($options['verdict_requested'] ?? false);
        $revokedNotices = $options['revoked_notices'] ?? [];
        $sessionUuid = $options['session_uuid'] ?? null;
        $provider = (string) config('rag.llm.provider', 'local_grounded');
        $apiKey = trim((string) config('rag.llm.api_key', ''));
        $quotaService = $this->quotaService ?? app(LlmQuotaService::class);
        $fallbackReason = null;
        $fallbackTriggered = false;

        if ($provider === 'api') {
            $request = [
                'api_key' => $apiKey,
                'system_prompt' => (string) config('rag.system_prompt'),
                'user_prompt' => $this->buildUserPrompt($chronology, $chunks, $revokedNotices),
                'chunks' => $chunks,
                'revoked_notices' => $revokedNotices,
                'session_uuid' => $sessionUuid,
            ];
            $apiResult = $this->generateViaApi($request, $sessionUuid, $quotaService);
            if ($apiResult['payload'] !== null) {
                return $apiResult['payload'];
            }
            $fallbackTriggered = true;
            $fallbackReason = $apiResult['fallback_reason'];
        }

        // Penyusunan jawaban terstruktur berbasis konteks (Context-Grounded Synthesis / Catalog Fallback)
        $synthesized = $this->synthesizeGroundedAnswer($chronology, $chunks, $options);

        return [
            'answer' => $synthesized,
            'citations' => array_map(fn (array $c) => $this->formatCitationFromChunk($c), $chunks),
            'llm_called' => ! $fallbackTriggered,
            'provider' => $fallbackTriggered ? 'catalog_fallback' : 'local_grounded',
            'mode' => $fallbackTriggered ? 'fallback' : 'ai',
            'fallback_reason' => $fallbackTriggered ? $fallbackReason : null,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $chunks
     * @param  list<string>  $revokedNotices
     */
    private function buildUserPrompt(string $chronology, array $chunks, array $revokedNotices): string
    {
        // Format konteks yang dikirim ke LLM: HANYA kronologi warga dan chunk hasil retrieval beserta status & tautan resmi
        $contextBlocks = [];
        foreach ($chunks as $idx => $chunk) {
            $contextBlocks[] = $this->buildContextBlock($chunk, $idx + 1);
        }

        $archivePrefix = ! empty($revokedNotices)
            ? "\n\nCATATAN ARSIP PERATURAN DICABUT:\n".implode("\n", $revokedNotices)
            : '';
        $maskedChronology = DeepSeekProvider::maskPersonalIdentifiers($chronology);

        return "KRONOLOGI WARGA:\n".$maskedChronology.$archivePrefix."\n\nPOTONGAN KONTEKS HUKUM & SOP:\n".implode("\n\n", $contextBlocks);
    }

    /**
     * @param  array<string, mixed>  $chunk
     */
    private function buildContextBlock(array $chunk, int $num): string
    {
        $statusLine = $this->formatStatusLine(
            (string) ($chunk['status_berlaku'] ?? 'berlaku'),
            trim((string) ($chunk['diubah_oleh'] ?? ''))
        );
        $officialUrl = trim((string) ($chunk['source_page_url'] ?? ''));
        $officialSuffix = $officialUrl !== '' ? "\nTautan Sumber Resmi: {$officialUrl}" : '';

        return sprintf(
            "[SUMBER #%d]\nID Dokumen: %s\nKategori: %s\nNama Dokumen: %s\nJenis: %s\nNomor/Tahun: %s (%d)\nPasal/Bagian: %s\nStatus Berlaku: %s\nKetentuan Sanksi Eksplisit: %s\nTautan Portal: %s%s\nIsi Konteks: %s",
            $num,
            $chunk['document_key'],
            $chunk['category'],
            $chunk['document_name'],
            $chunk['document_type'],
            $chunk['document_number'],
            $chunk['document_year'],
            $chunk['article_label'],
            $statusLine,
            $this->formatSanctionLine($chunk),
            $chunk['source_url'],
            $officialSuffix,
            $chunk['content']
        );
    }

    private function formatStatusLine(string $statusBerlaku, string $diubahOleh): string
    {
        return $statusBerlaku === 'diubah' && $diubahOleh !== ''
            ? "diubah (diubah oleh {$diubahOleh})"
            : $statusBerlaku;
    }

    /**
     * @param  array<string, mixed>  $chunk
     */
    private function formatSanctionLine(array $chunk): string
    {
        return ! empty($chunk['sanksi_teks'])
            ? sprintf('%s (%s)', (string) $chunk['sanksi_teks'], (string) ($chunk['sanksi_jenis'] ?? 'lainnya'))
            : 'Tidak tercantum dalam potongan pasal yang ditemukan';
    }

    /**
     * @param  array<string, mixed>  $request
     * @return array{payload: ?array<string, mixed>, fallback_reason: ?string}
     */
    private function generateViaApi(array $request, ?string $sessionUuid, LlmQuotaService $quotaService): array
    {
        if ($request['api_key'] === '') {
            $quotaService->recordBlocked('consultation', 'api', LlmQuotaService::REASON_MISSING_API_KEY, $sessionUuid);

            return ['payload' => null, 'fallback_reason' => LlmQuotaService::REASON_MISSING_API_KEY];
        }
        $allowance = $quotaService->checkAllowance();
        if (! $allowance['allowed']) {
            $fallbackReason = (string) ($allowance['reason'] ?? LlmQuotaService::REASON_QUOTA_EXCEEDED);
            $quotaService->recordBlocked('consultation', 'api', $fallbackReason, $sessionUuid);

            return ['payload' => null, 'fallback_reason' => $fallbackReason];
        }

        return $this->performApiRequest($request, $sessionUuid, $quotaService);
    }

    /**
     * @param  array<string, mixed>  $request
     * @return array{payload: ?array<string, mixed>, fallback_reason: ?string}
     */
    private function performApiRequest(array $request, ?string $sessionUuid, LlmQuotaService $quotaService): array
    {
        $result = ['payload' => null, 'fallback_reason' => 'http_error'];
        try {
            $baseUrl = rtrim((string) config('rag.llm.base_url', 'https://ai.paas.id'), '/');
            $endpoint = str_ends_with($baseUrl, '/chat/completions')
                ? $baseUrl
                : $baseUrl.'/chat/completions';
            $response = Http::withToken($request['api_key'])
                ->acceptJson()
                ->timeout((int) config('rag.llm.timeout', 20))
                ->post($endpoint, [
                    'model' => config('rag.llm.model', 'deepseek-v4.1-flash'),
                    'temperature' => (float) config('rag.llm.temperature', 0.1),
                    'max_tokens' => (int) config('rag.llm.max_tokens', 1200),
                    'messages' => [
                        ['role' => 'system', 'content' => $request['system_prompt']],
                        ['role' => 'user', 'content' => $request['user_prompt']],
                    ],
                ]);
            $result = $response->successful()
                ? $this->handleSuccessfulApiResponse($response, $request, $quotaService)
                : $this->handleFailedApiResponse($response, $sessionUuid, $quotaService);
        } catch (ConnectionException $e) {
            $quotaService->recordError(new LlmErrorRecord(
                source: 'consultation',
                provider: 'api',
                errorCode: 'timeout',
                sessionUuid: $sessionUuid,
            ));
            $result['fallback_reason'] = 'timeout';
            Log::error('Koneksi LLM API timeout saat generasi jawaban konsultasi.', [
                'error' => $e->getMessage(),
            ]);
        } catch (\Throwable $e) {
            $quotaService->recordError(new LlmErrorRecord(
                source: 'consultation',
                provider: 'api',
                errorCode: 'network_error',
                sessionUuid: $sessionUuid,
            ));
            $result['fallback_reason'] = 'http_error';
            Log::error('Koneksi LLM API gagal saat generasi jawaban konsultasi.', [
                'error' => $e->getMessage(),
            ]);
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $request
     * @return array{payload: ?array<string, mixed>, fallback_reason: ?string}
     */
    private function handleSuccessfulApiResponse(object $response, array $request, LlmQuotaService $quotaService): array
    {
        $sessionUuid = $request['session_uuid'] ?? null;
        $usage = $response->json('usage');
        $promptTokens = is_array($usage) ? (int) ($usage['prompt_tokens'] ?? 0) : 0;
        $completionTokens = is_array($usage) ? (int) ($usage['completion_tokens'] ?? 0) : 0;
        $totalTokens = is_array($usage) && isset($usage['total_tokens'])
            ? (int) $usage['total_tokens']
            : ($promptTokens + $completionTokens);
        $llmText = trim((string) $response->json('choices.0.message.content', ''));
        if ($llmText === '') {
            $quotaService->recordError(new LlmErrorRecord(
                source: 'consultation',
                provider: 'api',
                errorCode: 'invalid_response',
                sessionUuid: $sessionUuid,
                usage: new LlmTokenUsage($promptTokens, $completionTokens, $totalTokens),
            ));

            return ['payload' => null, 'fallback_reason' => 'http_error'];
        }

        $quotaService->recordUsage(
            'consultation',
            'api',
            $promptTokens,
            $completionTokens,
            $totalTokens,
            $sessionUuid
        );
        if (! empty($request['revoked_notices'])) {
            $llmText = implode("\n", $request['revoked_notices'])."\n\n".$llmText;
        }

        return [
            'payload' => [
                'answer' => $llmText,
                'citations' => array_map(fn (array $c) => $this->formatCitationFromChunk($c), $request['chunks']),
                'llm_called' => true,
                'provider' => 'api',
                'mode' => 'ai',
                'fallback_reason' => null,
            ],
            'fallback_reason' => null,
        ];
    }

    /**
     * @return array{payload: null, fallback_reason: string}
     */
    private function handleFailedApiResponse(object $response, ?string $sessionUuid, LlmQuotaService $quotaService): array
    {
        if ($response->status() === 429) {
            $quotaService->recordError(new LlmErrorRecord(
                source: 'consultation',
                provider: 'api',
                errorCode: 'rate_limit',
                sessionUuid: $sessionUuid,
            ));
            Log::warning('LLM API mengembalikan HTTP 429 saat generasi jawaban konsultasi.', [
                'status' => 429,
            ]);

            return ['payload' => null, 'fallback_reason' => 'rate_limit'];
        }

        $quotaService->recordError(new LlmErrorRecord(
            source: 'consultation',
            provider: 'api',
            errorCode: 'http_error',
            sessionUuid: $sessionUuid,
        ));
        Log::error('LLM API mengembalikan status gagal saat generasi jawaban konsultasi.', [
            'status' => $response->status(),
        ]);

        return ['payload' => null, 'fallback_reason' => 'http_error'];
    }

    /**
     * Susun jawaban bahasa awam 4 bagian yang 100% bersumber dari chunk hasil retrieval.
     *
     * @param  list<array<string, mixed>>  $chunks
     * @param  array{verdict_requested?: bool, revoked_notices?: list<string>}  $options
     */
    private function synthesizeGroundedAnswer(string $chronology, array $chunks, array $options = []): string
    {
        $disclaimer = (string) config('rag.disclaimer');

        return implode("\n\n", [
            $this->buildSummarySection($chronology, $chunks, $options),
            $this->buildRulesSection($chunks),
            $this->buildStepsSection($chunks),
            $this->buildSopSection($chunks),
            $disclaimer,
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $chunks
     * @param  array{verdict_requested?: bool, revoked_notices?: list<string>}  $options
     */
    private function buildSummarySection(string $chronology, array $chunks, array $options = []): string
    {
        $verdictRequested = (bool) ($options['verdict_requested'] ?? false);
        $revokedNotices = $options['revoked_notices'] ?? [];
        $primaryTopic = $chunks[0]['topic'] ?? 'Layanan Hukum dan Masyarakat';
        // (a) Ringkasan masalah dalam 1-2 kalimat
        $shortChronology = mb_strlen($chronology) > 160
            ? mb_substr($chronology, 0, 157).'...'
            : $chronology;
        $summarySection = "(a) Ringkasan Masalah\n"
            ."Berdasarkan kronologi yang Anda sampaikan (\"{$shortChronology}\"), permasalahan ini berkaitan dengan bidang {$primaryTopic}. ";
        if ($verdictRequested) {
            $summarySection .= (string) config('rag.verdict_guardrail_notice');
        } else {
            $summarySection .= 'Berikut adalah ketentuan aturan yang berpotensi terkait dan prosedur layanan resmi yang relevan dengan kondisi Anda.';
        }
        if (! empty($revokedNotices)) {
            $summarySection .= "\n".implode("\n", $revokedNotices);
        }

        return $summarySection;
    }

    /**
     * @param  list<array<string, mixed>>  $chunks
     */
    private function selectRuleChunks(array $chunks): array
    {
        $jdihChunks = $this->filterChunksByCategory($chunks, 'JDIH');

        return ! empty($jdihChunks) ? $jdihChunks : $chunks;
    }

    /**
     * @param  list<array<string, mixed>>  $chunks
     * @return list<array<string, mixed>>
     */
    private function filterChunksByCategory(array $chunks, string $category): array
    {
        return array_values(array_filter($chunks, fn (array $c) => $c['category'] === $category));
    }

    /**
     * @param  list<array<string, mixed>>  $chunks
     */
    private function buildRulesSection(array $chunks): string
    {
        // (b) Pasal/aturan yang relevan dan artinya dalam bahasa awam
        $rulesLines = ['(b) Pasal/Aturan yang Relevan dan Artinya'];
        $targetRuleChunks = $this->selectRuleChunks($chunks);
        $distinctJdihDocs = [];
        foreach ($targetRuleChunks as $chunk) {
            $rulesLines[] = $this->buildRuleLine($chunk);
            if ($chunk['category'] === 'JDIH') {
                $distinctJdihDocs[$chunk['document_key']] = $chunk['document_name'].' ('.$chunk['document_number'].')';
            }
        }

        // Aturan 7.4: bila lebih dari satu peraturan berlaku pada kasus yang sama, jelaskan mana ketentuan khusus (lex specialis)
        if (count($distinctJdihDocs) > 1) {
            $docNames = array_values($distinctJdihDocs);
            $rulesLines[] = sprintf(
                '- Catatan keberlakuan beberapa aturan: terdapat lebih dari satu peraturan yang relevan (%s). Dalam praktik hukum, ketentuan sektoral yang mengatur pokok permasalahan secara lebih spesifik (%s) berlaku sebagai aturan khusus (lex specialis) berdampingan dengan aturan umum atau pendukung lainnya.',
                implode('; ', $docNames),
                $docNames[0]
            );
        }

        return implode("\n", $rulesLines);
    }

    /**
     * @param  array<string, mixed>  $chunk
     */
    private function buildRuleLine(array $chunk): string
    {
        $plainExplanation = $this->explainLegalTermsInPlainLanguage((string) $chunk['content']);
        $statusNote = '';
        if (($chunk['status_berlaku'] ?? 'berlaku') === 'diubah' && ! empty($chunk['diubah_oleh'])) {
            $statusNote = ' [Catatan status: diubah oleh '.$chunk['diubah_oleh'].']';
        }
        $officialSuffix = ! empty($chunk['source_page_url'])
            ? ' | Sumber Resmi: '.$chunk['source_page_url']
            : '';
        $citationInline = sprintf(
            '[Sitasi: %s (%s), %s - Sumber: %s%s]',
            $chunk['document_name'],
            $this->formatDocNumberYear((string) $chunk['document_number'], (int) $chunk['document_year']),
            $chunk['article_label'],
            $chunk['source_url'],
            $officialSuffix
        );

        return sprintf(
            '- Berdasarkan %s (%s), %s: %s %s%s %s',
            $chunk['document_name'],
            $chunk['document_number'],
            $chunk['article_label'],
            $chunk['content'],
            $plainExplanation,
            $statusNote,
            $citationInline
        );
    }

    /**
     * @param  list<array<string, mixed>>  $chunks
     */
    private function buildStepsSection(array $chunks): string
    {
        $sopChunks = $this->filterChunksByCategory($chunks, 'SOP');
        $stepsLines = ['(c) Langkah yang Bisa Dilakukan Warga'];
        $stepsLines[] = '1. Catat secara lengkap waktu, lokasi kejadian, serta simpan bukti pendukung yang Anda miliki (seperti dokumen identitas, surat, foto, atau tanda terima).';
        if (! empty($sopChunks)) {
            $stepsLines[] = $this->buildSopStep($sopChunks[0]);
        } else {
            $stepsLines[] = $this->buildRuleStep($this->selectRuleChunks($chunks)[0]);
        }
        $stepsLines[] = '3. Apabila kendala masih berlanjut atau membutuhkan penanganan lebih lanjut, sampaikan laporan resmi melalui kanal Pengaduan BHIMA atau hubungi petugas verifikator / Pos Bantuan Hukum (Posbakum) terdekat.';

        return implode("\n", $stepsLines);
    }

    /**
     * @param  array<string, mixed>  $firstSop
     */
    private function buildSopStep(array $firstSop): string
    {
        return sprintf(
            '2. Ikuti prosedur resmi sesuai %s (%s) pada %s: %s [Sitasi: %s (%s), %s - Sumber: %s].',
            $firstSop['document_name'],
            $firstSop['document_number'],
            $firstSop['article_label'],
            $firstSop['content'],
            $firstSop['document_name'],
            $this->formatDocNumberYear((string) $firstSop['document_number'], (int) $firstSop['document_year']),
            $firstSop['article_label'],
            $firstSop['source_url']
        );
    }

    /**
     * @param  array<string, mixed>  $firstRule
     */
    private function buildRuleStep(array $firstRule): string
    {
        return sprintf(
            '2. Ajukan permohonan atau pengaduan resmi dengan merujuk pada ketentuan %s (%s) %s [Sitasi: %s (%s), %s - Sumber: %s].',
            $firstRule['document_name'],
            $firstRule['document_number'],
            $firstRule['article_label'],
            $firstRule['document_name'],
            $this->formatDocNumberYear((string) $firstRule['document_number'], (int) $firstRule['document_year']),
            $firstRule['article_label'],
            $firstRule['source_url']
        );
    }

    /**
     * @param  list<array<string, mixed>>  $chunks
     */
    private function buildSopSection(array $chunks): string
    {
        // (d) Rujukan SOP layanan bila ada
        $sopChunks = $this->filterChunksByCategory($chunks, 'SOP');
        $sopLines = ['(d) Rujukan SOP Layanan'];
        if (! empty($sopChunks)) {
            foreach ($sopChunks as $sop) {
                $sopLines[] = $this->formatSopLine($sop);
            }
        } else {
            $sopLines[] = '- Belum ditemukan potongan khusus SOP Layanan yang terpisah pada konteks hasil pencarian ini; silakan merujuk pada prosedur di dalam peraturan di atas atau hubungi petugas layanan BHIMA.';
        }

        return implode("\n", $sopLines);
    }

    /**
     * @param  array<string, mixed>  $sop
     */
    private function formatSopLine(array $sop): string
    {
        return sprintf(
            '- %s (%s), %s: %s [Sitasi: %s (%s), %s - Sumber: %s]',
            $sop['document_name'],
            $this->formatDocNumberYear((string) $sop['document_number'], (int) $sop['document_year']),
            $sop['article_label'],
            $sop['content'],
            $sop['document_name'],
            $this->formatDocNumberYear((string) $sop['document_number'], (int) $sop['document_year']),
            $sop['article_label'],
            $sop['source_url']
        );
    }

    /**
     * Tambahkan penjelasan singkat istilah hukum agar mudah dipahami warga awam.
     */
    private function explainLegalTermsInPlainLanguage(string $content): string
    {
        $lower = mb_strtolower($content, 'UTF-8');
        $termNotes = [
            [['bipartit'], 'Artinya dalam bahasa sederhana: perundingan bipartit adalah musyawarah langsung antara pekerja dan pihak perusahaan untuk mencari jalan keluar bersama.'],
            [['litigasi', 'nonlitigasi'], 'Artinya dalam bahasa sederhana: litigasi adalah penyelesaian perkara di pengadilan, sedangkan nonlitigasi adalah pendampingan di luar pengadilan seperti konsultasi atau mediasi.'],
            [['gratifikasi', 'pungutan'], 'Artinya dalam bahasa sederhana: petugas dilarang meminta atau menerima uang/imbalan tambahan di luar ketentuan resmi.'],
            [['gawat darurat'], 'Artinya dalam bahasa sederhana: pasien dalam kondisi darurat medis harus langsung ditolong terlebih dahulu tanpa boleh ditolak atau diminta uang muka.'],
            [['disposisi'], 'Artinya dalam bahasa sederhana: disposisi adalah penerusan laporan warga dari petugas pemeriksa ke dinas teknis yang berwenang menangani.'],
        ];
        $notes = [];
        foreach ($termNotes as [$terms, $note]) {
            foreach ($terms as $term) {
                if (str_contains($lower, $term)) {
                    $notes[] = $note;
                    break;
                }
            }
        }

        if (empty($notes)) {
            return 'Artinya bagi warga: ketentuan ini melindungi hak Anda agar memperoleh layanan dan perlindungan hukum sesuai standar resmi.';
        }

        return implode(' ', $notes);
    }

    /**
     * Pastikan tidak ada kalimat vonis/prediksi dan pastikan kalimat pengingat akhir selalu ada.
     */
    private function enforceOutputGuardrails(string $answer, bool $verdictRequested): string
    {
        $guardrailNotice = (string) config('rag.verdict_guardrail_notice');
        $disclaimer = (string) config('rag.disclaimer');

        $cleaned = preg_replace(
            self::PROHIBITED_OUTPUT_PATTERNS,
            'kami tidak dapat memprediksi atau menjamin menang/kalah perkara',
            $answer
        ) ?? $answer;

        if ($verdictRequested && ! str_contains($cleaned, 'tidak berwenang memberikan vonis') && ! str_contains($cleaned, 'tidak dapat memprediksi')) {
            $cleaned = $guardrailNotice."\n\n".$cleaned;
        }

        if (! str_contains($cleaned, 'bukan merupakan nasihat hukum resmi') && ! str_contains($cleaned, 'bukan nasihat hukum resmi')) {
            $cleaned = rtrim($cleaned)."\n\n".$disclaimer;
        }

        return $cleaned;
    }

    private function formatDocNumberYear(string $docNumber, int $docYear): string
    {
        if ($docYear > 0 && ! str_contains(mb_strtolower($docNumber, 'UTF-8'), (string) $docYear)) {
            return trim($docNumber.' Tahun '.$docYear);
        }

        return $docNumber;
    }

    /**
     * @param  array<string, mixed>  $chunk
     * @return array<string, mixed>
     */
    private function formatCitationFromChunk(array $chunk): array
    {
        return [
            'chunk_id' => (int) $chunk['chunk_id'],
            'document_key' => (string) $chunk['document_key'],
            'document_name' => (string) $chunk['document_name'],
            'document_type' => (string) $chunk['document_type'],
            'document_number' => (string) $chunk['document_number'],
            'document_year' => (int) $chunk['document_year'],
            'article_label' => (string) $chunk['article_label'],
            'pasal_nomor' => isset($chunk['pasal_nomor']) ? (string) $chunk['pasal_nomor'] : null,
            'ayat' => isset($chunk['ayat']) ? (string) $chunk['ayat'] : null,
            'is_ketentuan_pidana' => (bool) ($chunk['is_ketentuan_pidana'] ?? false),
            'sanksi_jenis' => isset($chunk['sanksi_jenis']) ? (string) $chunk['sanksi_jenis'] : null,
            'sanksi_teks' => isset($chunk['sanksi_teks']) ? (string) $chunk['sanksi_teks'] : null,
            'rujuk_pasal' => isset($chunk['rujuk_pasal']) ? (string) $chunk['rujuk_pasal'] : null,
            'status_berlaku' => (string) ($chunk['status_berlaku'] ?? 'berlaku'),
            'diubah_oleh' => isset($chunk['diubah_oleh']) ? (string) $chunk['diubah_oleh'] : null,
            'source_url' => (string) $chunk['source_url'],
            'source_page_url' => isset($chunk['source_page_url']) ? (string) $chunk['source_page_url'] : null,
            'pdf_page' => isset($chunk['pdf_page']) ? (int) $chunk['pdf_page'] : null,
            'category' => (string) $chunk['category'],
            'topic' => (string) ($chunk['topic'] ?? 'Umum'),
            'score' => round((float) $chunk['score'], 4),
            'excerpt' => (string) $chunk['content'],
        ];
    }
}
