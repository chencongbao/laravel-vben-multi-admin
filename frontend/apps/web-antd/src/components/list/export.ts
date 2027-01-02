import { $t } from '@vben/locales';

type Cell = boolean | null | number | string;
function quote(value: Cell) {
    let text = String(value ?? '');
    if (/^[\s\p{Cc}]*[=+\-@＝＋－＠]/u.test(text) || /^[\t\r\n]/.test(text))
        text = "'" + text;
    return '"' + text.replaceAll('"', '""') + '"';
}
export async function exportCurrentPage(
    api: <T>(path: string) => Promise<T>,
    url: string,
    ids: string[],
    title: string,
    fields: Record<string, string>,
    display: (key: string, value: Cell) => Cell = (_, v) => v,
) {
    if (ids.length === 0) return;
    const { items } = await api<{ items: Record<string, Cell>[] }>(
        url +
            (url.includes('?') ? '&' : '?') +
            'export_ids=' +
            encodeURIComponent(ids.join(',')),
    );
    if (items.length !== ids.length) throw new Error($t('business.conflict'));
    const lines = [
        Object.values(fields),
        ...items.map((row) =>
            Object.keys(fields).map((k) => display(k, row[k] ?? null)),
        ),
    ];
    const csv = lines
        .map((line) => line.map((value) => quote(value)).join(','))
        .join('\r\n');
    const link = document.createElement('a');
    link.href = URL.createObjectURL(
        new Blob(['\uFEFF' + csv], { type: 'text/csv;charset=utf-8' }),
    );
    link.download =
        title + '-' + new Date().toISOString().slice(0, 10) + '.csv';
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 1000);
}
