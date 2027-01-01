/**
 * Satu penjadwal untuk menyegarkan halaman.
 *
 * - request baru tidak dikirim sebelum yang lama selesai;
 * - `segarkan(true)` membatalkan request lama, dipakai setelah data berubah;
 * - berhenti total saat tab tersembunyi, dan menyegarkan sekali saat tampil lagi.
 */
export function buatPenjadwal(muat: (sinyal: AbortSignal) => Promise<unknown>, jedaMs: number) {
    let timer: ReturnType<typeof setTimeout> | undefined;
    let berjalan: AbortController | null = null;
    let mati = false;

    function jadwalkan(): void {
        clearTimeout(timer);
        if (!mati && !document.hidden) timer = setTimeout(() => void segarkan(), jedaMs);
    }

    async function segarkan(batalkanLama = false): Promise<void> {
        if (mati || document.hidden || (berjalan && !batalkanLama)) return;
        berjalan?.abort();
        const kendali = new AbortController();
        berjalan = kendali;
        clearTimeout(timer);

        try {
            await muat(kendali.signal);
        } catch {
            // Data terakhir tetap ditampilkan; percobaan berikutnya mengikuti jadwal.
        } finally {
            if (berjalan === kendali) {
                berjalan = null;
                jadwalkan();
            }
        }
    }

    function saatTampil(): void {
        if (document.hidden) {
            clearTimeout(timer);
            berjalan?.abort();
            berjalan = null;
        } else {
            void segarkan();
        }
    }

    document.addEventListener('visibilitychange', saatTampil);
    jadwalkan();

    return {
        segarkan,
        hentikan(): void {
            mati = true;
            clearTimeout(timer);
            berjalan?.abort();
            document.removeEventListener('visibilitychange', saatTampil);
        },
    };
}
