<?php

namespace App\Console\Commands;

use App\Services\LlmQuotaService;
use Illuminate\Console\Command;

class QuotaStatus extends Command
{
    protected $signature = 'bhima:quota-status
        {--date= : Tanggal kuota dalam format YYYY-MM-DD (default hari ini zona waktu Asia/Jakarta)}
        {--json : Tampilkan status kuota dalam format JSON}';

    protected $description = 'Menampilkan status pemakaian kuota token harian LLM, jumlah fallback, dan circuit breaker (PBI 3)';

    public function handle(LlmQuotaService $quotaService): int
    {
        $rawDate = $this->option('date');
        $dateOption = $rawDate ? trim((string) $rawDate) : null;
        if ($dateOption !== null && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateOption)) {
            $this->error('Format tanggal tidak valid. Gunakan format YYYY-MM-DD (contoh: 2026-11-24).');

            return self::FAILURE;
        }

        $status = $quotaService->status($dateOption);
        if ($this->option('json')) {
            $this->line(json_encode($status, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');

            return self::SUCCESS;
        }

        $this->renderStatus($status);

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function renderStatus(array $status): void
    {
        $this->info(sprintf('Status Kuota LLM BHIMA (%s · %s)', $status['usage_date'], $status['timezone']));
        $this->table(['Metrik', 'Nilai'], $this->metricRows($status));
        $this->table(
            ['Sumber Panggilan', 'Permintaan Sukses', 'Total Token'],
            $this->sourceRows($status['logs_summary']['by_source'] ?? [])
        );
    }

    /**
     * @param  array<string, mixed>  $status
     * @return list<array{0: string, 1: string}>
     */
    private function metricRows(array $status): array
    {
        $summary = $status['logs_summary'];
        $circuitText = $status['circuit_open']
            ? 'TERBUKA sampai '.$status['circuit_open_until']
            : 'Normal (tertutup)';

        return [
            ['Token Terpakai / Batas Harian', sprintf('%s / %s (%.2f%%)', number_format($status['tokens_used']), number_format($status['daily_token_limit']), $status['token_usage_percent'])],
            ['Sisa Token Harian', number_format($status['tokens_remaining'])],
            ['Permintaan API / Batas Harian', sprintf('%s / %s', number_format($status['requests_used']), number_format($status['daily_request_limit']))],
            ['Estimasi Kapasitas per Panggilan', number_format($status['per_request_token_cap']).' token'],
            ['Status Circuit Breaker', $circuitText],
            ['Gagal Beruntun / Ambang', sprintf('%d / %d', $status['consecutive_failures'], $status['circuit_failure_threshold'])],
            ['Panggilan Sukses (ok)', number_format($summary['ok_count'])],
            ['Diblokir Kuota / Circuit', number_format($summary['quota_blocked_count'])],
            ['Error API Eksternal', number_format($summary['error_count'])],
            ['Total Mode Fallback', number_format($summary['fallback_count'])],
        ];
    }

    /**
     * @param  array<string, array{requests?: int, tokens?: int}>  $bySource
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function sourceRows(array $bySource): array
    {
        return [
            $this->sourceRow('consultation (RAG)', $bySource['consultation'] ?? []),
            $this->sourceRow('analysis (DeepSeek)', $bySource['analysis'] ?? []),
        ];
    }

    /**
     * @param  array{requests?: int, tokens?: int}  $source
     * @return array{0: string, 1: string, 2: string}
     */
    private function sourceRow(string $label, array $source): array
    {
        return [
            $label,
            number_format($source['requests'] ?? 0),
            number_format($source['tokens'] ?? 0),
        ];
    }
}
