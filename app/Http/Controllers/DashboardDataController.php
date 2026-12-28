<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\LegalIngestionService;
use App\Services\LlmQuotaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DashboardDataController extends Controller
{
    private const COLLECTIONS = ['complaints', 'contents', 'documents', 'budgets', 'accounts'];

    private const STATUSES = ['Baru', 'Menunggu Verifikasi', 'Menunggu Kelengkapan', 'Dalam Proses', 'Menunggu Disposisi', 'Selesai', 'Ditolak'];

    public function index(Request $request, LlmQuotaService $quotaService)
    {
        $admin = $request->user()->role === 'admin';
        $result = array_fill_keys([...self::COLLECTIONS, 'searches', 'activities'], []);
        $records = DB::table('dashboard_records')
            ->when($admin, fn ($q) => $q->where('collection', '!=', 'searches'))
            ->when(! $admin, fn ($q) => $q->where('collection', 'complaints')->where('assigned_to', $request->user()->id))
            ->get();
        foreach ($records as $record) {
            $result[$record->collection][] = json_decode($record->payload, true);
        }
        if ($admin) {
            $searchStart = now()->subDays(29)->toDateString();
            $searchEnd = now()->toDateString();
            $result['search_range'] = ['from' => $searchStart, 'through' => $searchEnd];
            $result['searches'] = DB::table('search_topic_daily_aggregates')
                ->whereBetween('search_date', [$searchStart, $searchEnd])
                ->orderBy('search_date')
                ->orderBy('topic')
                ->get()
                ->map(fn ($search) => [
                    'date' => substr((string) $search->search_date, 0, 10),
                    'term' => $search->topic,
                    'count' => (int) $search->count,
                ])
                ->all();
            $result['budgets'] = DB::table('dashboard_budgets')
                ->orderByDesc('year')
                ->orderBy('title')
                ->get()
                ->map(fn ($budget) => [
                    'id' => $budget->record_key,
                    'title' => $budget->title,
                    'year' => (int) $budget->year,
                    'allocation' => (float) $budget->allocation,
                    'realized' => (float) $budget->realized,
                    'updated' => substr($budget->updated_at, 0, 10),
                ])
                ->all();
            $result['accounts'] = User::all()->map(fn ($u) => ['id' => (string) $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role, 'status' => $u->is_active ? 'Aktif' : 'Nonaktif', 'created' => $u->created_at->toDateString()])->all();
            $result['llm_quota'] = $quotaService->status();
        }
        $result['activities'] = DB::table('dashboard_activities')->when(! $admin, fn ($q) => $q->where('user_id', $request->user()->id))->orderByDesc('id')->limit(200)->get()->map(fn ($a) => ['date' => $a->created_at, 'text' => $a->text])->all();

        return response()->json($result);
    }

    public function save(Request $request, string $collection)
    {
        abort_unless(in_array($collection, self::COLLECTIONS, true), 404);
        $admin = $request->user()->role === 'admin';
        abort_unless($admin || $collection === 'complaints', 403);
        if ($collection === 'budgets') {
            return $this->saveBudget($request);
        }
        if ($collection === 'accounts') {
            return $this->saveAccount($request);
        }
        $base = $request->validate(['id' => 'required|string|max:80|regex:/^[A-Za-z0-9_-]+$/']);
        $input = $request->validate($this->saveRules($collection));
        DB::transaction(function () use ($request, $collection, $base, $input, $admin) {
            // A user row lock serializes capacity checks and per-record changes for this internal workspace.
            DB::table('users')->orderBy('id')->lockForUpdate()->get(['id']);
            $record = DB::table('dashboard_records')->where('collection', $collection)->where('record_key', $base['id'])->lockForUpdate()->first();
            $old = $record ? json_decode($record->payload, true) : [];
            $assigned = $record?->assigned_to;
            if ($collection === 'complaints') {
                [$payload, $assigned] = $this->applyComplaintSave($request, $base['id'], $input, $old, $record, $assigned, $admin);
            } else {
                $payload = [...$old, ...collect($input)->except('file')->all(), 'id' => $base['id'], 'updated' => now()->toDateString()];
            }
            $filePath = $record?->file_path;
            if ($collection === 'documents') {
                [$payload, $filePath] = $this->applyDocumentSave($request, $record, $base['id'], $payload, $filePath);
            }
            DB::table('dashboard_records')->updateOrInsert(['collection' => $collection, 'record_key' => $base['id']], ['payload' => json_encode($payload), 'assigned_to' => $assigned, 'file_path' => $filePath, 'updated_at' => now(), 'created_at' => $record?->created_at ?? now()]);
            if ($collection === 'documents') {
                DB::table('knowledge_chunks')->where('document_key', $base['id'])->delete();
            }
            $this->audit($request, 'Memperbarui '.$collection.' '.$base['id']);
        });

        return response()->json(['message' => 'Perubahan tersimpan.']);
    }

    private function saveBudget(Request $request)
    {
        $base = $request->validate(['id' => 'required|string|max:80|regex:/^[A-Za-z0-9_-]+$/']);
        $input = $request->validate([
            'title' => 'required|string|max:200',
            'year' => 'required|integer|min:1900|max:2100',
            'allocation' => 'required|integer|min:0|max:999999999999',
            'realized' => 'required|integer|min:0|max:999999999999|lte:allocation',
        ]);
        $input['title'] = trim($input['title']);
        $titleKey = hash('sha256', $this->normalizedBudgetTitle($input['title']));

        DB::transaction(function () use ($request, $base, $input, $titleKey) {
            $record = DB::table('dashboard_budgets')
                ->where('record_key', $base['id'])
                ->lockForUpdate()
                ->first();
            $duplicate = DB::table('dashboard_budgets')
                ->where('year', $input['year'])
                ->where('title_key', $titleKey)
                ->where('record_key', '!=', $base['id'])
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'title' => 'Bidang kegiatan sudah memiliki anggaran untuk tahun tersebut.',
                ]);
            }

            $values = [
                'title' => $input['title'],
                'title_key' => $titleKey,
                'year' => $input['year'],
                'allocation' => $input['allocation'],
                'realized' => $input['realized'],
                'updated_at' => now(),
            ];

            if ($record) {
                DB::table('dashboard_budgets')->where('record_key', $base['id'])->update($values);
            } else {
                DB::table('dashboard_budgets')->insert([
                    ...$values,
                    'record_key' => $base['id'],
                    'created_at' => now(),
                ]);
            }

            $this->audit($request, 'Memperbarui budgets '.$base['id']);
        });

        return response()->json(['message' => 'Perubahan tersimpan.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function saveRules(string $collection): array
    {
        return match ($collection) {
            'contents' => ['title' => 'required|string|max:200', 'category' => 'required|in:SOP,Panduan,Pengumuman,Informasi', 'body' => 'required|string|max:50000', 'status' => 'required|in:Draf,Terbit'],
            'documents' => ['title' => 'required|string|max:200', 'number' => 'required|string|max:100', 'year' => 'required|integer|min:1900|max:2100', 'category' => 'required|string|max:100', 'summary' => 'required|string|max:10000', 'file' => 'nullable|file|mimes:pdf|mimetypes:application/pdf|max:10240'],
            'complaints' => [
                'action' => 'required|in:verify,complete,reject,dispatch,status,note,assign',
                'note' => 'required|string|min:5|max:5000',
                'status' => ['nullable', Rule::in(self::STATUSES)],
                'agency' => 'required_if:action,dispatch|nullable|string|max:200',
                'assigned_to' => 'required_if:action,assign|nullable|integer|exists:users,id',
                'requested_documents' => 'required_if:action,complete|nullable|string|max:2000',
                'follow_up_summary' => 'nullable|string|max:5000',
                'follow_up_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            ],
        };
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $old
     * @return array{0: array<string, mixed>, 1: mixed}
     */
    private function applyComplaintSave(Request $request, string $recordKey, array $input, array $old, ?object $record, mixed $assigned, bool $admin): array
    {
        abort_unless($record && ($admin || $assigned === $request->user()->id), 403);
        $action = $input['action'];
        if ($action === 'assign') {
            abort_unless($admin, 403);
            $assignee = User::findOrFail($input['assigned_to']);
            abort_unless($assignee->is_active && $assignee->role === 'verifikator', 422);
            $assigned = $assignee->id;
            $old['officer'] = $assignee->name;
        } else {
            $old = $this->applyComplaintStatusChange($request, $recordKey, $action, $input, $old);
        }
        $old['notes'][] = ['date' => now()->toIso8601String(), 'text' => $input['note'], 'by' => $request->user()->name];
        $old['history'][] = ['date' => now()->toIso8601String(), 'text' => $input['action'].' · '.$old['status']];

        return [$old, $assigned];
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $old
     * @return array<string, mixed>
     */
    private function applyComplaintStatusChange(Request $request, string $recordKey, string $action, array $input, array $old): array
    {
        $status = match ($action) {
            'verify' => 'Menunggu Disposisi', 'complete' => 'Menunggu Kelengkapan', 'reject' => 'Ditolak', 'dispatch' => 'Dalam Proses', 'status' => $input['status'] ?? null, default => $old['status'],
        };
        if ($action === 'status' && ! in_array($status, ['Dalam Proses', 'Selesai'], true)) {
            throw ValidationException::withMessages(['status' => 'Pilih status tindak lanjut yang tersedia.']);
        }
        $allowed = match ($action) {
            'verify', 'complete', 'reject' => ['Baru', 'Menunggu Verifikasi', 'Menunggu Kelengkapan'],
            'dispatch' => ['Menunggu Disposisi'],
            'status' => ['Dalam Proses'],
            default => self::STATUSES,
        };
        if (! in_array($old['status'], $allowed, true)) {
            throw ValidationException::withMessages(['action' => 'Tindakan tidak sesuai tahapan laporan. Muat ulang data.']);
        }
        $old = $this->applyComplaintActionFields($request, $recordKey, $action, $status, $input, $old);
        $old['status'] = $status;

        return $old;
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $old
     * @return array<string, mixed>
     */
    private function applyComplaintActionFields(Request $request, string $recordKey, string $action, mixed $status, array $input, array $old): array
    {
        return match ($action) {
            'complete' => $this->applyCompletenessRequest($request, $input, $old),
            'reject' => $this->applyRejectionReason($input, $old),
            'dispatch' => $this->applyDispatchAction($request, $input, $old),
            'status' => $this->applyFollowUpAction($request, $recordKey, $status, $input, $old),
            default => $old,
        };
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $old
     * @return array<string, mixed>
     */
    private function applyRejectionReason(array $input, array $old): array
    {
        $old['rejection_reason'] = $input['note'];

        return $old;
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $old
     * @return array<string, mixed>
     */
    private function applyCompletenessRequest(Request $request, array $input, array $old): array
    {
        $documents = collect(preg_split('/\r\n|\r|\n/', (string) ($input['requested_documents'] ?? '')) ?: [])
            ->map(fn ($line) => trim(strip_tags($line)))
            ->filter(fn ($line) => $line !== '')
            ->values()
            ->all();
        if ($documents === []) {
            throw ValidationException::withMessages([
                'requested_documents' => 'Sebutkan minimal satu dokumen kelengkapan yang diminta.',
            ]);
        }
        $old['completeness_request'] = [
            'note' => $input['note'],
            'documents' => $documents,
            'requested_at' => now()->toIso8601String(),
            'requested_by' => $request->user()->name,
            'fulfilled_at' => null,
        ];

        return $old;
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $old
     * @return array<string, mixed>
     */
    private function applyDispatchAction(Request $request, array $input, array $old): array
    {
        $old['agency'] = $input['agency'];
        $old['dispositions'] = is_array($old['dispositions'] ?? null) ? $old['dispositions'] : [];
        $old['dispositions'][] = [
            'agency' => $input['agency'],
            'date' => now()->toIso8601String(),
            'note' => $input['note'],
            'by' => $request->user()->name,
        ];

        return $old;
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $old
     * @return array<string, mixed>
     */
    private function applyFollowUpAction(Request $request, string $recordKey, mixed $status, array $input, array $old): array
    {
        $summary = trim((string) ($input['follow_up_summary'] ?? ''));
        $existingSummary = trim((string) ($old['follow_up']['summary'] ?? ''));
        if ($status === 'Selesai' && $summary === '' && $existingSummary === '') {
            throw ValidationException::withMessages([
                'follow_up_summary' => 'Ringkasan hasil tindak lanjut wajib diisi sebelum menandai selesai.',
            ]);
        }
        if ($summary === '' && ! $request->hasFile('follow_up_file')) {
            return $old;
        }

        $followUp = is_array($old['follow_up'] ?? null) ? $old['follow_up'] : [];
        if ($summary !== '') {
            $followUp['summary'] = $summary;
        }
        if ($request->hasFile('follow_up_file')) {
            $file = $request->file('follow_up_file');
            $followUp['attachment'] = [
                'name' => $file->getClientOriginalName(),
                'path' => $file->store('complaints/'.$recordKey.'/tindak-lanjut', 'local'),
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
            ];
        }
        $followUp['updated_at'] = now()->toIso8601String();
        $followUp['by'] = $request->user()->name;
        $old['follow_up'] = $followUp;

        return $old;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{0: array<string, mixed>, 1: ?string}
     */
    private function applyDocumentSave(Request $request, ?object $record, string $id, array $payload, ?string $filePath): array
    {
        if (! $record && DB::table('dashboard_records')->where('collection', 'documents')->count() >= 100) {
            throw ValidationException::withMessages(['file' => 'Kapasitas maksimal 100 dokumen.']);
        }
        if (! $record && ! $request->hasFile('file')) {
            throw ValidationException::withMessages(['file' => 'Dokumen PDF wajib diunggah.']);
        }
        if ($request->hasFile('file')) {
            $filePath = $request->file('file')->store('jdih', 'local');
            $payload['filename'] = $request->file('file')->getClientOriginalName();
        }
        // Metadata or file changes must not leave an older indexed version publicly retrievable.
        $payload['status'] = 'Menunggu';
        $payload['extraction'] = 'Menunggu';

        return [$payload, $filePath];
    }

    private function saveAccount(Request $request)
    {
        $input = $request->validate(['id' => 'required|string|max:80', 'name' => 'required|string|max:255', 'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore(ctype_digit((string) $request->input('id')) ? (int) $request->input('id') : null)], 'role' => 'required|in:admin,verifikator', 'status' => 'required|in:Aktif,Nonaktif', 'password' => 'nullable|string|min:12|max:255']);
        DB::transaction(function () use ($request, $input) {
            DB::table('users')->orderBy('id')->lockForUpdate()->get(['id']);
            $user = ctype_digit($input['id']) ? User::findOrFail($input['id']) : new User;
            if ($user->id === $request->user()->id && ($input['role'] !== 'admin' || $input['status'] !== 'Aktif')) {
                throw ValidationException::withMessages(['status' => 'Anda tidak dapat mencabut akses administrator sendiri.']);
            }
            if (! $user->exists && empty($input['password'])) {
                throw ValidationException::withMessages(['password' => 'Kata sandi diperlukan untuk akun baru.']);
            }
            $user->name = $input['name'];
            $user->email = $input['email'];
            $user->role = $input['role'];
            $user->is_active = $input['status'] === 'Aktif';
            if (! empty($input['password'])) {
                $user->password = Hash::make($input['password']);
            }
            $user->save();
            $this->audit($request, 'Memperbarui akun '.$user->id);
        });

        return response()->json(['message' => 'Akun tersimpan.']);
    }

    public function destroy(Request $request, string $collection, string $key)
    {
        abort_unless($request->user()->role === 'admin', 403);
        abort_unless(in_array($collection, ['contents', 'documents', 'budgets'], true), 403);
        if ($collection === 'contents') {
            app(ServiceContentController::class)->destroy($request, $key);

            return response()->json(['message' => 'Data dihapus.']);
        }
        DB::transaction(function () use ($request, $collection, $key) {
            if ($collection === 'documents') {
                DB::table('knowledge_chunks')->where('document_key', $key)->delete();
            }
            $deleted = $collection === 'budgets'
                ? DB::table('dashboard_budgets')->where('record_key', $key)->delete()
                : DB::table('dashboard_records')->where('collection', $collection)->where('record_key', $key)->delete();
            abort_unless($deleted, 404);
            $this->audit($request, 'Menghapus '.$collection.' '.$key);
        });

        return response()->json(['message' => 'Data dihapus.']);
    }

    public function download(Request $request, string $key)
    {
        abort_unless($request->user()->role === 'admin', 403);
        $record = DB::table('dashboard_records')->where('collection', 'documents')->where('record_key', $key)->first();
        abort_unless($record && $record->file_path && Storage::disk('local')->exists($record->file_path), 404);

        return Storage::disk('local')->download($record->file_path, basename(json_decode($record->payload, true)['filename']));
    }

    public function complaintAttachment(Request $request, string $key, int $index)
    {
        $payload = $this->authorizedComplaintPayload($request, $key);
        $attachment = $payload['attachments'][$index] ?? null;

        return $this->downloadComplaintFile($key, is_array($attachment) ? $attachment : null);
    }

    public function complaintFollowUp(Request $request, string $key)
    {
        $payload = $this->authorizedComplaintPayload($request, $key);
        $attachment = $payload['follow_up']['attachment'] ?? null;

        return $this->downloadComplaintFile($key, is_array($attachment) ? $attachment : null);
    }

    private function authorizedComplaintPayload(Request $request, string $key): array
    {
        $record = DB::table('dashboard_records')
            ->where('collection', 'complaints')
            ->where('record_key', $key)
            ->first();
        abort_unless($record, 404);
        abort_unless(
            $request->user()->role === 'admin'
            || ($record->assigned_to !== null && (int) $record->assigned_to === (int) $request->user()->id),
            403
        );

        return json_decode($record->payload, true) ?: [];
    }

    private function downloadComplaintFile(string $key, ?array $attachment)
    {
        $path = is_string($attachment['path'] ?? null) ? $attachment['path'] : '';
        $prefix = "complaints/{$key}/";
        abort_unless(
            $path !== ''
            && str_starts_with($path, $prefix)
            && ! str_contains($path, '..')
            && ! str_contains($path, '\\')
            && Storage::disk('local')->exists($path),
            404
        );

        $name = basename((string) ($attachment['name'] ?? 'lampiran'));

        return Storage::disk('local')->download($path, $name !== '' ? $name : 'lampiran');
    }

    public function processDocument(Request $request, string $key, LegalIngestionService $ingestionService)
    {
        abort_unless($request->user()->role === 'admin', 403);
        abort_unless(preg_match('/^[A-Za-z0-9_-]{1,80}$/', $key), 404);

        $result = $ingestionService->processDocument($key);
        abort_if($result['status'] === 'not_found', 404);

        if ($result['status'] === 'failed') {
            return response()->json(['message' => $result['message']], 422);
        }

        $this->audit($request, 'Memproses dan mengindeks ulang dokumen '.$result['document_key']);

        return response()->json($result);
    }

    private function audit(Request $request, string $text): void
    {
        DB::table('dashboard_activities')->insert(['user_id' => $request->user()->id, 'text' => $text, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function normalizedBudgetTitle(string $title): string
    {
        return Str::lower(preg_replace('/\s+/', ' ', trim($title)) ?? '');
    }
}
