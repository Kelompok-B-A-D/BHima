import { escape as e } from '../dashboard/ui';
import { hideDiscreteElement, showDiscreteElement } from '../components/motion';

const FALLBACK_BANNER_MESSAGE =
    'Layanan analisis AI sedang dibatasi. Berikut rekomendasi pasal dari katalog JDIH.';

const SANKSI_BADGE_MAP = {
    pidana: 'bg-[#FFDAD6] text-[#93000A] border-[#BA1A1A]/30',
    administratif: 'bg-[#D6E3FF] text-[#00468D] border-[#AEC6FF]',
    perdata: 'bg-[#FEF3C7] text-[#78350F] border-[#FDE68A]',
    lainnya: 'bg-[#EFF4FB] text-[#171C21] border-[#DEE3EA]',
};

function isMessageFallback(msg, topMeta = null) {
    return (
        topMeta?.mode === 'fallback' ||
        msg?.legal_analysis?.meta?.mode === 'fallback' ||
        msg?.retrieval_meta?.mode === 'fallback'
    );
}

function formatTime(isoString) {
    if (!isoString) return 'Baru saja';
    try {
        return new Date(isoString).toLocaleTimeString('id-ID', {
            hour: '2-digit',
            minute: '2-digit',
        });
    } catch {
        return 'Baru saja';
    }
}

function normalizeSpacedEmDashes(line) {
    if (!line.includes('\u2014')) return line;
    return line.split('\u2014').reduce((acc, part, idx) => {
        if (idx === 0) return part;
        if (/\s$/.test(acc) && /^\s/.test(part)) {
            return `${acc.trimEnd()} - ${part.trimStart()}`;
        }
        return `${acc}\u2014${part}`;
    }, '');
}

function formatAssistantLine(rawLine) {
    const trimmed = normalizeSpacedEmDashes(rawLine).trim();
    if (!trimmed) return '';
    if (/^\([a-d]\)\s+/i.test(trimmed)) {
        return `<h4 class="stitch-answer-section-title">${e(trimmed)}</h4>`;
    }
    if (trimmed.startsWith('Penting:')) {
        return `<div class="bg-[#FEF3C7] border border-[#FDE68A] p-3.5 rounded-xl text-xs text-[#92400E] font-medium my-2">${e(trimmed)}</div>`;
    }
    if (trimmed.startsWith('Penjelasan di atas bersifat informasi') || trimmed.startsWith('Catatan:')) {
        return `<p class="stitch-answer-disclaimer">${e(trimmed)}</p>`;
    }
    if (/^[-•]\s+/.test(trimmed) || /^\d+\.\s+/.test(trimmed)) {
        return `<p class="stitch-answer-list-item">${e(trimmed)}</p>`;
    }
    return `<p>${e(trimmed)}</p>`;
}

function formatAssistantBody(rawText) {
    return String(rawText || '')
        .split('\n')
        .map(formatAssistantLine)
        .filter(Boolean)
        .join('');
}

function getBubbleSizingClasses(text) {
    const clean = String(text || '').trim();
    const len = clean.length;
    const lineCount = clean.split('\n').filter((l) => l.trim().length > 0).length;

    if (len <= 70 && lineCount <= 1) {
        return 'inline-block w-fit max-w-[85%] sm:max-w-md px-3.5 py-2';
    }
    if (len <= 200 && lineCount <= 3) {
        return 'inline-block w-fit max-w-[90%] sm:max-w-lg px-3.5 py-2.5 sm:px-4 sm:py-3';
    }
    return 'inline-block w-fit max-w-[95%] sm:max-w-2xl p-3.5 sm:p-4 md:p-5';
}

function resolveAssistantStatusBadge(isOutOfScope, fallbackActive) {
    if (isOutOfScope) {
        return '<span class="px-2.5 py-0.5 bg-[#FEF3C7] text-[#92400E] border border-[#F5D07A] rounded-full text-xs font-bold">Diarahkan ke Petugas</span>';
    }
    if (fallbackActive) {
        return '<span class="px-2.5 py-0.5 bg-[#FEF3C7] text-[#92400E] border border-[#F5D07A] rounded-full text-xs font-bold">Rekomendasi Katalog JDIH</span>';
    }
    return '<span class="px-2.5 py-0.5 bg-[#DCFCE7] text-[#166534] rounded-full text-xs font-bold">Penalaran Peraturan Terverifikasi</span>';
}

function renderRujukanItem(r) {
    const amendedBadge =
        r.status_berlaku === 'diubah' && r.diubah_oleh
            ? `<span class="mt-1 inline-block px-2 py-0.5 rounded-md bg-[#FEF3C7] text-[#78350F] text-[10px] font-bold">Diubah oleh: ${e(r.diubah_oleh)}</span>`
            : '';
    const officialLink = r.tautan_resmi
        ? `<a href="${e(r.tautan_resmi)}" target="_blank" rel="noopener noreferrer" class="text-[11px] font-bold text-[#0F766E] hover:underline inline-flex items-center gap-1">
            <span class="material-symbols-outlined text-[13px]" aria-hidden="true">verified</span>
            <span>Cek Sumber Resmi JDIH</span>
           </a>`
        : '';

    return `
        <div class="min-h-[44px] p-3 rounded-2xl bg-[#EFF4FB] border border-[#DEE3EA] flex flex-col justify-between gap-2">
            <a
                href="${e(r.tautan || '#jdih-reference-panel')}"
                target="_blank"
                rel="noopener"
                class="flex items-start justify-between gap-2 no-underline group"
            >
                <div class="min-w-0">
                    <span class="text-[11px] font-bold text-[#005AB3] block uppercase tracking-wide">${e(r.nomor_tahun || '-')}</span>
                    <span class="text-xs font-bold text-[#171C21] block truncate group-hover:text-[#00468D]" title="${e(r.dokumen || '')}">${e(r.dokumen || '')}</span>
                    ${amendedBadge}
                </div>
                <span class="material-symbols-outlined text-[16px] text-[#005AB3] shrink-0 mt-0.5" aria-hidden="true">open_in_new</span>
            </a>
            ${officialLink}
        </div>
    `;
}

function renderRujukanList(rujukan) {
    if (!rujukan.length) {
        return '<p class="text-xs text-[#414754] italic bg-[#EFF4FB] p-3 rounded-2xl border border-[#DEE3EA]">Belum ada rujukan undang-undang yang cocok di atas ambang kemiripan.</p>';
    }
    return `<div class="grid grid-cols-1 min-[641px]:grid-cols-2 gap-2.5">${rujukan.map(renderRujukanItem).join('')}</div>`;
}

