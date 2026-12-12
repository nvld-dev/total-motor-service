const maxMinor = 999999999999999n;
const maxQuantity = 2147483647n;
const group = new Intl.NumberFormat('id-ID');

export function validQuantity(value) {
    return /^[0-9]{1,10}$/.test(value) && BigInt(value) >= 1n && BigInt(value) <= maxQuantity;
}

export function minorUnits(value) {
    const [whole, fraction = ''] = value.split('.');
    return BigInt(whole) * 100n + BigInt(fraction.padEnd(2, '0'));
}

export function toDecimal(amount) {
    return (amount / 100n) + '.' + String(amount % 100n).padStart(2, '0');
}

export function rupiah(value) {
    const amount = typeof value === 'bigint' ? value : minorUnits(value);
    const fraction = String(amount % 100n).padStart(2, '0');
    return 'Rp' + group.format(amount / 100n) + (fraction === '00' ? '' : ',' + fraction);
}

export function discountInput(type, value) {
    if (!type || value === '') return '0.00';
    const format = type === 'persen' ? /^[0-9]{1,3}(?:[.,][0-9]{1,2})?$/
        : /^(?:[0-9]{1,13}|[0-9]{1,3}(?:\.[0-9]{3}){1,4})(?:,[0-9]{1,2})?$/;
    if (!format.test(value)) return null;
    const decimal = (type === 'nominal' ? value.replaceAll('.', '') : value).replace(',', '.');
    const amount = minorUnits(decimal);
    return amount <= (type === 'persen' ? 10000n : maxMinor) ? toDecimal(amount) : null;
}

export function wholeAmount(value) {
    const decimal = discountInput('nominal', value.trim());
    if (decimal === null) return null;
    const whole = (minorUnits(decimal) + 50n) / 100n * 100n;
    return whole <= maxMinor ? whole : null;
}

export function previewTotals(subtotal, type, value) {
    if (subtotal > maxMinor) return { error: 'Subtotal transaksi melebihi kapasitas penyimpanan.', field: 'items' };
    if (value === null) return { error: type === 'persen' ? 'Gunakan 0–100 dengan maksimal dua angka desimal.'
        : 'Masukkan nominal Rupiah yang valid, misalnya 10.000 atau 10.000,50.', field: 'discount' };
    const amount = minorUnits(value);
    const discount = type === 'persen' ? (subtotal * amount + 500000n) / 1000000n * 100n
        : (amount + 50n) / 100n * 100n;
    if ((type === 'nominal' && amount > subtotal) || discount > subtotal) {
        return { error: 'Diskon setelah pembulatan dan nilai nominal harus berada dalam subtotal.', field: 'discount' };
    }
    return { subtotal: toDecimal(subtotal), diskon: toDecimal(discount), total: toDecimal(subtotal - discount) };
}
