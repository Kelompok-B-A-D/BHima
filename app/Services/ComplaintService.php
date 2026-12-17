<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ComplaintService
{
    private const TRACK_STATUS_LABELS = [
        'Baru' => 'Diterima',
        'Menunggu Verifikasi' => 'Diperiksa',
        'Menunggu Disposisi' => 'Diperiksa',
        'Menunggu Kelengkapan' => 'Perlu Dilengkapi',
        'Dalam Proses' => 'Diproses',
        'Selesai' => 'Selesai',
        'Ditolak' => 'Ditolak',
    ];

    // Ambil hasil pre-screening terakhir dari sesi konsultasi chatbot.

    public function prescreeningFor(?string $uuid, ?int $messageId = null): ?array
    {
        if (! $uuid || ! preg_match('/^[A-Za-z0-9_-]{12,64}$/', $uuid)) {
            return null;
        }

        $session = DB::table('consultation_sessions')->where('session_uuid', $uuid)->first();
        $assistant = null;
        $user = null;

        if ($session) {
            $base = DB::table('consultation_messages')->where('consultation_session_id', $session->id);
            $assistant = $messageId
                ? (clone $base)->where('id', $messageId)->where('sender', 'assistant')->first()
                : null;
            if (! $assistant) {
                $assistant = (clone $base)->where('sender', 'assistant')->latest('id')->first();
            }
            $user = (clone $base)->where('sender', 'user')->latest('id')->first();
        }

        if (! $session || ! $assistant) {
            return null;
        }

        $citations = json_decode($assistant->citations ?? '[]', true) ?: [];

        return [
            'session_id' => (int) $session->id,
            'session_uuid' => $uuid,
            'message_id' => (int) $assistant->id,
            'chronology' => $user?->content,
            'answer' => $assistant->content,
            'citations' => $citations,
            'legal_analysis' => $this->decodeLegalAnalysis($assistant->legal_analysis ?? null),
        ];
    }

    private function decodeLegalAnalysis(mixed $raw): ?array
    {
        if (! $raw) {
            return null;
        }

        return json_decode((string) $raw, true) ?: null;
    }

    // Nomor tiket berurutan: BHM-tahun-nomor (contoh BHM-2026-0001).

    public function newTicket(): string
    {
        $year = now('Asia/Jakarta')->year;
        $prefix = "BHM-{$year}-";

        $last = DB::table('dashboard_records')
            ->where('collection', 'complaints')
            ->where('record_key', 'like', $prefix.'%')
            ->pluck('record_key')
            ->map(fn ($key) => (int) Str::after($key, $prefix))
            ->max() ?? 0;

        return $prefix.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    // Simpan pengaduan warga ke dashboard_records (collection 'complaints').

    public function create(array $input, array $files = []): string
    {
        $prefill = $this->prescreeningFor($input['session_uuid'] ?? null);

        return DB::transaction(function () use ($input, $files, $prefill) {
            // Samakan dengan kunci yang dipakai dashboard supaya dua pengaduan tidak mendapat nomor sama
            DB::table('users')->orderBy('id')->lockForUpdate()->get(['id']);

            $ticket = $this->newTicket();
            $now = now();
            $attachments = $this->storeUploadedFiles($ticket, $files);
            $payload = $this->buildCreatedComplaintPayload($ticket, $input, [
                'anon' => (bool) ($input['is_anonim'] ?? false),
                'prefill' => $prefill,
                'attachments' => $attachments,
                'now' => $now,
            ]);

            $insertData = [
                'collection' => 'complaints',
                'record_key' => $ticket,
                'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                'assigned_to' => null,
                'file_path' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (Schema::hasColumn('dashboard_records', 'consultation_session_id')) {
                $insertData['consultation_session_id'] = $prefill['session_id'] ?? null;
                $insertData['consultation_message_id'] = $prefill['message_id'] ?? null;
            }

            DB::table('dashboard_records')->insert($insertData);

            return $ticket;
        });
    }

    public function submitCompleteness(string $ticket, string $note, array $files = []): void
    {
        DB::transaction(function () use ($ticket, $note, $files) {
            DB::table('users')->orderBy('id')->lockForUpdate()->get(['id']);

            $record = DB::table('dashboard_records')
                ->where('collection', 'complaints')
                ->where('record_key', $ticket)
                ->lockForUpdate()
                ->first();

            abort_unless($record, 404);

            $payload = json_decode($record->payload, true) ?: [];
            $existingAttachments = $this->assertCompletenessEligible($payload, count($files));
            $now = now();
            $uploaded = $this->storeUploadedFiles($ticket, $files);

            $updatedPayload = $this->appendCompletenessSubmission($payload, [
                'note' => $note,
                'existingAttachments' => $existingAttachments,
                'uploaded' => $uploaded,
                'now' => $now,
            ]);

            DB::table('dashboard_records')
                ->where('collection', 'complaints')
                ->where('record_key', $ticket)
                ->update([
                    'payload' => json_encode($updatedPayload, JSON_UNESCAPED_UNICODE),
                    'updated_at' => $now,
                ]);
        });
    }

    /**
     * @param  array<int, mixed>  $files
     * @return list<array<string, mixed>>
     */
    private function storeUploadedFiles(string $ticket, array $files): array
    {
        $uploaded = [];
        foreach ($files as $file) {
            $uploaded[] = [
                'name' => $file->getClientOriginalName(),
                'path' => $file->store('complaints/'.$ticket, 'local'),
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
            ];
        }

        return $uploaded;
    }

    /**
     * @param  array<string, mixed>|null  $prefill
     * @return list<string>
     */
    private function extractPrefillReferences(?array $prefill): array
    {
        return collect($prefill['citations'] ?? [])
            ->map(fn ($c) => trim(data_get($c, 'document_name', 'Rujukan').' ('.data_get($c, 'document_number', '-').') '.data_get($c, 'article_label', '')))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>|null  $prefill
     */
    private function resolveAiSummary(?array $prefill): ?string
    {
        $analysis = $prefill['legal_analysis'] ?? null;
        if (empty($analysis['pasal_relevan']) || ! is_array($analysis['pasal_relevan'])) {
            return $prefill['answer'] ?? null;
        }

        $lines = [];
        foreach ($analysis['pasal_relevan'] as $p) {
            $lines[] = '- '.($p['pasal'] ?? '').' ('.($p['dokumen'] ?? '').'): '.($p['penjelasan_awam'] ?? '');
        }
        foreach ($analysis['ancaman_sanksi'] ?? [] as $s) {
            $lines[] = '- Estimasi Sanksi '.($s['pasal'] ?? '').' ['.strtoupper((string) ($s['jenis'] ?? 'lainnya')).']: '.($s['bunyi_sanksi_ringkas'] ?? '');
        }

        return $lines !== [] ? implode("\n", $lines) : ($prefill['answer'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array{anon: bool, prefill: ?array<string, mixed>, attachments: list<array<string, mixed>>, now: Carbon}  $context
     * @return array<string, mixed>
     */
    private function buildCreatedComplaintPayload(string $ticket, array $input, array $context): array
    {
        $anon = $context['anon'];
        $prefill = $context['prefill'];
        $now = $context['now'];

        return [
            'id' => $ticket,
            'date' => $now->toDateString(),
            'category' => $input['kategori'],
            'reporter' => $anon ? 'Anonim' : $input['nama_pelapor'],
            'contact' => $anon ? null : ($input['kontak'] ?? null),
            'summary' => Str::limit($input['uraian'], 140),
            'status' => 'Baru',
            'priority' => 'Sedang',
            'officer' => null,
            'reported' => $input['instansi_terlapor'],
            'location' => $input['lokasi'],
            'incidentDate' => $input['tanggal_kejadian'],
            'chronology' => $input['uraian'],
            'agency' => null,
            'ai' => $this->resolveAiSummary($prefill),
            'references' => $this->extractPrefillReferences($prefill),
            'attachments' => $context['attachments'],
            'notes' => [],
            'history' => [['date' => $now->toIso8601String(), 'text' => 'received · Baru']],
            'consultation_session_uuid' => $prefill['session_uuid'] ?? null,
            'consultation_message_id' => $prefill['message_id'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    private function assertCompletenessEligible(array $payload, int $newFilesCount): array
    {
        if (($payload['status'] ?? null) !== 'Menunggu Kelengkapan') {
            throw ValidationException::withMessages([
                'lampiran' => 'Pengaduan ini tidak sedang menunggu kelengkapan dokumen.',
            ]);
        }

        $existingAttachments = is_array($payload['attachments'] ?? null) ? $payload['attachments'] : [];
        if (count($existingAttachments) + $newFilesCount > 10) {
            throw ValidationException::withMessages([
                'lampiran' => 'Jumlah total lampiran per tiket maksimal 10 berkas.',
            ]);
        }

        return $existingAttachments;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array{note: string, existingAttachments: list<array<string, mixed>>, uploaded: list<array<string, mixed>>, now: Carbon}  $context
     * @return array<string, mixed>
     */
    private function appendCompletenessSubmission(array $payload, array $context): array
    {
        $now = $context['now'];
        $uploaded = $context['uploaded'];

        $payload['attachments'] = array_values([...$context['existingAttachments'], ...$uploaded]);

        $submissions = is_array($payload['completeness_submissions'] ?? null) ? $payload['completeness_submissions'] : [];
        $submissions[] = [
            'date' => $now->toIso8601String(),
            'note' => $context['note'],
            'attachments' => $uploaded,
        ];
        $payload['completeness_submissions'] = $submissions;

        $completenessRequest = is_array($payload['completeness_request'] ?? null) ? $payload['completeness_request'] : [];
        $completenessRequest['fulfilled_at'] = $now->toIso8601String();
        $payload['completeness_request'] = $completenessRequest;

        $payload['status'] = 'Menunggu Verifikasi';
        $payload['history'] = is_array($payload['history'] ?? null) ? $payload['history'] : [];
        $payload['history'][] = [
            'date' => $now->toIso8601String(),
            'text' => 'kelengkapan diterima · Menunggu Verifikasi',
        ];

        return $payload;
    }

    // Cari pengaduan berdasarkan nomor tiket

    public function trackByTicket(string $ticket): ?array
    {
        $record = DB::table('dashboard_records')
            ->where('collection', 'complaints')
            ->where('record_key', $ticket)
            ->first();

        if (! $record) {
            return null;
        }

        $p = json_decode($record->payload, true) ?: [];

        return [
            'ticket' => $ticket,
            'status' => $this->translateTrackStatus((string) ($p['status'] ?? 'Baru')),
            'category' => $p['category'] ?? null,
            'date' => $this->formatTrackDate($p['date'] ?? null),
            'agency' => $p['agency'] ?? null,
            'evaluation' => $p['evaluation'] ?? null,
            'history' => $this->formatTrackHistory($p['history'] ?? []),
            'rejection_reason' => $p['rejection_reason'] ?? null,
            'requested_documents' => array_values(array_filter(
                is_array($p['completeness_request']['documents'] ?? null) ? $p['completeness_request']['documents'] : [],
                fn ($item) => is_string($item) && trim($item) !== ''
            )),
            'request_note' => $p['completeness_request']['note'] ?? null,
            'dispositions' => $this->formatTrackDispositions($p['dispositions'] ?? []),
            'follow_up' => $this->formatTrackFollowUp($p['follow_up'] ?? null),
        ];
    }

    private function translateTrackStatus(string $status): string
    {
        return self::TRACK_STATUS_LABELS[$status] ?? $status;
    }

    private function formatTrackDate(mixed $date, bool $withTime = false): ?string
    {
        if (! $date) {
            return null;
        }

        $parsed = Carbon::parse((string) $date)->locale('id');

        if (! $withTime) {
            return $parsed->translatedFormat('d M Y');
        }

        return $parsed->setTimezone('Asia/Jakarta')->translatedFormat('d M Y, H:i').' WIB';
    }

    /**
     * @return list<array{date: ?string, status: string}>
     */
    private function formatTrackHistory(mixed $history): array
    {
        return collect(is_iterable($history) ? $history : [])->map(function ($item) {
            $row = is_array($item) ? $item : [];
            $text = (string) ($row['text'] ?? '');

            return [
                'date' => $this->formatTrackDate($row['date'] ?? null, true),
                'status' => $this->translateTrackStatus(trim(Str::afterLast($text, '·'))),
            ];
        })->values()->all();
    }

    /**
     * @return list<array{agency: mixed, date: ?string}>
     */
    private function formatTrackDispositions(mixed $dispositions): array
    {
        return collect(is_iterable($dispositions) ? $dispositions : [])->map(function ($item) {
            $item = is_array($item) ? $item : [];

            return [
                'agency' => $item['agency'] ?? null,
                'date' => $this->formatTrackDate($item['date'] ?? null, true),
            ];
        })->filter(fn ($item) => ! empty($item['agency']))->values()->all();
    }

    /**
     * @return array{summary: mixed, updated_at: ?string}|null
     */
    private function formatTrackFollowUp(mixed $followUp): ?array
    {
        if (! is_array($followUp) || empty($followUp['summary'])) {
            return null;
        }

        return [
            'summary' => $followUp['summary'],
            'updated_at' => $this->formatTrackDate($followUp['updated_at'] ?? null, true),
        ];
    }

    public function evaluate(string $ticket, int $rating, ?string $comment): string
    {
        return DB::transaction(function () use ($ticket, $rating, $comment) {
            $record = DB::table('dashboard_records')
                ->where('collection', 'complaints')
                ->where('record_key', $ticket)
                ->lockForUpdate()
                ->first();

            $decoded = json_decode((string) $record?->payload, true);
            $payload = is_array($decoded) ? $decoded : [];
            $rejection = $this->resolveEvaluationRejection($record, $payload);
            if ($rejection !== null) {
                return $rejection;
            }

            $clean = trim(strip_tags((string) $comment));
            $payload['evaluation'] = [
                'rating' => $rating,
                'comment' => $clean !== '' ? Str::limit($clean, 1000, '') : null,
                'date' => now()->toIso8601String(),
            ];

            DB::table('dashboard_records')
                ->where('collection', 'complaints')
                ->where('record_key', $ticket)
                ->update(['payload' => json_encode($payload, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);

            return 'ok';
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveEvaluationRejection(?object $record, array $payload): ?string
    {
        if (! $record) {
            return 'not_found';
        }
        if (($payload['status'] ?? '') !== 'Selesai') {
            return 'not_done';
        }

        return ! empty($payload['evaluation']) ? 'already' : null;
    }
}
