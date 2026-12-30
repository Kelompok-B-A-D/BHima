<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ComplaintService
{
    public function __construct(private readonly ComplaintRecordRepository $records)
    {
    }

    // Ambil hasil pre-screening terakhir dari sesi konsultasi chatbot.
    public function prescreeningFor(?string $uuid, ?int $messageId = null): ?array
    {
        $session = $this->findConsultationSession($uuid);
        $assistant = $session ? $this->findAssistantMessage((int) $session->id, $messageId) : null;

        if (! $session || ! $assistant) {
            return null;
        }

        $user = DB::table('consultation_messages')
            ->where('consultation_session_id', $session->id)
            ->where('sender', 'user')
            ->latest('id')
            ->first();

        return [
            'session_id' => (int) $session->id,
            'session_uuid' => $uuid,
            'message_id' => (int) $assistant->id,
            'chronology' => $user?->content,
            'answer' => $assistant->content,
            'citations' => $this->records->decode($assistant->citations ?? null),
            'legal_analysis' => $this->records->decode($assistant->legal_analysis ?? null) ?: null,
        ];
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
            $attachments = $this->storeAttachments($ticket, $files);
            $payload = $this->buildComplaintPayload($ticket, $input, [
                'attachments' => $attachments,
                'prefill' => $prefill,
            ]);

            $this->insertComplaintRecord($ticket, $payload, $prefill);

            return $ticket;
        });
    }

    public function submitCompleteness(string $ticket, string $note, array $files = []): void
    {
        DB::transaction(function () use ($ticket, $note, $files) {
            DB::table('users')->orderBy('id')->lockForUpdate()->get(['id']);

            $record = $this->records->findForUpdate($ticket);
            abort_unless($record, 404);

            $payload = $this->records->decode($record->payload);
            $this->validateCompletenessSubmission($payload, count($files));

            $uploaded = $this->storeAttachments($ticket, $files);
            $updatedPayload = $this->appendCompletenessData($payload, $uploaded, $note);

            $this->records->updatePayload($ticket, $updatedPayload);
        });
    }

    private function findConsultationSession(?string $uuid): ?object
    {
        if (! $uuid || ! preg_match('/^[A-Za-z0-9_-]{12,64}$/', $uuid)) {
            return null;
        }

        return DB::table('consultation_sessions')->where('session_uuid', $uuid)->first();
    }

    private function findAssistantMessage(int $sessionId, ?int $messageId): ?object
    {
        $base = DB::table('consultation_messages')
            ->where('consultation_session_id', $sessionId)
            ->where('sender', 'assistant');

        $specific = $messageId ? (clone $base)->where('id', $messageId)->first() : null;

        return $specific ?? $base->latest('id')->first();
    }

    private function storeAttachments(string $ticket, array $files): array
    {
        $attachments = [];

        foreach ($files as $file) {
            $attachments[] = [
                'name' => $file->getClientOriginalName(),
                'path' => $file->store('complaints/'.$ticket, 'local'),
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
            ];
        }

        return $attachments;
    }

    private function formatReferences(?array $prefill): array
    {
        return collect($prefill['citations'] ?? [])
            ->map(fn ($c) => trim(
                data_get($c, 'document_name', 'Rujukan')
                .' ('.data_get($c, 'document_number', '-').') '
                .data_get($c, 'article_label', '')
            ))
            ->filter()
            ->values()
            ->all();
    }

        private function buildAiSummary(?array $prefill): ?string
    {
        $fallbackSummary = $prefill['answer'] ?? null;
        $analysis = $prefill['legal_analysis'] ?? [];
        $articles = $analysis['pasal_relevan'] ?? null;

        if (empty($articles) || ! is_array($articles)) {
            return $fallbackSummary;
        }

        $lines = [
            ...array_map(fn ($article) => $this->formatArticleLine($article), array_values($articles)),
            ...array_map(fn ($sanction) => $this->formatSanctionLine($sanction), array_values($analysis['ancaman_sanksi'] ?? [])),
        ];

        return implode("\n", $lines);
    }

    private function formatArticleLine(mixed $article): string
    {
        return '- '.($article['pasal'] ?? '').' ('.($article['dokumen'] ?? '').'): '.($article['penjelasan_awam'] ?? '');
    }

    private function formatSanctionLine(mixed $sanction): string
    {
        $type = strtoupper((string) ($sanction['jenis'] ?? 'lainnya'));

        return '- Estimasi Sanksi '.($sanction['pasal'] ?? '')." [{$type}]: ".($sanction['bunyi_sanksi_ringkas'] ?? '');
    }

    private function buildComplaintPayload(string $ticket, array $input, array $context): array
    {
        $now = now();
        $isAnonymous = (bool) ($input['is_anonim'] ?? false);
        $prefill = $context['prefill'] ?? null;

        return [
            'id' => $ticket,
            'date' => $now->toDateString(),
            'category' => $input['kategori'],
            'reporter' => $isAnonymous ? 'Anonim' : $input['nama_pelapor'],
            'contact' => $isAnonymous ? null : ($input['kontak'] ?? null),
            'summary' => Str::limit($input['uraian'], 140),
            'status' => 'Baru',
            'priority' => 'Sedang',
            'officer' => null,
            'reported' => $input['instansi_terlapor'],
            'location' => $input['lokasi'],
            'incidentDate' => $input['tanggal_kejadian'],
            'chronology' => $input['uraian'],
            'agency' => null,
            'ai' => $this->buildAiSummary($prefill),
            'references' => $this->formatReferences($prefill),
            'attachments' => $context['attachments'] ?? [],
            'notes' => [],
            'history' => [['date' => $now->toIso8601String(), 'text' => 'received · Baru']],
            'consultation_session_uuid' => $prefill['session_uuid'] ?? null,
            'consultation_message_id' => $prefill['message_id'] ?? null,
        ];
    }

    private function insertComplaintRecord(string $ticket, array $payload, ?array $prefill): void
    {
        $now = now();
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
    }

    private function validateCompletenessSubmission(array $payload, int $newFilesCount): void
    {
        if (($payload['status'] ?? null) !== 'Menunggu Kelengkapan') {
            throw ValidationException::withMessages([
                'lampiran' => 'Pengaduan ini tidak sedang menunggu kelengkapan dokumen.',
            ]);
        }

        $existing = is_array($payload['attachments'] ?? null) ? $payload['attachments'] : [];
        if (count($existing) + $newFilesCount > 10) {
            throw ValidationException::withMessages([
                'lampiran' => 'Jumlah total lampiran per tiket maksimal 10 berkas.',
            ]);
        }
    }

    private function appendCompletenessData(array $payload, array $uploaded, string $note): array
    {
        $nowIso = now()->toIso8601String();
        $existing = is_array($payload['attachments'] ?? null) ? $payload['attachments'] : [];
        $submissions = is_array($payload['completeness_submissions'] ?? null) ? $payload['completeness_submissions'] : [];
        $request = is_array($payload['completeness_request'] ?? null) ? $payload['completeness_request'] : [];
        $history = is_array($payload['history'] ?? null) ? $payload['history'] : [];

        $submissions[] = [
            'date' => $nowIso,
            'note' => $note,
            'attachments' => $uploaded,
        ];
        $request['fulfilled_at'] = $nowIso;
        $history[] = [
            'date' => $nowIso,
            'text' => 'kelengkapan diterima · Menunggu Verifikasi',
        ];

        $payload['attachments'] = array_values([...$existing, ...$uploaded]);
        $payload['completeness_submissions'] = $submissions;
        $payload['completeness_request'] = $request;
        $payload['status'] = 'Menunggu Verifikasi';
        $payload['history'] = $history;

        return $payload;
    }
}