function renderPasalItem(p) {
    return `
        <div class="p-3.5 rounded-2xl bg-[#EFF4FB] border border-[#DEE3EA] space-y-1.5">
            <div class="flex items-center justify-between gap-2 flex-wrap">
                <span class="text-xs font-bold text-[#005AB3] flex items-center gap-1.5">
                    <span class="material-symbols-outlined text-[16px]" aria-hidden="true">gavel</span>
                    ${e(p.pasal || '')}
                </span>
                <span class="text-[11px] font-semibold text-[#414754]">${e(p.dokumen || '')}</span>
            </div>
            <p class="text-xs text-[#171C21] leading-relaxed">${e(p.penjelasan_awam || '')}</p>
            <p class="text-[11px] text-[#414754] leading-relaxed border-t border-[#DEE3EA] pt-1.5">
                <strong class="text-[#0F766E]">Keterkaitan Kronologi:</strong> ${e(p.alasan_terkait_kronologi || '')}
            </p>
        </div>
    `;
}

function renderPasalList(pasalRelevan) {
    if (!pasalRelevan.length) {
        return '<p class="text-xs text-[#414754] italic bg-[#EFF4FB] p-3 rounded-2xl border border-[#DEE3EA]">Tidak ditemukan pasal yang berpotensi terkait pada konteks dokumen.</p>';
    }
    return `<div class="space-y-2.5">${pasalRelevan.map(renderPasalItem).join('')}</div>`;
}

function renderSanksiItem(s) {
    const jenisKey = String(s.jenis || 'lainnya').toLowerCase();
    const badgeCls = SANKSI_BADGE_MAP[jenisKey] || SANKSI_BADGE_MAP.lainnya;
    return `
        <div class="p-3.5 rounded-2xl bg-white border border-[#DEE3EA] space-y-1">
            <div class="flex items-center justify-between gap-2 flex-wrap">
                <span class="text-xs font-bold text-[#171C21]">${e(s.pasal || '')} <span class="font-medium text-[#414754]">• ${e(s.dokumen || '')}</span></span>
                <span class="px-2.5 py-0.5 rounded-full border text-[10px] font-bold uppercase ${badgeCls}">
                    ${e(jenisKey)}
                </span>
            </div>
            <p class="text-xs text-[#414754] leading-relaxed">${e(s.bunyi_sanksi_ringkas || '')}</p>
        </div>
    `;
}

function renderSanksiList(ancamanSanksi) {
    if (!ancamanSanksi.length) {
        return '<p class="text-xs text-[#414754] italic bg-[#EFF4FB] p-3 rounded-2xl border border-[#DEE3EA]">Tidak tercantum dalam potongan pasal yang ditemukan.</p>';
    }
    return `<div class="space-y-2">${ancamanSanksi.map(renderSanksiItem).join('')}</div>`;
}

function buildEscalationUrl({ sessionId, messageId, chronology, pasalRelevan, ancamanSanksi, rujukan }) {
    const params = new URLSearchParams();
    if (sessionId) params.set('session_id', sessionId);
    if (messageId) params.set('message_id', String(messageId));
    if (chronology) params.set('chronology', chronology);
    if (pasalRelevan.length > 0) {
        const summaryLines = pasalRelevan.map((p) => `- ${p.pasal} (${p.dokumen}): ${p.penjelasan_awam}`);
        ancamanSanksi.forEach((s) => {
            summaryLines.push(`- Estimasi Sanksi ${s.pasal} [${String(s.jenis).toUpperCase()}]: ${s.bunyi_sanksi_ringkas}`);
        });
        params.set('pasal_ringkas', summaryLines.join('\n'));
    }
    if (rujukan.length > 0) {
        params.set(
            'rujukan',
            rujukan.map((r) => `${r.dokumen} (${r.nomor_tahun}) - ${r.tautan}`).join('\n')
        );
    }
    return `/pengaduan/buat?${params.toString()}`;
}

initLiquidHeaderDrawer();

const root = document.getElementById('consultation-app');
if (root) {
    initConsultationApp(root);
}

const berandaRoot = document.getElementById('beranda-app');
if (berandaRoot) {
    initBerandaApp(berandaRoot);
}

function initLiquidHeaderDrawer() {
    const mobileMenuBtn = document.getElementById('beranda-mobile-menu-btn');
    const mobileMenuIcon = document.getElementById('beranda-mobile-menu-icon');
    const mobileDrawer = document.getElementById('beranda-mobile-drawer');
    if (!mobileMenuBtn || !mobileDrawer) return;

    function isDrawerOpen() {
        return !mobileDrawer.hidden && !('closing' in mobileDrawer.dataset);
    }

    function setDrawerOpen(isOpen) {
        if (isOpen) {
            showDiscreteElement(mobileDrawer);
        } else {
            hideDiscreteElement(mobileDrawer);
        }
        mobileMenuBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        if (mobileMenuIcon) {
            mobileMenuIcon.textContent = isOpen ? 'close' : 'menu';
        }
    }

    mobileMenuBtn.addEventListener('click', () => {
        setDrawerOpen(!isDrawerOpen());
    });

    mobileDrawer.querySelectorAll('[data-beranda-drawer-link]').forEach((link) => {
        link.addEventListener('click', () => setDrawerOpen(false));
    });

    document.addEventListener('click', (event) => {
        if (!isDrawerOpen()) return;
        const target = event.target;
        if (!mobileDrawer.contains(target) && !mobileMenuBtn.contains(target)) {
            setDrawerOpen(false);
        }
    });

    window.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && isDrawerOpen()) {
            setDrawerOpen(false);
            mobileMenuBtn.focus();
        }
    });
}

function collectUniqueSidebarDocs(citations) {
    const uniqueDocs = [];
    const seenKeys = new Set();
    for (const c of citations) {
        const key = c.document_key || c.document_name;
        if (!seenKeys.has(key)) {
            seenKeys.add(key);
            uniqueDocs.push(c);
        }
        if (uniqueDocs.length >= 3) break;
    }
    return uniqueDocs;
}

