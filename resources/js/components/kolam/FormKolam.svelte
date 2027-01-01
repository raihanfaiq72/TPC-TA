<script lang="ts">
    import { onMount } from 'svelte';
    import { ambil, GalatApi } from '@/lib/api';
    import { say } from '@/lib/aqua-ui.svelte';
    import { angka } from '@/lib/panen';

    type Rencana = { jumlah_tebar: number | null; target_bobot_g: number | null; target_biomassa_kg: number | null };
    type KolamLama = { id: number; nama: string; bobot_target_panen_g: number; foto_url?: string | null };
    let { kolam = null, ontutup, ontersimpan }: {
        /** Kosong berarti membuat kolam baru. */
        kolam?: KolamLama | null;
        ontutup: () => void;
        ontersimpan: (id: number) => void;
    } = $props();

    let dialog: HTMLDialogElement;
    let menyimpan = $state(false);
    let pesan = $state('');
    let galat = $state<Record<string, string>>({});
    let rencana = $state<Rencana[]>([]);
    let rencanaSiap = $state(false);
    let foto = $state<FileList | undefined>();
    // svelte-ignore state_referenced_locally
    let isian = $state({
        nama: kolam?.nama ?? '',
        target: (kolam?.bobot_target_panen_g ?? null) as number | null,
        biomassa: null as number | null,
        ikan: 100 as number | null,
        panjang: 3 as number | null,
        lebar: 2 as number | null,
        tinggi: 1.2 as number | null,
        bobotAwal: 1.2 as number | null,
        panjangAwal: 3.5 as number | null,
    });

    // Kolam yang sudah terbuat tidak dibuat dua kali bila unggah fotonya gagal.
    let idBaru = 0;

    const volume = $derived((isian.panjang ?? 0) * (isian.lebar ?? 0) * (isian.tinggi ?? 0));

    onMount(async () => {
        dialog.showModal();
        if (!kolam) {
            // Target bawaan dari halaman Pengaturan; tetap bisa diisi sendiri bila gagal dimuat.
            const atur = await ambil<{ nilai: { target_bobot_g: number } }>('/api/pengaturan').catch(() => null);
            isian.target ??= atur?.nilai.target_bobot_g ?? null;
            return;
        }
        try {
            const semua = await ambil<Array<Rencana & { status: string }>>(`/api/kolam/${kolam.id}/siklus`);
            rencana = semua.filter((s) => s.status !== 'selesai').map((s) => ({ jumlah_tebar: s.jumlah_tebar, target_bobot_g: s.target_bobot_g, target_biomassa_kg: s.target_biomassa_kg }));
            isian.biomassa = rencana[0]?.target_biomassa_kg ?? null;
            rencanaSiap = rencana.length > 0;
        } catch {
            // Nama dan target tetap bisa diubah tanpa rencana siklus.
        }
    });

    function periksa(): boolean {
        const g: Record<string, string> = {};
        const positif = (nilai: number | null): boolean => nilai !== null && nilai > 0;
        if (!isian.nama.trim()) g.nama = 'Isi nama kolam.';
        if (!positif(isian.target)) g.bobot_target_panen_g = 'Isi target lebih dari 0 gram.';
        if (isian.biomassa !== null && !positif(isian.biomassa)) g.target_biomassa_kg = 'Isi lebih dari 0 kg, atau kosongkan.';
        if (!kolam) {
            if (!positif(isian.ikan)) g.jumlah_ikan_awal = 'Isi minimal 1 ekor.';
            else if ((isian.ikan ?? 0) > 20000) g.jumlah_ikan_awal = 'Paling banyak 20.000 ekor.';
            if (!positif(isian.panjang)) g.panjang_m = 'Isi lebih dari 0 m.';
            if (!positif(isian.lebar)) g.lebar_m = 'Isi lebih dari 0 m.';
            if (!positif(isian.tinggi)) g.tinggi_air_m = 'Isi lebih dari 0 m.';
            if (!positif(isian.bobotAwal)) g.bobot_awal_rata_g = 'Isi lebih dari 0 gram.';
            if (!positif(isian.panjangAwal)) g.panjang_awal_rata_cm = 'Isi lebih dari 0 cm.';
        }
        if (rencana.some((r) => !positif(r.jumlah_tebar) || !positif(r.target_bobot_g))) g.siklus = 'Lengkapi jumlah ikan dan target setiap siklus.';
        galat = g;

        return Object.keys(g).length === 0;
    }

    async function simpan(): Promise<void> {
        pesan = '';
        if (menyimpan || !periksa()) return;
        menyimpan = true;
        try {
            let id = kolam?.id ?? idBaru;
            if (kolam) {
                await ambil(`/api/kolam/${id}`, {
                    method: 'PUT',
                    body: {
                        nama: isian.nama,
                        bobot_target_panen_g: isian.target,
                        ...(rencanaSiap ? { target_biomassa_kg: isian.biomassa, siklus: rencana.map((r, i) => (i === 0 ? { ...r, target_bobot_g: isian.target, target_biomassa_kg: isian.biomassa } : r)) } : {}),
                    },
                });
            } else if (!idBaru) {
                const baru = await ambil<{ id: number }>('/api/kolam', {
                    method: 'POST',
                    body: {
                        nama: isian.nama,
                        kode: `C${Date.now().toString(36).toUpperCase().slice(-6)}`,
                        panjang_m: isian.panjang,
                        lebar_m: isian.lebar,
                        tinggi_air_m: isian.tinggi,
                        jumlah_ikan_awal: isian.ikan,
                        bobot_awal_rata_g: isian.bobotAwal,
                        bobot_awal_sd_g: 0.15,
                        panjang_awal_rata_cm: isian.panjangAwal,
                        dosis_harian_persen: 5,
                        bobot_target_panen_g: isian.target,
                        siklus: [{ jumlah_tebar: isian.ikan, target_bobot_g: isian.target, target_biomassa_kg: isian.biomassa }, ...rencana],
                    },
                });
                id = idBaru = baru.id;
            }
            if (foto?.[0]) {
                const isi = new FormData();
                isi.append('foto', foto[0]);
                await ambil(`/api/kolam/${id}/foto`, { method: 'POST', body: isi });
            }
            say(kolam ? 'Perubahan kolam tersimpan' : 'Kolam berhasil dibuat');
            ontersimpan(id);
            dialog.close();
        } catch (alasan) {
            if (alasan instanceof GalatApi && Object.keys(alasan.kolom).length > 0) {
                galat = alasan.kolom;
                pesan = Object.entries(alasan.kolom).filter(([k]) => k.includes('.') || k === 'kode' || k === 'foto').map(([, v]) => v).join(' ');
            } else pesan = alasan instanceof Error ? alasan.message : 'Kolam gagal disimpan. Coba lagi.';
        } finally {
            menyimpan = false;
        }
    }

    function tambahSiklus(): void {
        const acuan = rencana.at(-1);
        rencana.push({ jumlah_tebar: acuan?.jumlah_tebar ?? isian.ikan, target_bobot_g: acuan?.target_bobot_g ?? isian.target, target_biomassa_kg: null });
    }
