<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import { onMount } from 'svelte';
    import { ambil, GalatApi } from '@/lib/api';
    import { angka } from '@/lib/panen';

    type Hasil = {
        jenis: 'pertumbuhan' | 'lingkungan';
        total: number;
        baru: number;
        sama: number;
        konflik: number;
        galat: number;
        daftar: Array<{ baris: number; jenis: 'galat' | 'konflik'; pesan: string }>;
        contoh: Array<Record<string, string>>;
        kolam: Array<{ id: number | null; nama: string }>;
        tersimpan: boolean;
    };
    let { ontutup, ontersimpan }: { ontutup: () => void; ontersimpan: () => void } = $props();

    const KOLOM = { pertumbuhan: ['siklus_id', 'tanggal_waktu', 'bobot_rata_rata_sampel_g', 'target_bobot_g'], lingkungan: ['siklus_id', 'tanggal_waktu', 'posisi_pengamatan', 'do_mgl'] };
    let dialog: HTMLDialogElement;
    let berkas = $state<FileList | undefined>();
    let hasil = $state<Hasil | null>(null);
    let sibuk = $state<'' | 'periksa' | 'simpan'>('');
    let pesan = $state('');

    onMount(() => dialog.showModal());

    async function kirim(simpan: boolean): Promise<void> {
        const file = berkas?.[0];
        if (sibuk) return;
        if (!file) {
            pesan = 'Pilih berkas CSV lebih dulu.';
            return;
        }
        sibuk = simpan ? 'simpan' : 'periksa';
        pesan = '';
        const isi = new FormData();
        isi.append('berkas', file);
        isi.append('simpan', simpan ? '1' : '0');
        try {
            hasil = await ambil<Hasil>('/api/impor', { method: 'POST', body: isi });
            if (simpan) ontersimpan();
        } catch (alasan) {
            if (!simpan) hasil = null;
            pesan = alasan instanceof GalatApi && alasan.kolom.berkas ? alasan.kolom.berkas : alasan instanceof Error ? alasan.message : 'Berkas gagal diproses. Coba lagi.';
        } finally {
            sibuk = '';
        }
    }
</script>

<dialog bind:this={dialog} class="dialog-kolam" aria-labelledby="judul-unggah" onclose={ontutup}>
    <form novalidate onsubmit={(e) => { e.preventDefault(); void kirim(hasil !== null && !hasil.tersimpan); }}>
        <header>
            <h2 id="judul-unggah">Unggah data CSV</h2>
            <button type="button" class="tutup" aria-label="Tutup" onclick={() => dialog.close()}>×</button>
        </header>
        {#if !hasil?.tersimpan}
            <p class="info">Unggah berkas pertumbuhan lebih dulu, lalu berkas lingkungan. Data diperiksa dulu dan belum disimpan.</p>
            <label>
                Berkas CSV, paling besar 2 MB
                <input type="file" accept=".csv,text/csv" disabled={sibuk !== ''} bind:files={berkas} aria-describedby="galat-unggah" onchange={() => { hasil = null; if (berkas?.[0]) void kirim(false); }} />
            </label>
        {/if}
        <div aria-live="polite" class="isi">
            {#if sibuk}<p>{sibuk === 'simpan' ? 'Menyimpan data…' : 'Memeriksa berkas…'}</p>{/if}
            {#if hasil}
                <p class="rata">
                    <b>{hasil.tersimpan ? `${angka(hasil.baru, 0)} baris tersimpan` : `${angka(hasil.baru, 0)} dari ${angka(hasil.total, 0)} baris siap disimpan`}</b>
                    <small>Data {hasil.jenis}. {angka(hasil.sama, 0)} sudah ada, {angka(hasil.konflik, 0)} konflik, {angka(hasil.galat, 0)} galat.</small>
                </p>
                {#if hasil.daftar.length > 0}
                    <div class="peringatan">
                        <b>Baris yang {hasil.tersimpan ? 'dilewati' : 'akan dilewati'}</b>
                        <span>Konflik berarti nilainya berbeda dari data tersimpan. Data lama tidak diubah.</span>
                        <ul>
                            {#each hasil.daftar as d (d.baris)}<li><b>Baris {d.baris}, {d.jenis}.</b> {d.pesan}</li>{/each}
                        </ul>
                        {#if hasil.konflik + hasil.galat > hasil.daftar.length}<span>Masih ada {angka(hasil.konflik + hasil.galat - hasil.daftar.length, 0)} baris lain.</span>{/if}
                    </div>
                {/if}
                {#if hasil.tersimpan}
                    {#each hasil.kolam as k (k.nama)}<Link class="btn" href={`/kolam/${k.id}`}>Buka {k.nama}</Link>{/each}
                {:else}
                    <div class="tabel">
                        <table>
                            <caption>Lima baris pertama berkas</caption>
                            <thead><tr>{#each KOLOM[hasil.jenis] as k (k)}<th>{k}</th>{/each}</tr></thead>
                            <tbody>{#each hasil.contoh as c, i (i)}<tr>{#each KOLOM[hasil.jenis] as k (k)}<td>{c[k]}</td>{/each}</tr>{/each}</tbody>
                        </table>
                    </div>
                {/if}
            {/if}
        </div>
        {#if pesan}<p class="galat" id="galat-unggah" role="alert">{pesan}</p>{/if}
        <footer>
            <button type="button" class="btn" onclick={() => dialog.close()}>{hasil?.tersimpan ? 'Selesai' : 'Batal'}</button>
            {#if hasil?.tersimpan}
                <button type="button" class="btn pri" onclick={() => { hasil = null; berkas = undefined; }}>Unggah berkas lain</button>
            {:else if hasil}
                <button type="submit" class="btn pri" disabled={sibuk !== '' || hasil.baru === 0}>{hasil.baru === 0 ? 'Tidak ada data baru' : `Simpan ${angka(hasil.baru, 0)} baris`}</button>
            {/if}
        </footer>
    </form>
</dialog>

<style>
    input[type='file'] { padding: 10px 12px; }
    .isi { display: grid; gap: 14px; grid-template-columns: minmax(0, 1fr); }
    ul { list-style: none; display: grid; gap: 8px; max-height: 220px; overflow-y: auto; font-size: 14px; }
    .tabel { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; font-size: 13px; }
    caption { text-align: left; font-weight: 600; padding-bottom: 6px; }
    th, td { text-align: left; padding: 6px 10px 6px 0; border-bottom: 1px solid var(--line); white-space: nowrap; }
</style>
