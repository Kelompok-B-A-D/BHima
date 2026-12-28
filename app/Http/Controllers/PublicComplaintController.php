<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Analysis\DeepSeekProvider;
use App\Services\LegalAssistantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class PublicComplaintController extends Controller
{
    private const CATEGORIES = [
        'Administrasi Kependudukan',
        'Pelayanan Kesehatan',
        'Infrastruktur',
        'Dugaan Pungutan Liar',
        'Ketenagakerjaan',
        'Pertanahan',
        'Perlindungan Konsumen & Digital',
        'Perlindungan Perempuan & Anak',
        'Keterbukaan Informasi & Anggaran',
        'Bantuan Hukum',
    ];

    public function __construct(
        private readonly LegalAssistantService $assistantService
    ) {}

    /**
     * Tampilkan formulir pengaduan warga dengan data awal terisi otomatis (prefill)
     * dari hasil konsultasi & analisis pasal yang masih dapat diedit warga.
     */
    public function create(Request $request): View
    {
        $sessionUuid = trim((string) $request->query('session_id', $request->session()->get('bhima_consultation_session_uuid', '')));
        $messageId = (int) $request->query('message_id', 0);

        $prefill = $this->resolvePrefillData($request, $sessionUuid, $messageId);

        return view('consultation.complaint-form', [
            'categories' => self::CATEGORIES,
            'prefill' => $prefill,
            'sessionUuid' => $sessionUuid,
            'messageId' => $prefill['message_id'],
        ]);
    }

    /**
     * Simpan pengaduan warga yang diekskalasi ke tabel dashboard_records (collection = 'complaints')
     * beserta relasinya ke consultation_sessions dan consultation_messages.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $rateLimitResponse = $this->checkRateLimit($request);
        if ($rateLimitResponse !== null) {
            return $rateLimitResponse;
        }

        $validated = $this->validateComplaintInput($request);
        $sessionUuid = $this->resolveSessionUuidFromInput($request, $validated);
        $created = $this->persistEscalatedComplaint($validated, $sessionUuid);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Pengaduan berhasil diajukan dan tercatat dalam sistem BHIMA.',
                'ticket_id' => $created['ticket_id'],
                'complaint' => $created['payload'],
                'consultation_session_id' => $created['session_db_id'],
                'consultation_message_id' => $created['message_db_id'],
            ], 201);
        }

        return redirect()
            ->route('complaint.create', ['session_id' => $sessionUuid])
            ->with('complaint_submitted', [
                'ticket_id' => $created['ticket_id'],
                'summary' => $created['payload']['summary'],
                'category' => $created['payload']['category'],
                'date' => $created['payload']['date'],
            ]);
    }

    private function checkRateLimit(Request $request): JsonResponse|RedirectResponse|null
    {
        $rateKey = 'bhima-complaint:'.sha1((string) ($request->ip() ?? 'unknown'));
        if (! RateLimiter::tooManyAttempts($rateKey, 15)) {
            RateLimiter::hit($rateKey, 60);

            return null;
        }

        $retryAfter = RateLimiter::availableIn($rateKey);
        $message = "Terlalu banyak pengiriman pengaduan. Silakan tunggu {$retryAfter} detik.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 429);
        }

        return back()->withErrors(['chronology' => $message])->withInput();
    }

    /**
     * @return array<string, mixed>
     */
    private function validateComplaintInput(Request $request): array
    {
        return $request->validate([
            'reporter' => ['nullable', 'string', 'max:150'],
            'category' => ['required', 'string', 'max:100'],
            'summary' => ['required', 'string', 'min:5', 'max:200'],
            'chronology' => ['required', 'string', 'min:10', 'max:4000'],
            'reported' => ['nullable', 'string', 'max:200'],
            'location' => ['nullable', 'string', 'max:200'],
            'incidentDate' => ['nullable', 'date'],
            'ai' => ['nullable', 'string', 'max:5000'],
            'references_text' => ['nullable', 'string', 'max:5000'],
            'references' => ['nullable', 'array', 'max:20'],
            'references.*' => ['string', 'max:500'],
            'session_id' => ['nullable', 'string', 'max:64'],
            'message_id' => ['nullable', 'integer', 'min:1'],
        ], [
            'category.required' => 'Pilih kategori pengaduan terlebih dahulu.',
            'summary.required' => 'Ringkasan pengaduan wajib diisi.',
            'summary.min' => 'Ringkasan pengaduan minimal 5 karakter.',
            'chronology.required' => 'Kronologi kejadian wajib diisi.',
            'chronology.min' => 'Kronologi kejadian minimal 10 karakter.',
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function resolveSessionUuidFromInput(Request $request, array $validated): string
    {
        if (isset($validated['session_id'])) {
            return trim((string) $validated['session_id']);
        }

        if (! $request->hasSession()) {
            return '';
        }

        return trim((string) $request->session()->get('bhima_consultation_session_uuid', ''));
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{ticket_id: string, payload: array<string, mixed>, session_db_id: ?int, message_db_id: ?int}
     */
    private function persistEscalatedComplaint(array $validated, string $sessionUuid): array
    {
        $sanitizedChronology = $this->assistantService->sanitizeChronology((string) $validated['chronology']);
        $sanitizedSummary = trim(strip_tags((string) $validated['summary']));
        $aiSummary = trim(strip_tags((string) ($validated['ai'] ?? '')));
        $incidentDate = ! empty($validated['incidentDate'])
            ? (string) $validated['incidentDate']
            : now()->toDateString();

        [$sessionDbId, $messageDbId] = $this->resolveConsultationLink($validated, $sessionUuid);
        $assignee = $this->findActiveVerifikator();
        $ticketId = $this->generateTicketKey();
        $now = now();

        $payload = [
            'id' => $ticketId,
            'date' => $now->toDateString(),
            'category' => (string) $validated['category'],
            'reporter' => $this->cleanTextOrDefault($validated['reporter'] ?? null, 'Anonim'),
            'summary' => $sanitizedSummary,
            'status' => 'Baru',
            'priority' => $aiSummary !== '' ? 'Tinggi' : 'Normal',
            'officer' => $assignee?->name,
            'chronology' => DeepSeekProvider::maskPersonalIdentifiers($sanitizedChronology),
            'reported' => $this->cleanTextOrDefault($validated['reported'] ?? null, 'Unit Pelayanan Terkait'),
            'location' => $this->cleanTextOrDefault($validated['location'] ?? null, 'Wilayah Layanan BHIMA'),
            'incidentDate' => $incidentDate,
            'attachments' => [],
            'ai' => $aiSummary !== '' ? $aiSummary : null,
            'references' => $this->extractReferences($validated),
            'consultation_session_id' => $sessionDbId,
            'consultation_message_id' => $messageDbId,
            'notes' => [],
            'history' => [
                [
                    'date' => $now->toIso8601String(),
                    'text' => 'Laporan pengaduan diajukan warga melalui eskalasi Asisten Hukum Virtual BHIMA',
                ],
            ],
        ];

        $insertData = [
            'collection' => 'complaints',
            'record_key' => $ticketId,
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'assigned_to' => $assignee?->id,
            'file_path' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        if (Schema::hasColumn('dashboard_records', 'consultation_session_id')) {
            $insertData['consultation_session_id'] = $sessionDbId;
        }
        if (Schema::hasColumn('dashboard_records', 'consultation_message_id')) {
            $insertData['consultation_message_id'] = $messageDbId;
        }

        DB::table('dashboard_records')->insert($insertData);

        return [
            'ticket_id' => $ticketId,
            'payload' => $payload,
            'session_db_id' => $sessionDbId,
            'message_db_id' => $messageDbId,
        ];
    }

    private function cleanTextOrDefault(mixed $value, string $default): string
    {
        $cleaned = trim(strip_tags((string) ($value ?? '')));

        return $cleaned !== '' ? $cleaned : $default;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return list<string>
     */
    private function extractReferences(array $validated): array
    {
        if (! empty($validated['references']) && is_array($validated['references'])) {
            return $this->sanitizeReferenceItems($validated['references'], " \t\n\r\0\x0B");
        }

        if (empty($validated['references_text'])) {
            return [];
        }

        $lines = preg_split('/\r\n|\r|\n/', (string) $validated['references_text']) ?: [];

        return $this->sanitizeReferenceItems($lines, " \t\n\r\0\x0B-•");
    }

    /**
     * @param  array<int, mixed>  $items
     * @return list<string>
     */
    private function sanitizeReferenceItems(array $items, string $trimMask): array
    {
        $references = [];
        foreach ($items as $item) {
            $cleaned = trim(strip_tags((string) $item), $trimMask);
            if ($cleaned !== '') {
                $references[] = $cleaned;
            }
        }

        return $references;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{0: ?int, 1: ?int}
     */
    private function resolveConsultationLink(array $validated, string $sessionUuid): array
    {
        $sessionDbId = null;
        if ($sessionUuid !== '') {
            $sessionRow = DB::table('consultation_sessions')->where('session_uuid', $sessionUuid)->first();
            $sessionDbId = $sessionRow ? (int) $sessionRow->id : null;
        }

        $messageDbId = null;
        if (! empty($validated['message_id'])) {
            $msgRow = DB::table('consultation_messages')->where('id', (int) $validated['message_id'])->first();
            if ($msgRow) {
                $messageDbId = (int) $msgRow->id;
                $sessionDbId ??= (int) $msgRow->consultation_session_id;
            }
        } elseif ($sessionDbId !== null) {
            $latestAssistantMsg = DB::table('consultation_messages')
                ->where('consultation_session_id', $sessionDbId)
                ->where('sender', 'assistant')
                ->orderByDesc('id')
                ->first();
            $messageDbId = $latestAssistantMsg ? (int) $latestAssistantMsg->id : null;
        }

        return [$sessionDbId, $messageDbId];
    }

    private function findActiveVerifikator(): ?User
    {
        return User::query()
            ->where('role', 'verifikator')
            ->where('is_active', true)
            ->orderBy('id')
            ->first();
    }

    /**
     * Ambil data prefill otomatis dari sesi/pesan konsultasi atau query string.
     *
     * @return array{
     *     reporter: string,
     *     category: string,
     *     summary: string,
     *     chronology: string,
     *     reported: string,
     *     location: string,
     *     incidentDate: string,
     *     ai: string,
     *     references_text: string,
     *     message_id: ?int
     * }
     */
    private function resolvePrefillData(Request $request, string $sessionUuid, int $messageId): array
    {
        $draft = [
            'category' => trim((string) $request->query('category', '')),
            'summary' => trim((string) $request->query('summary', '')),
            'chronology' => trim((string) $request->query('chronology', '')),
            'ai' => trim((string) $request->query('pasal_ringkas', $request->query('ai', ''))),
            'references_text' => trim((string) $request->query('rujukan', $request->query('references_text', ''))),
            'message_id' => $messageId > 0 ? $messageId : null,
        ];

        $assistantRow = $this->findPrefillAssistantMessage($sessionUuid, $messageId);
        if ($assistantRow !== null) {
            $draft = $this->hydratePrefillFromAssistant($draft, $assistantRow);
        }

        $category = in_array($draft['category'], self::CATEGORIES, true)
            ? $draft['category']
            : self::CATEGORIES[0];

        return [
            'reporter' => 'Anonim',
            'category' => $category,
            'summary' => $this->summarizeChronology($draft['summary'], $draft['chronology']),
            'chronology' => $draft['chronology'],
            'reported' => 'Unit Pelayanan Terkait',
            'location' => '',
            'incidentDate' => now()->toDateString(),
            'ai' => $draft['ai'],
            'references_text' => $draft['references_text'],
            'message_id' => $draft['message_id'],
        ];
    }

    private function findPrefillAssistantMessage(string $sessionUuid, int $messageId): ?object
    {
        if ($messageId > 0) {
            return DB::table('consultation_messages')
                ->where('id', $messageId)
                ->where('sender', 'assistant')
                ->first();
        }

        $sessionRow = $sessionUuid === ''
            ? null
            : DB::table('consultation_sessions')->where('session_uuid', $sessionUuid)->first();

        return $sessionRow
            ? DB::table('consultation_messages')
                ->where('consultation_session_id', $sessionRow->id)
                ->where('sender', 'assistant')
                ->orderByDesc('id')
                ->first()
            : null;
    }

    /**
     * @param  array{category: string, summary: string, chronology: string, ai: string, references_text: string, message_id: ?int}  $draft
     * @return array{category: string, summary: string, chronology: string, ai: string, references_text: string, message_id: ?int}
     */
    private function hydratePrefillFromAssistant(array $draft, object $assistantRow): array
    {
        $draft['message_id'] = (int) $assistantRow->id;
        if ($draft['chronology'] === '') {
            $draft['chronology'] = $this->findPrecedingUserChronology($assistantRow);
        }

        $analysis = $this->decodeJsonArray($assistantRow->legal_analysis ?? null);
        $citations = $this->decodeJsonArray($assistantRow->citations ?? null);

        if ($draft['category'] === '') {
            $draft['category'] = $this->extractValidCitationTopic($citations);
        }

        if ($draft['ai'] === '' && $analysis !== []) {
            $draft['ai'] = $this->formatPrefillAiSummary($analysis);
        }

        if ($draft['references_text'] === '') {
            $draft['references_text'] = $this->formatPrefillReferences($analysis, $citations);
        }

        return $draft;
    }

    private function findPrecedingUserChronology(object $assistantRow): string
    {
        $userRow = DB::table('consultation_messages')
            ->where('consultation_session_id', $assistantRow->consultation_session_id)
            ->where('sender', 'user')
            ->where('id', '<=', $assistantRow->id)
            ->orderByDesc('id')
            ->first();

        return $userRow ? trim((string) $userRow->content) : '';
    }

    /**
     * @return array<mixed>
     */
    private function decodeJsonArray(mixed $json): array
    {
        if (! is_string($json) || $json === '') {
            return [];
        }

        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param  array<int, mixed>  $citations
     */
    private function extractValidCitationTopic(array $citations): string
    {
        $candidateTopic = (string) ($citations[0]['topic'] ?? '');

        return in_array($candidateTopic, self::CATEGORIES, true) ? $candidateTopic : '';
    }

    /**
     * @param  array<string, mixed>  $analysis
     */
    private function formatPrefillAiSummary(array $analysis): string
    {
        $aiLines = [];
        foreach (($analysis['pasal_relevan'] ?? []) as $p) {
            $aiLines[] = sprintf(
                '- %s (%s): %s',
                $p['pasal'] ?? '',
                $p['dokumen'] ?? '',
                $p['penjelasan_awam'] ?? ''
            );
        }
        foreach (($analysis['ancaman_sanksi'] ?? []) as $s) {
            $aiLines[] = sprintf(
                '- Estimasi Ancaman Sanksi %s [%s]: %s',
                $s['pasal'] ?? '',
                strtoupper((string) ($s['jenis'] ?? 'lainnya')),
                $s['bunyi_sanksi_ringkas'] ?? ''
            );
        }

        return implode("\n", $aiLines);
    }

    /**
     * @param  array<string, mixed>  $analysis
     * @param  array<int, mixed>  $citations
     */
    private function formatPrefillReferences(array $analysis, array $citations): string
    {
        if (! empty($analysis['rujukan'])) {
            $refLines = [];
            foreach ($analysis['rujukan'] as $r) {
                $refLines[] = sprintf(
                    '%s (%s) — %s',
                    $r['dokumen'] ?? '',
                    $r['nomor_tahun'] ?? '',
                    $r['tautan'] ?? ''
                );
            }

            return implode("\n", $refLines);
        }

        if (empty($citations)) {
            return '';
        }

        $refLines = [];
        foreach ($citations as $c) {
            $refLines[] = sprintf(
                '%s (%s Tahun %s) - %s — %s',
                $c['document_name'] ?? '',
                $c['document_number'] ?? '',
                $c['document_year'] ?? '',
                $c['article_label'] ?? '',
                $c['source_url'] ?? ''
            );
        }

        return implode("\n", array_unique($refLines));
    }

    private function summarizeChronology(string $summary, string $chronology): string
    {
        if ($summary !== '' || $chronology === '') {
            return $summary;
        }

        return mb_strlen($chronology) > 110
            ? mb_substr($chronology, 0, 107).'...'
            : $chronology;
    }

    private function generateTicketKey(): string
    {
        $year = now()->format('Y');
        $count = DB::table('dashboard_records')
            ->where('collection', 'complaints')
            ->count();

        for ($offset = 1; $offset <= 500; $offset++) {
            $candidate = sprintf('BHM-%s-%04d', $year, $count + $offset);
            $exists = DB::table('dashboard_records')
                ->where('collection', 'complaints')
                ->where('record_key', $candidate)
                ->exists();
            if (! $exists) {
                return $candidate;
            }
        }

        return 'BHM-'.$year.'-'.strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    }
}
