import { statuses, categories } from './data';
import { createDemoService, createApiService } from './service';
import '../../css/budget-comparison.css';
import {
    escape as e,
    currency,
    date,
    icons,
    badge,
    empty,
    stat,
    bars,
    budgetComparison,
    trend,
} from './ui';
import { enhanceModalDialog, closeTopLayer } from '../components/confirm-dialog';
import { bindResponsiveSidebar } from '../components/motion';

const PAGE_TITLES = {
    dashboard: 'Ringkasan dashboard',
    pengaduan: 'Kelola pengaduan',
    konten: 'Kelola konten layanan',
    jdih: 'Dokumen JDIH',
    'basis-ai': 'Basis pengetahuan AI',
    anggaran: 'Transparansi anggaran',
    analitik: 'Statistik pengaduan',
    pencarian: 'Tren pencarian',
    akun: 'Manajemen akun',
    peran: 'Peran & hak akses',
    aktivitas: 'Log aktivitas',
    pengaturan: 'Pengaturan dashboard',
};

const ACTION_NAMES = {
    verify: 'Verifikasi laporan',
    complete: 'Minta kelengkapan dokumen',
    reject: 'Tandai laporan tidak valid',
    dispatch: 'Disposisi ke instansi',
    status: 'Perbarui status',
    note: 'Tambahkan catatan internal',
    assign: 'Tugaskan petugas',
};

const QUICK_STATUSES = ['Semua', 'Baru', 'Dalam Proses', 'Selesai', 'Ditolak'];

const ROLE_MATRIX_ROWS = [
    ['Pengaduan', 'Semua laporan', 'Hanya laporan yang ditugaskan'],
    ['Verifikasi & disposisi', 'Diizinkan', 'Laporan penugasan'],
    ['Konten, JDIH & anggaran', 'Kelola', 'Tidak diizinkan'],
    ['Akun & peran', 'Kelola', 'Tidak diizinkan'],
    ['Log aktivitas', 'Seluruh aktivitas', 'Aktivitas sendiri'],
];

const TOOLBAR_STATUS_MAP = {
    complaints: statuses,
    contents: ['Terbit', 'Draf'],
    accounts: ['Aktif', 'Nonaktif'],
    documents: ['Menunggu', 'Memproses', 'Gagal', 'Terindeks'],
};

const ADD_BUTTON_LABELS = {
    documents: 'Unggah PDF',
    accounts: 'Tambah akun',
};

const ALLOWED_FOLLOW_UP_EXTENSIONS = ['.pdf', '.jpg', '.jpeg', '.png'];
const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;

function renderOptions(values, selected) {
    return values
        .map((v) => {
            const selectedAttr = v === selected ? 'selected' : '';
            return `<option value="${e(v)}" ${selectedAttr}>${e(v)}</option>`;
        })
        .join('');
}

function renderField(label, name, value = '', type = 'text', extra = '') {
    return `<label>${label}<input name="${name}" type="${type}" value="${e(value)}" ${extra}></label>`;
}

function renderSelect(label, name, values, value) {
    return `<label>${label}<select name="${name}">${renderOptions(values, value)}</select></label>`;
}

function renderTextarea(label, name, value = '', extra = 'required') {
    return `<label>${label}<textarea name="${name}" rows="4" ${extra}>${e(value)}</textarea></label>`;
}

function buildNavGroups(admin) {
    const baseGroups = [['UTAMA', [['dashboard', 'Dashboard'], ['pengaduan', 'Pengaduan']]]];
    if (!admin) {
        return [...baseGroups, ['OPERASIONAL', [['aktivitas', 'Riwayat Aktivitas']]]];
    }
    return [
        ...baseGroups,
        ['LAYANAN PUBLIK', [['konten', 'Transparansi Layanan'], ['anggaran', 'Transparansi Anggaran']]],
        ['PUSAT HUKUM', [['jdih', 'Dokumen JDIH'], ['basis-ai', 'Basis Pengetahuan AI']]],
        ['WAWASAN', [['analitik', 'Statistik Pengaduan'], ['pencarian', 'Tren Pencarian']]],
        [
            'ADMINISTRASI',
            [
                ['akun', 'Kelola Akun'],
                ['peran', 'Kelola Peran'],
                ['aktivitas', 'Log Aktivitas'],
                ['pengaturan', 'Pengaturan'],
            ],
        ],
    ];
}

function renderQuickStatusSubnav() {
    const buttons = QUICK_STATUSES.map((status) => {
        const filterVal = status === 'Semua' ? '' : status;
        const label = status === 'Semua' ? 'Semua Pengaduan' : status;
        return `<button data-quick-status="${filterVal}">${label}</button>`;
    }).join('');
    return `<div class="subnav">${buttons}</div>`;
}

function renderNavItem(base, current, key, title) {
    const currentAttr = current === key ? 'aria-current="page"' : '';
    const indicator = current === key ? '<span class="nav-indicator"></span>' : '';
    const subnav = key === 'pengaduan' && current === key ? renderQuickStatusSubnav() : '';
    return `<a href="${base}/${key}" ${currentAttr}><span class="nav-icon" aria-hidden="true">${icons[key]}</span>${title}${indicator}</a>${subnav}`;
}

function renderNavGroups(navGroups, base, current) {
    return navGroups
        .map(([label, items]) => {
            const links = items.map(([key, title]) => renderNavItem(base, current, key, title)).join('');
            return `<p class="nav-label">${label}</p>${links}`;
        })
        .join('');
}

function renderProfileMenu(demo, admin) {
    if (demo) {
        const targetRole = admin ? 'verifikator' : 'admin';
        return `<a href="/demo/${targetRole}/dashboard">Lihat demo ${targetRole}</a><a href="/login">Masuk akun internal</a>`;
    }
    const csrf = document.querySelector('meta[name=csrf-token]')?.content || '';
    return `<form method="post" action="/logout"><input type="hidden" name="_token" value="${e(csrf)}"><button>Keluar dari akun</button></form>`;
}

function buildDescriptions(admin) {
    const dashboardDesc = admin
        ? 'Pantau layanan, pengaduan, dan informasi masyarakat dalam satu tempat.'
        : 'Tinjau laporan yang ditugaskan dan kelola tindak lanjut masyarakat.';
    return {
        dashboard: dashboardDesc,
        pengaduan: 'Periksa, verifikasi, dan pantau setiap tahapan penanganan laporan.',
        konten: 'Kelola informasi publik yang jelas, akurat, dan mudah diakses.',
        jdih: 'Kelola dokumen hukum dan kesiapan basis pengetahuan. Maksimal 100 PDF.',
        anggaran: 'Pantau pagu dan realisasi anggaran per bidang kegiatan.',
    };
}

