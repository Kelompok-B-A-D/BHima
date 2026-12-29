<?php

namespace App\Http\Controllers;

use App\Services\ComplaintService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Services\ComplaintEvaluationService;
use App\Services\ComplaintTrackingService;

class ComplaintController extends Controller
{
    private const CATEGORIES = [
        'Pungutan Liar',
        'Dugaan Pungutan Liar',
        'Pelayanan Lambat',
        'Prosedur Tidak Jelas',
        'Administrasi Kependudukan',
        'Pelayanan Kesehatan',
        'Infrastruktur',
        'Ketenagakerjaan',
        'Pertanahan',
        'Maladministrasi Lainnya',
    ];

    public function __construct(
        private readonly ComplaintService $complaints,
        private readonly ComplaintTrackingService $tracking,
        private readonly ComplaintEvaluationService $evaluation,
    ) {
    }

    public function create(Request $request)
    {
        $uuid = $this->resolveConsultationUuid($request);
        $messageId = $request->filled('message_id') ? (int) $request->query('message_id') : null;

        $prefill = $this->complaints->prescreeningFor($uuid ?: null, $messageId);
        if (! $prefill && $request->filled('chronology')) {
            $prefill = [
                'session_uuid' => $uuid,
                'message_id' => $messageId,
                'chronology' => trim((string) $request->query('chronology')),
                'answer' => trim((string) $request->query('pasal_ringkas', '')),
                'citations' => [],
                'legal_analysis' => null,
            ];
        }

        return view('complaint.create', [
            'prefill' => $prefill,
            'categories' => self::CATEGORIES,
        ]);
    }

    private function resolveConsultationUuid(Request $request): string
    {
        $queryUuid = $request->query('session') ?: $request->query('session_id');
        if ($queryUuid) {
            return (string) $queryUuid;
        }

        if (! $request->hasSession()) {
            return '';
        }

        return (string) $request->session()->get('bhima_consultation_session_uuid', '');
    }

    public function store(Request $request)
    {
        // Dukung pengiriman JSON / skema eskalasi PBI 2 maupun pengiriman form langsung dari halaman pengaduan
        if ($request->expectsJson() || ($request->filled('chronology') && ! $request->filled('uraian'))) {
            return app(PublicComplaintController::class)->store($request);
        }

        $data = $request->validate([
            'kategori' => ['required', Rule::in(self::CATEGORIES)],
            'instansi_terlapor' => 'required|string|max:200',
            'tanggal_kejadian' => 'required|date|before_or_equal:today',
            'lokasi' => 'required|string|max:200',
            'uraian' => 'required|string|min:20|max:2000',
            'is_anonim' => 'nullable|boolean',
            'nama_pelapor' => 'required_unless:is_anonim,1|nullable|string|max:120',
            'kontak' => 'nullable|string|max:120',
            'session_uuid' => ['nullable', 'regex:/^[A-Za-z0-9_-]{12,64}$/'],
            'persetujuan' => 'accepted',
            'lampiran' => 'nullable|array|max:5',
            'lampiran.*' => 'file|mimes:pdf,jpg,jpeg,png|max:10240',
        ], [
            'kategori.required' => 'Pilih kategori pengaduan.',
            'uraian.min' => 'Uraian minimal 20 karakter agar dapat ditelaah petugas.',
            'nama_pelapor.required_unless' => 'Isi nama pelapor atau pilih kirim sebagai anonim.',
            'persetujuan.accepted' => 'Centang pernyataan kebenaran informasi.',
            'lampiran.*.mimes' => 'Lampiran harus berformat PDF, JPG, atau PNG.',
            'lampiran.*.max' => 'Setiap lampiran maksimal 10 MB.',
        ]);

        $ticket = $this->complaints->create($data, $request->file('lampiran', []));

        return redirect()->route('complaint.create')->with([
            'ticket' => $ticket,
            'submitted_at' => now('Asia/Jakarta')->locale('id')->translatedFormat('d M Y • H:i').' WIB',
        ]);
    }