function renderSidebarReferenceCard(c) {
    const isSop = c.category === 'SOP';
    const accentBarClass = isSop ? 'bg-[#0F766E]' : 'bg-[#1E3A8A]';
    const iconBoxClass = isSop ? 'bg-[#E6F5F3] text-[#0F766E]' : 'bg-[#E6F0FC] text-[#1E3A8A]';
    const eyebrowClass = isSop ? 'text-[#0F766E]' : 'text-[#1E3A8A]';
    const iconName = isSop ? 'account_tree' : 'menu_book';
    const scorePct = (Number(c.score || 0) * 100).toFixed(1);
    const detailUrl = c.source_url || '#jdih-reference-panel';
    const officialUrl = c.source_page_url || c.source_url || detailUrl;
    const openLabel = c.source_page_url ? 'Sumber Resmi' : 'Buka';
    const statusBadge =
        c.status_berlaku === 'diubah' && c.diubah_oleh
            ? `<span class="mt-1 inline-block rounded-full border border-[#F5D07A] bg-[#FEF3C7] px-2 py-0.5 text-[10px] font-bold text-[#92400E]">Diubah: ${e(c.diubah_oleh)}</span>`
            : '';

    return `
        <div class="group relative flex flex-col overflow-hidden rounded-[20px] border border-[#DCE4F0] bg-white shadow-[0_6px_18px_rgba(20,30,80,0.05)]">
            <span class="h-1 w-full ${accentBarClass}" aria-hidden="true"></span>
            <div class="flex flex-1 flex-col gap-3 p-4">
                <div class="flex items-start gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-[14px] ${iconBoxClass}">
                        <span class="material-symbols-outlined text-[20px]" aria-hidden="true">${iconName}</span>
                    </span>
                    <div class="min-w-0 flex-1">
                        <span class="block text-[11px] font-bold uppercase tracking-wider ${eyebrowClass}">
                            ${e(c.document_number || c.category || 'JDIH')} (${e(c.document_year || '-')})
                        </span>
                        <h3 class="mt-0.5 text-sm font-bold leading-snug text-[#0B1020]" title="${e(c.document_name)}">
                            ${e(c.document_name)}
                        </h3>
                        <div class="mt-1.5 flex flex-wrap items-center gap-1.5 text-[11px] font-semibold text-[#4A5366]">
                            <span class="rounded-full bg-[#F4F7FC] border border-[#DCE4F0] px-2 py-0.5 text-[10px] font-bold text-[#0B1020]">
                                ${e(c.article_label || 'Pasal Terkait')}
                            </span>
                            <span>Relevansi ${scorePct}%</span>
                        </div>
                        ${statusBadge}
                    </div>
                </div>
                <div class="mt-auto flex items-center gap-2 pt-1">
                    <a
                        href="${e(detailUrl)}"
                        target="_blank"
                        rel="noopener"
                        class="btn-primary !min-h-[44px] flex-1 px-3 text-xs flex items-center justify-center gap-1.5"
                    >
                        <span class="material-symbols-outlined text-[16px]" aria-hidden="true">visibility</span>
                        <span>Baca Pasal</span>
                    </a>
                    <a
                        href="${e(officialUrl)}"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="btn-glass !min-h-[44px] px-3.5 text-xs flex items-center justify-center gap-1"
                    >
                        <span class="material-symbols-outlined text-[16px]" aria-hidden="true">open_in_new</span>
                        <span>${e(openLabel)}</span>
                    </a>
                </div>
            </div>
        </div>
    `;
}

function updateRightSidebarReferences(jdihSidebarList, citations = []) {
    if (!jdihSidebarList || !Array.isArray(citations) || citations.length === 0) {
        return;
    }
    const uniqueDocs = collectUniqueSidebarDocs(citations);
    jdihSidebarList.innerHTML = uniqueDocs.map(renderSidebarReferenceCard).join('');
}

function renderSourceCitationItem(c) {
    const scorePct = (Number(c.score || 0) * 100).toFixed(1);
    const isSop = c.category === 'SOP';
    const iconName = isSop ? 'description' : 'account_balance';
    const badgeBg = isSop ? 'bg-[#9CF2E8] text-[#00504A]' : 'bg-[#D6E3FF] text-[#00468D]';
    const badgeLabel = isSop ? 'SOP Layanan' : 'Dokumen JDIH';

    return `
        <div class="p-3.5 bg-[#EFF4FB]/90 rounded-2xl border border-[#DEE3EA] space-y-2">
            <div class="flex items-center justify-between flex-wrap gap-2">
                <span class="text-xs min-[641px]:text-sm font-bold text-[#005AB3] flex items-center gap-1.5">
                    <span class="material-symbols-outlined text-[#005AB3] text-[18px] shrink-0" aria-hidden="true">${iconName}</span>
                    <span>${e(c.document_number || c.document_key)} • Tahun ${e(c.document_year || '-')}</span>
                </span>
                <div class="flex items-center gap-1.5 flex-wrap">
                    <span class="px-2.5 py-0.5 ${badgeBg} rounded-full text-[11px] font-bold">${badgeLabel}</span>
                    <span class="px-2.5 py-0.5 bg-white border border-[#DEE3EA] text-[#0F766E] rounded-full text-[11px] font-bold">
                        Relevansi ${scorePct}%
                    </span>
                </div>
            </div>
            <p class="text-xs min-[641px]:text-sm text-[#171C21] font-bold">
                ${e(c.document_name)}
            </p>
            <div class="bg-white p-3 rounded-xl border border-[#DEE3EA] space-y-1.5">
                <div class="flex items-center justify-between gap-2 flex-wrap">
                    <span class="text-[11px] text-[#0F766E] uppercase font-bold tracking-wide">
                        Kutipan ${e(c.article_label)}:
                    </span>
                    <a
                        href="${e(c.source_url)}"
                        target="_blank"
                        rel="noopener"
                        class="min-h-[44px] px-2.5 text-xs font-bold text-[#005AB3] hover:text-[#00468D] hover:underline inline-flex items-center gap-1"
                    >
                        <span>Buka Sumber (${e(c.document_key)})</span>
                        <span class="material-symbols-outlined text-[14px]" aria-hidden="true">open_in_new</span>
                    </a>
                </div>
                <p class="text-xs text-[#171C21] italic leading-relaxed">"${e(String(c.excerpt || '').trim())}"</p>
            </div>
        </div>
    `;
}

function renderOutOfScopeSources() {
    return `
        <details class="w-fit max-w-[96%] min-[641px]:max-w-xl bg-white rounded-2xl border border-[#FDE68A] shadow-sm overflow-hidden mt-1.5">
            <summary class="min-h-[44px] bg-[#FEF3C7] text-[#78350F] px-4 py-2.5 flex flex-wrap items-center justify-between gap-2.5 cursor-pointer select-none">
                <div class="flex items-center gap-2">
                    <span class="material-symbols-outlined text-[18px] text-[#92400E] shrink-0" aria-hidden="true">warning</span>
                    <span class="text-xs font-bold text-[#78350F]">
                        Sumber Rujukan (0 Pasal di Atas Ambang Kemiripan)
                    </span>
                </div>
                <span class="px-2.5 py-0.5 rounded-full bg-white text-[#78350F] border border-[#FDE68A] text-[11px] font-bold">
                    Di Luar Cakupan
                </span>
            </summary>
            <div class="p-4 bg-white text-xs text-[#414754] leading-relaxed">
                <p>
                    Sistem tidak menemukan potongan pasal JDIH atau SOP layanan yang melewati ambang kemiripan minimum untuk kronologi ini. Sesuai standar keamanan BHIMA, asisten tidak mengarang pasal atau substansi hukum.
                </p>
            </div>
        </details>
    `;
}