function renderShellMarkup({ base, current, admin, demo }) {
    const descriptions = buildDescriptions(admin);
    const navHtml = renderNavGroups(buildNavGroups(admin), base, current);
    const roleLabel = admin ? 'Administrator' : 'Verifikator';
    const avatarText = admin ? 'AD' : 'VR';
    const modeLabel = demo ? 'Mode demonstrasi' : 'Portal internal';
    const accountKind = demo ? 'Akun demonstrasi' : 'Akun internal';
    const eyebrowText = admin ? 'PUSAT PENGELOLAAN' : 'RUANG KERJA VERIFIKATOR';
    const pageTitle = e(PAGE_TITLES[current] || 'Dashboard');
    const pageDescription = e(
        descriptions[current] || 'Kelola informasi dan operasional BHIMA sesuai kewenangan Anda.'
    );
    const todayLabel = new Date().toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'Asia/Jakarta',
    });
    const demoNotice = demo
        ? '<div class="notice demo"><strong>Data demonstrasi</strong> · Seluruh angka dan tindakan di halaman ini menggunakan contoh. Perubahan hanya tersimpan pada sesi browser ini.</div>'
        : '';
    const profileMenu = renderProfileMenu(demo, admin);
    const currentYear = new Date().getFullYear();

    return `<div class="shell"><button class="scrim" aria-label="Tutup navigasi"></button><aside class="sidebar" aria-label="Navigasi utama"><a class="brand" href="${base}/dashboard"><span class="brand-mark">B</span><span>BHIMA<small>Bantuan Hukum & Informasi Masyarakat</small></span></a><div class="workspace"><span class="workspace-icon">▦</span><div>Portal Internal<small>${roleLabel}</small></div><span class="live-dot"></span></div><nav>${navHtml}</nav><div class="sidebar-footer"><span class="shield">◇</span><div>Layanan publik terpercaya<small>Transparan. Responsif. Terintegrasi.</small></div></div></aside><div class="workspace-main"><header class="topbar"><button class="icon-button mobile-toggle" aria-label="Buka navigasi" aria-expanded="false">☰</button><div class="breadcrumb">Portal Internal <span>/</span> <strong>${pageTitle}</strong></div><div class="topbar-right"><span class="internal-label"><span class="live-dot"></span> ${modeLabel}</span><details class="profile"><summary><span class="avatar">${avatarText}</span><span>${roleLabel}<small>${accountKind}</small></span><span>⌄</span></summary><div class="profile-menu">${profileMenu}</div></details></div></header><main id="main-content"><div class="page-heading"><div><p class="eyebrow">${eyebrowText}</p><h1>${pageTitle}</h1><p>${pageDescription}</p></div><span class="today">◷ ${todayLabel}</span></div>${demoNotice}<div id="page-content"><output class="block skeleton">Memuat data dashboard…</output></div></main><footer>© ${currentYear} BHIMA <span>Bantuan Hukum dan Informasi Masyarakat</span></footer></div></div><dialog id="record-dialog" closedby="any" aria-labelledby="dialog-title"></dialog><output id="toast" class="block" aria-live="polite"></output>`;
}

function normalizeBudgetTitle(title) {
    return String(title).trim().toLocaleLowerCase('id-ID').replace(/\s+/g, ' ');
}

function parseRequestedDocuments(rawText) {
    return String(rawText || '')
        .split(/\r?\n/)
        .map((line) => line.trim())
        .filter(Boolean);
}

function isAllowedFollowUpFile(file) {
    const lowerName = file.name.toLowerCase();
    return (
        file.size <= MAX_UPLOAD_BYTES &&
        ALLOWED_FOLLOW_UP_EXTENSIONS.some((ext) => lowerName.endsWith(ext))
    );
}

function validateActionSubmission(kind, input, followUpFile, record) {
    if (kind === 'complete' && !parseRequestedDocuments(input.requested_documents).length) {
        throw new Error('Sebutkan minimal satu dokumen kelengkapan yang diminta.');
    }
    if (kind !== 'status') {
        delete input.follow_up_file;
        return;
    }
    const summaryText = String(input.follow_up_summary || '').trim();
    const existingSummary = String(record.follow_up?.summary || '').trim();
    if (input.status === 'Selesai' && !summaryText && !existingSummary) {
        throw new Error('Ringkasan hasil tindak lanjut wajib diisi sebelum menandai selesai.');
    }
    if (followUpFile instanceof File && followUpFile.size > 0) {
        if (!isAllowedFollowUpFile(followUpFile)) {
            throw new Error(
                'Berkas tindak lanjut harus berformat PDF, JPG, atau PNG maksimal 10 MB.'
            );
        }
        return;
    }
    delete input.follow_up_file;
}

function buildDemoUpdatedComplaint(record, kind, input, followUpFile, role) {
    const uploadedFile =
        followUpFile instanceof File && followUpFile.size > 0 ? followUpFile : null;
    const updated = structuredClone(record);
    const statusMap = {
        verify: 'Menunggu Disposisi',
        complete: 'Menunggu Kelengkapan',
        reject: 'Ditolak',
        dispatch: 'Dalam Proses',
        status: input.status,
    };
    updated.status = statusMap[kind] || updated.status;
    const nowIso = new Date().toISOString();

    if (kind === 'complete') {
        updated.completeness_request = {
            note: input.note,
            documents: parseRequestedDocuments(input.requested_documents),
            requested_at: nowIso,
            requested_by: role,
            fulfilled_at: null,
        };
    } else if (kind === 'reject') {
        updated.rejection_reason = input.note;
    } else if (kind === 'dispatch') {
        updated.agency = input.agency;
        updated.dispositions = Array.isArray(updated.dispositions) ? updated.dispositions : [];
        updated.dispositions.push({ agency: input.agency, date: nowIso, note: input.note, by: role });
    } else if (kind === 'status') {
        applyDemoFollowUp(updated, input, uploadedFile, role, nowIso);
    }

    updated.notes.push({ date: nowIso, text: input.note, by: role });
    updated.history.push({ date: nowIso, text: `${ACTION_NAMES[kind]} · ${updated.status}` });
    return updated;
}

function applyDemoFollowUp(updated, input, uploadedFile, role, nowIso) {
    const summaryText = String(input.follow_up_summary || '').trim();
    if (!summaryText && !uploadedFile) {
        return;
    }
    const nextFollowUp = { ...updated.follow_up };
    if (summaryText) {
        nextFollowUp.summary = summaryText;
    }
    if (uploadedFile) {
        nextFollowUp.attachment = { name: uploadedFile.name };
    }
    nextFollowUp.updated_at = nowIso;
    nextFollowUp.by = role;
    updated.follow_up = nextFollowUp;
}

function renderCompletenessRequestBlock(req) {
    const docs = Array.isArray(req.documents) ? req.documents : [];
    const docItems = docs.map((doc) => `<li>${e(doc)}</li>`).join('');
    const docsList = docs.length ? `<ul>${docItems}</ul>` : '';
    const fulfilledLabel = req.fulfilled_at
        ? `Dilengkapi ${date(req.fulfilled_at)}`
        : 'Menunggu kiriman pelapor';
    const requestedLabel = req.requested_at ? ` · Diminta ${date(req.requested_at)}` : '';
    return `<h3>Permintaan kelengkapan</h3><div class="notice"><p class="preserve">${e(req.note || '')}</p>${docsList}<small class="muted">${fulfilledLabel}${requestedLabel}</small></div>`;
}

function renderCompletenessSubmissionsBlock(submissions) {
    const items = submissions
        .map((sub) => {
            const count = sub.attachments?.length || 0;
            return `<div class="note"><p class="preserve">${e(sub.note || '')}</p><small>${date(sub.date)} · ${count} berkas</small></div>`;
        })
        .join('');
    return `<h3>Kiriman kelengkapan pelapor</h3>${items}`;
}

function renderDispositionsBlock(dispositions) {
    const items = dispositions
        .map((d) => {
            const noteHtml = d.note ? `<p class="preserve">${e(d.note)}</p>` : '';
            const bySuffix = d.by ? ` · ${e(d.by)}` : '';
            return `<li><span class="timeline-dot"></span><div><strong>${e(d.agency || 'Instansi tujuan')}</strong>${noteHtml}<small>${date(d.date)}${bySuffix}</small></div></li>`;
        })
        .join('');
    return `<h3>Riwayat disposisi</h3><ol class="timeline">${items}</ol>`;
}

function renderFollowUpAttachment(recordId, att, demo) {
    if (!att) {
        return '';
    }
    const linkOrName = demo
        ? `<strong>${e(att.name || 'Berkas tindak lanjut')}</strong>`
        : `<a class="text-link" href="/internal/complaints/${encodeURIComponent(recordId)}/tindak-lanjut">${e(att.name || 'Unduh berkas tindak lanjut')}</a>`;
    return `<p>Berkas tindak lanjut: ${linkOrName}</p>`;
}

function renderFollowUpBlock(record, demo) {
    const followUp = record.follow_up;
    const summaryHtml = followUp.summary ? `<p class="preserve">${e(followUp.summary)}</p>` : '';
    const attachmentMarkup = renderFollowUpAttachment(record.id, followUp.attachment, demo);
    const updatedLabel = followUp.updated_at ? `Diperbarui ${date(followUp.updated_at)}` : '';
    const byLabel = followUp.by ? ` · ${e(followUp.by)}` : '';
    return `<h3>Hasil tindak lanjut</h3><div class="notice">${summaryHtml}${attachmentMarkup}<small class="muted">${updatedLabel}${byLabel}</small></div>`;
}

