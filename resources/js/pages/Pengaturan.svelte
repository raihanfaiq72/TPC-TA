<script lang="ts">
    import { Link, router } from '@inertiajs/svelte';
    import { onMount } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { ambil, GalatApi } from '@/lib/api';
    import { aquaUi, say, toggleWire } from '@/lib/aqua-ui.svelte';
    import { angka } from '@/lib/panen';

    type Kunci = 'target_bobot_g' | 'do_kritis' | 'do_aman' | 'ph_kritis_min' | 'ph_aman_min' | 'ph_aman_maks' | 'ph_kritis_maks';
    type Nilai = Record<Kunci, number | null>;

    let isian = $state<Nilai | null>(null);
    let tersimpan = $state<Nilai | null>(null);
    let bawaan = $state<Nilai | null>(null);
    let galatMuat = $state('');
    let pesan = $state('');
    let galat = $state<Record<string, string>>({});
    let menyimpan = $state(false);

    const berubah = $derived(JSON.stringify(isian) !== JSON.stringify(tersimpan));
    const sudahBawaan = $derived(JSON.stringify(isian) === JSON.stringify(bawaan));

    function pasang(r: { nilai: Nilai; bawaan: Nilai }): void {
        tersimpan = r.nilai;
        bawaan = r.bawaan;
        isian = { ...r.nilai };
    }

    async function muat(): Promise<void> {
        galatMuat = '';
        try {
            pasang(await ambil<{ nilai: Nilai; bawaan: Nilai }>('/api/pengaturan'));
        } catch (alasan) {
            galatMuat = alasan instanceof Error ? alasan.message : 'Pengaturan gagal dimuat.';
        }
    }

    async function simpan(event: SubmitEvent): Promise<void> {
        event.preventDefault();
        if (menyimpan) return;
        menyimpan = true;
        galat = {};
        pesan = '';
        try {
            pasang(await ambil<{ nilai: Nilai; bawaan: Nilai }>('/api/pengaturan', { method: 'PUT', body: isian }));
            say('Pengaturan tersimpan dan langsung dipakai');
        } catch (alasan) {
            if (alasan instanceof GalatApi && Object.keys(alasan.kolom).length > 0) galat = alasan.kolom;
            else pesan = alasan instanceof Error ? alasan.message : 'Pengaturan gagal disimpan. Coba lagi.';
        } finally {
            menyimpan = false;
        }
    }

    onMount(() => void muat());
</script>

{#snippet bilangan(kunci: Kunci, label: string, satuan: string)}
    {#if isian}
        <label>
            {label}
            <span class="isi"><input type="number" step="any" min="0" inputmode="decimal" bind:value={isian[kunci]} aria-invalid={Boolean(galat[kunci])} aria-describedby={`galat-${kunci}`} /> {satuan}</span>
            <small>Bawaan {angka(bawaan?.[kunci], 2)}</small>
            {#if galat[kunci]}<span class="galat" id={`galat-${kunci}`} role="alert">{galat[kunci]}</span>{/if}
        </label>
    {/if}
{/snippet}

<AppHead title="Pengaturan" />

<div class="tumpuk">
    <h1>Pengaturan</h1>
    {#if galatMuat}
        <div class="card keadaan" role="alert">
            <h2>Pengaturan belum bisa dimuat</h2>
            <p>{galatMuat}</p>
            <button type="button" class="btn pri" onclick={() => void muat()}>Coba lagi</button>
        </div>
    {:else if isian === null}
        <div class="kerangka" style="height:420px" role="status" aria-label="Memuat pengaturan"></div>
    {:else}
        <form class="tumpuk" novalidate onsubmit={(e) => void simpan(e)}>
            <section class="card">
                <h2>Target panen</h2>
                <p>Terisi otomatis saat membuat kolam baru. Target kolam yang sudah ada tidak berubah.</p>
                <div class="kisi">{@render bilangan('target_bobot_g', 'Target bobot', 'gram per ekor')}</div>
            </section>
            <section class="card">
                <h2>Batas oksigen</h2>
                <p>Di bawah batas kritis, status kolam menjadi "Perlu evaluasi" dan perkiraan panen ditahan.</p>
                <div class="kisi">
                    {@render bilangan('do_aman', 'Aman mulai dari', 'mg/L')}
                    {@render bilangan('do_kritis', 'Kritis di bawah', 'mg/L')}
                </div>
            </section>
            <section class="card">
                <h2>Batas pH</h2>
                <p>Di antara batas aman dan batas kritis, pH dinilai waspada.</p>
                <div class="kisi">
                    {@render bilangan('ph_aman_min', 'Aman mulai dari', '')}
                    {@render bilangan('ph_aman_maks', 'Aman sampai', '')}
                    {@render bilangan('ph_kritis_min', 'Kritis di bawah', '')}
                    {@render bilangan('ph_kritis_maks', 'Kritis mulai dari', '')}
                </div>
            </section>
            {#if pesan}<p class="galat" role="alert">{pesan}</p>{/if}
            <div class="aksi">
                <button type="submit" class="btn pri" disabled={!berubah || menyimpan}>{menyimpan ? 'Menyimpan…' : 'Simpan pengaturan'}</button>
                <button type="button" class="btn" disabled={sudahBawaan} onclick={() => { if (bawaan) isian = { ...bawaan }; }}>Isi nilai bawaan</button>
            </div>
            <p class="kecil">Batas berlaku untuk semua kolam dan semua pengguna. Nilai bawaan berasal dari rujukan budidaya lele di tabel aturan ambang.</p>
        </form>
    {/if}

    <section class="card">
        <h2>Akun dan tampilan</h2>
        <ul>
            <li><Link href="/settings/profile">Profil: nama dan email</Link></li>
            <li><Link href="/settings/security">Keamanan: kata sandi dan verifikasi dua langkah</Link></li>
            <li><button type="button" role="switch" aria-checked={aquaUi.wire} onclick={toggleWire}>Mode hitam-putih untuk dicetak: <b>{aquaUi.wire ? 'aktif' : 'mati'}</b></button></li>
            <li><button type="button" onclick={() => router.post('/logout')}>Keluar</button></li>
        </ul>
    </section>
</div>

<style>
    h2 { font-size: 18px; }
    section > p, small, .kecil { color: var(--muted); font-size: 14px; font-weight: 400; }
    .kisi { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 230px), 1fr)); gap: 16px; margin-top: 14px; }
    label { display: grid; gap: 5px; align-content: start; font-weight: 600; font-size: 14px; }
    .isi { display: flex; align-items: center; gap: 10px; font-weight: 400; color: var(--text2); }
    input { width: 120px; min-height: 46px; padding: 0 12px; border: 1px solid #8090ab; border-radius: var(--r3); background: var(--card); font-size: 16px; }
    input[aria-invalid='true'] { border-color: var(--bad); background: var(--bad-bg); }
    .galat { color: var(--bad); font-weight: 600; font-size: 14px; }
    .aksi { display: flex; flex-wrap: wrap; gap: 10px; }
    ul { list-style: none; margin-top: 8px; }
    li { border-top: 1px solid var(--line); }
    li :global(a), li button { display: flex; gap: 5px; align-items: center; width: 100%; min-height: 48px; font-weight: 600; text-align: left; }
    li :global(a:hover), li button:hover { color: var(--green); text-decoration: underline; }
</style>