function renderSourcesSection(citations = [], retrievalMeta = {}) {
    const count = Array.isArray(citations) ? citations.length : 0;
    const isOutOfScope = retrievalMeta?.status === 'out_of_scope' || count === 0;
    if (isOutOfScope) {
        return renderOutOfScopeSources();
    }

    const topScorePct = (Math.max(...citations.map((c) => Number(c.score || 0))) * 100).toFixed(1);
    const primaryUrl = citations[0]?.source_url || '#jdih-reference-panel';
    const itemsHtml = citations.map(renderSourceCitationItem).join('');

    return `
        <details class="w-full max-w-2xl bg-white rounded-[24px] border border-[#DCE4F0] shadow-[0_8px_24px_rgba(20,30,80,0.05)] overflow-hidden mt-1.5">
            <summary class="min-h-[48px] bg-[#1E3A8A] text-white px-4 py-3 flex flex-wrap items-center justify-between gap-3 cursor-pointer select-none">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span class="material-symbols-outlined text-[21px] text-[#F2D8B3] shrink-0" aria-hidden="true">balance</span>
                    <div class="min-w-0">
                        <h3 class="text-xs min-[641px]:text-sm font-bold tracking-tight text-white">
                            Sumber Rujukan &amp; Analisis Pasal (${count} Dokumen)
                        </h3>
                        <p class="text-[11px] text-[#E2ECFF]">
                            Klik untuk membuka kutipan pasal JDIH &amp; SOP Layanan
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-2 ml-auto">
                    <span class="px-2.5 py-0.5 rounded-full bg-white/15 text-white border border-white/25 text-[11px] font-bold tracking-wide">
                        Relevansi ${topScorePct}%
                    </span>
                    <span class="material-symbols-outlined text-[18px] text-white transition-transform summary-chevron" aria-hidden="true">expand_more</span>
                </div>
            </summary>
            <div class="p-4 min-[641px]:p-5 space-y-3.5 bg-white">
                ${itemsHtml}

                <div class="p-3 bg-[#F4F7FC] border border-[#DCE4F0] rounded-[16px] flex items-start gap-2.5">
                    <span class="material-symbols-outlined text-[#4A5366] text-[18px] shrink-0 mt-0.5" aria-hidden="true">info</span>
                    <p class="text-xs text-[#4A5366] leading-relaxed">
                        <strong class="text-[#0B1020] font-bold">Pemberitahuan Resmi:</strong>
                        Hasil analisis diproses langsung dari basis data regulasi JDIH dan SOP layanan publik. Informasi ini bersifat edukasi hukum awal dan bukan nasihat hukum resmi.
                    </p>
                </div>

                <div class="pt-1 flex flex-col min-[641px]:flex-row min-[641px]:flex-wrap gap-2 items-stretch min-[641px]:items-center">
                    <a
                        class="btn-primary !min-h-[44px] flex-1 flex items-center justify-center gap-2 py-2.5 px-4 text-xs min-[641px]:text-sm text-center"
                        href="${e(primaryUrl)}"
                        target="_blank"
                        rel="noopener"
                    >
                        <span class="material-symbols-outlined text-[18px]" aria-hidden="true">menu_book</span>
                        <span>Lihat Dokumen Rujukan Lengkap</span>
                    </a>
                    <div class="flex items-center gap-2">
                        <a
                            class="btn-glass !min-h-[44px] flex-1 min-[641px]:flex-initial flex items-center justify-center gap-1.5 py-2.5 px-4 text-xs min-[641px]:text-sm"
                            href="#posbakum-panel"
                        >
                            <span class="material-symbols-outlined text-[18px] text-[#0066CC]" aria-hidden="true">support_agent</span>
                            <span>Posbakum</span>
                        </a>
                        <button
                            type="button"
                            data-copy-answer="1"
                            aria-label="Salin Ringkasan Jawaban"
                            class="press-scale w-11 h-11 rounded-full bg-white border border-[#CBD5E4] text-[#4A5366] hover:text-[#0066CC] hover:bg-[#E6F0FC] transition-colors flex items-center justify-center shrink-0"
                            title="Salin Ringkasan Jawaban"
                        >
                            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">content_copy</span>
                        </button>
                    </div>
                </div>
            </div>
        </details>
    `;
}

function renderAnalysisNoticeBanners(isFallback, isError, catatan) {
    const fallbackHtml = isFallback
        ? `<output class="p-3.5 rounded-2xl bg-[#FEF3C7] border border-[#F5D07A] text-xs text-[#92400E] font-semibold flex items-start gap-2.5"><span class="material-symbols-outlined text-[18px] text-[#92400E] shrink-0 mt-0.5" aria-hidden="true">library_books</span><span>${e(FALLBACK_BANNER_MESSAGE)}</span></output>`
        : '';
    const errorHtml = isError
        ? `<div role="alert" class="p-3 rounded-2xl bg-[#FEF3C7] border border-[#FDE68A] text-xs text-[#78350F] font-bold">${e(FALLBACK_BANNER_MESSAGE)}</div>`
        : '';
    const catatanHtml = !isError && catatan
        ? `<div class="p-3 rounded-2xl bg-[#D6E3FF]/35 border border-[#AEC6FF] text-xs text-[#171C21] leading-relaxed">${e(catatan)}</div>`
        : '';
    return { fallbackHtml, errorHtml, catatanHtml };
}

