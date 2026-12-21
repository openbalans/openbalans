// Amounts with two decimals as text: never as a number, which would be a float (LED-3).
// Keep the notation equal to src/DutchAmount.php in this package.
const PLAIN = /^(-?)(\d+)\.(\d{2})$/;
const DUTCH = /^(-?)(\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d{1,2}))?$/;

/** '1.234,5' becomes '1234.50'; null when the text is not an amount. */
export function toDecimal(text) {
    const match = text.trim().match(PLAIN) ?? text.trim().match(DUTCH);

    if (!match) return null;

    const whole = match[2].replaceAll('.', '').replace(/^0+(?=\d)/, '');
    const decimal = `${whole}.${(match[3] ?? '').padEnd(2, '0')}`;

    if (whole.length > 15) return null;

    return decimal === '0.00' ? decimal : match[1] + decimal;
}

/** '1234.50' becomes '1.234,50'. */
export function toDutch(decimal) {
    const [whole, cents] = decimal.split('.');

    return `${whole.replace(/\B(?=(\d{3})+$)/g, '.')},${cents}`;
}
