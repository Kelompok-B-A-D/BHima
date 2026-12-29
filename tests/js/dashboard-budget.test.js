import assert from 'node:assert/strict';
import test from 'node:test';
import { getBudgetPageData } from '../../resources/js/dashboard/budget-view.js';
import { budgetComparison } from '../../resources/js/dashboard/ui.js';

const budgets = Array.from({ length: 10 }, (_, index) => ({
    id: `B${index + 1}`,
    title: index % 2 ? `Infrastruktur bidang ${index}` : `Layanan bidang ${index}`,
    year: index === 9 ? 2025 : 2026,
    allocation: 100 + index,
    realized: 50 + index,
}));

test('budget graph page matches the table page while totals cover filtered rows', () => {
    const result = getBudgetPageData(budgets, { search: '', year: '' }, 1, 8);
    const chart = budgetComparison(
        'Pagu dan realisasi — halaman 1 dari 2',
        result.rows.map((record) => ({
            label: `${record.title} (${record.year})`,
            allocation: record.allocation,
            realized: record.realized,
        }))
    );

    assert.equal(result.rows.length, 8);
    assert.equal(result.all.length, 10);
    assert.equal(result.allocation, 1045);
    assert.equal(result.realized, 545);
    assert.equal(result.maximumValue, 109);
    assert.equal((chart.match(/class="comparison-row"/g) || []).length, result.rows.length);
    assert.match(chart, /halaman tabel saat ini/);

    const nextPage = getBudgetPageData(budgets, { search: '', year: '' }, 2, 8);
    const nextChart = budgetComparison(
        'Pagu dan realisasi — halaman 2 dari 2',
        nextPage.rows.map((record) => ({
            label: `${record.title} (${record.year})`,
            allocation: record.allocation,
            realized: record.realized,
        })),
        { maximumValue: nextPage.maximumValue }
    );
    assert.match(nextChart, /max="109"/);
});

test('budget filters and page bounds are applied before chart rows are selected', () => {
    const result = getBudgetPageData(
        budgets,
        { search: 'INFRASTRUKTUR', year: '2026' },
        99,
        3
    );

    assert.equal(result.all.length, 4);
    assert.equal(result.currentPage, 2);
    assert.equal(result.pageCount, 2);
    assert.equal(result.rows.length, 1);
    assert.equal(result.rows[0].id, 'B8');
    assert.equal(result.allocation, 416);
    assert.equal(result.realized, 216);
});

test('empty budget results keep a valid first page and show the chart empty state', () => {
    const result = getBudgetPageData(budgets, { search: 'tidak ada', year: '' }, 3, 8);
    const chart = budgetComparison('Pagu dan realisasi — halaman 1 dari 1', result.rows);

    assert.equal(result.all.length, 0);
    assert.equal(result.currentPage, 1);
    assert.equal(result.pageCount, 1);
    assert.equal(result.allocation, 0);
    assert.equal(result.realized, 0);
    assert.match(chart, /Belum ada data grafik/);
});
