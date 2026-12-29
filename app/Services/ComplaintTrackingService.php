<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Str;

// Khusus untuk halaman Lacak (tanpa login): ambil data aman untuk warga.
class ComplaintTrackingService
{
    private const STATUS_LABELS = [
        'Baru' => 'Diterima',
        'Menunggu Verifikasi' => 'Diperiksa',
        'Menunggu Disposisi' => 'Diperiksa',
        'Menunggu Kelengkapan' => 'Perlu Dilengkapi',
        'Dalam Proses' => 'Diproses',
        'Selesai' => 'Selesai',
        'Ditolak' => 'Ditolak',
    ];

    public function __construct(private readonly ComplaintRecordRepository $records)
    {
    }

    public function trackByTicket(string $ticket): ?array
    {
        $record = $this->records->find($ticket);

        if (! $record) {
            return null;
        }

        $payload = $this->records->decode($record->payload);
        $request = $payload['completeness_request'] ?? [];

        return [
            'ticket' => $ticket,
            'status' => $this->mapStatusLabel($payload['status'] ?? 'Baru'),
            'category' => $payload['category'] ?? null,
            'date' => $this->formatDateId($payload['date'] ?? null),
            'agency' => $payload['agency'] ?? null,
            'evaluation' => $payload['evaluation'] ?? null,
            'history' => $this->formatHistory($payload['history'] ?? []),
            'rejection_reason' => $payload['rejection_reason'] ?? null,
            'requested_documents' => $this->extractRequestedDocuments($request),
            'request_note' => $request['note'] ?? null,
            'dispositions' => $this->formatDispositions($payload['dispositions'] ?? []),
            'follow_up' => $this->formatFollowUp($payload['follow_up'] ?? null),
        ];
    }

    private function mapStatusLabel(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? $status;
    }

    private function formatDateTimeWib(?string $iso): ?string
    {
        if (! $iso) {
            return null;
        }

        return Carbon::parse($iso)->setTimezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y, H:i').' WIB';
    }

    private function formatDateId(?string $date): ?string
    {
        if (! $date) {
            return null;
        }

        return Carbon::parse($date)->locale('id')->translatedFormat('d M Y');
    }

    // Riwayat untuk warga: status yang sama berurutan cuma ditampilkan sekali.
    private function formatHistory(array $history): array
    {
        $result = [];
        $lastStatus = null;

        foreach (array_values($history) as $index => $item) {
            $status = $this->historyStatus((string) ($item['text'] ?? ''), $index);

            if ($status === $lastStatus) {
                continue;
            }

            $result[] = [
                'date' => $this->formatDateTimeWib($item['date'] ?? null),
                'status' => $status,
            ];
            $lastStatus = $status;
        }

        return $result;
    }

    // Teks riwayat biasanya "aksi · Status". Kalau tidak ada tanda "·",
    // anggap entri pertama = Diterima, sisanya tampilkan apa adanya.
    private function historyStatus(string $text, int $index): string
    {
        if (str_contains($text, '·')) {
            return $this->mapStatusLabel(trim(Str::afterLast($text, '·')));
        }

        return $index === 0 ? 'Diterima' : $text;
    }

    private function extractRequestedDocuments(mixed $request): array
    {
        $docs = is_array($request) && is_array($request['documents'] ?? null) ? $request['documents'] : [];

        return array_values(array_filter($docs, fn ($item) => is_string($item) && trim($item) !== ''));
    }

    private function formatDispositions(mixed $dispositions): array
    {
        return collect(is_array($dispositions) ? $dispositions : [])
            ->map(fn ($d) => [
                'agency' => $d['agency'] ?? null,
                'date' => $this->formatDateTimeWib($d['date'] ?? null),
            ])
            ->filter(fn ($d) => ! empty($d['agency']))
            ->values()
            ->all();
    }

    private function formatFollowUp(mixed $followUp): ?array
    {
        if (! is_array($followUp) || empty($followUp['summary'])) {
            return null;
        }

        return [
            'summary' => $followUp['summary'],
            'updated_at' => $this->formatDateTimeWib($followUp['updated_at'] ?? null),
        ];
    }
}
