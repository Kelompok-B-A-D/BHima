export function getBudgetPageData(records, filters, page, pageSize) {
    const needle = filters.search.toLowerCase();
    const all = records.filter((record) => {
        const searchMatches =
            !filters.search ||
            [record.title, String(record.year)].some((value) => value.toLowerCase().includes(needle));
        const yearMatches = !filters.year || String(record.year) === filters.year;
        return searchMatches && yearMatches;
    });
    const pageCount = Math.max(1, Math.ceil(all.length / pageSize));
    const currentPage = Math.min(Math.max(1, page), pageCount);
    const rows = all.slice((currentPage - 1) * pageSize, currentPage * pageSize);

    return {
        all,
        rows,
        currentPage,
        pageCount,
        allocation: all.reduce((total, record) => total + Number(record.allocation), 0),
        realized: all.reduce((total, record) => total + Number(record.realized), 0),
        maximumValue: all.reduce(
            (maximum, record) =>
                Math.max(maximum, Number(record.allocation), Number(record.realized)),
            1
        ),
    };
}
