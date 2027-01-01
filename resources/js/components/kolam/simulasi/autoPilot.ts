import { ambil } from '@/lib/api';
import { bacaWaktu, tambahHari, tulisWaktu } from '@/lib/waktu';
import type { HasilTick } from './tipe';

export type PengaturanPilot = { jamPakan: string[]; jamTimbang: string; jumlahTimbang: number };

const kunci = (id: number): string => `aqua-auto-pilot-${id}`;

/** Pengaturan disimpan di browser supaya auto pilot bisa dilanjutkan setelah halaman dimuat ulang. */
export function bacaPengaturan(id: number): PengaturanPilot | null {
    try {
        const isi = JSON.parse(window.localStorage.getItem(kunci(id)) ?? 'null') as PengaturanPilot | null;

        return isi && Array.isArray(isi.jamPakan) && isi.jamPakan.length > 0 && isi.jamTimbang ? isi : null;
    } catch {
        return null;
    }
}

function simpanPengaturan(id: number, isi: PengaturanPilot | null): void {
    try {
        if (isi) window.localStorage.setItem(kunci(id), JSON.stringify(isi));
        else window.localStorage.removeItem(kunci(id));
    } catch {
        // localStorage bisa diblokir; auto pilot tetap berjalan di tab ini.
    }
}

/** Jadwal timbang: 7 hari setelah acuan, atau jam timbang terdekat bila sudah lewat. */
function timbangBerikutnya(sekarang: Date, acuan: string, jam: string): Date {
    const jadwal = bacaWaktu(`${tambahHari(acuan, 7)} ${jam}:00`) as Date;
    if (jadwal > sekarang) return jadwal;

    const hariIni = tulisWaktu(sekarang).slice(0, 10);
    const terdekat = bacaWaktu(`${hariIni} ${jam}:00`) as Date;

    return terdekat > sekarang ? terdekat : (bacaWaktu(`${tambahHari(hariIni, 1)} ${jam}:00`) as Date);
}

async function timbangOtomatis(id: number, tanggal: string, jumlah: number): Promise<void> {
    const sampel = await ambil<{ jumlah_sampel: number; bobot_total_sampel_g: number; panjang_rata_cm: number }>(`/api/kolam/${id}/sampel?n=${jumlah}`);
    if (sampel.jumlah_sampel === 0) throw new Error('Tidak ada ikan hidup untuk ditimbang.');

    await ambil(`/api/kolam/${id}/sampling`, {
        method: 'POST',
        body: {
            tanggal,
            jumlah_sampel: sampel.jumlah_sampel,
            jumlah_mati: 0,
            bobot_total_sampel_g: sampel.bobot_total_sampel_g,
            panjang_rata_cm: sampel.panjang_rata_cm,
            // Sampel berasal dari ikan simulasi, jadi tidak ada salah ketik untuk dikonfirmasi.
            konfirmasi: true,
        },
    });
}

type Kait = {
    berhenti: () => boolean;
    /** Dipanggil setelah tiap langkah; berikutnya menunggu sampai selesai. */
    setelahLangkah: (hasil: HasilTick, ditimbang: boolean) => Promise<void>;
    siklusBaru: (urutan: number) => Promise<{ sekarang: string; mulai: string }>;
};

/** Menjalankan simulasi sampai semua siklus selesai. Mengembalikan false bila dihentikan. */
export async function jalankanPilot(
    id: number,
    isi: PengaturanPilot,
    awal: { sekarang: string; acuanTimbang: string },
    kait: Kait,
): Promise<boolean> {
    await ambil(`/api/kolam/${id}/pakan/jadwal`, { method: 'PUT', body: { jadwal: isi.jamPakan } });
    await ambil(`/api/kolam/${id}/simulasi/auto-pilot/start`, { method: 'POST', body: {} });
    simpanPengaturan(id, isi);

    let sekarang = bacaWaktu(awal.sekarang) as Date;
    let terakhir = awal.acuanTimbang.slice(0, 10);
    let timbang = timbangBerikutnya(sekarang, terakhir, isi.jamTimbang);

    while (!kait.berhenti()) {
        const sisa = Math.ceil((timbang.getTime() - sekarang.getTime()) / 60000);
        const hasil = await ambil<HasilTick>(`/api/kolam/${id}/simulasi/tick`, {
            method: 'POST',
            body: { menit: Math.min(360, Math.max(1, sisa)) },
        });
        if (hasil.menit_dijalankan <= 0 && !hasil.target_tercapai) throw new Error('Simulasi berhenti sebelum target tercapai.');
        sekarang = bacaWaktu(hasil.waktu_sekarang) as Date;

        const waktunya = sekarang >= timbang;
        if (waktunya) {
            const tanggal = tulisWaktu(timbang).slice(0, 10);
            await timbangOtomatis(id, tanggal, isi.jumlahTimbang);
            terakhir = tanggal;
            timbang = timbangBerikutnya(sekarang, tanggal, isi.jamTimbang);
        }
        // Timbangan panen: tanpa ini siklus berakhir dengan bobot lama.
        const kini = tulisWaktu(sekarang).slice(0, 10);
        const panen = hasil.target_tercapai && kini > terakhir;
        if (panen) await timbangOtomatis(id, kini, isi.jumlahTimbang);
        await kait.setelahLangkah(hasil, waktunya || panen);

        if (hasil.target_tercapai) {
            const lanjut = await ambil<{ selesai: boolean; siklus: { urutan: number } | null }>(`/api/kolam/${id}/siklus/next`, { method: 'POST' });
            if (lanjut.selesai) {
                simpanPengaturan(id, null);

                return true;
            }
            const baru = await kait.siklusBaru(lanjut.siklus?.urutan ?? 0);
            sekarang = bacaWaktu(baru.sekarang) as Date;
            terakhir = baru.mulai.slice(0, 10);
            timbang = timbangBerikutnya(sekarang, terakhir, isi.jamTimbang);
        } else if (!hasil.auto_pilot_aktif) {
            break;
        }
    }

    return false;
}

export async function hentikanPilot(id: number): Promise<void> {
    simpanPengaturan(id, null);
    await ambil(`/api/kolam/${id}/simulasi/auto-pilot/stop`, { method: 'POST' });
}
