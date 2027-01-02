const forbidden = new Set(['__proto__', 'constructor', 'prototype']);
const keyPattern = /^[a-zA-Z][a-zA-Z0-9_]{0,63}$/;
const integerQuery = new Set([
    'active',
    'days',
    'full_ip',
    'operator_id',
    'page',
    'page_size',
    'root_only',
]);

function safeValue(value: unknown, depth: number): boolean {
    if (depth > 30) return false;
    if (
        value === null ||
        typeof value === 'boolean' ||
        typeof value === 'string'
    )
        return true;
    if (typeof value === 'number')
        return (
            Number.isFinite(value) &&
            (!Number.isInteger(value) || Number.isSafeInteger(value))
        );
    if (Array.isArray(value))
        return value.every((item) => safeValue(item, depth + 1));
    if (typeof value !== 'object') return false;
    return Object.entries(value).every(
        ([key, item]) =>
            !forbidden.has(key) &&
            !/[.*]/.test(key) &&
            (item === undefined || safeValue(item, depth + 1)),
    );
}

export function validRequest(endpoint: string, body?: object) {
    const [path, query = '', extra] = endpoint.split('?');
    if (
        !path ||
        extra !== undefined ||
        endpoint.includes('#') ||
        !/^[\w-]+(?:\/[\w-]+)*$/.test(path)
    )
        return false;
    if (body !== undefined) {
        return (
            !endpoint.includes('?') &&
            !Array.isArray(body) &&
            body !== null &&
            Object.keys(body).every((key) => keyPattern.test(key)) &&
            safeValue(body, 0)
        );
    }
    const seen = new Set<string>();
    for (const [key, value] of new URLSearchParams(query)) {
        if (!keyPattern.test(key) || forbidden.has(key) || seen.has(key))
            return false;
        if (integerQuery.has(key) && !/^(?:0|[1-9]\d*)$/.test(value))
            return false;
        seen.add(key);
    }
    return true;
}
