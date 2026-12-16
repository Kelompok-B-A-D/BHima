<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Khusus evaluasi kepuasan (KF-15): hanya saat status Selesai, sekali per tiket.
class ComplaintEvaluationService
{
    public function __construct(private readonly ComplaintRecordRepository $records)
    {
    }

    // Hasil: 'ok' | 'not_found' | 'not_done' | 'already'
    public function evaluate(string $ticket, int $rating, ?string $comment): string
    {
        return DB::transaction(function () use ($ticket, $rating, $comment) {
            $record = $this->records->findForUpdate($ticket);
            $payload = $this->records->decode($record?->payload);

            $rejection = $this->checkEligibility($record, $payload);
            if ($rejection !== null) {
                return $rejection;
            }

            $payload['evaluation'] = $this->buildEvaluation($rating, $comment);
            $this->records->updatePayload($ticket, $payload);

            return 'ok';
        });
    }

    private function checkEligibility(?object $record, array $payload): ?string
    {
        if (! $record) {
            return 'not_found';
        }

        if (($payload['status'] ?? '') !== 'Selesai') {
            return 'not_done';
        }

        return ! empty($payload['evaluation']) ? 'already' : null;
    }

    private function buildEvaluation(int $rating, ?string $comment): array
    {
        $clean = trim(strip_tags((string) $comment));

        return [
            'rating' => $rating,
            'comment' => $clean !== '' ? Str::limit($clean, 1000, '') : null,
            'date' => now()->toIso8601String(),
        ];
    }
}
