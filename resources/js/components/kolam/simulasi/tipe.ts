import type { Tingkat } from '@/lib/panen';

export type Kolam = {
    id: number;
    kode: string;
    nama: string;
    panjang_m: number;
    lebar_m: number;
    tinggi_air_m: number;
    volume_air_m3: number;
    jumlah_ikan_awal: number;
    jumlah_ikan_hidup: number;
    bobot_awal_rata_g: number;
    bobot_target_panen_g: number;
    status: string;
    kecepatan_waktu: number;
    waktu_mulai_sandbox: string;
    waktu_sandbox_sekarang: string;
    foto_url: string | null;
    auto_pilot_aktif: boolean;
    hasil_unggahan: boolean;
};
export type Zona = { id: number; nama: string };
export type Perangkat = {
    id: number;
    kode: string;
    zona_id: number | null;
    jenis_perangkat: string;
    kode_jenis: string;
    status: string;
    interval_menit: number;
    baterai_persen: number;
};
export type Bacaan = {
    perangkat: string;
    zona: string | null;
    parameter: string;
    nilai: number | null;
    satuan: string;
    waktu_ukur: string;
    kualitas_data: 'normal' | 'outlier' | 'gagal';
    tingkat: Tingkat;
};
export type Detail = { kolam: Kolam; zona: Zona[]; perangkat: Perangkat[]; jadwal_pakan: Array<{ jam: string }> };
export type Ikan = {
    id: number;
    kode: string;
    bobot_g: number;
    panjang_cm: number;
    isi_lambung_persen: number;
    stres: number;
    status: string;
    zona: { nama: string } | null;
};
export type StatusSimulasi = {
    kolam: { waktu_sandbox_sekarang: string; status: string; auto_pilot_aktif: boolean };
    ikan: { jumlah_hidup: number; bobot_rata_hidup_g: number | null; target_bobot_g: number; target_tercapai: boolean };
};
export type HasilTick = {
    proses_harian: boolean;
    pakan_events: Array<{ waktu: string; gram: number }>;
    alert_baru: number;
    target_tercapai: boolean;
    bobot_rata_hidup_g: number | null;
    target_bobot_g: number;
    auto_pilot_aktif: boolean;
    menit_dijalankan: number;
    waktu_sekarang: string;
};
