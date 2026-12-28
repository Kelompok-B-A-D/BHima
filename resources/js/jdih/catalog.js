import { escape as e } from '../dashboard/ui';

const root = document.getElementById('jdih-catalog');
if (root) initCatalog(root);

function initCatalog(container) {
    const form = container.querySelector('[data-catalog-form]');
    const region = container.querySelector('[data-catalog-region]');
    const grid = container.querySelector('[data-catalog-grid]');
    const loading = container.querySelector('[data-catalog-loading]');
    const error = container.querySelector('[data-catalog-error]');
    const empty = container.querySelector('[data-catalog-empty]');
    const pagination = container.querySelector('[data-catalog-pagination]');
    let controller;

    const paramsFromForm = (page = 1) => {
        const params = new URLSearchParams(new FormData(form));
        [...params.entries()].forEach(([key, value]) => !String(value).trim() && params.delete(key));
        if (page > 1) params.set('page', String(page));
        return params;
    };

    async function load(page = 1) {
        controller?.abort();
        controller = new AbortController();
        const params = paramsFromForm(page);
        setState('loading');

        try {
            const response = await fetch(`${container.dataset.searchUrl}?${params}`, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            });
            const payload = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(payload.message || 'Katalog belum dapat dimuat.');

            render(payload);
            const publicUrl = new URL(form.action, window.location.origin);
            publicUrl.search = params.toString();
            window.history.replaceState({}, '', publicUrl);
        } catch (error_) {
            if (error_.name === 'AbortError') return;
            container.querySelector('[data-error-message]').textContent = error_.message;
            setState('error');
        }
    }

    function render(payload) {
        grid.innerHTML = payload.data.map(card).join('');
        container.querySelector('[data-result-total]').textContent = payload.meta.total;
        container.querySelector('[data-catalog-total]').textContent = payload.meta.catalog_total;
        container.querySelector('[data-current-page]').textContent = payload.meta.current_page;
        container.querySelector('[data-last-page]').textContent = payload.meta.last_page;
        pagination.innerHTML = pageButtons(payload.meta);
        pagination.querySelectorAll('[data-page]').forEach((button) => {
            button.addEventListener('click', () => load(Number(button.dataset.page)));
        });
        setState(payload.data.length ? 'results' : 'empty');
        region.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
    }

    function setState(state) {
        region.setAttribute('aria-busy', state === 'loading' ? 'true' : 'false');
        loading.hidden = state !== 'loading';
        error.hidden = state !== 'error';
        empty.hidden = state !== 'empty';
        grid.hidden = state !== 'results';
        pagination.hidden = state !== 'results';
    }

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        load();
    });
    form.elements.category.addEventListener('change', () => load());
    container.querySelector('[data-catalog-reset]').addEventListener('click', (event) => {
        event.preventDefault();
        form.reset();
        load();
    });
    container.querySelector('[data-catalog-retry]').addEventListener('click', () => load());
    pagination.innerHTML = pageButtons({
        current_page: Number(container.querySelector('[data-current-page]').textContent),
        last_page: Number(container.querySelector('[data-last-page]').textContent),
    });
    pagination.querySelectorAll('[data-page]').forEach((button) => button.addEventListener('click', () => load(Number(button.dataset.page))));
}

const STATUS_LABELS = {
    dicabut: 'Dicabut (Arsip)',
    diubah: 'Berlaku (Diubah)',
};

const STATUS_CLASSES = {
    dicabut: 'bg-[#FFDAD6] text-[#93000A]',
    diubah: 'bg-[#FEF3C7] text-[#78350F]',
};

function renderCardAction(document) {
    if (document.has_pdf) {
        return `<a class="min-h-[40px] inline-flex items-center rounded-full bg-[#005AB3] px-3 text-xs font-bold text-white hover:bg-[#00468D]" href="${e(document.read_url)}" target="_blank" rel="noopener">Baca PDF</a>`;
    }
    if (document.source_page_url) {
        return `<a class="min-h-[40px] inline-flex items-center rounded-full bg-[#0F766E] px-3 text-xs font-bold text-white hover:bg-[#115E59]" href="${e(document.source_page_url)}" target="_blank" rel="noopener noreferrer">Sumber resmi</a>`;
    }
    return '';
}

function card(document) {
    const status = String(document.status_berlaku || 'berlaku').toLowerCase();
    const statusLabel = STATUS_LABELS[status] || 'Berlaku';
    const statusClass = STATUS_CLASSES[status] || 'bg-[#DCFCE7] text-[#166534]';
    const action = renderCardAction(document);
    const yearSuffix = document.year ? ` · ${e(document.year)}` : '';

    return `<article class="flex min-h-full flex-col rounded-[22px] border border-[#DEE3EA] bg-white p-5 shadow-[0_8px_24px_rgba(20,30,80,0.05)] transition hover:-translate-y-0.5 hover:border-[#93C5FD] hover:shadow-[0_14px_30px_rgba(20,30,80,0.09)]">
        <div class="flex flex-wrap items-center justify-between gap-2"><span class="rounded-full px-2.5 py-1 text-[10px] font-extrabold uppercase tracking-wide ${statusClass}">${statusLabel}</span><span class="text-[11px] font-bold text-[#005AB3]">${e(document.key)}</span></div>
        <div class="mt-4 flex-1"><p class="text-xs font-bold text-[#0F766E]">${e(document.number)}${yearSuffix}</p><h3 class="mt-2 font-headline text-xl font-bold leading-snug"><a class="hover:text-[#005AB3] focus:underline" href="${e(document.detail_url)}">${e(document.title)}</a></h3><p class="mt-3 line-clamp-4 text-xs leading-relaxed text-[#414754]">${e(document.summary)}</p></div>
        <div class="mt-5 flex flex-wrap items-center gap-2 border-t border-[#DEE3EA] pt-4"><span class="mr-auto rounded-lg bg-[#EFF4FB] px-2.5 py-1.5 text-[11px] font-bold text-[#414754]">${e(document.topic)}</span><a class="min-h-[40px] inline-flex items-center rounded-full border border-[#005AB3] px-3 text-xs font-bold text-[#005AB3] hover:bg-[#EFF4FB]" href="${e(document.detail_url)}">Ringkasan</a>${action}</div>
    </article>`;
}

function pageButtons(meta) {
    if (meta.last_page <= 1) return '';
    const pages = [];
    for (let page = 1; page <= meta.last_page; page += 1) {
        if (page === 1 || page === meta.last_page || Math.abs(page - meta.current_page) <= 1) pages.push(page);
    }
    return [...new Set(pages)].map((page, index, all) => {
        const gap = index > 0 && page - all[index - 1] > 1 ? '<span class="px-1 text-[#414754]">…</span>' : '';
        const active = page === meta.current_page;
        return `${gap}<button type="button" data-page="${page}" ${active ? 'aria-current="page"' : ''} class="min-w-[44px] min-h-[44px] rounded-full border text-sm font-bold ${active ? 'border-[#005AB3] bg-[#005AB3] text-white' : 'border-[#C0C6D6] bg-white text-[#414754] hover:bg-[#EFF4FB]'}">${page}</button>`;
    }).join('');
}
