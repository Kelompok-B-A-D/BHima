@extends('services.layout')
@section('title', $announcement ? 'Edit Pengumuman Resmi' : 'Tambah Pengumuman Resmi')
@section('breadcrumb', $announcement ? 'Edit pengumuman' : 'Tambah pengumuman')
@section('public_link', route('consultation.home'))
@section('public_link_label', 'Beranda publik')

@push('styles')
<style>
.notice.success{background:#edf7f1;color:#276348;border-color:#c9e6d5}
.badge.neutral{background:#f1f4f8;color:#526174}
.ann-help{display:block;font-size:11px;color:var(--muted);margin-top:5px;font-weight:400;line-height:1.5}
.ann-field-error{display:block;font-size:11px;color:#af4545;margin-top:5px;font-weight:550}
.ann-back-link{display:inline-flex;align-items:center;gap:6px;margin-bottom:14px;font-size:12px;font-weight:550}
.ann-meta-banner{display:flex;flex-wrap:wrap;gap:14px;align-items:center;justify-content:space-between}
.ann-meta-banner code{background:#e8eef6;color:#21466d;padding:2px 7px;border-radius:5px;font-size:11px}
.ann-remove-check{display:flex;gap:8px;align-items:flex-start;margin-top:10px;font-size:12px;font-weight:400;color:#8e3b3b}
.ann-remove-check input{width:16px;min-height:16px;margin:2px 0 0;flex-shrink:0}
.ann-consequence{margin:0;padding:11px 14px;border-radius:8px;background:#f5f8fc;border:1px solid #dce6f2;font-size:12px;color:#3d536e;line-height:1.55}
.ann-fieldset{display:grid;gap:18px;border:0;margin:0;padding:0}
</style>
@endpush

@section('content')
@php($isEdit = $announcement !== null)
@php($selectedStatus = old('status', $announcement?->status ?? 'draft'))
@php($statusOptions = $isEdit ? array_intersect_key($statuses, array_flip($allowedTransitions)) : $statuses)
@php($statusBadgeClass = match($announcement?->status) {
    'published' => 'success',
    'scheduled' => 'info',
    'archived' => 'neutral',
    default => 'warning',
})

<a class="ann-back-link" href="{{ route('admin.announcements.index') }}">← Kembali ke daftar pengumuman</a>

<div class="page-heading">
    <div>
        <p class="eyebrow">LAYANAN PUBLIK · PENGUMUMAN RESMI</p>
        <h1>{{ $isEdit ? 'Edit pengumuman resmi' : 'Tambah pengumuman resmi' }}</h1>
        <p>Lengkapi informasi pengumuman resmi BHIMA. Kolom bertanda * wajib diisi sesuai status publikasi yang dipilih.</p>
    </div>
</div>

@if($isEdit)
    <div class="notice ann-meta-banner">
        <div>
            Status tersimpan: <span class="badge {{ $statusBadgeClass }}"><span aria-hidden="true">●</span> {{ $announcement->statusLabel() }}</span>
            @if($announcement->isExpired())
                <span class="badge danger">Kedaluwarsa</span>
            @elseif($announcement->status === 'scheduled' && $announcement->isPubliclyVisible())
                <span class="badge success">Sudah tayang otomatis</span>
            @endif
        </div>
        <div>
            Slug URL (tetap stabil): <code>{{ $announcement->slug }}</code>
        </div>
    </div>
@endif

<form
    class="panel service-form"
    method="post"
    enctype="multipart/form-data"
    action="{{ $isEdit ? route('admin.announcements.update', $announcement) : route('admin.announcements.store') }}"
    data-pending
    id="announcement-form"
>
    @csrf
    @if($isEdit)
        @method('PUT')
    @endif

    <div class="form-grid">
        <label for="ann-title">Judul pengumuman *
            <input
                id="ann-title"
                type="text"
                name="title"
                maxlength="200"
                required
                value="{{ old('title', $announcement?->title ?? '') }}"
                placeholder="Contoh: Jadwal Pelayanan Akhir Tahun 2026"
                @error('title') aria-invalid="true" aria-describedby="err-title" @enderror
            >
            @error('title')<span id="err-title" class="ann-field-error">{{ $message }}</span>@enderror
        </label>

        <label for="ann-reference">Nomor referensi / surat <span id="ann-reference-req">*</span>
            <input
                id="ann-reference"
                type="text"
                name="reference_number"
                maxlength="100"
                value="{{ old('reference_number', $announcement?->reference_number ?? '') }}"
                placeholder="Contoh: 001/BHIMA/XII/2026"
                @error('reference_number') aria-invalid="true" aria-describedby="err-reference" @enderror
            >
            <span class="ann-help">Opsional untuk Draf &amp; Diarsipkan; wajib untuk Dijadwalkan &amp; Terbit.</span>
            @error('reference_number')<span id="err-reference" class="ann-field-error">{{ $message }}</span>@enderror
        </label>
    </div>

    <div class="form-grid">
        <label for="ann-category">Kategori resmi *
            <select
                id="ann-category"
                name="category"
                required
                @error('category') aria-invalid="true" aria-describedby="err-category" @enderror
            >
                <option value="">Pilih kategori</option>
                @foreach($categories as $category)
                    <option value="{{ $category }}" @selected(old('category', $announcement?->category ?? '') === $category)>{{ $category }}</option>
                @endforeach
            </select>
            @error('category')<span id="err-category" class="ann-field-error">{{ $message }}</span>@enderror
        </label>

        <label for="ann-issuer">Instansi / unit penerbit *
            <input
                id="ann-issuer"
                type="text"
                name="issuer"
                maxlength="160"
                required
                value="{{ old('issuer', $announcement?->issuer ?? '') }}"
                placeholder="Contoh: Sekretariat BHIMA"
                @error('issuer') aria-invalid="true" aria-describedby="err-issuer" @enderror
            >
            @error('issuer')<span id="err-issuer" class="ann-field-error">{{ $message }}</span>@enderror
        </label>
    </div>

    <label for="ann-summary">Ringkasan singkat *
        <textarea
            id="ann-summary"
            name="summary"
            rows="3"
            maxlength="400"
            required
            placeholder="Ringkasan maksimal 400 karakter yang tampil pada daftar pengumuman."
            @error('summary') aria-invalid="true" aria-describedby="err-summary" @enderror
        >{{ old('summary', $announcement?->summary ?? '') }}</textarea>
        <span class="ann-help">Maksimal 400 karakter.</span>
        @error('summary')<span id="err-summary" class="ann-field-error">{{ $message }}</span>@enderror
    </label>

    <label for="ann-content">Isi pengumuman (teks biasa terformat) *
        <textarea
            id="ann-content"
            name="content"
            rows="10"
            maxlength="50000"
            required
            placeholder="Tuliskan isi lengkap pengumuman resmi. Gunakan baris baru untuk memisahkan paragraf."
            @error('content') aria-invalid="true" aria-describedby="err-content" @enderror
        >{{ old('content', $announcement?->content ?? '') }}</textarea>
        <span class="ann-help">Disimpan sebagai teks biasa (HTML akan di-escape otomatis demi keamanan).</span>
        @error('content')<span id="err-content" class="ann-field-error">{{ $message }}</span>@enderror
    </label>

    <label for="ann-reference-url">Tautan rujukan JDIH / SOP (opsional)
        <input
            id="ann-reference-url"
            type="text"
            name="reference_url"
            maxlength="500"
            value="{{ old('reference_url', $announcement?->reference_url ?? '') }}"
            placeholder="Contoh: /rujukan/JDIH-001 atau https://contoh.go.id/peraturan"
            @error('reference_url') aria-invalid="true" aria-describedby="err-reference-url" @enderror
        >
        <span class="ann-help">Harus berupa URL http/https yang valid atau path internal diawali tanda <code>/</code>.</span>
        @error('reference_url')<span id="err-reference-url" class="ann-field-error">{{ $message }}</span>@enderror
    </label>

    <fieldset class="ann-fieldset">
        <legend class="eyebrow">PUBLIKASI &amp; PENJADWALAN</legend>
        <div class="form-grid">
            <label for="ann-status">Status publikasi *
                <select
                    id="ann-status"
                    name="status"
                    required
                    @error('status') aria-invalid="true" aria-describedby="err-status" @enderror
                >
                    @foreach($statusOptions as $value => $label)
                        <option value="{{ $value }}" @selected($selectedStatus === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @if($isEdit && $announcement->status === 'archived')
                    <span class="ann-help">Pengumuman yang diarsipkan harus dikembalikan ke Draf terlebih dahulu sebelum dijadwalkan atau diterbitkan ulang.</span>
                @endif
                @error('status')<span id="err-status" class="ann-field-error">{{ $message }}</span>@enderror
            </label>

            <div>
                <label class="confirm-check" for="ann-pinned" style="margin-top:22px">
                    <input type="hidden" name="is_pinned" value="0">
                    <input
                        id="ann-pinned"
                        type="checkbox"
                        name="is_pinned"
                        value="1"
                        @checked((bool) old('is_pinned', $announcement?->is_pinned ?? false))
                    >
                    <span><strong>Sematkan di urutan teratas</strong><br>Prioritaskan pengumuman ini di daftar admin dan publik.</span>
                </label>
                @error('is_pinned')<span class="ann-field-error">{{ $message }}</span>@enderror
            </div>
        </div>

        <output id="ann-status-note" class="ann-consequence" style="display:block"></output>

        <div class="form-grid">
            <label for="ann-published-at">Waktu publikasi <span id="ann-published-req">(opsional)</span>
                <input
                    id="ann-published-at"
                    type="datetime-local"
                    name="published_at"
                    value="{{ old('published_at', $announcement?->published_at?->format('Y-m-d\TH:i') ?? '') }}"
                    @error('published_at') aria-invalid="true" aria-describedby="err-published-at" @enderror
                >
                <span class="ann-help">Wajib di masa mendatang untuk status Dijadwalkan. Jika kosong pada status Terbit, akan diisi waktu saat ini.</span>
                @error('published_at')<span id="err-published-at" class="ann-field-error">{{ $message }}</span>@enderror
            </label>

            <label for="ann-expires-at">Waktu berakhir tayang (opsional)
                <input
                    id="ann-expires-at"
                    type="datetime-local"
                    name="expires_at"
                    value="{{ old('expires_at', $announcement?->expires_at?->format('Y-m-d\TH:i') ?? '') }}"
                    @error('expires_at') aria-invalid="true" aria-describedby="err-expires-at" @enderror
                >
                <span class="ann-help">Setelah melewati waktu ini, pengumuman otomatis tidak tampil untuk publik tanpa mengubah status database.</span>
                @error('expires_at')<span id="err-expires-at" class="ann-field-error">{{ $message }}</span>@enderror
            </label>
        </div>
    </fieldset>

    <div>
        <label for="ann-attachment">{{ $isEdit && $announcement->attachment_path ? 'Ganti lampiran PDF' : 'Lampiran PDF' }} (opsional, maksimal 10 MB)
            <input
                id="ann-attachment"
                type="file"
                name="attachment"
                accept=".pdf,application/pdf"
                @error('attachment') aria-invalid="true" aria-describedby="err-attachment" @enderror
            >
            <output class="ann-help" data-file-status style="display:block">
                Tidak memilih file baru.
                @if($isEdit && $announcement->attachment_path)
                    Lampiran saat ini: <strong>{{ $announcement->attachment_name ?: 'lampiran.pdf' }}</strong>.
                    <a href="{{ route('announcements.download', $announcement->slug) }}">Unduh PDF saat ini</a>
                @endif
            </output>
            @error('attachment')<span id="err-attachment" class="ann-field-error">{{ $message }}</span>@enderror
        </label>

        @if($isEdit && $announcement->attachment_path)
            <label class="ann-remove-check" for="ann-remove-attachment">
                <input
                    id="ann-remove-attachment"
                    type="checkbox"
                    name="remove_attachment"
                    value="1"
                    @checked((bool) old('remove_attachment', false))
                >
                <span>Hapus lampiran PDF saat ini ketika perubahan disimpan.</span>
            </label>
        @endif
    </div>

    <div class="form-actions">
        <a href="{{ route('admin.announcements.index') }}">Batal</a>
        <button class="primary" type="submit">{{ $isEdit ? 'Simpan perubahan' : 'Simpan pengumuman' }}</button>
    </div>
    <output data-submit-status class="ann-help" style="display:block"></output>
</form>
@endsection

@push('scripts')
<script>
(() => {
    const statusSelect = document.getElementById('ann-status');
    const refInput = document.getElementById('ann-reference');
    const refReq = document.getElementById('ann-reference-req');
    const pubInput = document.getElementById('ann-published-at');
    const pubReq = document.getElementById('ann-published-req');
    const statusNote = document.getElementById('ann-status-note');

    const notes = {
        draft: 'Status Draf: pengumuman disimpan secara internal dan tidak ditampilkan ke publik.',
        scheduled: 'Status Dijadwalkan: pengumuman wajib memiliki nomor referensi dan waktu publikasi di masa mendatang. Akan tampil otomatis ketika waktu tiba.',
        published: 'Status Terbit: pengumuman wajib memiliki nomor referensi dan akan tampil untuk publik sesuai waktu publikasi serta batas berakhir tayang.',
        archived: 'Status Diarsipkan: pengumuman tidak ditampilkan ke publik. Untuk menerbitkan ulang nanti, kembalikan ke Draf terlebih dahulu.',
    };

    function syncRequirements() {
        if (!statusSelect) return;
        const status = statusSelect.value;
        const needsRef = status === 'scheduled' || status === 'published';
        const needsPub = status === 'scheduled';
        refInput.required = needsRef;
        refReq.textContent = needsRef ? '*' : '(opsional)';
        pubInput.required = needsPub;
        pubReq.textContent = needsPub ? '*' : '(opsional)';
        statusNote.textContent = notes[status] || '';
    }

    statusSelect?.addEventListener('change', syncRequirements);
    syncRequirements();
})();
</script>
@endpush
