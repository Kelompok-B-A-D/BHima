<?php

namespace App\Services\Analysis;

use App\Contracts\AnalysisProvider;
use App\Exceptions\AnalysisProviderException;
use App\Services\LegalAnalysisService;
use App\Services\LlmQuotaService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DeepSeekProvider implements AnalysisProvider
{
    private const CAPITALIZED_NAME_LONG_PATTERN = '/^[A-Z][a-zA-Z\'.]+(?:\s+[A-Z][a-zA-Z\'.]+){0,3}/u';

    private const CAPITALIZED_NAME_SHORT_PATTERN = '/^[A-Z][a-zA-Z\'.]+(?:\s+[A-Z][a-zA-Z\'.]+){0,2}/u';

    private const LABELED_NAME_PREFIX_PATTERNS = [
        '/\b(nama\s+(?:saya|lengkap|pelapor))\s*(?:adalah|ialah|[:=-])\s*/iu',
        '/\b(atas\s+nama|nama)\s*(?:adalah|ialah|[:=-])\s*/iu',
    ];

    private const DIRECT_NAME_PREFIX_PATTERN = '/\b(saya\s+bernama|nama\s+saya)\s+/iu';

    private const ADDRESS_LABEL_PATTERNS = [
        '/\b(alamat\s+(?:saya|lengkap|rumah))\s*[:=-]?\s*([^\n,;]+)/iu',
        '/\b(bertempat\s+tinggal\s+di)\s*[:=-]?\s*([^\n,;]+)/iu',
        '/\b(berdomisili\s+di)\s*[:=-]?\s*([^\n,;]+)/iu',
        '/\b(alamat)\s*[:=-]?\s*([^\n,;]+)/iu',
    ];

    private const ADDRESS_STARTER_PATTERN = '/^(?:Jl\.|Jalan|Gg\.|Gang|RT|RW|Desa|Kelurahan|Kecamatan)/iu';

    private const ADDRESS_SENTENCE_END_PATTERN = '/\.(?!\s*(?:\d|No|RT|RW|Kel|Kec|Blok|Kav))/iu';

    private ?string $sessionUuid = null;

    public function __construct(
        private readonly LlmQuotaService $quotaService,
    ) {}

    public function name(): string
    {
        return 'deepseek';
    }

    public function setSessionUuid(?string $sessionUuid): void
    {
        $this->sessionUuid = $sessionUuid;
    }

    /**
     * Panggil endpoint Chat Completions DeepSeek API untuk menghasilkan analisis pasal terstruktur.
     * Tidak dieksekusi ke jaringan selama DEEPSEEK_API_KEY kosong.
     *
     * @param  list<array<string, mixed>>  $chunks
     */
    public function analyze(string $chronology, array $chunks): array
    {
        if (empty($chunks)) {
            return $this->buildEmptyChunksResult();
        }

        $config = $this->resolveClientConfig();
        $payload = $this->buildRequestPayload($chronology, $chunks, $config['send_response_format']);
        $tokenTotals = ['prompt' => 0, 'completion' => 0, 'total' => 0];

        for ($attempt = 0; $attempt <= $config['max_retries']; $attempt++) {
            $response = $this->sendWithFormatFallback($config, $payload, $attempt);
            $this->assertSuccessfulResponse($response, $attempt);
            $this->accumulateTokenUsage($tokenTotals, $response->json('usage'));

            $rawContent = trim((string) $response->json('choices.0.message.content', ''));
            $decoded = $this->parseJsonContent($rawContent);

            if (is_array($decoded) && LegalAnalysisService::isValidSchema($decoded)) {
                $this->quotaService->recordUsage(
                    'analysis',
                    $this->name(),
                    $tokenTotals['prompt'],
                    $tokenTotals['completion'],
                    $tokenTotals['total'],
                    $this->sessionUuid
                );

                return $decoded;
            }

            Log::warning('DeepSeekProvider: Respons JSON dari DeepSeek tidak sesuai skema tetap.', [
                'attempt' => $attempt + 1,
                'max_retries' => $config['max_retries'],
            ]);
        }

        Log::error('DeepSeekProvider: Gagal mendapatkan respons JSON sesuai skema setelah batas retry maksimal.');

        throw new AnalysisProviderException(
            'Maaf, format hasil analisis hukum belum dapat diverifikasi saat ini. Silakan coba lagi atau langsung gunakan tombol Ajukan Pengaduan.',
            'invalid_json',
            0,
            null,
            $tokenTotals['prompt'],
            $tokenTotals['completion'],
            $tokenTotals['total']
        );
    }

    /**
     * Susun payload permintaan ke DeepSeek API.
     * Hanya mengirim kronologi yang telah di-masking dari data identitas pribadi dan chunk yang diperlukan.
     *
     * @param  list<array<string, mixed>>  $chunks
     * @return array<string, mixed>
     */
    public function buildRequestPayload(string $chronology, array $chunks, ?bool $includeResponseFormat = null): array
    {
        $maskedChronology = self::maskPersonalIdentifiers($chronology);
        $systemPrompt = (string) config('legal_analysis.system_prompt');
        $model = (string) config('legal_analysis.deepseek.model', 'deepseek-v4.1-flash');
        $temperature = min(0.2, max(0.0, (float) config('legal_analysis.deepseek.temperature', 0.1)));
        $maxTokens = max(256, (int) config('legal_analysis.deepseek.max_tokens', 1500));
        $useResponseFormat = $includeResponseFormat ?? (bool) config('legal_analysis.deepseek.send_response_format', true);

        $contextBlocks = [];
        foreach ($chunks as $idx => $chunk) {
            $contextBlocks[] = $this->formatChunkContextBlock($idx + 1, $chunk);
        }

        $userPrompt = "KRONOLOGI WARGA (DATA IDENTITAS TELAH DISAMARKAN):\n"
            .$maskedChronology
            ."\n\nKONTEKS PASAL JDIH & SOP HASIL RETRIEVAL:\n"
            .implode("\n\n", $contextBlocks);

        $payload = [
            'model' => $model,
            'temperature' => $temperature,
            'max_tokens' => $maxTokens,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ],
        ];

        if ($useResponseFormat) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        return $payload;
    }

    /**
     * Samarkan data identitas warga (NIK/KK, nomor telepon, email, nama, dan alamat eksplisit)
     * sebelum dikirim ke provider eksternal.
     */
    public static function maskPersonalIdentifiers(string $text): string
    {
        $masked = preg_replace('/\b\d{16}\b/', '[NIK/KK-DISAMARKAN]', $text) ?? $text;
        $masked = preg_replace('/(?:\+62|62|0)8\d{8,11}\b/', '[TELEPON-DISAMARKAN]', $masked) ?? $masked;
        $masked = preg_replace('/\b0\d{2,3}[-\s]?\d{6,8}\b/', '[TELEPON-DISAMARKAN]', $masked) ?? $masked;
        $masked = preg_replace('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', '[EMAIL-DISAMARKAN]', $masked) ?? $masked;
        $masked = self::maskExplicitNames($masked);

        return self::maskExplicitAddresses($masked);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildEmptyChunksResult(): array
    {
        return [
            'rujukan' => [],
            'pasal_relevan' => [],
            'ancaman_sanksi' => [],
            'perlu_eskalasi' => true,
            'catatan' => 'Konteks pasal JDIH atau SOP layanan tidak ditemukan untuk kronologi ini. Silakan ajukan pengaduan agar ditindaklanjuti oleh petugas.',
        ];
    }

    /**
     * @return array{api_key: string, endpoint: string, timeout: int, max_retries: int, send_response_format: bool}
     */
    private function resolveClientConfig(): array
    {
        $apiKey = trim((string) config('legal_analysis.deepseek.api_key', ''));
        if ($apiKey === '') {
            Log::error('DeepSeekProvider: DEEPSEEK_API_KEY kosong saat LLM_PROVIDER=deepseek dipanggil.');

            throw new AnalysisProviderException(
                'Layanan analisis DeepSeek belum diaktifkan karena kunci API belum tersedia pada konfigurasi server. Silakan hubungi administrator atau gunakan penyedia bawaan.',
                'missing_api_key'
            );
        }

        $baseUrl = rtrim((string) config('legal_analysis.deepseek.base_url', 'https://ai.paas.id'), '/');
        $endpoint = str_ends_with($baseUrl, '/chat/completions')
            ? $baseUrl
            : $baseUrl.'/chat/completions';

        return [
            'api_key' => $apiKey,
            'endpoint' => $endpoint,
            'timeout' => max(3, (int) config('legal_analysis.deepseek.timeout', 20)),
            'max_retries' => max(0, min(1, (int) config('legal_analysis.deepseek.max_retries', 1))),
            'send_response_format' => (bool) config('legal_analysis.deepseek.send_response_format', true),
        ];
    }

    /**
     * @param  array{api_key: string, endpoint: string, timeout: int, max_retries: int, send_response_format: bool}  $config
     * @param  array<string, mixed>  $payload
     */
    private function sendWithFormatFallback(array &$config, array &$payload, int $attempt): Response
    {
        $response = $this->sendChatCompletion($config, $payload, $attempt);

        if ($config['send_response_format']
            && in_array($response->status(), [400, 422], true)
            && $this->isUnsupportedResponseFormatError($response->body())
        ) {
            Log::warning('DeepSeekProvider: Gateway menolak response_format json_object; mengulang tanpa field response_format.', [
                'endpoint' => $config['endpoint'],
                'status' => $response->status(),
                'attempt' => $attempt + 1,
            ]);

            $config['send_response_format'] = false;
            unset($payload['response_format']);
            $response = $this->sendChatCompletion($config, $payload, $attempt);
        }

        return $response;
    }

    private function assertSuccessfulResponse(Response $response, int $attempt): void
    {
        if ($response->status() === 429) {
            Log::warning('DeepSeekProvider: Rate limit DeepSeek API tercapai (HTTP 429).', [
                'status' => 429,
                'attempt' => $attempt + 1,
            ]);

            throw new AnalysisProviderException(
                'Layanan analisis hukum sedang sibuk karena batas permintaan tercapai (rate limit). Silakan tunggu sejenak lalu coba lagi.',
                'rate_limit'
            );
        }

        if (! $response->successful()) {
            Log::error('DeepSeekProvider: DeepSeek API mengembalikan status HTTP error.', [
                'status' => $response->status(),
                'attempt' => $attempt + 1,
            ]);

            throw new AnalysisProviderException(
                'Maaf, layanan analisis hukum sedang mengalami gangguan teknis sementara (HTTP '.$response->status().'). Silakan coba beberapa saat lagi.',
                'http_error'
            );
        }
    }

    /**
     * @param  array{prompt: int, completion: int, total: int}  $totals
     */
    private function accumulateTokenUsage(array &$totals, mixed $usage): void
    {
        if (! is_array($usage)) {
            return;
        }

        $prompt = max(0, (int) ($usage['prompt_tokens'] ?? 0));
        $completion = max(0, (int) ($usage['completion_tokens'] ?? 0));
        $total = isset($usage['total_tokens']) ? max(0, (int) $usage['total_tokens']) : ($prompt + $completion);

        $totals['prompt'] += $prompt;
        $totals['completion'] += $completion;
        $totals['total'] += $total;
    }

    /**
     * @param  array<string, mixed>  $chunk
     */
    private function formatChunkContextBlock(int $number, array $chunk): string
    {
        $docNumber = trim((string) ($chunk['document_number'] ?? ''));
        $docYear = trim((string) ($chunk['document_year'] ?? ''));
        $nomorTahun = ($docYear !== '' && ! str_contains(mb_strtolower($docNumber, 'UTF-8'), mb_strtolower($docYear, 'UTF-8')))
            ? trim($docNumber.' Tahun '.$docYear)
            : $docNumber;

        $statusBerlaku = (string) ($chunk['status_berlaku'] ?? 'berlaku');
        $diubahOleh = trim((string) ($chunk['diubah_oleh'] ?? ''));
        $statusLabel = $statusBerlaku === 'diubah' && $diubahOleh !== ''
            ? "diubah (diubah oleh {$diubahOleh})"
            : $statusBerlaku;
        $officialUrl = trim((string) ($chunk['source_page_url'] ?? ''));
        $sanksiTeks = trim((string) ($chunk['sanksi_teks'] ?? ''));

        return sprintf(
            "[CHUNK #%d]\nDokumen: %s\nNomor/Tahun: %s\nPasal: %s\nKategori: %s\nStatus Berlaku: %s\nTautan: %s%s%s\nTeks Pasal: %s",
            $number,
            (string) ($chunk['document_name'] ?? ''),
            $nomorTahun,
            (string) ($chunk['article_label'] ?? ''),
            (string) ($chunk['category'] ?? 'JDIH'),
            $statusLabel,
            (string) ($chunk['source_url'] ?? ''),
            $officialUrl !== '' ? "\nTautan Sumber Resmi: {$officialUrl}" : '',
            $sanksiTeks !== '' ? "\nSanksi Eksplisit Terverifikasi: {$sanksiTeks}" : '',
            self::maskPersonalIdentifiers((string) ($chunk['content'] ?? ''))
        );
    }

    /**
     * @param  array{api_key: string, endpoint: string, timeout: int}  $config
     * @param  array<string, mixed>  $payload
     */
    private function sendChatCompletion(array $config, array $payload, int $attempt): Response
    {
        try {
            return Http::withToken($config['api_key'])
                ->acceptJson()
                ->timeout($config['timeout'])
                ->post($config['endpoint'], $payload);
        } catch (ConnectionException $e) {
            Log::error('DeepSeekProvider: Permintaan ke DeepSeek API mengalami timeout atau kegagalan jaringan.', [
                'endpoint' => $config['endpoint'],
                'attempt' => $attempt + 1,
                'error' => $e->getMessage(),
            ]);

            throw new AnalysisProviderException(
                'Waktu tunggu koneksi ke layanan analisis hukum habis (timeout). Silakan coba beberapa saat lagi.',
                'timeout',
                0,
                $e
            );
        } catch (\Throwable $e) {
            Log::error('DeepSeekProvider: Kesalahan tak terduga saat menghubungi DeepSeek API.', [
                'endpoint' => $config['endpoint'],
                'attempt' => $attempt + 1,
                'error' => $e->getMessage(),
            ]);

            throw new AnalysisProviderException(
                'Maaf, layanan analisis hukum sedang mengalami kendala komunikasi. Silakan coba kembali.',
                'network_error',
                0,
                $e
            );
        }
    }

    private function isUnsupportedResponseFormatError(string $responseBody): bool
    {
        $lower = mb_strtolower($responseBody, 'UTF-8');

        return str_contains($lower, 'response_format') || str_contains($lower, 'json_object');
    }

    private static function maskExplicitNames(string $text): string
    {
        $masked = $text;
        foreach (self::LABELED_NAME_PREFIX_PATTERNS as $prefixPattern) {
            $masked = self::replacePrefixedName($masked, $prefixPattern, self::CAPITALIZED_NAME_LONG_PATTERN, ': ');
        }

        return self::replacePrefixedName($masked, self::DIRECT_NAME_PREFIX_PATTERN, self::CAPITALIZED_NAME_SHORT_PATTERN, ' ');
    }

    private static function replacePrefixedName(string $text, string $prefixPattern, string $namePattern, string $delimiter): string
    {
        $offset = 0;
        $result = '';

        while (preg_match($prefixPattern, $text, $prefixMatch, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $matchStart = $prefixMatch[0][1];
            $afterPrefix = $matchStart + strlen($prefixMatch[0][0]);
            $remainder = substr($text, $afterPrefix);

            if (preg_match($namePattern, $remainder, $nameMatch) === 1) {
                $result .= substr($text, $offset, $matchStart - $offset).$prefixMatch[1][0].$delimiter.'[NAMA-DISAMARKAN]';
                $offset = $afterPrefix + strlen($nameMatch[0]);
            } else {
                $result .= substr($text, $offset, $afterPrefix - $offset);
                $offset = $afterPrefix;
            }
        }

        return $result.substr($text, $offset);
    }

    private static function maskExplicitAddresses(string $text): string
    {
        $masked = $text;
        foreach (self::ADDRESS_LABEL_PATTERNS as $labelPattern) {
            $masked = preg_replace_callback(
                $labelPattern,
                [self::class, 'replaceAddressSegment'],
                $masked
            ) ?? $masked;
        }

        return $masked;
    }

    /**
     * @param  array<int, string>  $matches
     */
    private static function replaceAddressSegment(array $matches): string
    {
        $label = $matches[1];
        $candidate = $matches[2];

        if (preg_match(self::ADDRESS_STARTER_PATTERN, $candidate, $starterMatch) !== 1) {
            return $matches[0];
        }

        $afterStarter = substr($candidate, strlen($starterMatch[0]));
        $parts = preg_split(self::ADDRESS_SENTENCE_END_PATTERN, $afterStarter, 2);
        $addressTail = $parts[0] ?? '';

        if ($addressTail === '') {
            return $matches[0];
        }

        $remainingSuffix = substr($afterStarter, strlen($addressTail));

        return $label.' [ALAMAT-DISAMARKAN]'.$remainingSuffix;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parseJsonContent(string $rawContent): ?array
    {
        if ($rawContent === '') {
            return null;
        }

        $clean = trim($rawContent);
        if (str_starts_with($clean, '```')) {
            $clean = preg_replace('/^```(?:json)?\s*/i', '', $clean) ?? $clean;
            $clean = preg_replace('/\s*```$/', '', $clean) ?? $clean;
            $clean = trim($clean);
        }

        $decoded = json_decode($clean, true);

        return is_array($decoded) ? $decoded : null;
    }
}