function renderWorkflowBlocks(record, demo) {
    const blocks = [];
    if (record.completeness_request) {
        blocks.push(renderCompletenessRequestBlock(record.completeness_request));
    }
    if (record.completeness_submissions?.length) {
        blocks.push(renderCompletenessSubmissionsBlock(record.completeness_submissions));
    }
    if (record.rejection_reason) {
        blocks.push(
            `<h3>Alasan penolakan</h3><div class="notice error preserve">${e(record.rejection_reason)}</div>`
        );
    }
    if (record.dispositions?.length) {
        blocks.push(renderDispositionsBlock(record.dispositions));
    }
    if (record.follow_up?.summary || record.follow_up?.attachment) {
        blocks.push(renderFollowUpBlock(record, demo));
    }
    return blocks.join('');
}

function renderComplaintAttachments(record, demo) {
    if (!record.attachments?.length) {
        return empty(
            'Belum ada lampiran',
            'Pelapor tidak menyertakan berkas lampiran pada pengaduan ini.'
        );
    }
    const items = record.attachments
        .map((att, index) => {
            const label = e(att.name || 'Berkas lampiran');
            const target = demo
                ? `<strong>${label}</strong>`
                : `<a class="text-link" href="/internal/complaints/${encodeURIComponent(record.id)}/lampiran/${index}">${label}</a>`;
            const kb = Math.max(1, Math.round(Number(att.size || 0) / 1024));
            return `<li>${target} (${e(att.mime || 'file')}, ${kb} KB)</li>`;
        })
        .join('');
    return `<ul>${items}</ul>`;
}

function isActionAllowedForStatus(key, status) {
    if (key === 'note' || key === 'assign') {
        return true;
    }
    if (['verify', 'complete', 'reject'].includes(key)) {
        return ['Baru', 'Menunggu Verifikasi', 'Menunggu Kelengkapan'].includes(status);
    }
    if (key === 'dispatch') {
        return status === 'Menunggu Disposisi';
    }
    return key === 'status' && status === 'Dalam Proses';
}

function renderDetailTabContent(record, activeTab, role, demo) {
    if (activeTab === 'informasi') {
        const pairs = [
            ['Pelapor', record.reporter],
            ['Prioritas', record.priority],
            ['Pihak terlapor', record.reported],
            ['Lokasi kejadian', record.location],
            ['Tanggal kejadian', date(record.incidentDate)],
            ['Petugas', record.officer || 'Belum ditugaskan'],
            ['Instansi disposisi', record.agency || 'Belum didisposisikan'],
        ];
        const gridItems = pairs
            .map(([label, value]) => `<div><dt>${label}</dt><dd>${e(value)}</dd></div>`)
            .join('');
        return `<dl class="detail-grid">${gridItems}</dl><h3>Kronologi kejadian</h3><p class="preserve">${e(record.chronology)}</p>${renderWorkflowBlocks(record, demo)}`;
    }

    if (activeTab === 'hukum') {
        const aiSummary = e(
            record.ai ||
                'Belum ada hasil analisis AI untuk laporan ini. Pemeriksaan dan keputusan tetap menjadi tanggung jawab petugas.'
        );
        const refItems = (record.references || []).map((ref) => `<li>${e(ref)}</li>`).join('');
        const refsHtml = refItems ? `<ul>${refItems}</ul>` : '<p class="muted">Belum ada rujukan terverifikasi.</p>';
        return `<h3>Lampiran bukti</h3>${renderComplaintAttachments(record, demo)}<h3>Hasil pre-screening hukum AI</h3><div class="notice preserve">${aiSummary}</div><h3>Referensi peraturan JDIH</h3>${refsHtml}`;
    }

    const historyItems = record.history
        .map(
            (a) =>
                `<li><span class="timeline-dot"></span><div><strong>${e(a.text)}</strong><small>${date(a.date)}</small></div></li>`
        )
        .join('');
    const notesHtml = record.notes.length
        ? record.notes
              .map(
                  (n) =>
                      `<div class="note"><p>${e(n.text)}</p><small>${e(n.by || role)} · ${date(n.date)}</small></div>`
              )
              .join('')
        : '<p class="muted">Belum ada catatan internal.</p>';
    return `<h3>Riwayat penanganan</h3><ol class="timeline">${historyItems}</ol><h3>Catatan internal petugas</h3>${notesHtml}`;
}

function renderDetailModalBody(record, activeTab, admin, demo, role) {
    const tabDefs = [
        ['informasi', 'Informasi laporan'],
        ['hukum', 'Analisis & bukti'],
        ['riwayat', 'Riwayat & catatan'],
    ];
    const tabsHtml = tabDefs
        .map(([key, label]) => {
            const activeCls = activeTab === key ? 'active' : '';
            return `<button type="button" data-tab="${key}" class="${activeCls}">${label}</button>`;
        })
        .join('');

    const baseActions = [
        ['verify', 'Verifikasi laporan'],
        ['complete', 'Minta kelengkapan'],
        ['reject', 'Tandai tidak valid'],
        ['dispatch', 'Disposisi'],
        ['status', 'Perbarui status'],
        ['note', 'Catatan internal'],
    ];
    if (admin && !demo) {
        baseActions.push(['assign', 'Tugaskan petugas']);
    }
    const actionButtons = baseActions
        .filter(([key]) => isActionAllowedForStatus(key, record.status))
        .map(([key, label]) => {
            const btnClass = key === 'verify' ? 'primary' : '';
            return `<button type="button" class="${btnClass}" data-action="${key}">${label}</button>`;
        })
        .join('');

    const tabContent = renderDetailTabContent(record, activeTab, role, demo);
    return `<div class="detail-overview"><div><p class="eyebrow">${e(record.id)}</p><h3>${e(record.summary)}</h3><p class="muted">Diterima ${date(record.date)} · ${e(record.category)}</p></div>${badge(record.status)}</div><div class="tabs">${tabsHtml}</div><div id="detail-tab">${tabContent}</div><div class="detail-actions">${actionButtons}</div>`;
}

function buildActionExtraFields(kind, record, accounts) {
    if (kind === 'complete') {
        return renderTextarea(
            'Dokumen yang diminta (satu per baris)',
            'requested_documents',
            '',
            'required maxlength="2000"'
        );
    }
    if (kind === 'dispatch') {
        return renderField('Instansi tujuan', 'agency', '', 'text', 'required maxlength="200"');
    }
    if (kind === 'status') {
        const currentStatus = record.status === 'Selesai' ? 'Selesai' : 'Dalam Proses';
        const statusSelect = renderSelect(
            'Status tindak lanjut',
            'status',
            ['Dalam Proses', 'Selesai'],
            currentStatus
        );
        const summaryArea = renderTextarea(
            'Ringkasan hasil tindak lanjut',
            'follow_up_summary',
            record.follow_up?.summary || '',
            'maxlength="5000"'
        );
        const fileField =
            '<label>Berkas hasil tindak lanjut (opsional, PDF/JPG/PNG maks. 10 MB)<input name="follow_up_file" type="file" accept=".pdf,.jpg,.jpeg,.png"></label>';
        return `${statusSelect}${summaryArea}${fileField}`;
    }
    if (kind === 'assign') {
        const verifiers = accounts
            .filter((u) => u.role === 'verifikator' && u.status === 'Aktif')
            .map((u) => `<option value="${e(u.id)}">${e(u.name)}</option>`)
            .join('');
        return `<label>Petugas penanggung jawab<select name="assigned_to" required><option value="">Pilih verifikator</option>${verifiers}</select></label>`;
    }
    return '';
}

function renderRoleMatrixPanel(base) {
    const bodyRows = ROLE_MATRIX_ROWS.map((row) => {
        const cells = row.map((v) => `<td>${v}</td>`).join('');
        return `<tr>${cells}</tr>`;
    }).join('');
    return `<section class="panel"><h2>Hak akses internal</h2><p class="muted">Peran ditetapkan melalui manajemen akun dan diperiksa ulang oleh server pada setiap permintaan.</p><div class="table-scroll"><table><thead><tr><th>Kewenangan</th><th>Admin</th><th>Verifikator</th></tr></thead><tbody>${bodyRows}</tbody></table></div><a class="text-link" href="${base}/akun">Kelola penetapan peran</a></section>`;
}

