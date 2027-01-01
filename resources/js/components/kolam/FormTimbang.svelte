<script lang="ts">
    import { onMount } from 'svelte';
    import { ambil, GalatApi } from '@/lib/api';
    import { angka, tanggal as teksTanggal, tampilanStatus, type StatusPanen } from '@/lib/panen';
    import { say } from '@/lib/aqua-ui.svelte';

    type Kolam = { id: number; nama: string; status_panen: StatusPanen };
    let { kolam, ontutup, ontersimpan }: {
        kolam: Kolam;
        ontutup: () => void;
        ontersimpan: (status: StatusPanen | null) => void;
    } = $props();

    let dialog: HTMLDialogElement;
    let memuat = $state(true);
    let menyimpan = $state(false);
    let contoh = $state(false);
    let pesan = $state('');
    let konfirmasi = $state('');
    let galat = $state<Record<string, string>>({});
    let isian = $state<{ tanggal: string; jumlah: number | null; total: number | null; panjang: number | null; mati: number | null }>({
        tanggal: '', jumlah: null, total: null, panjang: null, mati: 0,
    });

    const status = $derived(kolam.status_panen);
    const paling = $derived(status.timbang_berikutnya);
    const hariIni = $derived(status.waktu_virtual.slice(0, 10));
    const belumWaktunya = $derived(paling > hariIni);
    const rata = $derived(isian.jumlah && isian.total ? isian.total / isian.jumlah : null);

    onMount(() => {
        dialog.showModal();
        isian.tanggal = paling > hariIni ? '' : hariIni;
        void isiAwal();
    });

    /** Isian awal dari sampel acak ikan simulasi, supaya pengguna tinggal memeriksa. */
    async function isiAwal(): Promise<void> {
        try {
            const sampel = await ambil<{ jumlah_sampel: number; bobot_total_sampel_g: number; panjang_rata_cm: number }>(
                `/api/kolam/${kolam.id}/sampel?n=25`,
            );
            if (sampel.jumlah_sampel > 0) {
                isian.jumlah = sampel.jumlah_sampel;
                isian.total = sampel.bobot_total_sampel_g;
                isian.panjang = sampel.panjang_rata_cm;
                contoh = true;
            }
        } catch {
            // Form tetap bisa diisi sendiri.
        } finally {
            memuat = false;
        }
    }

    function periksa(): boolean {
        const g: Record<string, string> = {};
        if (!isian.tanggal) g.tanggal = 'Pilih tanggal timbang.';
        else if (isian.tanggal < paling) g.tanggal = `Paling cepat ${teksTanggal(paling, true)}.`;
        else if (isian.tanggal > hariIni) g.tanggal = `Paling lambat ${teksTanggal(hariIni, true)}.`;
        if (!isian.jumlah || isian.jumlah < 1) g.jumlah_sampel = 'Isi minimal 1 ekor.';
        else if (isian.jumlah > status.ikan_hidup) g.jumlah_sampel = `Paling banyak ${status.ikan_hidup} ekor, sesuai ikan hidup.`;
        if (!isian.total || isian.total <= 0) g.bobot_total_sampel_g = 'Isi berat total lebih dari 0 gram.';
        if (!isian.panjang || isian.panjang <= 0) g.panjang_rata_cm = 'Isi panjang lebih dari 0 cm.';
        if (isian.mati === null || isian.mati < 0) g.jumlah_mati = 'Isi 0 bila tidak ada yang mati.';
        galat = g;

        return Object.keys(g).length === 0;
    }

    async function simpan(yakin = false): Promise<void> {
        pesan = '';
        if (!yakin) konfirmasi = '';
        if (menyimpan || !periksa()) return;
        menyimpan = true;

        try {
            const isi = await ambil<{ rekomendasi: StatusPanen | null }>(`/api/kolam/${kolam.id}/sampling`, {
                method: 'POST',
                body: {
                    tanggal: isian.tanggal,
                    jumlah_sampel: isian.jumlah,
                    jumlah_mati: isian.mati,
                    bobot_total_sampel_g: isian.total,
                    panjang_rata_cm: isian.panjang,
                    konfirmasi: yakin,
                },
            });
            const baru = isi.rekomendasi?.status;
            say(baru && baru !== status.status
                ? `Timbangan tersimpan. Status berubah: ${tampilanStatus(status.status).judul} → ${tampilanStatus(baru).judul}`
                : `Timbangan tersimpan. Status: ${tampilanStatus(baru).judul}`);
            ontersimpan(isi.rekomendasi);
            ontutup();
        } catch (alasan) {
            if (alasan instanceof GalatApi && alasan.isi?.perlu_konfirmasi) konfirmasi = alasan.message;
            else if (alasan instanceof GalatApi && Object.keys(alasan.kolom).length > 0) galat = alasan.kolom;
            else pesan = alasan instanceof Error ? alasan.message : 'Timbangan gagal disimpan. Coba lagi.';
        } finally {
            menyimpan = false;
        }
    }