function renderLegalAnalysisCard(analysis, msg, sessionId, lastUserChronology) {
    if (!analysis || typeof analysis !== 'object') {
        return '';
    }

    const rujukan = Array.isArray(analysis.rujukan) ? analysis.rujukan : [];
    const pasalRelevan = Array.isArray(analysis.pasal_relevan) ? analysis.pasal_relevan : [];
    const ancamanSanksi = Array.isArray(analysis.ancaman_sanksi) ? analysis.ancaman_sanksi : [];
    const perluEskalasi = Boolean(analysis.perlu_eskalasi);
    const catatan = String(analysis.catatan || '').trim();
    const sanctionLabel = String(
        analysis.meta?.sanction_label || 'berdasarkan bunyi pasal, bukan prediksi putusan'
    );
    const disclaimer = String(
        analysis.meta?.disclaimer ||
            'Informasi umum untuk edukasi awal warga, bukan nasihat hukum resmi maupun putusan pengadilan.'
    );
    const isFallback = analysis.meta?.mode === 'fallback';
    const isError = analysis.meta?.status === 'error' && !isFallback;

    const escalationUrl = buildEscalationUrl({
        sessionId,
        messageId: msg?.id,
        chronology: lastUserChronology,
        pasalRelevan,
        ancamanSanksi,
        rujukan,
    });
    const escalationButtonClass =
        'btn-primary w-full min-[641px]:w-auto flex items-center justify-center gap-2 px-6 py-2.5 text-xs min-[641px]:text-sm no-underline';
    const sourceBadge = isFallback
        ? '<span class="px-2.5 py-1 rounded-full bg-[#FEF3C7] text-[#92400E] border border-[#F5D07A] text-xs font-bold">Katalog JDIH</span>'
        : '<span class="px-2.5 py-1 rounded-full bg-white/15 text-white border border-white/25 text-xs font-bold">Analisis AI</span>';
    const escalationBadge = perluEskalasi
        ? '<span class="px-3 py-1 rounded-full bg-[#FEF3C7] text-[#92400E] border border-[#F5D07A] text-xs font-bold">Disarankan Eskalasi</span>'
        : '<span class="px-3 py-1 rounded-full bg-[#DCFCE7] text-[#166534] text-xs font-bold">Terkendali</span>';
    const cardBorderClass = perluEskalasi ? 'border-[#0066CC]/45' : 'border-[#DCE4F0]';
    const cardTitle = isFallback
        ? 'Rekomendasi Pasal dari Katalog JDIH'
        : 'Ringkasan Validasi Regulasi &amp; Estimasi Sanksi';
    const escalationPromptClass = perluEskalasi ? 'text-[#78350F]' : 'text-[#414754]';
    const escalationPromptText = perluEskalasi
        ? 'Permasalahan ini disarankan untuk dieskalasi ke petugas verifikator pengaduan.'
        : 'Ingin melaporkan kendala ini secara resmi ke petugas verifikator?';
    const { fallbackHtml, errorHtml, catatanHtml } = renderAnalysisNoticeBanners(
        isFallback,
        isError,
        catatan
    );

    return `
        <section
            class="legal-analysis-card w-full max-w-2xl bg-white rounded-[24px] border ${cardBorderClass} shadow-[0_12px_28px_rgba(20,30,80,0.06)] overflow-hidden mt-1.5"
            aria-label="Hasil Analisis Pasal dan Estimasi Ancaman Sanksi"
        >
            <div class="bg-[#1E3A8A] text-white px-4 py-3 flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="material-symbols-outlined text-[20px] text-[#F2D8B3] shrink-0" aria-hidden="true">assignment_turned_in</span>
                    <h3 class="text-xs min-[641px]:text-sm font-bold text-white truncate">
                        ${cardTitle}
                    </h3>
                </div>
                <div class="flex items-center gap-2 flex-wrap">
                    ${sourceBadge}
                    ${escalationBadge}
                </div>
            </div>

            <div class="p-4 min-[641px]:p-5 space-y-4">
                ${fallbackHtml}
                ${errorHtml}

                <div class="space-y-2">
                    <h4 class="text-xs font-extrabold uppercase tracking-wider text-[#005AB3] flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-[16px]" aria-hidden="true">menu_book</span>
                        Rujukan Undang-Undang &amp; Regulasi (${rujukan.length})
                    </h4>
                    ${renderRujukanList(rujukan)}
                </div>

                <div class="space-y-2">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <h4 class="text-xs font-extrabold uppercase tracking-wider text-[#005AB3] flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-[16px]" aria-hidden="true">fact_check</span>
                            Pasal yang Berpotensi Terkait (${pasalRelevan.length})
                        </h4>
                        <span class="text-[11px] font-semibold text-[#414754]">Berdasarkan kronologi, bukan putusan pelanggaran</span>
                    </div>
                    ${renderPasalList(pasalRelevan)}
                </div>

                <div class="space-y-2">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <h4 class="text-xs font-extrabold uppercase tracking-wider text-[#005AB3] flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-[16px]" aria-hidden="true">gavel</span>
                            Estimasi Ancaman Sanksi
                        </h4>
                        <span class="px-2.5 py-0.5 rounded-full bg-[#FEF3C7] text-[#78350F] border border-[#FDE68A] text-[10px] font-bold">
                            ${e(sanctionLabel)}
                        </span>
                    </div>
                    ${renderSanksiList(ancamanSanksi)}
                </div>

                ${catatanHtml}

                <p class="text-[11px] text-[#414754] leading-relaxed">
                    <strong class="text-[#171C21]">Disclaimer:</strong> ${e(disclaimer)}
                </p>

                <div class="pt-3 border-t border-[#DEE3EA] flex flex-col min-[641px]:flex-row min-[641px]:items-center justify-between gap-3">
                    <span class="text-xs font-semibold ${escalationPromptClass}">
                        ${escalationPromptText}
                    </span>
                    <a
                        href="${e(escalationUrl)}"
                        data-escalate-complaint="1"
                        class="${escalationButtonClass}"
                    >
                        <span class="material-symbols-outlined text-[18px]" aria-hidden="true">campaign</span>
                        <span>Ajukan Pengaduan</span>
                    </a>
                </div>
            </div>
        </section>
    `;
}

function renderMessageArticle(msg, sessionId, lastUserChronology) {
    const isUser = msg.sender === 'user';
    const article = document.createElement('article');
    const trimmedContent = String(msg.content || '').trim();
    const bubbleSizing = getBubbleSizingClasses(trimmedContent);

    if (isUser) {
        article.className = 'chat-bubble user-bubble flex flex-col items-end gap-1.5 pl-3 min-[641px]:pl-12';
        article.innerHTML = `
            <div class="flex items-center gap-2 pr-1">
                <span class="text-xs font-semibold text-[#4A5366]">Kronologi Warga</span>
                <div class="w-6 h-6 rounded-full bg-[#E6F0FC] flex items-center justify-center text-[#005EB8]">
                    <span class="material-symbols-outlined text-[14px]" aria-hidden="true">person</span>
                </div>
            </div>
            <div class="${bubbleSizing} bg-[#0066CC] text-white rounded-[20px] rounded-tr-sm shadow-[0_8px_20px_rgba(0,102,204,0.20)] text-xs min-[380px]:text-sm leading-relaxed whitespace-pre-wrap break-words">${e(trimmedContent)}</div>
            <span class="text-[11px] text-[#4A5366] pr-1">
                Terkirim ${e(formatTime(msg.created_at))} WIB
            </span>
        `;
        return article;
    }

    article.className = 'chat-bubble assistant-bubble flex flex-col items-start gap-2 pr-1 min-[641px]:pr-6';
    const isOutOfScope = msg.retrieval_meta?.status === 'out_of_scope';
    const statusBadge = resolveAssistantStatusBadge(isOutOfScope, isMessageFallback(msg));
    const analysisHtml = renderLegalAnalysisCard(msg.legal_analysis, msg, sessionId, lastUserChronology);
    const sourcesHtml = renderSourcesSection(msg.citations, msg.retrieval_meta);

    article.innerHTML = `
        <div class="flex items-center gap-2 mb-0.5 flex-wrap">
            <div class="w-7 h-7 rounded-[10px] bg-[#0066CC] text-white flex items-center justify-center shrink-0">
                <span class="material-symbols-outlined text-[16px]" aria-hidden="true">smart_toy</span>
            </div>
            <span class="text-xs min-[641px]:text-sm font-bold text-[#0B1020]">Asisten Hukum Virtual BHIMA</span>
            ${statusBadge}
            <span class="text-[11px] text-[#4A5366]">${e(formatTime(msg.created_at))} WIB</span>
        </div>
        <div class="${bubbleSizing} bg-white text-[#0B1020] rounded-[20px] rounded-tl-sm border border-[#DCE4F0] shadow-[0_6px_18px_rgba(20,30,80,0.04)] space-y-2 text-xs min-[380px]:text-sm leading-relaxed stitch-answer-body">${formatAssistantBody(trimmedContent)}</div>
        ${analysisHtml}
        ${sourcesHtml}
    `;
    return article;
}

