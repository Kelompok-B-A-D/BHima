@extends('services.layout')
@section('title', $showTrashed ? 'Pengumuman Terhapus' : 'Kelola Pengumuman Resmi')
@section('breadcrumb', 'Pengumuman resmi')
@section('public_link', route('consultation.home'))
@section('public_link_label', 'Beranda publik')

@push('styles')
<style>
.notice.success{background:#edf7f1;color:#276348;border-color:#c9e6d5}
.badge.neutral{background:#f1f4f8;color:#526174}
.badge.pinned{background:#e9eff9;color:#1f4f8a}
.ann-badge-row{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-top:4px}
.ann-meta{display:block;color:var(--muted);font-size:10px;line-height:1.5;margin-top:3px}
.ann-title-cell{min-width:220px;max-width:340px;white-space:normal}
.ann-status-cell{min-width:170px;white-space:normal}
.ann-actions-wrap{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.ann-dialog-note{background:#f5f8fc;border:1px solid #dce6f2;border-radius:8px;padding:12px;font-size:12px;line-height:1.6;color:#3d536e;margin:0}
.ann-dialog-warning{background:#fff8eb;border:1px solid #f2ddb1;border-radius:8px;padding:12px;font-size:12px;line-height:1.6;color:#7a5611;margin:0}
.ann-tabs{margin-bottom:18px}
.ann-tabs a{display:inline-block;padding:12px 14px;font-size:12px;font-weight:550;color:#6c7b90;border-bottom:2px solid transparent;white-space:nowrap}
.ann-tabs a.active{color:#1f4f8a;border-bottom-color:#1f4f8a;font-weight:650}
.ann-help{display:block;font-size:11px;color:var(--muted);margin-top:4px;font-weight:400;line-height:1.5}
.ann-result-bar{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:14px;font-size:12px;color:#516278}
.ann-file-link{display:inline-flex;align-items:center;gap:4px;font-size:10px;margin-top:4px;font-weight:550}
.ann-sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
</style>
@endpush

@section('content')
<div class="page-heading">
    <div>
        <p class="eyebrow">LAYANAN PUBLIK · PENGUMUMAN RESMI</p>
        <h1>{{ $showTrashed ? 'Pengumuman terhapus' : 'Kelola pengumuman resmi' }}</h1>
        <p>{{ $showTrashed ? 'Daftar pengumuman yang dihapus sementara (soft delete) dan dapat dipulihkan kembali.' : 'Susun, jadwalkan, publikasikan, atau arsipkan pengumuman resmi BHIMA. Pengumuman yang disematkan selalu tampil di urutan teratas.' }}</p>
    </div>
    @unless($showTrashed)
        <a class="primary button-link" href="{{ route('admin.announcements.create') }}">＋ Tambah pengumuman</a>
    @endunless
</div>

<nav class="tabs ann-tabs" aria-label="Tampilan daftar pengumuman">
    <a href="{{ route('admin.announcements.index') }}" class="{{ ! $showTrashed ? 'active' : '' }}" @if(! $showTrashed) aria-current="page" @endif>Data aktif</a>
    <a href="{{ route('admin.announcements.index', ['trashed' => '1']) }}" class="{{ $showTrashed ? 'active' : '' }}" @if($showTrashed) aria-current="page" @endif>Data terhapus</a>
</nav>

<form class="panel service-filters" method="get" action="{{ route('admin.announcements.index') }}" data-pending>
    @if($showTrashed)
        <input type="hidden" name="trashed" value="1">
    @endif
    <label for="filter-q">Kata kunci
        <input id="filter-q" type="search" name="q" maxlength="200" value="{{ $filters['q'] ?? '' }}" placeholder="Judul, nomor surat, instansi, atau isi…">
    </label>
    <label for="filter-category">Kategori
        <select id="filter-category" name="category">
            <option value="">Semua kategori</option>
            @foreach($categories as $category)
                <option value="{{ $category }}" @selected(($filters['category'] ?? '') === $category)>{{ $category }}</option>
            @endforeach
        </select>
    </label>
    <label for="filter-status">Status
        <select id="filter-status" name="status">
            <option value="">Semua status</option>
            @foreach($statuses as $value => $label)
                <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <button class="primary" type="submit">Cari / terapkan filter</button>
    <a href="{{ route('admin.announcements.index', $showTrashed ? ['trashed' => '1'] : []) }}">Reset filter</a>
</form>

<output class="ann-result-bar">
    <span><strong>{{ $announcements->total() }}</strong> pengumuman ditemukan.</span>
    @if(! empty($filters['q']))
        <span class="badge info">Pencarian: {{ $filters['q'] }}</span>
    @endif
    @if(! empty($filters['category']))
        <span class="badge info">Kategori: {{ $filters['category'] }}</span>
    @endif
    @if(! empty($filters['status']))
        <span class="badge info">Status: {{ $statuses[$filters['status']] ?? $filters['status'] }}</span>
    @endif
</output>

<section class="panel table-panel">
    @if($announcements->count() > 0)
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Judul / Nomor Referensi</th>
                        <th scope="col">Kategori</th>
                        <th scope="col">Status &amp; Publikasi</th>
                        <th scope="col">Jadwal Tayang</th>
                        <th scope="col">Pengelola</th>
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($announcements as $item)
                        @php($statusBadgeClass = match($item->status) {
                            'published' => 'success',
                            'scheduled' => 'info',
                            'archived' => 'neutral',
                            default => 'warning',
                        })
                        @php($visibilityText = match(true) {
                            $item->trashed() => 'Terhapus sementara (tidak tampil publik)',
                            $item->isExpired() => 'Kedaluwarsa (tidak tampil publik)',
                            $item->status === 'scheduled' && $item->isPubliclyVisible() => 'Tayang publik otomatis (jadwal tercapai)',
                            $item->status === 'scheduled' => 'Menunggu waktu publikasi',
                            $item->isPubliclyVisible() => 'Tampil di publik',
                            $item->status === 'published' => 'Belum tampil publik (cek tanggal tayang)',
                            $item->status === 'archived' => 'Tidak ditampilkan publik',
                            default => 'Belum dipublikasikan',
                        })
                        @php($allowedTargetStatuses = array_values(array_filter(
                            $item->allowedTransitions(),
                            fn (string $status): bool => $status !== $item->status
                        )))
                        <tr>
                            <td class="ann-title-cell">
                                <strong>{{ $item->title }}</strong>
                                <span class="ann-meta">No: {{ $item->reference_number ?: 'Belum diisi' }}</span>
                                <div class="ann-badge-row">
                                    @if($item->is_pinned)
                                        <span class="badge pinned">★ Disematkan</span>
                                    @endif
                                    @if($item->attachment_path && $item->attachment_name)
                                        <a class="ann-file-link" href="{{ route('announcements.download', $item->slug) }}">PDF: {{ $item->attachment_name }}</a>
                                    @endif
                                </div>
                            </td>
                            <td>
                                <strong>{{ $item->category }}</strong>
                                <span class="ann-meta">{{ $item->issuer }}</span>
                            </td>
                            <td class="ann-status-cell">
                                <span class="badge {{ $statusBadgeClass }}"><span aria-hidden="true">●</span> {{ $item->statusLabel() }}</span>
                                <span class="ann-meta">{{ $visibilityText }}</span>
                            </td>
                            <td>
                                <strong>{{ $item->published_at ? $item->published_at->format('d/m/Y H:i') : 'Belum ditentukan' }}</strong>
                                @if($item->expires_at)
                                    <span class="ann-meta">Berakhir: {{ $item->expires_at->format('d/m/Y H:i') }}</span>
                                @else
                                    <span class="ann-meta">Tanpa batas akhir</span>
                                @endif
                            </td>
                            <td>
                                <strong>{{ $item->publisher?->name ?? $item->creator?->name ?? '—' }}</strong>
                                <span class="ann-meta">Diperbarui {{ $item->updated_at?->format('d/m/Y') ?? '—' }}</span>
                            </td>
                            <td>
                                <div class="ann-actions-wrap">
                                    @if($showTrashed)
                                        <button
                                            type="button"
                                            class="text-button"
                                            data-open-restore
                                            data-action="{{ route('admin.announcements.restore', $item->id) }}"
                                            data-title="{{ $item->title }}"
                                        >Pulihkan</button>
                                    @else
                                        <a class="text-link" href="{{ route('admin.announcements.edit', $item) }}">Edit</a>
                                        @if(count($allowedTargetStatuses) > 0)
                                            <button
                                                type="button"
                                                class="text-button"
                                                data-open-status
                                                data-action="{{ route('admin.announcements.status', $item) }}"
                                                data-title="{{ $item->title }}"
                                                data-current-status="{{ $item->status }}"
                                                data-current-label="{{ $item->statusLabel() }}"
                                                data-reference="{{ $item->reference_number ?? '' }}"
                                                data-published-at="{{ $item->published_at?->format('Y-m-d\TH:i') ?? '' }}"
                                                data-expires-at="{{ $item->expires_at?->format('Y-m-d\TH:i') ?? '' }}"
                                                data-targets="{{ implode(',', $allowedTargetStatuses) }}"
                                            >Ubah status</button>
                                        @endif
                                        <button
                                            type="button"
                                            class="text-button danger-text"
                                            data-open-delete
                                            data-action="{{ route('admin.announcements.destroy', $item) }}"
                                            data-title="{{ $item->title }}"
                                        >Hapus</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="empty">
            <span aria-hidden="true">▤</span>
            <h3>{{ $showTrashed ? 'Tidak ada pengumuman terhapus' : 'Belum ada pengumuman yang cocok' }}</h3>
            <p>{{ $showTrashed ? 'Pengumuman yang dihapus sementara akan tampil di sini dan dapat dipulihkan.' : 'Tambahkan pengumuman resmi baru atau sesuaikan filter pencarian Anda.' }}</p>
        </div>
    @endif
    {{ $announcements->links() }}
</section>

<dialog id="status-dialog" aria-labelledby="status-dialog-title">
    <div class="dialog-heading">
        <h2 id="status-dialog-title">Ubah status pengumuman</h2>
        <button type="button" class="icon-button" data-dialog-close aria-label="Tutup dialog">×</button>
    </div>
    <div class="dialog-body">
        <form id="status-form" method="post" action="">
            @csrf
            @method('PATCH')
            <p class="ann-dialog-note">
                Pengumuman: <strong id="status-item-title"></strong><br>
                Status saat ini: <strong id="status-current-label"></strong>
            </p>
            <label for="status-target">Status tujuan *
                <select id="status-target" name="status" required></select>
            </label>
            <output id="status-consequence" class="ann-dialog-warning" style="display:block"></output>
            <div id="status-reference-wrap">
                <label for="status-reference">Nomor surat / referensi <span id="status-reference-req">*</span>
                    <input id="status-reference" name="reference_number" type="text" maxlength="100" placeholder="Contoh: 001/BHIMA/XII/2026">
                    <span class="ann-help">Wajib untuk status Dijadwalkan dan Terbit. Opsional untuk Draf dan Diarsipkan.</span>
                </label>
            </div>
            <div class="form-grid">
                <label for="status-published-at">Waktu publikasi <span id="status-published-req"></span>
                    <input id="status-published-at" name="published_at" type="datetime-local">
                    <span class="ann-help">Wajib di masa mendatang untuk status Dijadwalkan.</span>
                </label>
                <label for="status-expires-at">Waktu berakhir tayang (opsional)
                    <input id="status-expires-at" name="expires_at" type="datetime-local">
                    <span class="ann-help">Harus lebih besar dari waktu publikasi.</span>
                </label>
            </div>
            <div class="form-actions">
                <button type="button" data-dialog-close>Batal</button>
                <button type="submit" class="primary">Simpan perubahan status</button>
            </div>
        </form>
    </div>
</dialog>

<dialog id="delete-dialog" aria-labelledby="delete-dialog-title">
    <div class="dialog-heading">
        <h2 id="delete-dialog-title">Hapus pengumuman sementara?</h2>
        <button type="button" class="icon-button" data-dialog-close aria-label="Tutup dialog">×</button>
    </div>
    <div class="dialog-body">
        <form id="delete-form" method="post" action="">
            @csrf
            @method('DELETE')
            <p class="ann-dialog-warning">
                Pengumuman <strong id="delete-item-title"></strong> akan dipindahkan ke tab <strong>Data terhapus</strong> (<em>soft delete</em>).
                Data dan lampiran PDF tetap aman serta dapat dipulihkan kembali sewaktu-waktu.
            </p>
            <div class="form-actions">
                <button type="button" data-dialog-close>Batal</button>
                <button type="submit" class="danger-button">Ya, hapus sementara</button>
            </div>
        </form>
    </div>
</dialog>

<dialog id="restore-dialog" aria-labelledby="restore-dialog-title">
    <div class="dialog-heading">
        <h2 id="restore-dialog-title">Pulihkan pengumuman?</h2>
        <button type="button" class="icon-button" data-dialog-close aria-label="Tutup dialog">×</button>
    </div>
    <div class="dialog-body">
        <form id="restore-form" method="post" action="">
            @csrf
            @method('PATCH')
            <p class="ann-dialog-note">
                Pengumuman <strong id="restore-item-title"></strong> akan dikembalikan ke daftar <strong>Data aktif</strong> dengan status dan lampiran terakhirnya.
            </p>
            <div class="form-actions">
                <button type="button" data-dialog-close>Batal</button>
                <button type="submit" class="primary">Ya, pulihkan</button>
            </div>
        </form>
    </div>
</dialog>
@endsection

@push('scripts')
<script>
(() => {
    const statusLabels = {
        draft: 'Draf',
        scheduled: 'Dijadwalkan',
        published: 'Terbit',
        archived: 'Diarsipkan',
    };
    const statusConsequences = {
        draft: 'Pengumuman tidak tampil di portal publik dan dapat disunting atau diterbitkan kembali.',
        scheduled: 'Pengumuman menunggu hingga waktu publikasi tercapai, lalu tampil otomatis untuk publik.',
        published: 'Pengumuman langsung tampil untuk publik sesuai waktu publikasi dan batas berakhir tayang.',
        archived: 'Pengumuman ditarik dari tampilan publik. Untuk menerbitkan ulang, ubah kembali ke Draf terlebih dahulu.',
    };

    const statusDialog = document.getElementById('status-dialog');
    const statusForm = document.getElementById('status-form');
    const statusSelect = document.getElementById('status-target');
    const statusConsequence = document.getElementById('status-consequence');
    const statusRef = document.getElementById('status-reference');
    const statusRefReq = document.getElementById('status-reference-req');
    const statusPub = document.getElementById('status-published-at');
    const statusPubReq = document.getElementById('status-published-req');
    const statusExp = document.getElementById('status-expires-at');
    const deleteDialog = document.getElementById('delete-dialog');
    const deleteForm = document.getElementById('delete-form');
    const restoreDialog = document.getElementById('restore-dialog');
    const restoreForm = document.getElementById('restore-form');

    let returnFocus = null;

    function openDialog(dialog, trigger) {
        returnFocus = trigger;
        dialog?.showModal();
    }

    function closeDialog(dialog) {
        dialog?.close();
        returnFocus?.focus();
    }

    function syncStatusFields() {
        const target = statusSelect.value;
        const needsRef = target === 'scheduled' || target === 'published';
        const needsPub = target === 'scheduled';
        statusRef.required = needsRef;
        statusRefReq.textContent = needsRef ? '*' : '(opsional)';
        statusPub.required = needsPub;
        statusPubReq.textContent = needsPub ? '*' : '(opsional)';
        statusConsequence.textContent = statusConsequences[target] || '';
    }

    statusSelect?.addEventListener('change', syncStatusFields);

    document.querySelectorAll('[data-open-status]').forEach((button) => {
        button.addEventListener('click', () => {
            statusForm.action = button.dataset.action || '';
            document.getElementById('status-item-title').textContent = button.dataset.title || '';
            document.getElementById('status-current-label').textContent = button.dataset.currentLabel || '';
            statusRef.value = button.dataset.reference || '';
            statusPub.value = button.dataset.publishedAt || '';
            statusExp.value = button.dataset.expiresAt || '';

            statusSelect.textContent = '';
            const targets = (button.dataset.targets || '').split(',').filter(Boolean);
            targets.forEach((value) => {
                const option = document.createElement('option');
                option.value = value;
                option.textContent = statusLabels[value] || value;
                statusSelect.appendChild(option);
            });
            syncStatusFields();
            openDialog(statusDialog, button);
        });
    });

    document.querySelectorAll('[data-open-delete]').forEach((button) => {
        button.addEventListener('click', () => {
            deleteForm.action = button.dataset.action || '';
            document.getElementById('delete-item-title').textContent = button.dataset.title || '';
            openDialog(deleteDialog, button);
        });
    });

    document.querySelectorAll('[data-open-restore]').forEach((button) => {
        button.addEventListener('click', () => {
            restoreForm.action = button.dataset.action || '';
            document.getElementById('restore-item-title').textContent = button.dataset.title || '';
            openDialog(restoreDialog, button);
        });
    });

    document.querySelectorAll('dialog').forEach((dialog) => {
        dialog.querySelectorAll('[data-dialog-close]').forEach((btn) => {
            btn.addEventListener('click', () => closeDialog(dialog));
        });
        dialog.addEventListener('cancel', () => {
            returnFocus?.focus();
        });
    });
})();
</script>
@endpush