</script>

{#snippet kesalahan(kolom: string)}
    {#if galat[kolom]}<span class="galat" id={`galat-${kolom}`} role="alert">{galat[kolom]}</span>{/if}
{/snippet}

<dialog bind:this={dialog} class="dialog-kolam" aria-labelledby="judul-timbang" onclose={ontutup}>
    <form novalidate onsubmit={(e) => { e.preventDefault(); void simpan(); }} oninput={() => (konfirmasi = '')}>
        <header>
            <h2 id="judul-timbang">Timbang ikan {kolam.nama}</h2>
            <button type="button" class="tutup" aria-label="Tutup" onclick={() => dialog.close()}>×</button>
        </header>

        {#if belumWaktunya}
            <p class="info">Timbangan berikutnya paling cepat {teksTanggal(paling, true)}. Hari ini di kolam: {teksTanggal(hariIni, true)}. Untuk memajukan waktu, buka tab Simulasi di halaman kolam.</p>
        {:else}
            {#if memuat}
                <p class="info" role="status">Mengambil sampel ikan simulasi…</p>
            {:else if contoh}
                <p class="info">Isian awal diambil dari {isian.jumlah ?? 25} ikan simulasi secara acak. Ubah bila perlu.</p>
            {/if}
            <label>
                Tanggal timbang
                <input type="date" bind:value={isian.tanggal} min={paling} max={hariIni} aria-invalid={Boolean(galat.tanggal)} aria-describedby="galat-tanggal" />
                {@render kesalahan('tanggal')}
            </label>
            <div class="dua">
                <label>
                    Jumlah ikan ditimbang (ekor)
                    <input type="number" inputmode="numeric" min="1" step="1" bind:value={isian.jumlah} aria-invalid={Boolean(galat.jumlah_sampel)} aria-describedby="galat-jumlah_sampel" />
                    {@render kesalahan('jumlah_sampel')}
                </label>
                <label>
                    Berat semuanya (gram)
                    <input type="number" inputmode="decimal" min="0" step="any" bind:value={isian.total} aria-invalid={Boolean(galat.bobot_total_sampel_g)} aria-describedby="galat-bobot_total_sampel_g" />
                    {@render kesalahan('bobot_total_sampel_g')}
                </label>
            </div>
            <output class="rata">
                Rata-rata <b>{rata === null ? '—' : `${angka(rata)} g per ekor`}</b>
                {#if status.bobot_g !== null}<small>Timbangan sebelumnya {angka(status.bobot_g)} g, target {angka(status.target_g)} g</small>{/if}
            </output>
            <div class="dua">
                <label>
                    Panjang rata-rata (cm)
                    <input type="number" inputmode="decimal" min="0" step="any" bind:value={isian.panjang} aria-invalid={Boolean(galat.panjang_rata_cm)} aria-describedby="galat-panjang_rata_cm" />
                    {@render kesalahan('panjang_rata_cm')}
                </label>
                <label>
                    Ikan mati sejak timbang terakhir
                    <input type="number" inputmode="numeric" min="0" step="1" bind:value={isian.mati} aria-invalid={Boolean(galat.jumlah_mati)} aria-describedby="galat-jumlah_mati" />
                    {@render kesalahan('jumlah_mati')}
                </label>
            </div>
            {#if konfirmasi}
                <div class="peringatan" role="alert">
                    <b>Periksa lagi beratnya</b>
                    <p>{konfirmasi}</p>
                    <button type="button" class="btn" disabled={menyimpan} onclick={() => void simpan(true)}>Sudah benar, simpan</button>
                </div>
            {/if}
            {#if pesan}<p class="galat" role="alert">{pesan}</p>{/if}
        {/if}

        <footer>
            <button type="button" class="btn" onclick={() => dialog.close()}>{belumWaktunya ? 'Tutup' : 'Batal'}</button>
            {#if !belumWaktunya}
                <button type="submit" class="btn pri" disabled={menyimpan || memuat}>{menyimpan ? 'Menyimpan…' : 'Simpan timbangan'}</button>
            {/if}
        </footer>
    </form>
</dialog>
