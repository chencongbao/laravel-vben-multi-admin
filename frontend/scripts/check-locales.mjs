import { readdirSync, readFileSync } from 'node:fs';
import { join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(
    new URL('../apps/web-antd/src/locales/', import.meta.url),
);
const catalog = JSON.parse(
    readFileSync(
        new URL('../../resources/locales.json', import.meta.url),
        'utf8',
    ),
);
const baseline = process.argv[2] ?? catalog.fallback;
const directories = (path) => readdirSync(path, { withFileTypes: true });
const locales = directories(root)
    .filter((entry) => entry.isDirectory())
    .map((entry) => entry.name)
    .toSorted();

for (const code of Object.keys(catalog.languages)) {
    if (!locales.includes(code))
        throw new Error('Missing registered locale ' + code);
}
function collect(value, path, keys) {
    if (value !== null && typeof value === 'object') {
        for (const [name, child] of Object.entries(value)) {
            collect(child, [...path, name], keys);
        }
    } else {
        keys.add(JSON.stringify(path));
    }
}

function readLocale(locale) {
    const base = join(root, locale);
    const keys = new Set();
    function walk(directory) {
        for (const entry of directories(directory)) {
            const file = join(directory, entry.name);
            if (entry.isDirectory()) walk(file);
            if (entry.isFile() && file.endsWith('.json')) {
                collect(
                    JSON.parse(readFileSync(file, 'utf8')),
                    [relative(base, file)],
                    keys,
                );
            }
        }
    }
    walk(base);
    if (keys.size === 0) throw new Error('Empty locale ' + locale);
    console.log(locale, keys.size);
    return keys;
}

if (!locales.includes(baseline) || locales.length < 2) {
    throw new Error(
        'Expected baseline ' + baseline + ' and at least one translation',
    );
}
const reference = readLocale(baseline);
for (const locale of locales) {
    if (locale === baseline) continue;
    const keys = readLocale(locale);
    for (const key of new Set([...reference, ...keys])) {
        if (!reference.has(key) || !keys.has(key)) {
            console.error(
                'Missing in',
                reference.has(key) ? locale : baseline,
                key,
            );
            process.exitCode = 1;
        }
    }
}
