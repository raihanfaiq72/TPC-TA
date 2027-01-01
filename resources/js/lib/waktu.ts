/** Waktu kolam disimpan tanpa zona waktu dan selalu dibaca sebagai UTC, supaya jamnya tidak bergeser di browser. */
export function bacaWaktu(nilai: string | null | undefined): Date | null {
    if (!nilai) return null;
    const iso = nilai.replace(' ', 'T');
    const lengkap = iso.length === 10 ? `${iso}T00:00:00Z` : /(?:Z|[+-]\d{2}:?\d{2})$/i.test(iso) ? iso : `${iso}Z`;
    const hasil = new Date(lengkap);

    return Number.isNaN(hasil.getTime()) ? null : hasil;
}

export function tulisWaktu(nilai: Date): string {
    return nilai.toISOString().slice(0, 19).replace('T', ' ');
}

export function tambahHari(tanggal: string, hari: number): string {
    const d = bacaWaktu(tanggal.slice(0, 10)) ?? new Date();
    d.setUTCDate(d.getUTCDate() + hari);

    return d.toISOString().slice(0, 10);
}

export function formatWaktu(nilai: string | Date | null | undefined, opsi: Intl.DateTimeFormatOptions): string {
    const d = nilai instanceof Date ? nilai : bacaWaktu(nilai);

    return d === null ? '—' : d.toLocaleString('id-ID', { ...opsi, timeZone: 'UTC' });
}

export const TANGGAL_JAM: Intl.DateTimeFormatOptions = { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' };