    public function trackForm(Request $request)
    {
        $ticketParam = strtoupper(trim((string) $request->query('tiket', '')));
        if ($ticketParam !== '' && preg_match('/^BHM-(\d{4}-\d{4,}|[A-Z0-9]{10})$/', $ticketParam)) {
            return view('complaint.track', [
                'autoSearched' => true,
                'autoTicket' => $ticketParam,
                'autoResult' => $this->tracking->trackByTicket($ticketParam),
            ]);
        }

        return view('complaint.track');
    }

    public function track(Request $request)
    {
        $request->merge(['tiket' => strtoupper(trim((string) $request->input('tiket')))]);
        $data = $request->validate(
            ['tiket' => ['required', 'regex:/^BHM-(\d{4}-\d{4,}|[A-Z0-9]{10})$/']],
            ['tiket.regex' => 'Format nomor tiket tidak valid.']
        );

        return back()->withInput()->with([
            'searched' => true,
            'result' => $this->tracking->trackByTicket($data['tiket']),
        ]);
    }

    public function evaluate(Request $request)
    {
        $data = $request->validate([
            'tiket' => ['required', 'regex:/^BHM-(\d{4}-\d{4,}|[A-Z0-9]{10})$/'],
            'rating' => 'required|integer|between:1,5',
            'masukan' => 'nullable|string|max:1000',
        ], [
            'rating.required' => 'Pilih penilaian bintang 1 sampai 5.',
            'rating.between' => 'Penilaian harus antara 1 sampai 5.',
        ]);

        $outcome = $this->evaluation->evaluate($data['tiket'], (int) $data['rating'], $data['masukan'] ?? null);

        $message = match ($outcome) {
            'ok' => 'Terima kasih, penilaian Anda sudah tersimpan.',
            'already' => 'Penilaian untuk tiket ini sudah pernah dikirim.',
            'not_done' => 'Evaluasi baru dapat diisi setelah laporan selesai.',
            default => 'Tiket tidak ditemukan.',
        };

        return redirect()->route('complaint.track')
            ->withInput(['tiket' => $data['tiket']])
            ->with([
                'searched' => true,
                'result' => $this->tracking->trackByTicket($data['tiket']),
                'eval_message' => $message,
                'eval_ok' => $outcome === 'ok',
            ]);
    }

    public function submitCompleteness(Request $request, string $tiket)
    {
        $data = $request->validate([
            'catatan' => 'required|string|min:5|max:2000',
            'lampiran' => 'required|array|min:1|max:5',
            'lampiran.*' => 'file|mimes:pdf,jpg,jpeg,png|max:10240',
        ], [
            'catatan.required' => 'Catatan kelengkapan wajib diisi.',
            'catatan.min' => 'Catatan kelengkapan minimal 5 karakter.',
            'lampiran.required' => 'Unggah minimal satu berkas kelengkapan.',
            'lampiran.max' => 'Maksimal 5 berkas untuk sekali pengiriman.',
            'lampiran.*.mimes' => 'Berkas harus berformat PDF, JPG, atau PNG.',
            'lampiran.*.max' => 'Setiap berkas maksimal 10 MB.',
        ]);

        $note = trim(strip_tags($data['catatan']));
        if (mb_strlen($note) < 5) {
            throw ValidationException::withMessages([
                'catatan' => 'Catatan kelengkapan minimal 5 karakter.',
            ]);
        }

        $this->complaints->submitCompleteness($tiket, $note, $request->file('lampiran', []));

        return redirect()
            ->route('complaint.track', ['tiket' => $tiket])
            ->with('completeness_submitted', 'Kelengkapan berkas berhasil dikirim. Laporan Anda kembali masuk tahap pemeriksaan verifikator.');
    }

    // Ambil UUID sesi konsultasi dari URL, kalau tidak ada pakai yang tersimpan di session.
    private function resolveSessionUuid(Request $request): string
    {
        $fromQuery = $request->query('session') ?: $request->query('session_id');
        if ($fromQuery) {
            return (string) $fromQuery;
        }

        if (! $request->hasSession()) {
            return '';
        }

        return (string) $request->session()->get('bhima_consultation_session_uuid', '');
    }
}
