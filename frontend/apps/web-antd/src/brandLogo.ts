import type { Brand } from './panel';
export function initials(name: string) {
    const letters = name.normalize('NFKC').match(/[\p{L}\p{N}]/gu) ?? [];
    const capitals = letters.filter((c) => /^\p{Lu}$/u.test(c));
    const words = name.match(/[\p{L}\p{N}]+/gu) ?? [];
    const fallback = capitals.length >= 2 ? capitals : letters;
    const chars = words.length > 1 ? words.map((w) => [...w][0]) : fallback;
    return [...chars.join('').toUpperCase()].slice(0, 2).join('') || 'P';
}
export function themeColor(value: string) {
    return /^(?:#[\da-f]{6}|hsl\(\d{1,3} \d{1,3}% \d{1,3}%\))$/i.test(value)
        ? value
        : '#3457d5';
}
export function makeLogo(data: Brand, name: string, theme: string) {
    if (data.logo_mode === 'custom' && data.logo) return data.logo;
    const raw = data.logo_color || theme || data.color;
    const color = themeColor(raw);
    const text = /^[\p{L}\p{N}]{1,3}$/u.test(data.logo_text)
        ? data.logo_text
        : initials(name);
    const size = [0, 62, 48, 34][[...text].length] || 42;
    const mark =
        data.logo_mode === 'payment'
            ? '<path d="M19 42 32 28H78L65 42ZM81 58 68 72H22L35 58Z" fill="white"/><path d="M39 49 47 57 65 39" stroke="#91f8ed" stroke-width="7" fill="none" stroke-linecap="round" stroke-linejoin="round"/>'
            : '<text x="50" y="50" text-anchor="middle" dy=".36em" font-family="Arial,sans-serif" font-size="' +
              size +
              '" font-weight="900" transform="translate(7 0) skewX(-8)" fill="white" textLength="' +
              ([...text].length === 1 ? 44 : 76) +
              '" lengthAdjust="spacingAndGlyphs">' +
              text +
              '</text>';
    const svg =
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" width="100" height="100"><defs><linearGradient id="bg" x2=".85" y2="1"><stop stop-color="white" stop-opacity=".24"/><stop offset=".46" stop-color="#071434" stop-opacity=".18"/><stop offset="1" stop-color="#061539" stop-opacity=".51"/></linearGradient></defs><rect width="100" height="100" rx="25" fill="' +
        color +
        '"/><rect width="100" height="100" rx="25" fill="url(#bg)"/>' +
        mark +
        '</svg>';
    return (
        'data:image/svg+xml;base64,' +
        btoa(
            Array.from(new TextEncoder().encode(svg), (n) =>
                String.fromCodePoint(n),
            ).join(''),
        )
    );
}