function bindCopyAnswerButton(article, content) {
    const copyBtn = article.querySelector('[data-copy-answer]');
    if (!copyBtn) return;
    copyBtn.addEventListener('click', () => {
        navigator.clipboard?.writeText(String(content || '')).catch(() => {});
        copyBtn.innerHTML = '<span class="material-symbols-outlined text-[20px] text-[#0F766E]">check</span>';
        setTimeout(() => {
            copyBtn.innerHTML = '<span class="material-symbols-outlined text-[20px]">content_copy</span>';
        }, 1800);
    });
}

function scrollMessageIntoView(messagesEl, targetEl, behavior = 'smooth') {
    if (!messagesEl || !targetEl) return;
    const containerRect = messagesEl.getBoundingClientRect();
    const targetRect = targetEl.getBoundingClientRect();
    const nextScrollTop = Math.max(0, messagesEl.scrollTop + (targetRect.top - containerRect.top) - 12);
    messagesEl.scrollTo({ top: nextScrollTop, behavior });
}

function syncKnowledgeStatsElements(container, knowledgeStats) {
    if (!knowledgeStats?.documents) return;
    const badgeEl = container.querySelector('#kb-badge-text');
    const docsStatEl = container.querySelector('#stat-total-docs');
    const chunksStatEl = container.querySelector('#stat-total-chunks');
    if (badgeEl) badgeEl.textContent = `${knowledgeStats.documents} Dokumen JDIH & SOP`;
    if (docsStatEl) docsStatEl.textContent = `${knowledgeStats.documents} Dokumen`;
    if (chunksStatEl) chunksStatEl.textContent = `${knowledgeStats.chunks} Chunk`;
}

function renderPortalSearchItem(item, query) {
    const isSop = item.category === 'SOP';
    const badgeClass = isSop
        ? 'bg-[#D6E3FF] text-[#00468D] border-[#AEC6FF]'
        : 'bg-[#9CF2E8] text-[#00504A] border-[#7FD6CD]';
    const fallbackLabel = `${item.document_name} (${item.document_number})`;
    const consultHref = `/konsultasi?q=${encodeURIComponent(query || fallbackLabel)}`;

    return `
        <article class="search-result-card card-interactive p-4 rounded-[20px] bg-white border border-[#DCE4F0] flex flex-col justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex items-center justify-between gap-2 flex-wrap">
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold border ${badgeClass}">
                        ${e(item.category || 'JDIH')} · ${e(item.document_number || '')}
                    </span>
                    <span class="text-xs font-semibold text-[#4A5366]">${e(item.topic || '')}</span>
                </div>
                <h3 class="text-base font-bold text-[#0B1020] leading-snug">
                    ${e(item.document_name || '')}
                </h3>
                <p class="text-xs sm:text-sm text-[#4A5366] leading-relaxed">
                    ${e(item.excerpt || '')}
                </p>
            </div>
            <div class="pt-2.5 border-t border-[#DCE4F0] flex flex-wrap items-center justify-between gap-2">
                <a
                    href="${e(item.url || '#')}"
                    class="btn-glass !min-h-[44px] px-3.5 py-2 text-xs inline-flex items-center gap-1.5"
                >
                    <span class="material-symbols-outlined text-[16px] text-[#0066CC]" aria-hidden="true">menu_book</span>
                    <span>Baca Pasal (${e(item.article_label || 'Lengkap')})</span>
                </a>
                <a
                    href="${e(consultHref)}"
                    class="btn-primary !min-h-[44px] px-4 py-2 text-xs inline-flex items-center gap-1.5"
                >
                    <span class="material-symbols-outlined text-[16px]" aria-hidden="true">smart_toy</span>
                    <span>Tanya Asisten</span>
                </a>
            </div>
        </article>
    `;
}

function renderConsultationHistoryMessages(ctx, messages) {
    if (!Array.isArray(messages) || messages.length === 0) {
        return;
    }
    let lastUserBubble = null;
    let lastAssistantMsg = null;
    messages.forEach((msg) => {
        const bubble = ctx.appendMessage(msg);
        if (msg.sender === 'user') {
            lastUserBubble = bubble;
        } else if (msg.sender === 'assistant') {
            lastAssistantMsg = msg;
        }
    });
    ctx.setFallbackBanner(isMessageFallback(lastAssistantMsg));
    if (lastUserBubble) {
        scrollMessageIntoView(ctx.messagesEl, lastUserBubble, 'auto');
    }
}

async function fetchAndApplyConsultationHistory(ctx) {
    try {
        const res = await fetch('/api/konsultasi/riwayat', {
            headers: {
                Accept: 'application/json',
                'X-Consultation-Session': ctx.getSessionId(),
            },
            credentials: 'same-origin',
        });
        if (!res.ok) return;
        const data = await res.json();
        if (data.session_id) {
            ctx.setSessionId(data.session_id);
        }
        syncKnowledgeStatsElements(ctx.container, data.knowledge_stats);
        renderConsultationHistoryMessages(ctx, data.messages);
    } catch {
        // Abaikan kegagalan pemuatan awal secara senyap
    }
}

async function submitConsultationForm(ctx) {
    if (ctx.isBusy()) return;
    const chronology = ctx.inputEl.value.trim();
    ctx.showError('');

    if (chronology.length < 10) {
        ctx.showError('Mohon tuliskan kronologi permasalahan hukum minimal 10 karakter.');
        ctx.inputEl.focus();
        return;
    }

    ctx.setBusy(true);
    try {
        const res = await fetch('/api/konsultasi/pesan', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': ctx.csrfToken,
                'X-Consultation-Session': ctx.getSessionId(),
            },
            body: JSON.stringify({ chronology, session_id: ctx.getSessionId() }),
        });

        const payload = await res.json().catch(() => ({}));
        if (!res.ok) {
            const errMsg =
                Object.values(payload.errors || {}).flat().join(' ') ||
                payload.message ||
                `Permintaan gagal diproses (${res.status}).`;
            ctx.showError(errMsg);
            return;
        }

        applyConsultationSubmissionPayload(ctx, payload);
    } catch {
        ctx.showError('Tidak dapat terhubung ke server konsultasi BHIMA. Periksa koneksi Anda dan coba kembali.');
    } finally {
        ctx.setBusy(false);
    }
}