const MANAGEMENT_SETTINGS = {
    contents: {
        title: 'Konten layanan',
        fields: ['Judul', 'Kategori', 'Diperbarui', 'Status', 'Aksi'],
        row: (r) =>
            `<td><strong>${e(r.title)}</strong></td><td>${e(r.category)}</td><td>${date(r.updated)}</td><td>${badge(r.status)}</td>`,
    },
    documents: {
        title: 'Katalog dokumen',
        fields: ['Dokumen / Nomor', 'Tahun', 'Klasifikasi', 'Ekstraksi', 'Indeksasi', 'Aksi'],
        row: (r) =>
            `<td><strong>${e(r.title)}</strong><small>${e(r.number)}</small></td><td>${e(r.year)}</td><td>${e(r.category)}</td><td>${badge(r.extraction)}</td><td>${badge(r.status)}</td>`,
    },
    accounts: {
        title: 'Akun internal',
        fields: ['Nama / Email kedinasan', 'Peran', 'Status akses', 'Dibuat', 'Aksi'],
        row: (r) =>
            `<td><strong>${e(r.name)}</strong><small>${e(r.email)}</small></td><td>${e(r.role)}</td><td>${badge(r.status)}</td><td>${date(r.created)}</td>`,
    },
    budgets: {
        title: 'Rincian anggaran',
        fields: ['Bidang kegiatan', 'Tahun', 'Pagu', 'Realisasi', 'Penyerapan', 'Aksi'],
        row: (r) => {
            const pct = r.allocation ? Math.round((r.realized / r.allocation) * 100) : 0;
            return `<td><strong>${e(r.title)}</strong></td><td>${e(r.year)}</td><td>${currency(r.allocation)}</td><td>${currency(r.realized)}</td><td>${pct}%</td>`;
        },
    },
};

function matchesComplaintFilter(record, filters, admin, demo) {
    if (!admin && demo && record.officer !== 'Petugas A') {
        return false;
    }
    if (filters.search) {
        const needle = filters.search.toLowerCase();
        const haystacks = [record.id, record.reporter, record.summary, record.category];
        if (!haystacks.some((v) => v?.toLowerCase().includes(needle))) {
            return false;
        }
    }
    const statusOk = !filters.status || record.status === filters.status;
    const categoryOk = !filters.category || record.category === filters.category;
    const fromOk = !filters.from || record.date >= filters.from;
    const toOk = !filters.to || record.date <= filters.to;
    return statusOk && categoryOk && fromOk && toOk;
}

function matchesCollectionFilter(record, filters) {
    if (filters.search) {
        const needle = filters.search.toLowerCase();
        const matched = Object.values(record).some(
            (v) => typeof v === 'string' && v.toLowerCase().includes(needle)
        );
        if (!matched) {
            return false;
        }
    }
    const statusOk = !filters.status || record.status === filters.status;
    const categoryOk = !filters.category || record.role === filters.category;
    return statusOk && categoryOk;
}

function renderCollectionHeaderExtras(collection, data, filters) {
    if (collection === 'contents') {
        const tabs = ['Semua', 'SOP', 'Panduan', 'Pengumuman', 'Informasi']
            .map((tab) => {
                const expected = tab === 'Semua' ? '' : tab;
                const activeCls = filters.search === expected ? 'active' : '';
                return `<button data-content-tab="${tab}" class="${activeCls}">${tab}</button>`;
            })
            .join('');
        return `<div class="tabs">${tabs}</div>`;
    }
    if (collection === 'documents') {
        const docMetrics = ['Terindeks', 'Teks berhasil diekstrak', 'Menunggu', 'Memproses', 'Gagal']
            .map((label) => {
                const count = data.documents.filter((r) =>
                    label === 'Teks berhasil diekstrak'
                        ? r.extraction === 'Berhasil'
                        : r.status === label
                ).length;
                return stat(label, count, '▥');
            })
            .join('');
        return `<div class="stats four">${docMetrics}</div><div class="notice"><strong>${data.documents.length}/100 dokumen</strong> · Unggah PDF maksimal 10 MB, lalu pilih <strong>Proses indeks</strong>. Dokumen scan atau PDF tanpa teks akan ditandai gagal untuk ditinjau; OCR belum diaktifkan.</div>`;
    }
    if (collection === 'budgets') {
        const totalPagu = data.budgets.reduce((a, r) => a + Number(r.allocation), 0);
        const totalRealized = data.budgets.reduce((a, r) => a + Number(r.realized), 0);
        const chartItems = data.budgets.map((r) => ({
            label: `${r.title} (${r.year})`,
            value: Number(r.realized),
        }));
        return `<div class="stats three">${stat('Total pagu', currency(totalPagu), '◈')}${stat('Total realisasi', currency(totalRealized), '✓')}${stat('Bidang kegiatan', data.budgets.length, '▦')}</div>${bars('Realisasi per bidang', chartItems, { money: true })}`;
    }
    return '';
}

function renderManagementRowActions(collection, record, demo) {
    const deleteBtn =
        collection !== 'accounts'
            ? `<button class="text-button danger-text" data-delete="${collection}" data-id="${e(record.id)}">Hapus</button>`
            : '';
    if (collection !== 'documents' || demo) {
        return `<button class="text-button" data-edit="${collection}" data-id="${e(record.id)}">Edit</button>${deleteBtn}`;
    }
    const disabledAttr = record.status === 'Memproses' ? 'disabled' : '';
    const processLabel = record.status === 'Terindeks' ? 'Indeks ulang' : 'Proses indeks';
    const docActions = `<button class="text-button" data-process-document="${e(record.id)}" ${disabledAttr}>${processLabel}</button><a class="text-link" href="/internal/files/${encodeURIComponent(record.id)}">Unduh</a>`;
    return `<button class="text-button" data-edit="${collection}" data-id="${e(record.id)}">Edit</button>${deleteBtn}${docActions}`;
}

function buildEditorFormMarkup(collection, record, demo) {
    const r = record || {};
    const currentYear = new Date().getFullYear();
    if (collection === 'contents') {
        return (
            renderField('Judul', 'title', r.title, 'text', 'required maxlength="200"') +
            renderSelect('Kategori', 'category', ['SOP', 'Panduan', 'Pengumuman', 'Informasi'], r.category) +
            renderTextarea('Isi konten', 'body', r.body, 'required maxlength="50000"') +
            renderSelect('Status publikasi', 'status', ['Draf', 'Terbit'], r.status)
        );
    }
    if (collection === 'documents') {
        const requiredFile = record ? '' : 'required';
        const storageHint = demo
            ? 'Demo hanya menyimpan metadata berkas, tanpa unggahan permanen.'
            : 'Berkas disimpan privat. Ekstraksi dan indeksasi memerlukan layanan pemrosesan terpisah.';
        const numberField = renderField('Nomor peraturan', 'number', r.number, 'text', 'required maxlength="100"');
        const yearField = renderField('Tahun', 'year', r.year || currentYear, 'number', 'required min="1900" max="2100"');
        return (
            renderField('Judul dokumen', 'title', r.title, 'text', 'required maxlength="200"') +
            `<div class="form-grid">${numberField}${yearField}</div>` +
            renderField('Klasifikasi', 'category', r.category, 'text', 'required maxlength="100"') +
            renderTextarea('Ringkasan bahasa sederhana', 'summary', r.summary) +
            `<label>Dokumen PDF (maksimal 10 MB)<input name="file" type="file" accept="application/pdf,.pdf" ${requiredFile}></label><p class="muted">${storageHint}</p>`
        );
    }
    if (collection === 'accounts') {
        const pwdLabel = record ? 'Kata sandi baru (opsional)' : 'Kata sandi awal';
        const pwdReq = record ? '' : 'required ';
        return (
            renderField('Nama lengkap', 'name', r.name, 'text', 'required maxlength="255"') +
            renderField('Email kedinasan', 'email', r.email, 'email', 'required maxlength="255"') +
            renderSelect('Peran', 'role', ['admin', 'verifikator'], r.role) +
            renderSelect('Status akses', 'status', ['Aktif', 'Nonaktif'], r.status) +
            renderField(
                pwdLabel,
                'password',
                '',
                'password',
                `${pwdReq}minlength="12" maxlength="255" autocomplete="new-password"`
            )
        );
    }
    return (
        renderField('Bidang kegiatan', 'title', r.title, 'text', 'required maxlength="200"') +
        renderField('Tahun anggaran', 'year', r.year || currentYear, 'number', 'required min="1900" max="2100"') +
        renderField('Pagu anggaran (Rp)', 'allocation', r.allocation ?? '', 'number', 'required min="0" max="999999999999" step="1" inputmode="numeric"') +
        renderField('Realisasi (Rp)', 'realized', r.realized ?? '', 'number', 'required min="0" max="999999999999" step="1" inputmode="numeric"')
    );
}

