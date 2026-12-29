import { escape, empty } from './ui.js';

const SERIES_COLORS = ['#005EB8', '#008A70', '#8A4FAD', '#B54708', '#C11574', '#007C91', '#697586', '#B42318', '#6840C6', '#4E5BA6'];
const DAY_MS = 24 * 60 * 60 * 1000;

function isDate(value) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
    return new Date(`${value}T00:00:00Z`).toISOString().slice(0, 10) === value;
}

export function getSearchTopicTotals(records) {
    const totals = new Map();
    records.forEach(({ term, count }) => {
        if (typeof term !== 'string' || !term.trim()) return;
        const value = Number(count);
        if (!Number.isFinite(value) || value <= 0) return;
        totals.set(term, (totals.get(term) || 0) + value);
    });

    return [...totals]
        .map(([label, value]) => ({ label, value }))
        .sort((a, b) => b.value - a.value || a.label.localeCompare(b.label, 'id'));
}

export function buildSearchTrend(records, range) {
    const from = range?.from;
    const through = range?.through;
    if (!isDate(from || '') || !isDate(through || '') || from > through) {
        return { dates: [], series: [], maximum: 0 };
    }

    const days = Math.min(30, Math.floor((Date.parse(`${through}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / DAY_MS) + 1);
    const startDate = new Date(Date.parse(`${through}T00:00:00Z`) - (days - 1) * DAY_MS).toISOString().slice(0, 10);
    const dates = Array.from({ length: days }, (_, index) =>
        new Date(Date.parse(`${startDate}T00:00:00Z`) + index * DAY_MS).toISOString().slice(0, 10)
    );
    const dailyTotals = new Map();

    records.forEach(({ date, term, count }) => {
        const value = Number(count);
        if (!dates.includes(date) || typeof term !== 'string' || !term.trim() || !Number.isFinite(value) || value <= 0) {
            return;
        }
        const key = `${date}\u0000${term}`;
        dailyTotals.set(key, (dailyTotals.get(key) || 0) + value);
    });

    const topics = getSearchTopicTotals(
        [...dailyTotals].map(([key, count]) => ({ term: key.slice(key.indexOf('\u0000') + 1), count }))
    ).map(({ label }) => label);
    const series = topics.map((topic, index) => ({
        topic,
        color: SERIES_COLORS[index % SERIES_COLORS.length],
        values: dates.map((date) => dailyTotals.get(`${date}\u0000${topic}`) || 0),
    }));

    return {
        dates,
        series,
        maximum: Math.max(0, ...series.flatMap(({ values }) => values)),
    };
}

function formatDay(value) {
    return new Date(`${value}T00:00:00Z`).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        timeZone: 'UTC',
    });
}

function formatFullDay(value) {
    return new Date(`${value}T00:00:00Z`).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    });
}

export function searchTrend(records, range) {
    const { dates, series, maximum } = buildSearchTrend(records, range);
    if (!dates.length || !series.length) {
        return `<section class="panel chart search-trend"><h2>Tren topik pencarian</h2>${empty('Belum ada data tren', 'Grafik terisi saat retrieval menemukan rujukan dan mengenali topik pencarian.')}</section>`;
    }

    const width = 640;
    const height = 250;
    const left = 48;
    const right = 620;
    const top = 20;
    const bottom = 190;
    const valueScale = maximum || 1;
    const x = (index) => dates.length === 1 ? (left + right) / 2 : left + index * (right - left) / (dates.length - 1);
    const y = (value) => bottom - (value / valueScale) * (bottom - top);
    const ticks = [...new Set([0, Math.ceil(maximum / 2), maximum])];
    const tickMarkup = ticks.map((value) => {
        const position = y(value);
        return `<g><line class="search-trend-grid" x1="${left}" y1="${position}" x2="${right}" y2="${position}"></line><text class="search-trend-axis" x="${left - 8}" y="${position + 4}" text-anchor="end">${value}</text></g>`;
    }).join('');
    const dateStep = Math.max(1, Math.ceil(dates.length / 7));
    const dateLabels = dates.map((date, index) => ({ date, index }))
        .filter(({ index }) => index % dateStep === 0 || index === dates.length - 1)
        .map(({ date, index }) => `<text class="search-trend-axis" x="${x(index)}" y="${bottom + 24}" text-anchor="middle">${escape(formatDay(date))}</text>`)
        .join('');
    const lineMarkup = series.map(({ topic, color, values }) => {
        const points = values.map((value, index) => `${x(index)},${y(value)}`).join(' ');
        const circles = values.map((value, index) =>
            `<circle cx="${x(index)}" cy="${y(value)}" r="3" fill="${color}"><title>${escape(topic)}, ${escape(formatDay(dates[index]))}: ${value} kueri</title></circle>`
        ).join('');
        return `<g class="search-trend-series"><polyline points="${points}" fill="none" stroke="${color}" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"></polyline>${circles}</g>`;
    }).join('');
    const legend = series.map(({ topic, color }) =>
        `<li><span class="search-trend-swatch" style="--series-color:${color}" aria-hidden="true"></span>${escape(topic)}</li>`
    ).join('');
    const headers = series.map(({ topic }) => `<th scope="col">${escape(topic)}</th>`).join('');
    const rows = dates.map((date, dateIndex) => {
        const cells = series.map(({ values }) => `<td>${values[dateIndex]}</td>`).join('');
        return `<tr><th scope="row">${escape(formatDay(date))}</th>${cells}</tr>`;
    }).join('');
    const caption = `Jumlah kueri per topik per hari, ${formatFullDay(dates[0])} sampai ${formatFullDay(dates.at(-1))}.`;

    return `<section class="panel chart search-trend"><div class="panel-heading"><div><h2>Tren topik pencarian</h2><p class="muted">Jumlah agregat per hari · 30 hari terakhir</p></div><span class="muted">${series.length} topik</span></div><svg viewBox="0 0 ${width} ${height}" role="img" aria-labelledby="search-trend-title search-trend-description"><title id="search-trend-title">Tren topik pencarian selama 30 hari</title><desc id="search-trend-description">${escape(caption)} Data rinci tersedia dalam tabel di bawah grafik.</desc>${tickMarkup}${dateLabels}${lineMarkup}</svg><ul class="search-trend-legend" aria-label="Topik yang ditampilkan">${legend}</ul><p class="chart-legend">Grafik dan tabel menampilkan hitungan per hari; kueri tanpa topik terdeteksi atau tanpa rujukan relevan tidak dihitung.</p><div class="table-scroll" tabindex="0" role="region" aria-label="Tabel rincian tren topik pencarian"><table><caption>${escape(caption)}</caption><thead><tr><th scope="col">Tanggal</th>${headers}</tr></thead><tbody>${rows}</tbody></table></div></section>`;
}
