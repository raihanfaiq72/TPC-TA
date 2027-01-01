/** Bentuk data status panen dari StatusPanenService. Semua penilaian ada di backend. */
export type Tingkat = 'aman' | 'waspada' | 'kritis' | null;

export type ParameterAir = {
    parameter: string;
    nama: string;
    nilai: number | null;
    satuan: string | null;
    zona: string | null;
    tingkat: Tingkat;
    saran: string | null;
    waktu_ukur: string | null;
};

export type StatusPanen = {
    status: string;
    alasan: string;
    tindakan: string;
    jenis_tindakan: 'timbang' | 'periksa_air' | 'lihat_rencana' | 'ubah_target';
    siklus_id: number | null;
    siklus_urutan: number;
    bobot_g: number | null;
    target_g: number;
    persen_target: number;
    tanggal_sampling: string | null;
    umur_sampling_hari: number | null;
    jumlah_sampling: number;
    timbang_berikutnya: string;
    ikan_hidup: number;
    biomassa_kg: number | null;
    target_biomassa_kg: number | null;
    skor_kesiapan: number;
    air: { tingkat: Tingkat; skor: number | null; parameter: ParameterAir[] };
    waktu_virtual: string;
};

export type HasilPanen = {
    /** ok | ditahan | tidak_dapat_diestimasi | tidak_tersedia */
    status: string;
    alasan: string;
    status_panen: StatusPanen;
    riwayat_sampling?: Array<{ tanggal: string; bobot_g: number }>;
    prakiraan_bobot?: Array<{ tanggal: string; bobot_g: number; jenis: string }>;
    bobot_target_g?: number;
    peringatan?: string[];
    harga_terakhir?: { tanggal: string; harga_rp: number };
    harga_ringkasan?: { segar: boolean; umur_hari: number; diperbarui_pada: string | null; batas_segar_hari: number };
    sumber_harga?: { komoditas: string; level_harga: string; wilayah: string; sumber: string };
    // Hanya ada bila status = ok.
    keputusan?: 'menunggu' | 'panen_sekarang' | 'tidak_pasti';
    kepastian?: string;
    hari_ke_target?: number;
    hari_terpotong_batas?: boolean;
    tanggal_sampling?: string;
    tanggal_target?: string;
    sgr_harian?: number | null;
    biomass_sekarang_kg?: number;
    biomass_target_kg?: number;
    harga_sekarang_rp?: number;
    harga_target_rp?: number;
    harga_target_bawah_rp?: number | null;
    harga_target_atas_rp?: number | null;
    sumber_harga_target?: string;
    nilai_sekarang_rp?: number;
    nilai_target_kotor_rp?: number;
    nilai_target_bersih_rp?: number;
    biaya_pakan_rp?: number;
    harga_break_even_rp?: number;
    margin_break_even_persen?: number;
    penjelasan?: {
        harga: { arti: string; catatan: string; tanggal: string };
        harga_target: { status: string; arti: string; catatan: string };
        break_even: { rumus: string; arti: string; cara_baca: string; catatan: string };
        keputusan: { ringkas: string; arti_kepastian: string; catatan_fase?: string | null };
    };
};

export type Nada = 'baik' | 'hampir' | 'tunggu' | 'periksa' | 'kosong';

const TAMPILAN: Record<string, { judul: string; nada: Nada; ikon: string }> = {
    'siap panen': { judul: 'Siap panen', nada: 'baik', ikon: '✓' },
    'hampir siap': { judul: 'Hampir siap', nada: 'hampir', ikon: '◔' },
    'belum siap': { judul: 'Belum siap', nada: 'tunggu', ikon: '⏳' },
    'perlu evaluasi': { judul: 'Perlu evaluasi', nada: 'periksa', ikon: '!' },
    'data belum lengkap': { judul: 'Data belum lengkap', nada: 'kosong', ikon: '…' },
};

/** Teks, nada warna, dan ikon untuk sebuah status dari backend. */
export function tampilanStatus(status: string | undefined): { judul: string; nada: Nada; ikon: string } {
    return TAMPILAN[status ?? ''] ?? TAMPILAN['data belum lengkap'];
}

export const TAMPILAN_AIR: Record<string, { teks: string; ikon: string }> = {
    aman: { teks: 'Aman', ikon: '✓' },
    waspada: { teks: 'Waspada', ikon: '!' },
    kritis: { teks: 'Kritis', ikon: '✕' },
};

export function angka(nilai: number | null | undefined, desimal = 1): string {
    return nilai === null || nilai === undefined
        ? '—'
        : nilai.toLocaleString('id-ID', { maximumFractionDigits: desimal });
}

export function rupiah(nilai: number | null | undefined): string {
    return nilai === null || nilai === undefined ? '—' : `Rp${Math.round(nilai).toLocaleString('id-ID')}`;
}

/** Tanggal kalender tanpa pergeseran zona waktu. */
export function tanggal(nilai: string | null | undefined, panjang = false): string {
    if (!nilai) return '—';

    return new Date(`${nilai.slice(0, 10)}T00:00:00Z`).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: panjang ? 'long' : 'short',
        year: panjang ? 'numeric' : undefined,
        timeZone: 'UTC',
    });
}

/** Mengganti tanggal ISO di dalam kalimat backend menjadi format Indonesia. */
export function rapikanTanggal(teks: string): string {
    return teks.replace(/\b\d{4}-\d{2}-\d{2}\b/g, (iso) => tanggal(iso, true));
}

export function selisihHari(dari: string, sampai: string): number {
    return Math.round((Date.parse(`${sampai.slice(0, 10)}T00:00:00Z`) - Date.parse(`${dari.slice(0, 10)}T00:00:00Z`)) / 86400000);
}