function validateAndNormalizeEditorPayload(collection, value, record, data, demo) {
    const r = record || {};
    const file = value.file;
    if (collection === 'documents' && file?.size) {
        if (file.size > MAX_UPLOAD_BYTES || !file.name.toLowerCase().endsWith('.pdf')) {
            throw new Error('Unggah dokumen PDF maksimal 10 MB.');
        }
        if (demo) {
            value.filename = file.name;
            value.status = 'Menunggu';
            value.extraction = 'Menunggu';
            delete value.file;
        }
    } else {
        delete value.file;
    }

    if (collection === 'budgets') {
        validateBudgetPayload(value, r, data.budgets);
    }
    if (collection === 'documents' && !record && data.documents.length >= 100) {
        throw new Error('Kapasitas maksimal 100 dokumen.');
    }
    if (collection === 'accounts' && demo) {
        delete value.password;
    }
}

function validateBudgetPayload(value, existingRecord, budgets) {
    const allocation = Number(value.allocation);
    const realized = Number(value.realized);
    if (
        !Number.isSafeInteger(allocation) ||
        !Number.isSafeInteger(realized) ||
        allocation < 0 ||
        realized < 0 ||
        allocation > 999999999999 ||
        realized > 999999999999
    ) {
        throw new Error('Pagu dan realisasi harus berupa Rupiah bulat antara 0 dan Rp999.999.999.999.');
    }
    if (realized > allocation) {
        throw new Error('Realisasi tidak boleh melebihi pagu anggaran.');
    }
    value.allocation = allocation;
    value.realized = realized;
    const targetTitle = normalizeBudgetTitle(value.title);
    const hasDuplicate = budgets.some(
        (item) =>
            item.id !== existingRecord.id &&
            String(item.year) === String(value.year) &&
            normalizeBudgetTitle(item.title) === targetTitle
    );
    if (hasDuplicate) {
        throw new Error('Bidang kegiatan sudah memiliki anggaran untuk tahun tersebut.');
    }
}

const root = document.getElementById('dashboard');
if (root) {
    await initialize(root);
}

