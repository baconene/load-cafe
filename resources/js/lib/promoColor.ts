// Keeps admin-picked promo colours readable on the customer screens.
// A colour that is nearly black or nearly white (e.g. #000000) would vanish on
// the dark café background or on the cream card, so it falls back to the brand amber.

export const BRAND_AMBER = '#cf9a65'

function parseHex(hex: string | null | undefined): [number, number, number] | null {
    const m = /^#?([0-9a-f]{6})$/i.exec((hex ?? '').trim())
    if (!m) return null
    const n = parseInt(m[1], 16)
    return [(n >> 16) & 255, (n >> 8) & 255, n & 255]
}

function luminance([r, g, b]: [number, number, number]): number {
    const c = [r, g, b].map((v) => {
        const s = v / 255
        return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4
    })
    return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2]
}

/** The promo colour, or brand amber if the picked colour is too dark/light to see. */
export function promoAccent(hex: string | null | undefined): string {
    const rgb = parseHex(hex)
    if (!rgb) return BRAND_AMBER
    const l = luminance(rgb)
    return l < 0.06 || l > 0.8 ? BRAND_AMBER : `#${parseHex(hex)!.map((v) => v.toString(16).padStart(2, '0')).join('')}`
}

/** Text colour (dark ink or white) that reads best on top of the accent. */
export function onAccent(hex: string): string {
    const rgb = parseHex(hex)
    if (!rgb) return '#19120f'
    const l = luminance(rgb)
    // contrast with white vs with ink (#19120f ≈ 0.007)
    return (1.05 / (l + 0.05)) >= ((l + 0.05) / 0.057) ? '#ffffff' : '#19120f'
}

/** rgba() string of a hex colour, for glows and tints. */
export function alpha(hex: string, a: number): string {
    const rgb = parseHex(hex) ?? parseHex(BRAND_AMBER)!
    return `rgba(${rgb[0]}, ${rgb[1]}, ${rgb[2]}, ${a})`
}