function applyConsultationSubmissionPayload(ctx, payload) {
    if (payload.session_id) {
        ctx.setSessionId(payload.session_id);
    }
    ctx.inputEl.value = '';
    ctx.updateCounter();

    let userBubbleEl = null;
    if (payload.user_message) {
        userBubbleEl = ctx.appendMessage(payload.user_message);
    }
    if (payload.assistant_message) {
        ctx.appendMessage(payload.assistant_message);
        ctx.setFallbackBanner(isMessageFallback(payload.assistant_message, payload.meta));
    }
    if (userBubbleEl) {
        scrollMessageIntoView(ctx.messagesEl, userBubbleEl, 'smooth');
    }
}

async function performConsultationReset(ctx) {
    if (ctx.isBusy()) return;
    try {
        const res = await fetch('/api/konsultasi/reset', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': ctx.csrfToken,
            },
        });
        const data = await res.json().catch(() => ({}));
        if (data.session_id) {
            ctx.setSessionId(data.session_id);
        }
        ctx.messagesEl.querySelectorAll('.chat-bubble:not(.welcome-bubble)').forEach((el) => el.remove());
        if (ctx.jdihSidebarList && ctx.defaultSidebarHtml) {
            ctx.jdihSidebarList.innerHTML = ctx.defaultSidebarHtml;
        }
        ctx.showError('');
        ctx.setFallbackBanner(false);
        ctx.inputEl.value = '';
        ctx.updateCounter();
        ctx.inputEl.focus();
    } catch {
        ctx.showError('Gagal mengatur ulang sesi percakapan.');
    }
}

function createConsultationContext(container) {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const maxLen = Number(container.dataset.maxLength || 4000);
    let sessionId =
        container.dataset.sessionId || window.sessionStorage.getItem('bhima_consult_session') || '';
    if (sessionId) {
        window.sessionStorage.setItem('bhima_consult_session', sessionId);
    }

    const elements = {
        messagesEl: container.querySelector('#chat-messages'),
        loadingEl: container.querySelector('#chat-loading'),
        fallbackBannerEl: container.querySelector('#chat-fallback-banner'),
        fallbackBannerTextEl: container.querySelector('#chat-fallback-banner-text'),
        errorEl: container.querySelector('#chat-error'),
        formEl: container.querySelector('#consultation-form'),
        inputEl: container.querySelector('#chronology-input'),
        sendBtn: container.querySelector('#send-btn'),
        charCounter: container.querySelector('#char-counter'),
        resetBtn: container.querySelector('#reset-session-btn'),
        sessionIdLabel: container.querySelector('#session-id-label'),
        jdihSidebarList: container.querySelector('#jdih-sidebar-list'),
    };
    const defaultSidebarHtml = elements.jdihSidebarList ? elements.jdihSidebarList.innerHTML : '';

    let busy = false;
    let lastUserChronology = '';

    const ctx = {
        container,
        csrfToken,
        maxLen,
        messagesEl: elements.messagesEl,
        formEl: elements.formEl,
        inputEl: elements.inputEl,
        resetBtn: elements.resetBtn,
        jdihSidebarList: elements.jdihSidebarList,
        defaultSidebarHtml,
        getSessionId: () => sessionId,
        setSessionId: (nextId) => applyConsultationSessionId(nextId, elements.sessionIdLabel, (id) => {
            sessionId = id;
        }),
        isBusy: () => busy,
        setBusy: (next) => applyConsultationBusyState(next, elements, (flag) => {
            busy = flag;
        }),
        updateCounter: () => {
            elements.charCounter.textContent = `${elements.inputEl.value.length} / ${maxLen} karakter`;
        },
        setFallbackBanner: (isFallback) => updateConsultationFallbackBanner(elements, isFallback),
        showError: (message) => updateConsultationError(elements.errorEl, message),
        appendMessage: (msg) => {
            const trimmed = String(msg.content || '').trim();
            if (msg.sender === 'user') lastUserChronology = trimmed;
            const article = renderAndAttachMessage(
                msg,
                sessionId,
                lastUserChronology,
                elements
            );
            return article;
        },
    };
    return ctx;
}

function applyConsultationSessionId(nextId, labelEl, assignId) {
    assignId(nextId);
    if (!nextId) return;
    window.sessionStorage.setItem('bhima_consult_session', nextId);
    if (labelEl) {
        labelEl.textContent = `#BHM-${String(nextId).slice(0, 8).toUpperCase()}`;
    }
}

function applyConsultationBusyState(next, elements, assignBusy) {
    assignBusy(next);
    elements.sendBtn.disabled = next;
    elements.loadingEl.hidden = !next;
}

function updateConsultationFallbackBanner(elements, isFallback) {
    if (!elements.fallbackBannerEl) return;
    elements.fallbackBannerEl.hidden = !isFallback;
    if (isFallback && elements.fallbackBannerTextEl) {
        elements.fallbackBannerTextEl.textContent = FALLBACK_BANNER_MESSAGE;
    }
}

function updateConsultationError(errorEl, message) {
    errorEl.textContent = message || '';
    errorEl.hidden = !message;
}

function renderAndAttachMessage(msg, sessionId, lastUserChronology, elements) {
    const article = renderMessageArticle(msg, sessionId, lastUserChronology);
    if (msg.sender !== 'user') {
        bindCopyAnswerButton(article, msg.content);
        if (Array.isArray(msg.citations) && msg.citations.length > 0) {
            updateRightSidebarReferences(elements.jdihSidebarList, msg.citations);
        }
    }
    elements.messagesEl.appendChild(article);
    return article;
}

function bindConsultationResetControl(ctx) {
    const resetDialog = document.getElementById('confirm-reset-session-dialog');
    if (resetDialog) {
        resetDialog.addEventListener('bhima:dialog-result', (event) => {
            if (event.detail?.confirmed) performConsultationReset(ctx);
        });
        return;
    }
    ctx.resetBtn?.addEventListener('click', () => performConsultationReset(ctx));
}

function bindConsultationEvents(ctx) {
    ctx.formEl.addEventListener('submit', (event) => {
        event.preventDefault();
        submitConsultationForm(ctx);
    });
    ctx.inputEl.addEventListener('input', ctx.updateCounter);
    ctx.inputEl.addEventListener('keydown', (event) => {
        if ((event.ctrlKey || event.metaKey) && event.key === 'Enter') {
            event.preventDefault();
            ctx.formEl.requestSubmit();
        }
    });
    ctx.container.querySelectorAll('[data-scenario]').forEach((btn) => {
        btn.addEventListener('click', () => {
            ctx.inputEl.value = btn.dataset.scenario || '';
            ctx.updateCounter();
            ctx.inputEl.focus();
        });
    });
    bindConsultationResetControl(ctx);
}

