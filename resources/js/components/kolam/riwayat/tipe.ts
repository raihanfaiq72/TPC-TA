export type Timbang = { id: number; tanggal: string; jumlah_sampel: number; jumlah_mati: number; bobot_rata_g: number };
export type HariIkan = { tanggal: string; bobot_rata_g: number; stres_rata: number; jumlah_mati: number };
export type Siklus = {
    id: number;
    urutan: number;
    jumlah_tebar: number;
    target_bobot_g: number;
    target_biomassa_kg: number | null;
    status: 'pending' | 'aktif' | 'selesai';
    tanggal_mulai: string | null;
    tanggal_selesai: string | null;
    bobot_akhir_g: number | null;
    biomassa_akhir_g: number | null;
    jumlah_mati: number;
};