async function initialize(rootEl) {
    const role = rootEl.dataset.role;
    const demo = rootEl.dataset.demo === 'true';
    const admin = role === 'admin';
    let service;
    let data;
    let currentPage = 1;
    let pageSize = 8;
    let activeTab = 'informasi';
    let filters = { search: '', status: '', category: '', from: '', to: '' };
    let busy = false;

    const page = location.pathname.split('/').findLast(Boolean);
    const current = ['admin', 'verifikator'].includes(page) ? 'dashboard' : page;
    const basePrefix = demo ? '/demo' : '';
    const base = `${basePrefix}/${role}`;

    rootEl.innerHTML = renderShellMarkup({ base, current, admin, demo });
    const content = rootEl.querySelector('#page-content');
    const dialog = rootEl.querySelector('dialog');
    enhanceModalDialog(dialog);

    function toast(message) {
        const el = rootEl.querySelector('#toast');
        el.textContent = message;
        el.classList.add('visible');
        setTimeout(() => el.classList.remove('visible'), 4500);
    }

    function close() {
        closeTopLayer(dialog);
    }

    function bindModalSubmit(form, onSubmit) {
        form.onsubmit = async (event) => {
            event.preventDefault();
            if (busy || !form.reportValidity()) {
                return;
            }
            busy = true;
            const submit = form.querySelector('[type=submit]');
            const originalLabel = submit.textContent;
            submit.disabled = true;
            submit.setAttribute('aria-busy', 'true');
            form.setAttribute('aria-busy', 'true');
            submit.textContent = form.dataset.busyLabel || 'Menyimpan…';
            try {
                await onSubmit(new FormData(form));
                close();
            } catch (error) {
                let box = form.querySelector('[role=alert]');
                if (!box) {
                    box = document.createElement('p');
                    box.setAttribute('role', 'alert');
                    box.className = 'notice error';
                    form.prepend(box);
                }
                box.textContent = error.message;
            } finally {
                busy = false;
                submit.disabled = false;
                submit.removeAttribute('aria-busy');
                form.removeAttribute('aria-busy');
                submit.textContent = originalLabel;
            }
        };
    }

    function modal(title, body, onSubmit) {
        dialog.innerHTML = `<div class="dialog-heading"><h2 id="dialog-title">${e(title)}</h2><button type="button" class="icon-button" data-close aria-label="Tutup dialog">×</button></div><div class="dialog-body">${body}</div>`;
        dialog.querySelector('[data-close]').onclick = close;
        dialog.showModal();
        if (onSubmit) {
            bindModalSubmit(dialog.querySelector('form'), onSubmit);
        }
    }

    async function commit(collection, record) {
        await service.save(collection, record, role);
        data = service.read();
        render();
        toast(demo ? 'Perubahan demo disimpan pada sesi browser.' : 'Perubahan berhasil disimpan.');
    }

    async function load() {
        content.innerHTML = '<output class="block skeleton">Memuat data dashboard…</output>';
        try {
            service = demo ? createDemoService() : createApiService();
            if (!demo) {
                await service.load();
            }
            data = service.read();
            render();
        } catch (error) {
            content.innerHTML = `<div class="notice error" role="alert"><h2>Data belum dapat dimuat</h2><p>${e(error.message)}</p><button data-retry>Coba lagi</button></div>`;
            content.querySelector('[data-retry]').onclick = load;
        }
    }

    bindResponsiveSidebar({
        rootEl,
        sidebarEl: rootEl.querySelector('.sidebar'),
        toggleEl: rootEl.querySelector('.mobile-toggle'),
        scrimEl: rootEl.querySelector('.scrim'),
    });

    rootEl.querySelectorAll('[data-quick-status]').forEach((button) => {
        button.onclick = () => {
            filters.status = button.dataset.quickStatus;
            currentPage = 1;
            render();
        };
    });

    function filteredComplaints() {
        return data.complaints.filter((r) => matchesComplaintFilter(r, filters, admin, demo));
    }

    function renderToolbarCategorySelect(kind) {
        if (kind === 'complaints') {
            return `<select aria-label="Filter kategori" data-filter="category"><option value="">Semua kategori</option>${renderOptions(categories, filters.category)}</select>`;
        }
        if (kind === 'accounts') {
            return `<select aria-label="Filter peran" data-filter="category"><option value="">Semua peran</option>${renderOptions(['admin', 'verifikator'], filters.category)}</select>`;
        }
        return '';
    }

    function toolbar(kind = 'complaints') {
        const searchTarget = kind === 'complaints' ? 'pengaduan' : 'data';
        const placeholder =
            kind === 'complaints'
                ? 'Cari tiket, pelapor, atau ringkasan…'
                : 'Cari judul atau nama…';
        const statusChoices = TOOLBAR_STATUS_MAP[kind] || TOOLBAR_STATUS_MAP.documents;
        const categorySelect = renderToolbarCategorySelect(kind);
        const dateRow =
            kind === 'complaints'
                ? `<div class="date-filters"><label>Dari <input type="date" data-filter="from" value="${e(filters.from)}"></label><label>Sampai <input type="date" data-filter="to" min="${e(filters.from)}" value="${e(filters.to)}"></label><button class="text-button" data-reset>Reset filter</button><span class="muted">${filteredComplaints().length} laporan ditemukan</span></div>`
                : '';

        return `<div class="table-toolbar"><label class="search-field"><span aria-hidden="true">⌕</span><input aria-label="Cari ${searchTarget}" data-filter="search" type="search" placeholder="${placeholder}" value="${e(filters.search)}"></label><select aria-label="Filter status" data-filter="status"><option value="">Semua status</option>${renderOptions(statusChoices, filters.status)}</select>${categorySelect}</div>${dateRow}`;
    }

    function pagination(total) {
        const pages = Math.max(1, Math.ceil(total / pageSize));
        currentPage = Math.min(currentPage, pages);
        const startItem = total ? (currentPage - 1) * pageSize + 1 : 0;
        const endItem = Math.min(currentPage * pageSize, total);
        const prevDisabled = currentPage <= 1 ? 'disabled' : '';
        const nextDisabled = currentPage >= pages ? 'disabled' : '';
        return `<div class="pagination"><span>Menampilkan ${startItem}–${endItem} dari ${total} data</span><div><button data-page="${currentPage - 1}" ${prevDisabled}>← Sebelumnya</button><span>${currentPage} / ${pages}</span><button data-page="${currentPage + 1}" ${nextDisabled}>Berikutnya →</button></div></div>`;
    }

    function renderComplaintRowsHtml(rows) {
        const statusHeading = admin ? 'Status' : 'Status verifikasi';
        const ownerHeading = admin ? 'Petugas' : 'Prioritas';
        const headers = [
            'Nomor tiket / Tanggal',
            'Kategori',
            'Pelapor',
            'Ringkasan pengaduan',
            statusHeading,
            ownerHeading,
            'Aksi',
        ]
            .map((col) => `<th>${col}</th>`)
            .join('');

        const bodyRows = rows
            .map((r) => {
                const ownerCell = admin
                    ? e(r.officer || 'Belum ditugaskan')
                    : badge(r.priority);
                return `<tr><td><strong class="ticket">${e(r.id)}</strong><small>${date(r.date)}</small></td><td>${e(r.category)}</td><td>${e(r.reporter)}</td><td class="summary-cell">${e(r.summary)}</td><td>${badge(r.status)}</td><td>${ownerCell}</td><td><button class="text-button" data-detail="${e(r.id)}">Detail <span aria-hidden="true">↗</span></button></td></tr>`;
            })
            .join('');

        return `<div class="table-scroll"><table><thead><tr>${headers}</tr></thead><tbody>${bodyRows}</tbody></table></div>`;
    }

    function complaintTable(recent = false) {
        const all = filteredComplaints().sort((a, b) => b.date.localeCompare(a.date));
        const pages = Math.max(1, Math.ceil(all.length / pageSize));
        currentPage = Math.min(currentPage, pages);
        const rows = all.slice((currentPage - 1) * pageSize, currentPage * pageSize);
        const headingText = recent ? 'Pengaduan terbaru' : 'Daftar pengaduan';
        const subText = admin
            ? 'Seluruh laporan yang tercatat di platform'
            : 'Laporan yang menjadi tanggung jawab Anda';
        const viewAllLink = recent
            ? `<a class="text-link" href="${base}/pengaduan">Lihat semua →</a>`
            : '';
        const tableOrEmpty = rows.length
            ? renderComplaintRowsHtml(rows)
            : empty('Tidak ada laporan yang cocok', 'Coba ubah pencarian atau rentang tanggal Anda.');

        return `<section class="panel table-panel"><div class="panel-heading"><div><h2>${headingText}</h2><p class="muted">${subText}</p></div>${viewAllLink}</div>${toolbar()}${tableOrEmpty}${pagination(all.length)}</section>`;
    }

    function summary() {
        const records = filteredComplaints();
        const count = (s) => records.filter((r) => r.status === s).length;
        if (admin) {
            const publishedCount = data.contents.filter((c) => c.status === 'Terbit').length;
            const cards = [
                stat('Total Pengaduan', records.length, '▤', 'Seluruh laporan dalam filter'),
                stat('Pengaduan Baru', count('Baru'), '↙', 'Perlu ditinjau petugas'),
                stat('Dalam Proses', count('Dalam Proses'), '◷', 'Sedang ditindaklanjuti'),
                stat('Pengaduan Selesai', count('Selesai'), '✓', 'Penanganan telah selesai'),
                stat('Dokumen JDIH', data.documents.length, '▥', 'Dari kapasitas 100 dokumen'),
                stat('Konten Terpublikasi', publishedCount, '▧', 'Informasi layanan aktif'),
            ].join('');
            return `<div class="stats">${cards}</div>`;
        }
        const verifierStatuses = [
            'Baru',
            'Menunggu Verifikasi',
            'Menunggu Kelengkapan',
            'Dalam Proses',
            'Menunggu Disposisi',
            'Selesai',
        ];
        const cards = verifierStatuses
            .map((s) => stat(s, count(s), s === 'Selesai' ? '✓' : '▤', 'Dalam penugasan Anda'))
            .join('');
        return `<div class="stats">${cards}</div>`;
    }

    function llmQuotaPanel() {
        if (!admin || !data.llm_quota) {
            return '';
        }
        const q = data.llm_quota;
        const logs = q.logs_summary || {};
        const circuitLabel = q.circuit_open ? 'Terbuka' : 'Normal';
        const failures = Number(q.consecutive_failures || 0);
        const threshold = Number(q.circuit_failure_threshold || 3);
        const circuitNote =
            q.circuit_open && q.circuit_open_until
                ? `Aktif sampai ${e(q.circuit_open_until)}`
                : `${failures}/${threshold} gagal beruntun`;
        const statusBadge = badge(q.circuit_open ? 'Gagal' : 'Aktif');
        const tokensUsed = Number(q.tokens_used || 0).toLocaleString('id-ID');
        const tokenLimit = Number(q.daily_token_limit || 0).toLocaleString('id-ID');
        const tokenPct = Number(q.token_usage_percent || 0);
        const requestsUsed = Number(q.requests_used || 0).toLocaleString('id-ID');
        const requestLimit = Number(q.daily_request_limit || 0).toLocaleString('id-ID');
        const fallbackCount = Number(logs.fallback_count || 0).toLocaleString('id-ID');
        const blockedCount = Number(logs.quota_blocked_count || 0);
        const errorCount = Number(logs.error_count || 0);

        const cards = [
            stat('Token AI Hari Ini', tokensUsed, '◎', `Batas ${tokenLimit} (${tokenPct}%)`),
            stat('Permintaan API', requestsUsed, '▤', `Batas ${requestLimit} permintaan`),
            stat('Mode Fallback', fallbackCount, '▧', `Diblokir ${blockedCount} · Error ${errorCount}`),
            stat('Circuit Breaker', circuitLabel, '◇', circuitNote),
        ].join('');

        return `<section class="panel"><div class="panel-heading"><div><h2>Kuota Token AI &amp; Fallback Harian</h2><p class="muted">Tanggal ${e(q.usage_date || '-')} (${e(q.timezone || 'Asia/Jakarta')}) · satu penghitung bersama untuk konsultasi dan analisis</p></div>${statusBadge}</div><div class="stats four">${cards}</div></section>`;
    }

    function activityPanel() {
        const list = data.activities;
        const timelineItems = list
            .map(
                (a) =>
                    `<li><span class="timeline-dot"></span><div><strong>${e(a.text)}</strong><small>${date(a.date)}</small></div></li>`
            )
            .join('');
        const bodyHtml = list.length
            ? `<ol class="timeline">${timelineItems}</ol>`
            : empty('Belum ada aktivitas', 'Perubahan penanganan akan tercatat di sini.');
        return `<section class="panel"><div class="panel-heading"><h2>Aktivitas terbaru</h2><span class="muted">${list.length} aktivitas</span></div>${bodyHtml}</section>`;
    }

    function analytics() {
        const records = filteredComplaints();
        const categoryData = categories.map((label) => ({
            label,
            value: records.filter((r) => r.category === label).length,
        }));
        const statusData = statuses.map((label) => ({
            label,
            value: records.filter((r) => r.status === label).length,
        }));
        const secondaryPanel = admin
            ? bars(
                  'Tren pencarian informasi',
                  data.searches.map((s) => ({ label: s.term, value: s.count }))
              )
            : activityPanel();
        return `${llmQuotaPanel()}<div class="charts-grid">${trend(records)}${bars('Distribusi kategori', categoryData)}</div><div class="charts-grid">${bars('Status pengaduan', statusData)}${secondaryPanel}</div>`;
    }

    function management(collection) {
        const cfg = MANAGEMENT_SETTINGS[collection];
        const all = data[collection].filter((r) => matchesCollectionFilter(r, filters));
        currentPage = Math.min(currentPage, Math.max(1, Math.ceil(all.length / pageSize)));
        const rows = all.slice((currentPage - 1) * pageSize, currentPage * pageSize);
        const headerExtras = renderCollectionHeaderExtras(collection, data, filters);
        const addDisabled =
            collection === 'documents' && data.documents.length >= 100 ? 'disabled' : '';
        const addLabel = ADD_BUTTON_LABELS[collection] || 'Tambah data';
        const filterControl =
            collection !== 'budgets'
                ? toolbar(collection)
                : `<label class="search-field"><input type="search" data-filter="search" placeholder="Cari bidang atau tahun…" aria-label="Cari anggaran" value="${e(filters.search)}"></label>`;

        const headCells = cfg.fields.map((f) => `<th>${f}</th>`).join('');
        const bodyRows = rows
            .map(
                (r) =>
                    `<tr>${cfg.row(r)}<td class="actions">${renderManagementRowActions(collection, r, demo)}</td></tr>`
            )
            .join('');
        const tableHtml = rows.length
            ? `<div class="table-scroll"><table><thead><tr>${headCells}</tr></thead><tbody>${bodyRows}</tbody></table></div>`
            : empty('Belum ada data yang cocok', 'Tambahkan data atau sesuaikan filter pencarian.');

        return `${headerExtras}<section class="panel table-panel"><div class="panel-heading"><div><h2>${cfg.title}</h2><p class="muted">${data[collection].length} data tercatat</p></div><button class="primary" data-add="${collection}" ${addDisabled}>＋ ${addLabel}</button></div>${filterControl}${tableHtml}${pagination(all.length)}</section>`;
    }

    function budgetManagement() {
        const needle = filters.search.toLowerCase();
        const all = data.budgets.filter((r) => {
            const searchMatch =
                !filters.search ||
                [r.title, String(r.year)].some((v) => v.toLowerCase().includes(needle));
            const yearMatch = !filters.year || String(r.year) === filters.year;
            return searchMatch && yearMatch;
        });
        currentPage = Math.min(currentPage, Math.max(1, Math.ceil(all.length / pageSize)));
        const rows = all.slice((currentPage - 1) * pageSize, currentPage * pageSize);
        const allocation = all.reduce((total, record) => total + Number(record.allocation), 0);
        const realized = all.reduce((total, record) => total + Number(record.realized), 0);
        const remaining = allocation - realized;
        const absorption = allocation ? Math.round((realized / allocation) * 100) : 0;
        const years = [...new Set(data.budgets.map((record) => String(record.year)))].sort(
            (a, b) => Number(b) - Number(a)
        );
        const yearOptions = [
            '<option value="">Semua tahun</option>',
            ...years.map((year) => {
                const selectedAttr = filters.year === year ? 'selected' : '';
                return `<option value="${e(year)}" ${selectedAttr}>${e(year)}</option>`;
            }),
        ].join('');

        const tableRows = rows
            .map((record) => {
                const pct = record.allocation
                    ? Math.round((record.realized / record.allocation) * 100)
                    : 0;
                return `<tr><td><strong>${e(record.title)}</strong></td><td>${e(record.year)}</td><td>${currency(record.allocation)}</td><td>${currency(record.realized)}</td><td>${pct}%</td><td class="actions"><button class="text-button" data-edit="budgets" data-id="${e(record.id)}">Edit</button><button class="text-button danger-text" data-delete="budgets" data-id="${e(record.id)}">Hapus</button></td></tr>`;
            })
            .join('');

        const statsHtml =
            stat('Total pagu', currency(allocation), '◈', 'Untuk data pada filter') +
            stat('Total realisasi', currency(realized), '✓', 'Untuk data pada filter') +
            stat('Sisa anggaran', currency(remaining), '◈', 'Pagu dikurangi realisasi') +
            stat('Penyerapan', `${absorption}%`, '▦', 'Realisasi dari pagu');
        const chartHtml = budgetComparison(
            'Pagu dan realisasi per bidang',
            all.map((record) => ({
                label: `${record.title} (${record.year})`,
                allocation: Number(record.allocation),
                realized: Number(record.realized),
            }))
        );
        const bodyHtml = rows.length
            ? `<div class="table-scroll"><table><thead><tr><th>Bidang kegiatan</th><th>Tahun</th><th>Pagu</th><th>Realisasi</th><th>Penyerapan</th><th>Aksi</th></tr></thead><tbody>${tableRows}</tbody></table></div>`
            : empty('Belum ada data yang cocok', 'Coba ubah tahun anggaran atau pencarian Anda.');

        return `<div class="stats four">${statsHtml}</div>${chartHtml}<section class="panel table-panel"><div class="panel-heading"><div><h2>Rincian anggaran</h2><p class="muted">${all.length} data pada filter</p></div><button class="primary" data-add="budgets">＋ Tambah data</button></div><div class="table-toolbar"><label>Tahun anggaran<select data-filter="year" aria-label="Filter tahun anggaran">${yearOptions}</select></label><label class="search-field"><span>Cari anggaran</span><input type="search" data-filter="search" placeholder="Cari bidang kegiatan…" aria-label="Cari anggaran" value="${e(filters.search)}"></label></div>${bodyHtml}${pagination(all.length)}</section>`;
    }

    function renderDashboardHome() {
        const heading = admin
            ? 'Layanan yang lebih baik dimulai dari sini.'
            : 'Mari tuntaskan laporan masyarakat.';
        const sub = admin
            ? 'Kelola informasi dengan transparan dan pastikan setiap suara masyarakat ditangani.'
            : 'Periksa kelengkapan, verifikasi, dan teruskan laporan sesuai kewenangan.';
        return `<div class="welcome-banner"><div><span class="welcome-symbol" aria-hidden="true">◈</span><div><h2>${heading}</h2><p>${sub}</p></div></div><a href="${base}/pengaduan">Tinjau pengaduan</a></div>${summary()}${analytics()}${complaintTable(true)}`;
    }

    function renderKnowledgeBasePanel() {
        const indexedCount = data.documents.filter((d) => d.status === 'Terindeks').length;
        const pendingCount = data.documents.filter((d) => d.status === 'Menunggu').length;
        const statsHtml =
            stat('Dokumen tersedia', data.documents.length, '▥') +
            stat('Sudah terindeks', indexedCount, '✓') +
            stat('Menunggu pemrosesan', pendingCount, '◷');
        return `${llmQuotaPanel()}<section class="panel"><h2>Kesiapan basis pengetahuan</h2><p class="muted">Dokumen JDIH dan SOP layanan menjadi sumber rujukan Asisten Hukum Virtual berbasis RAG.</p><div class="stats three">${statsHtml}</div><div class="notice">Asisten Hukum Virtual menggunakan potongan pasal JDIH dan SOP layanan yang telah berstatus Terindeks. Jalankan <code>php artisan bhima:ingest-knowledge</code> untuk memproses dokumen baru.</div><div class="actions"><a class="primary button-link" href="${base}/jdih">Kelola sumber dokumen</a><a class="button-link btn-glass" href="/konsultasi">Buka Ruang Konsultasi Warga</a></div></section>`;
    }

    function renderPreferencesPanel() {
        const modeNotice = demo
            ? 'Mode demo menggunakan penyimpanan sesi browser.'
            : 'Data operasional disimpan melalui Laravel dan dilindungi otorisasi server.';
        return `<section class="panel"><h2>Preferensi tampilan</h2><p class="muted">Pilihan berlaku pada perangkat ini.</p><form id="preferences"><label>Jumlah data per halaman<select name="pageSize">${renderOptions(['8', '16', '32'], String(pageSize))}</select></label><button class="primary" type="submit">Simpan preferensi</button></form><div class="notice">${modeNotice}</div></section>`;
    }

    const pageRenderers = {
        dashboard: renderDashboardHome,
        pengaduan: () => summary() + complaintTable(),
        konten: () => management('contents'),
        jdih: () => management('documents'),
        akun: () => management('accounts'),
        anggaran: budgetManagement,
        aktivitas: activityPanel,
        analitik: () => `<section class="panel">${toolbar()}</section>${summary()}${analytics()}`,
        pencarian: () => {
            const searchNotice = demo
                ? 'Contoh agregat pencarian masyarakat.'
                : 'Pencatatan kueri portal publik belum tersedia. Tidak ada statistik pencarian yang direkayasa.';
            return `<div class="notice">${searchNotice}</div>${bars(
                'Kata kunci yang dicari masyarakat',
                data.searches.map((s) => ({ label: s.term, value: s.count }))
            )}`;
        },
        'basis-ai': renderKnowledgeBasePanel,
        peran: () => renderRoleMatrixPanel(base),
    };

    function render() {
        const renderer = pageRenderers[current] || renderPreferencesPanel;
        content.innerHTML = renderer();
        bind();
    }

    function bind() {
        content.querySelectorAll('[data-filter]').forEach((el) => {
            const eventName = el.type === 'search' ? 'input' : 'change';
            el.addEventListener(eventName, () => {
                const selection = el.selectionStart;
                filters[el.dataset.filter] = el.value;
                if (filters.from && filters.to && filters.to < filters.from) {
                    filters.to = filters.from;
                }
                currentPage = 1;
                render();
                const replacement = content.querySelector(`[data-filter="${el.dataset.filter}"]`);
                replacement?.focus();
                if (el.type === 'search') {
                    replacement?.setSelectionRange(selection, selection);
                }
            });
        });

        content.querySelector('[data-reset]')?.addEventListener('click', () => {
            filters = { search: '', status: '', category: '', from: '', to: '' };
            currentPage = 1;
            render();
        });

        content.querySelectorAll('[data-page]').forEach((el) => {
            el.onclick = () => {
                currentPage = Number(el.dataset.page);
                render();
            };
        });

        content.querySelectorAll('[data-detail]').forEach((el) => {
            el.onclick = () => showDetail(el.dataset.detail);
        });

        content.querySelectorAll('[data-add]').forEach((el) => {
            el.onclick = () => editor(el.dataset.add);
        });

        content.querySelectorAll('[data-edit]').forEach((el) => {
            el.onclick = () => {
                const existing = data[el.dataset.edit].find((r) => r.id === el.dataset.id);
                editor(el.dataset.edit, existing);
            };
        });

        content.querySelectorAll('[data-process-document]').forEach((el) => {
            el.onclick = () => processDocument(el.dataset.processDocument);
        });

        content.querySelectorAll('[data-delete]').forEach((el) => {
            el.onclick = () => {
                modal(
                    'Hapus data?',
                    '<p>Data ini akan dihapus dari daftar. Pastikan data tidak lagi diperlukan.</p><form><div class="form-actions"><button type="button" data-cancel autofocus>Batal</button><button class="danger-button" type="submit">Ya, hapus data</button></div></form>',
                    async () => {
                        await service.remove(el.dataset.delete, el.dataset.id, role);
                        data = service.read();
                        render();
                        toast('Data dihapus.');
                    }
                );
            };
        });

        content.querySelectorAll('[data-content-tab]').forEach((el) => {
            el.onclick = () => {
                filters.search = el.dataset.contentTab === 'Semua' ? '' : el.dataset.contentTab;
                currentPage = 1;
                render();
            };
        });

        content.querySelector('#preferences')?.addEventListener('submit', (event) => {
            event.preventDefault();
            pageSize = Number(new FormData(event.target).get('pageSize'));
            toast('Preferensi tampilan disimpan untuk sesi halaman ini.');
        });
    }

    function processDocument(id) {
        const record = data.documents.find((r) => r.id === id);
        if (!record) {
            return;
        }
        modal(
            'Proses indeks dokumen',
            `<p>BHIMA akan mengekstrak teks dan memperbarui indeks untuk <strong>${e(record.title)}</strong>. Hasil lama tetap tidak dapat dirujuk hingga proses berhasil.</p><p class="muted">PDF scan atau tanpa teks akan ditandai gagal dan memerlukan peninjauan; OCR belum tersedia.</p><form data-busy-label="Memproses dokumen…"><label class="confirm-check"><input type="checkbox" required> Saya mengonfirmasi bahwa dokumen dan metadata telah diperiksa.</label><div class="form-actions"><button type="button" data-cancel>Batal</button><button class="primary" type="submit">Proses indeks</button></div></form>`,
            async () => {
                const result = await service.processDocument(id);
                data = service.read();
                render();
                toast(result.message);
            }
        );
    }

    dialog.addEventListener('click', (event) => {
        if (event.target.closest('[data-cancel]')) {
            close();
        }
    });

    function editor(collection, record) {
        const r = record || {};
        const formInner = buildEditorFormMarkup(collection, record, demo);
        const modalTitle = record ? 'Edit data' : 'Tambah data';
        modal(
            modalTitle,
            `<form>${formInner}<label class="confirm-check"><input type="checkbox" required> Saya telah memeriksa data dan menyetujui penyimpanan.</label><div class="form-actions"><button type="button" data-cancel>Batal</button><button class="primary" type="submit">Konfirmasi & simpan</button></div></form>`,
            async (form) => {
                const value = Object.fromEntries(form.entries());
                validateAndNormalizeEditorPayload(collection, value, record, data, demo);
                const today = new Date().toISOString().slice(0, 10);
                const nextId = r.id || `${collection[0].toUpperCase()}-${crypto.randomUUID()}`;
                await commit(collection, {
                    ...r,
                    ...value,
                    id: nextId,
                    updated: today,
                    created: r.created || today,
                });
            }
        );
    }

    function showDetail(id) {
        const record = data.complaints.find((item) => item.id === id);
        if (!record) {
            return;
        }
        activeTab = 'informasi';

        function bindDetail() {
            dialog.querySelectorAll('[data-tab]').forEach((el) => {
                el.onclick = () => {
                    activeTab = el.dataset.tab;
                    dialog.querySelector('.dialog-body').innerHTML = renderDetailModalBody(
                        record,
                        activeTab,
                        admin,
                        demo,
                        role
                    );
                    bindDetail();
                };
            });
            dialog.querySelectorAll('[data-action]').forEach((el) => {
                el.onclick = () => action(record, el.dataset.action);
            });
        }

        modal('Detail pengaduan', renderDetailModalBody(record, activeTab, admin, demo, role));
        bindDetail();
    }

    function action(record, kind) {
        const noteLabel =
            kind === 'reject'
                ? 'Alasan penolakan (tampil ke pelapor)'
                : 'Catatan / alasan tindakan';
        const extra = buildActionExtraFields(kind, record, data.accounts);
        const noteField = renderTextarea(
            noteLabel,
            'note',
            '',
            'required minlength="5" maxlength="5000"'
        );
        close();
        modal(
            ACTION_NAMES[kind],
            `<p>Perubahan akan dicatat pada riwayat penanganan tiket <strong>${e(record.id)}</strong>.</p><form>${extra}${noteField}<label class="confirm-check"><input type="checkbox" required> Saya mengonfirmasi tindakan ini sesuai kewenangan dan hasil pemeriksaan.</label><div class="form-actions"><button type="button" data-cancel>Batal</button><button class="primary" type="submit">Konfirmasi tindakan</button></div></form>`,
            async (form) => {
                const input = Object.fromEntries(form.entries());
                const followUpFile = form.get('follow_up_file');
                validateActionSubmission(kind, input, followUpFile, record);
                if (demo) {
                    delete input.follow_up_file;
                    const updated = buildDemoUpdatedComplaint(
                        record,
                        kind,
                        input,
                        followUpFile,
                        role
                    );
                    await commit('complaints', updated);
                } else {
                    await commit('complaints', { id: record.id, action: kind, ...input });
                }
            }
        );
    }

    await load();
}
