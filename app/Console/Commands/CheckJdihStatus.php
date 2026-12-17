<?php

namespace App\Console\Commands;

use App\Services\JdihManifestService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CheckJdihStatus extends Command
{
    protected $signature = 'bhima:check-jdih-status
        {--sanctions : Tampilkan daftar 100% pasal sanksi terindeks untuk review dua orang}
        {--manifest= : Path berkas jdih_manifest.csv khusus}';

    protected $description = 'Audit bulanan status peraturan JDIH (berlaku/diubah/dicabut), ketersediaan PDF resmi, dan review pasal sanksi';

    public function handle(JdihManifestService $manifestService): int
    {
        $customManifest = $this->option('manifest') ? (string) $this->option('manifest') : null;
        $manifestPath = $manifestService->resolveManifestPath($customManifest);
        $entries = $manifestService->loadAll($customManifest);

        if (empty($entries)) {
            $this->error('Manifest JDIH tidak ditemukan atau kosong.');

            return self::FAILURE;
        }

        $this->info('Manifest JDIH aktif: '.$manifestPath);

        $summary = $this->summarizeManifestEntries($manifestService, $entries);
        $this->renderManifestSummary($summary, count($entries));
        $this->auditKnowledgeChunks();

        return self::SUCCESS;
    }

    /**
     * @param  array<string, array<string, mixed>>  $entries
     * @return array{counts: array<string, int>, pdf_available: int, stale_or_unverified: list<array<int, string>>}
     */
    private function summarizeManifestEntries(JdihManifestService $manifestService, array $entries): array
    {
        $counts = ['berlaku' => 0, 'diubah' => 0, 'dicabut' => 0];
        $pdfAvailable = 0;
        $staleOrUnverified = [];
        $cutoffDate = Carbon::now()->subDays(30);

        foreach ($entries as $docKey => $entry) {
            $status = (string) ($entry['status'] ?? 'berlaku');
            $counts[$status] = ($counts[$status] ?? 0) + 1;

            $hasPdf = $manifestService->findLocalPdfPath($docKey) !== null;
            if ($hasPdf) {
                $pdfAvailable++;
            }

            if ($this->shouldFlagForReview($entry, $hasPdf, $cutoffDate)) {
                $staleOrUnverified[] = $this->buildReviewRow($manifestService, $docKey, $entry, $hasPdf);
            }
        }

        return [
            'counts' => $counts,
            'pdf_available' => $pdfAvailable,
            'stale_or_unverified' => $staleOrUnverified,
        ];
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function shouldFlagForReview(array $entry, bool $hasPdf, Carbon $cutoffDate): bool
    {
        if (! $hasPdf) {
            return true;
        }

        $verDate = trim((string) ($entry['tanggal_verifikasi'] ?? ''));
        if ($this->isVerificationDateStale($verDate, $cutoffDate)) {
            return true;
        }

        return $this->needsHumanVerifikator((string) ($entry['verifikator'] ?? ''));
    }

    private function isVerificationDateStale(string $verDate, Carbon $cutoffDate): bool
    {
        if ($verDate === '') {
            return true;
        }

        try {
            return Carbon::parse($verDate)->lt($cutoffDate);
        } catch (\Throwable) {
            return true;
        }
    }

    private function needsHumanVerifikator(string $verifikator): bool
    {
        $normalized = strtolower($verifikator);

        return $normalized === ''
            || str_contains($normalized, 'perlu')
            || str_contains($normalized, 'menunggu')
            || str_contains($normalized, 'belum');
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return list<string>
     */
    private function buildReviewRow(JdihManifestService $manifestService, string $docKey, array $entry, bool $hasPdf): array
    {
        $verDate = trim((string) ($entry['tanggal_verifikasi'] ?? ''));
        $verifikator = (string) ($entry['verifikator'] ?? '');

        return [
            $docKey,
            $manifestService->formatDocumentNumber($entry),
            (string) ($entry['status'] ?? 'berlaku'),
            $hasPdf ? 'Ada' : 'Belum diunduh',
            $verDate !== '' ? $verDate : '-',
            $verifikator !== '' ? $verifikator : '-',
        ];
    }

    /**
     * @param  array{counts: array<string, int>, pdf_available: int, stale_or_unverified: list<array<int, string>>}  $summary
     */
    private function renderManifestSummary(array $summary, int $totalEntries): void
    {
        $counts = $summary['counts'];
        $this->line(sprintf(
            'Total entri manifest: %d (Berlaku: %d, Diubah: %d, Dicabut: %d) | PDF resmi lokal: %d/%d',
            $totalEntries,
            $counts['berlaku'],
            $counts['diubah'],
            $counts['dicabut'],
            $summary['pdf_available'],
            $totalEntries
        ));

        $staleRows = $summary['stale_or_unverified'];
        if (! empty($staleRows)) {
            $this->warn(sprintf('%d dokumen perlu pembaruan PDF / review dua orang / pengecekan bulanan:', count($staleRows)));
            $this->table(
                ['Doc Key', 'Nomor', 'Status', 'PDF Lokal', 'Tgl Cek', 'Verifikator'],
                array_slice($staleRows, 0, 15)
            );
        }
    }

    private function auditKnowledgeChunks(): void
    {
        try {
            if (! Schema::hasTable('knowledge_chunks') || ! Schema::hasColumn('knowledge_chunks', 'status_berlaku')) {
                return;
            }

            $activeRevokedLeak = DB::table('knowledge_chunks')
                ->where('status_berlaku', 'dicabut')
                ->distinct('document_key')
                ->pluck('document_key')
                ->all();

            $revokedList = empty($activeRevokedLeak) ? '0' : implode(', ', $activeRevokedLeak);
            $this->line('Dokumen arsip berstatus dicabut di knowledge_chunks (dikecualikan dari rujukan utama): '.$revokedList);

            if ($this->option('sanctions')) {
                $this->renderSanctionChunks();
            }
        } catch (\Throwable $e) {
            $this->warn('Audit database knowledge_chunks dilewati karena koneksi database tidak tersedia: '.$e->getMessage());
        }
    }

    private function renderSanctionChunks(): void
    {
        $sanctionChunks = DB::table('knowledge_chunks')
            ->where('is_ketentuan_pidana', true)
            ->where('status_berlaku', '!=', 'dicabut')
            ->orderBy('document_key')
            ->orderBy('chunk_index')
            ->get([
                'document_key',
                'document_number',
                'article_label',
                'sanksi_jenis',
                'rujuk_pasal',
                'status_berlaku',
                'sanksi_teks',
            ]);

        $this->info(sprintf('Daftar Pasal Sanksi Aktif untuk Review Dua Orang (%d pasal):', count($sanctionChunks)));
        $this->table(
            ['Doc Key', 'Nomor', 'Pasal', 'Jenis', 'Rujuk Pasal', 'Status', 'Bunyi Sanksi'],
            $sanctionChunks->map(fn ($r) => [
                $r->document_key,
                $r->document_number,
                $r->article_label,
                $r->sanksi_jenis ?? '-',
                $r->rujuk_pasal ?? '-',
                $r->status_berlaku ?? 'berlaku',
                mb_strimwidth((string) ($r->sanksi_teks ?? ''), 0, 80, '...'),
            ])->all()
        );
    }
}
