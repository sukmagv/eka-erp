const rupiah = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    minimumFractionDigits: 0,
    maximumFractionDigits: 0,
});

/** Format a number (or Laravel decimal string) as Rupiah, e.g. Rp 1.500.000 */
export function formatRupiah(value: number | string): string {
    return rupiah.format(Number(value) || 0);
}