</script>

{#snippet kesalahan(kolom: string)}
    {#if galat[kolom]}<span class="galat" id={`salah-${kolom}`} role="alert">{galat[kolom]}</span>{/if}
{/snippet}

{#snippet bilangan(label: string, kunci: 'target' | 'biomassa' | 'ikan' | 'panjang' | 'lebar' | 'tinggi' | 'bobotAwal' | 'panjangAwal', kolom: string, bulat = false)}
    <label>
        {label}
        <input type="number" min="0" step={bulat ? 1 : 'any'} inputmode={bulat ? 'numeric' : 'decimal'} bind:value={isian[kunci]} aria-invalid={Boolean(galat[kolom])} aria-describedby={`salah-${kolom}`} />
        {@render kesalahan(kolom)}
    </label>
{/snippet}

<dialog bind:this={dialog} class="dialog-kolam" aria-labelledby="judul-kolam" onclose={ontutup}>
    <form novalidate onsubmit={(e) => { e.preventDefault(); void simpan(); }}>
        <header>
            <h2 id="judul-kolam">{kolam ? 'Ubah kolam' : 'Buat kolam'}</h2>
            <button type="button" class="tutup" aria-label="Tutup" onclick={() => dialog.close()}>×</button>
        </header>
        <label>
            Nama kolam
            <input maxlength="100" placeholder="Contoh: Kolam belakang rumah" bind:value={isian.nama} aria-invalid={Boolean(galat.nama)} aria-describedby="salah-nama" />
            {@render kesalahan('nama')}
        </label>
        <div class="dua">
            {#if !kolam}{@render bilangan('Jumlah ikan ditebar (ekor)', 'ikan', 'jumlah_ikan_awal', true)}{/if}
            {@render bilangan('Target bobot panen (gram per ekor)', 'target', 'bobot_target_panen_g')}
        </div>
        {#if !kolam || rencanaSiap}
            {@render bilangan('Target total panen (kg), boleh dikosongkan', 'biomassa', 'target_biomassa_kg')}
            <p class="petunjuk">Bila diisi, kolam baru "Siap panen" setelah bobot per ekor dan total kilogram tercapai.</p>
        {/if}
        {#if !kolam}
            <div class="tiga">
                {@render bilangan('Panjang (m)', 'panjang', 'panjang_m')}
                {@render bilangan('Lebar (m)', 'lebar', 'lebar_m')}
                {@render bilangan('Tinggi air (m)', 'tinggi', 'tinggi_air_m')}
            </div>
            <p class="info">Isi air sekitar {angka(volume)} m³ atau {angka(volume * 1000, 0)} liter.</p>
        {/if}
        <details>
            <summary>Pilihan lain</summary>
            <div class="lain">
                {#if !kolam}
                    <div class="dua">
                        {@render bilangan('Bobot bibit rata-rata (gram)', 'bobotAwal', 'bobot_awal_rata_g')}
                        {@render bilangan('Panjang bibit rata-rata (cm)', 'panjangAwal', 'panjang_awal_rata_cm')}
                    </div>
                {/if}
                <label>
                    {kolam?.foto_url ? 'Ganti foto kolam' : 'Foto kolam'}
                    <input type="file" accept="image/jpeg,image/png,image/webp" bind:files={foto} />
                </label>
                {#if !kolam || rencanaSiap}
                    <div>
                        <b>{kolam ? 'Rencana siklus' : 'Siklus berikutnya'}</b>
                        <p class="petunjuk">Dipakai simulasi otomatis setelah siklus sebelumnya panen.</p>
                        {#each rencana as r, i (r)}
                            <div class="siklus">
                                <label>Siklus {kolam ? i + 1 : i + 2}: ikan (ekor)<input type="number" min="1" max="20000" step="1" inputmode="numeric" bind:value={r.jumlah_tebar} /></label>
                                {#if !kolam || i > 0}
                                    <label>Target (gram)<input type="number" min="0" step="any" inputmode="decimal" bind:value={r.target_bobot_g} /></label>
                                    <button type="button" class="btn" aria-label={`Hapus siklus ${kolam ? i + 1 : i + 2}`} onclick={() => rencana.splice(i, 1)}>Hapus</button>
                                {/if}
                            </div>
                        {/each}
                        {@render kesalahan('siklus')}
                        <button type="button" class="btn" disabled={rencana.length >= 19} onclick={tambahSiklus}>Tambah siklus</button>
                    </div>
                {/if}
            </div>
        </details>
        {#if pesan}<p class="galat" role="alert">{pesan}</p>{/if}
        <footer>
            <button type="button" class="btn" onclick={() => dialog.close()}>Batal</button>
            <button type="submit" class="btn pri" disabled={menyimpan}>{menyimpan ? 'Menyimpan…' : kolam ? 'Simpan perubahan' : 'Buat kolam'}</button>
        </footer>
    </form>
</dialog>

<style>
    .tiga { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; align-items: end; }
    summary { min-height: 44px; display: flex; align-items: center; cursor: pointer; font-weight: 700; color: var(--green); }
    summary::before { content: '▸'; margin-right: 8px; }
    details[open] > summary::before { content: '▾'; }
    .lain { display: grid; gap: 16px; }
    .siklus { display: flex; flex-wrap: wrap; align-items: end; gap: 10px; margin: 10px 0; }
    .siklus label { flex: 1 1 130px; }
    input[type='file'] { padding: 10px 12px; }
</style>
