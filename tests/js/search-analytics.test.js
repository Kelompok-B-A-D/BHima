import assert from 'node:assert/strict';
import test from 'node:test';
import { buildSearchTrend, getSearchTopicTotals, searchTrend } from '../../resources/js/dashboard/search-analytics.js';

const range = { from: '2026-12-27', through: '2026-12-29' };
const records = [
    { date: '2026-12-27', term: 'Administrasi Kependudukan', count: 2 },
    { date: '2026-12-29', term: 'Administrasi Kependudukan', count: 1 },
    { date: '2026-12-29', term: 'Pelayanan Kesehatan', count: 3 },
];

test('search trend fills zero-activity days and groups daily topic counts', () => {
    const trend = buildSearchTrend(records, range);

    assert.deepEqual(trend.dates, ['2026-12-27', '2026-12-28', '2026-12-29']);
    assert.deepEqual(trend.series.map(({ topic, values }) => ({ topic, values })), [
        { topic: 'Administrasi Kependudukan', values: [2, 0, 1] },
        { topic: 'Pelayanan Kesehatan', values: [0, 0, 3] },
    ]);
    assert.equal(trend.maximum, 3);
});

test('topic totals aggregate repeated days and discard invalid counts', () => {
    assert.deepEqual(getSearchTopicTotals([
        { term: 'Pelayanan Kesehatan', count: 3 },
        { term: 'Administrasi Kependudukan', count: 2 },
        { term: 'Pelayanan Kesehatan', count: 1 },
        { term: 'Tidak valid', count: -1 },
    ]), [
        { label: 'Pelayanan Kesehatan', value: 4 },
        { label: 'Administrasi Kependudukan', value: 2 },
    ]);
});

test('search trend provides a chart and a tabular alternative', () => {
    const markup = searchTrend(records, range);

    assert.match(markup, /role="img"/);
    assert.match(markup, /Jumlah kueri per topik per hari/);
    assert.match(markup, /<table>/);
    assert.match(markup, /scope="row"/);
    assert.match(markup, /Pelayanan Kesehatan/);
});

test('empty search data reports an empty trend without fabricating totals', () => {
    const markup = searchTrend([], range);

    assert.match(markup, /Belum ada data tren/);
    assert.doesNotMatch(markup, /<svg/);
});
