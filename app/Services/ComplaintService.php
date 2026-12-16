<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ComplaintService
{
    // Ambil hasil pre-screening terakhir dari sesi konsultasi chatbot.

    public function prescreeningFor(?string $uuid, ?int $messageId = null): ?array
    {
        if (! $uuid || ! preg_match('/^[A-Za-z0-9_-]{12,64}$/', $uuid)) {
            return null;
        }

        $session = DB::table('consultation_sessions')->where('session_uuid', $uuid)->first();
        if (! $session) {
            return null;
        }

        $base = DB::table('consultation_messages')->where('consultation_session_id', $session->id);
        $assistant = $messageId
            ? (clone $base)->where('id', $messageId)->where('sender', 'assistant')->first()
            : null;
        if (! $assistant) {
            $assistant = (clone $base)->where('sender', 'assistant')->latest('id')->first();
        }
        $user = (clone $base)->where('sender', 'user')->latest('id')->first();

        if (! $assistant) {
            return null;
        }

        $citations = json_decode($assistant->citations ?? '[]', true) ?: [];
        $legalAnalysis = isset($assistant->legal_analysis) && $assistant->legal_analysis
            ? (json_decode((string) $assistant->legal_analysis, true) ?: null)
            : null;

        return [
            'session_id' => (int) $session->id,
            'session_uuid' => $uuid,
            'message_id' => (int) $assistant->id,
            'chronology' => $user?->content,
            'answer' => $assistant->content,
            'citations' => $citations,
            'legal_analysis' => $legalAnalysis,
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

    public function create (array $input, array $files = []): string
    {
        $prefill = $this->prescreeningFor($input['session_uuid'] ?? null);
        
        return DB::transaction(function () use ($input, $files, $prefill) {
            DB::table('users')->orderBy('id')->lockForUpdate()->get(['id']);

            $ticket = $this->newTicket();
            $now = now();
            $attachments = $this->storeAttachments($ticket, $files);
            $payload = $this->buildComplaintPayload($ticket, $now, $input, $attachments, $prefill);

            $this->insertComplaintRecord($ticket, $now, $payload, $prefill);
            return $ticket;
        });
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

    private function formatReferences(?array $prefill): array {
        return collect($prefill['citations'] ?? [])
            ->map(fn ($c) => trim(
                data_get($c, 'document_name', 'Rujuan')
                .' ('.data_get($c, 'document_number', '-').')'
                .data_get($c, 'article_label', '')
            ))
            ->filter()
            ->values()
            ->all();
    }

    private function buildAiSummary(?array $prefill): ?string
    {
        $fallbackSummary = $prefill['answer'] ?? null;
        $relevantArticles = $prefill['legal_analysis']['pasal_relevan'] ?? null;

        // Guard Claude 1: Kembalikan jawaban mentah jika tidak ada analisis pasal relevan
        if (empty($relevantArticles) || ! is_array($relevantArticles)) {
            return $fallbackSummary;
        }

        $lines = [];

        foreach ($relevantArticles as $article) {
            $lines[] = '- '.($article['pasal'] ?? '').' ('.($article['dokumen'] ?? '').'): '.($article['penjelasan_awam'] ?? '');
        }

        foreach ($prefill['legal_analysis']['ancaman_sanksi'] ?? [] as $sanction) {
            $type = strtoupper((string) ($sanction['jenis'] ?? 'lainnya'));
            $lines[] = '- Estimasi Sanksi '.($sanction['pasal'] ?? '')." [{$type}]: ".($sanction['bunyi_sanksi_ringkas'] ?? '');
        }

        // Guard Clause 2: Kembalikan fallback jika hasil formatting kosong
        if (empty($lines)) {
            return $fallbackSummary;
        }

        return implode("\n", $lines);
    }

    private function buildComplaintPayLoad(
        string $ticket,
        Carbon $now,
        array $input,
        array $attachments,
        ?array $prefill
    ): array {
        $isAnonymous = (bool) ($input['is_anonim'] ?? false);

        return [
            'id' => $ticket,
            'date' => $now->toIso8601String(),
            'status' => 'Baru',
            'category' => $input['kategori'] ?? null,
            'agency' => $input['instansi_terlapor'] ?? null,
            'incident_date' => $input['tanggal_kejadian'] ?? null,
            'location' => $input['lokasi'] ?? null,
            'description' => $input['uraian'] ?? null,
            'is_anonymous' => $isAnonymous,
            'reporter' => $isAnonymous ? 'Anonim' : ($input['nama_pelapor'] ?? null),
            'contact' => $input['kontak'] ?? null,
            'attachments' => $attachments,
            'ai' => $this->buildAiSummary($prefill),
            'references' => $this->formatReferences($prefill),
            'summary' => Str::limit($input['uraian'], 140),
            'priority' => 'Sedang',
            'officer' => null,
            'reported' => $input['instansi_terlapor'] ?? null,
            'chronology' => $input['uraian'],
            'notes' => [],
            'history' => [['date' => $now->toIso8601String(), 'text' => 'received · Baru']],
            'consultation_session_uuid' => $prefill['session_uuid'] ?? null,
            'consultation_message_id' => $prefill['message_id'] ?? null,
        ];
    }

    private function insertComplaintRecord(string $ticket, Carbon $now, array $payload, ?array $prefill): void
    {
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

            if (($payload['status'] ?? null) !== 'Menunggu Kelengkapan') {
                throw ValidationException::withMessages([
                    'lampiran' => 'Pengaduan ini tidak sedang menunggu kelengkapan dokumen.',
                ]);
            }

            $existingAttachments = is_array($payload['attachments'] ?? null) ? $payload['attachments'] : [];
            if (count($existingAttachments) + count($files) > 10) {
                throw ValidationException::withMessages([
                    'lampiran' => 'Jumlah total lampiran per tiket maksimal 10 berkas.',
                ]);
            }

            $now = now();
            $uploaded = [];
            foreach ($files as $file) {
                $uploaded[] = [
                    'name' => $file->getClientOriginalName(),
                    'path' => $file->store('complaints/'.$ticket, 'local'),
                    'mime' => $file->getMimeType(),
                    'size' => $file->getSize(),
                ];
            }

            $payload['attachments'] = array_values([...$existingAttachments, ...$uploaded]);

            $submissions = is_array($payload['completeness_submissions'] ?? null) ? $payload['completeness_submissions'] : [];
            $submissions[] = [
                'date' => $now->toIso8601String(),
                'note' => $note,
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

            DB::table('dashboard_records')
                ->where('collection', 'complaints')
                ->where('record_key', $ticket)
                ->update([
                    'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                    'updated_at' => $now,
                ]);
        });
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
        $map = [
            'Baru' => 'Diterima',
            'Menunggu Verifikasi' => 'Diperiksa',
            'Menunggu Disposisi' => 'Diperiksa',
            'Menunggu Kelengkapan' => 'Perlu Dilengkapi',
            'Dalam Proses' => 'Diproses',
            'Selesai' => 'Selesai',
            'Ditolak' => 'Ditolak',
        ];
        $label = fn ($s) => $map[$s] ?? $s;

        $fmt = function (?string $iso) {
            if (! $iso) {
                return null;
            }

            return Carbon::parse($iso)->setTimezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y, H:i').' WIB';
        };

        $history = collect($p['history'] ?? [])->map(fn ($h) => [
            'date' => $fmt($h['date'] ?? null),
            'status' => $label(trim(Str::afterLast($h['text'] ?? '', '·'))),
        ])->values()->all();

        return [
            'ticket' => $ticket,
            'status' => $label($p['status'] ?? 'Baru'),
            'category' => $p['category'] ?? null,
            'date' => isset($p['date']) ? Carbon::parse($p['date'])->locale('id')->translatedFormat('d M Y') : null,
            'agency' => $p['agency'] ?? null,
            'evaluation' => $p['evaluation'] ?? null,
            'history' => $history,
            'rejection_reason' => $p['rejection_reason'] ?? null,
            'requested_documents' => array_values(array_filter(
                is_array($p['completeness_request']['documents'] ?? null) ? $p['completeness_request']['documents'] : [],
                fn ($item) => is_string($item) && trim($item) !== ''
            )),
            'request_note' => $p['completeness_request']['note'] ?? null,
            'dispositions' => collect($p['dispositions'] ?? [])->map(fn ($d) => [
                'agency' => $d['agency'] ?? null,
                'date' => $fmt($d['date'] ?? null),
            ])->filter(fn ($d) => ! empty($d['agency']))->values()->all(),
            'follow_up' => isset($p['follow_up']) && is_array($p['follow_up']) && ! empty($p['follow_up']['summary']) ? [
                'summary' => $p['follow_up']['summary'],
                'updated_at' => $fmt($p['follow_up']['updated_at'] ?? null),
            ] : null,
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

            if (! $record) {
                return 'not_found';
            }

            $p = json_decode($record->payload, true) ?: [];

            if (($p['status'] ?? '') !== 'Selesai') {
                return 'not_done';
            }
            if (! empty($p['evaluation'])) {
                return 'already';
            }

            $clean = trim(strip_tags((string) $comment));
            $p['evaluation'] = [
                'rating' => $rating,
                'comment' => $clean !== '' ? Str::limit($clean, 1000, '') : null,
                'date' => now()->toIso8601String(),
            ];

            DB::table('dashboard_records')
                ->where('collection', 'complaints')
                ->where('record_key', $ticket)
                ->update(['payload' => json_encode($p, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);

            return 'ok';
        });
    }
}