function initConsultationApp(container) {
    const ctx = createConsultationContext(container);
    bindConsultationEvents(ctx);

    const initialQuery = new URLSearchParams(window.location.search).get('q');
    if (initialQuery && ctx.inputEl) {
        ctx.inputEl.value = initialQuery.slice(0, ctx.maxLen);
    }

    ctx.updateCounter();
    fetchAndApplyConsultationHistory(ctx);
}

function updateSearchPanelState(elements, state, message = '') {
    if (elements.searchIdle) elements.searchIdle.hidden = state !== 'idle';
    if (elements.searchLoading) elements.searchLoading.hidden = state !== 'loading';
    if (elements.searchError) {
        elements.searchError.hidden = state !== 'error';
        elements.searchError.textContent = message;
    }
    if (elements.searchEmpty) elements.searchEmpty.hidden = state !== 'empty';
    if (elements.searchResults) elements.searchResults.hidden = state !== 'results';
}

function renderPortalSearchResults(elements, items, query) {
    if (elements.searchSummary) {
        elements.searchSummary.textContent = query
            ? `Ditemukan ${items.length} Dokumen Terkait untuk "${query}"`
            : `Menampilkan ${items.length} Dokumen Rujukan Utama JDIH & SOP`;
    }
    if (elements.searchList) {
        elements.searchList.innerHTML = items.map((item) => renderPortalSearchItem(item, query)).join('');
    }
}

async function performPortalSearch(elements, rawQuery) {
    const query = String(rawQuery || '').trim();
    updateSearchPanelState(elements, 'loading');
    if (elements.searchSubmitBtn) elements.searchSubmitBtn.disabled = true;

    try {
        const url = `/api/beranda/cari?q=${encodeURIComponent(query || 'semua')}`;
        const res = await fetch(url, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
            updateSearchPanelState(
                elements,
                'error',
                data.message || 'Pencarian dokumen belum dapat dimuat saat ini. Silakan coba kembali.'
            );
            return;
        }
        const items = Array.isArray(data.results) ? data.results : [];
        if (items.length === 0) {
            updateSearchPanelState(elements, 'empty');
            return;
        }
        renderPortalSearchResults(elements, items, query);
        updateSearchPanelState(elements, 'results');
    } catch {
        updateSearchPanelState(
            elements,
            'error',
            'Tidak dapat terhubung ke layanan pencarian dokumen. Periksa koneksi Anda atau buka Ruang Konsultasi.'
        );
    } finally {
        if (elements.searchSubmitBtn) elements.searchSubmitBtn.disabled = false;
    }
}

async function checkTicketStatus(val, elements) {
    elements.statusMsg.textContent = `Memeriksa status tiket ${val}...`;
    elements.statusMsg.className = 'text-xs font-semibold text-[#0F766E] block mt-1.5';
    if (elements.btn) elements.btn.disabled = true;

    try {
        const res = await fetch(`/api/beranda/lacak?tiket=${encodeURIComponent(val)}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.found) {
            elements.statusMsg.innerHTML = `${e(data.message || 'Tiket tidak ditemukan.')} <a href="/lacak?tiket=${encodeURIComponent(val)}" class="underline font-bold text-[#0F766E]">Buka halaman Lacak Tiket</a>`;
            elements.statusMsg.className = 'text-xs font-semibold text-[#991B1B] block mt-1.5';
            return;
        }
        elements.statusMsg.innerHTML = `Tiket <strong>${e(data.ticket)}</strong> (${e(data.category)}): Status <strong>${e(data.status)}</strong>. <a href="${e(data.detail_url)}" class="underline font-bold text-[#0F766E]">Lihat detail lengkap</a>`;
        elements.statusMsg.className = 'text-xs font-semibold text-[#166534] block mt-1.5';
    } catch {
        elements.statusMsg.textContent = 'Gagal memeriksa tiket secara langsung. Silakan coba lagi.';
        elements.statusMsg.className = 'text-xs font-semibold text-[#991B1B] block mt-1.5';
    } finally {
        if (elements.btn) elements.btn.disabled = false;
    }
}

function bindTicketTracker(container) {
    const ticketForm = container.querySelector('#beranda-ticket-form');
    const ticketInput = container.querySelector('#ticketCodeInput');
    const btn = container.querySelector('#ticketTrackBtn');
    const statusMsg = container.querySelector('#ticketStatusMsg');

    ticketForm?.addEventListener('submit', (event) => {
        event.preventDefault();
        if (!statusMsg) return;
        const val = ticketInput ? ticketInput.value.trim().toUpperCase() : '';
        if (!val) {
            statusMsg.textContent = 'Harap isi nomor tiket terlebih dahulu (contoh: BHM-2026-0001).';
            statusMsg.className = 'text-xs font-bold text-[#991B1B] block mt-1.5';
            ticketInput?.focus();
            return;
        }
        checkTicketStatus(val, { statusMsg, btn });
    });
}

function initBerandaApp(container) {
    const elements = {
        searchForm: container.querySelector('#bhimaSearchForm'),
        searchInput: container.querySelector('#bhimaSearchInput'),
        searchSubmitBtn: container.querySelector('#bhimaSearchSubmitBtn'),
        searchIdle: container.querySelector('#beranda-search-idle'),
        searchLoading: container.querySelector('#beranda-search-loading'),
        searchError: container.querySelector('#beranda-search-error'),
        searchEmpty: container.querySelector('#beranda-search-empty'),
        searchResults: container.querySelector('#beranda-search-results'),
        searchSummary: container.querySelector('#beranda-search-summary'),
        searchList: container.querySelector('#beranda-search-list'),
        searchClose: container.querySelector('#beranda-search-close'),
    };

    elements.searchForm?.addEventListener('submit', (event) => {
        event.preventDefault();
        const val = elements.searchInput ? elements.searchInput.value.trim() : '';
        if (!val) {
            updateSearchPanelState(elements, 'error', 'Silakan ketik kata kunci layanan, SOP, atau peraturan terlebih dahulu.');
            elements.searchInput?.focus();
            return;
        }
        performPortalSearch(elements, val);
    });

    container.querySelectorAll('[data-search-tag]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const tag = btn.dataset.searchTag || '';
            if (elements.searchInput) elements.searchInput.value = tag;
            performPortalSearch(elements, tag);
        });
    });

    container.querySelectorAll('[data-show-all-docs]').forEach((link) => {
        link.addEventListener('click', (event) => {
            event.preventDefault();
            if (elements.searchInput) elements.searchInput.value = '';
            document.getElementById('pencarian-regulasi')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            performPortalSearch(elements, 'semua');
        });
    });

    elements.searchClose?.addEventListener('click', () => updateSearchPanelState(elements, 'idle'));
    bindTicketTracker(container);
}
