<script lang="ts">
    import { Link, router } from '@inertiajs/svelte';
    import { onMount } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import GrafikBobot from '@/components/kolam/GrafikBobot.svelte';
    import KartuKeputusan from '@/components/kolam/KartuKeputusan.svelte';
    import KualitasAir from '@/components/kolam/KualitasAir.svelte';
    import type PanelSimulasi from '@/components/kolam/simulasi/PanelSimulasi.svelte';
    import type { Detail } from '@/components/kolam/simulasi/tipe';
    import RencanaPanen from '@/components/RencanaPanen.svelte';
    import SumberData from '@/components/SumberData.svelte';
    import { ambil } from '@/lib/api';
    import { angka, tanggal, type HasilPanen } from '@/lib/panen';
    import { buatPenjadwal } from '@/lib/penjadwal';

    const JEDA_DIAM_MS = 30000;
    const id = Number(window.location.pathname.match(/\/kolam\/(\d+)/)?.[1] ?? 0);
    const query = new URLSearchParams(window.location.search);

    let detail = $state<Detail | null>(null);
    let panen = $state<HasilPanen | null>(null);
    let galat = $state('');
    let tab = $state<'kolam' | 'simulasi'>(query.get('tab') === 'simulasi' ? 'simulasi' : 'kolam');
    /** Panel simulasi tetap terpasang setelah dibuka, supaya simulasi berjalan saat pengguna melihat keputusan. */
    let simulasiDipasang = $state(false);
    let panel = $state<ReturnType<typeof PanelSimulasi> | null>(null);
    let timbang = $state(false);
    let ubah = $state(query.has('edit'));
    let rayakan = $state(false);
    let penjadwal: ReturnType<typeof buatPenjadwal> | undefined;

    const status = $derived(panen?.status_panen ?? null);

    async function muatDetail(sinyal?: AbortSignal): Promise<void> {
        detail = await ambil<Detail>(`/api/kolam/${id}`, { signal: sinyal });
    }

    async function muatBerubah(sinyal?: AbortSignal): Promise<void> {
        const [hasil] = await Promise.all([
            ambil<HasilPanen>(`/api/kolam/${id}/panen`, { signal: sinyal }),
            tab === 'simulasi' ? panel?.segarkan(sinyal) : undefined,
        ]);
        panen = hasil;
        cekSelamat(hasil);
    }

    /** Ucapan selamat muncul sekali untuk tiap siklus yang siap panen. */
    function cekSelamat({ status_panen: s }: HasilPanen): void {
        if (s.status !== 'siap panen' || rayakan) return;
        const kunci = `aqua-selamat-${s.siklus_id}`;
        try {
            if (window.localStorage.getItem(kunci)) return;
            window.localStorage.setItem(kunci, '1');
            rayakan = true;
        } catch {
            // Tanpa localStorage, ucapan dilewati agar tidak muncul berulang.
        }
    }

    async function muatAwal(): Promise<void> {
        galat = '';
        try {
            await Promise.all([muatDetail(), muatBerubah()]);
            if (detail?.kolam.hasil_unggahan) tab = 'kolam';
            if (tab === 'simulasi' || detail?.kolam.auto_pilot_aktif) simulasiDipasang = true;
        } catch (alasan) {
            galat = alasan instanceof Error ? alasan.message : 'Kolam gagal dimuat.';
        }
    }

    async function setelahBerubah({ kolam }: { kolam: boolean }): Promise<void> {
        if (kolam) await muatDetail();
        await penjadwal?.segarkan(true);
    }

    function pilihTab(baru: typeof tab): void {
        tab = baru;
        if (baru === 'simulasi') simulasiDipasang = true;
        void penjadwal?.segarkan(true);
    }

    function keBagian(tujuan: string): void {
        const diam = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        document.getElementById(tujuan)?.scrollIntoView({ behavior: diam ? 'auto' : 'smooth' });
    }

    function kerjakan(): void {
        const jenis = status?.jenis_tindakan;
        if (jenis === 'timbang' && detail?.kolam.hasil_unggahan) router.visit('/kolam?unggah=1');
        else if (jenis === 'timbang') timbang = true;
        else if (jenis === 'ubah_target') ubah = true;
        else keBagian(jenis === 'periksa_air' ? 'kualitas-air' : 'rencana-panen');
    }

    onMount(() => {
        void muatAwal();
        penjadwal = buatPenjadwal(muatBerubah, JEDA_DIAM_MS);

        return () => penjadwal?.hentikan();
    });
</script>

<AppHead title={detail?.kolam.nama ?? 'Kolam'} />

{#if galat && (detail === null || panen === null)}
    <div class="card keadaan" role="alert">
        <h1>Kolam belum bisa dibuka</h1>
        <p>{galat}</p>
        <button type="button" class="btn pri" onclick={() => void muatAwal()}>Coba lagi</button>
        <Link class="btn" href="/kolam">Ke daftar kolam</Link>
    </div>
{:else if detail === null || panen === null || status === null}
    <div class="tumpuk" role="status" aria-label="Memuat kolam">
        <div class="kerangka" style="height:60px"></div>
        <div class="kerangka" style="height:250px"></div>
        <div class="kerangka" style="height:300px"></div>
    </div>
{:else}
    <div class="tumpuk">
        <div class="kepala">
            <div>
                <Link class="kembali" href="/kolam">← Daftar kolam</Link>
                <h1>{detail.kolam.nama}</h1>
                <p>{angka(status.ikan_hidup, 0)} ikan hidup. Siklus {status.siklus_urutan}, {tanggal(status.waktu_virtual, true)}.</p>
            </div>
            <div class="aksi">
                <button type="button" class="btn" onclick={() => (ubah = true)}>Ubah kolam</button>
                {#if status.jenis_tindakan !== 'timbang' && !detail.kolam.hasil_unggahan}<button type="button" class="btn" onclick={() => (timbang = true)}>Timbang ikan</button>{/if}
            </div>
        </div>

        {#if detail.kolam.hasil_unggahan}
            <p class="unggahan">Data kolam ini berasal dari unggahan CSV. Untuk menambah timbangan, unggah berkas terbaru di Daftar kolam.</p>
        {:else}
        <div class="tab" role="tablist" aria-label="Tampilan kolam">
            {#each [['kolam', 'Kolam saya'], ['simulasi', 'Simulasi']] as const as [kunci, nama] (kunci)}
                <button
                    type="button"
                    role="tab"
                    id={`tab-${kunci}`}
                    aria-selected={tab === kunci}
                    aria-controls={`isi-${kunci}`}
                    tabindex={tab === kunci ? 0 : -1}
                    onclick={() => pilihTab(kunci)}
                    onkeydown={(e) => {
                        if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
                        const lain = tab === 'kolam' ? 'simulasi' : 'kolam';
                        pilihTab(lain);
                        document.getElementById(`tab-${lain}`)?.focus();
                    }}>{nama}</button>
            {/each}
        </div>
        {/if}

        <div class="tumpuk" role="tabpanel" id="isi-kolam" aria-labelledby="tab-kolam" hidden={tab !== 'kolam'}>
            <KartuKeputusan {status} {rayakan} unggahan={detail.kolam.hasil_unggahan} onaksi={kerjakan} />
            <section class="card" aria-labelledby="judul-bobot">
                <h2 id="judul-bobot">Bobot menuju target</h2>
                <GrafikBobot riwayat={panen.riwayat_sampling ?? []} prakiraan={panen.prakiraan_bobot} target={status.target_g} />
            </section>
            <KualitasAir air={status.air} />
            <RencanaPanen hasil={panen} onperbarui={() => void penjadwal?.segarkan(true)} />
            {#await import('@/components/kolam/riwayat/RiwayatKolam.svelte')}
                <div class="kerangka" style="height:200px"></div>
            {:then { default: RiwayatKolam }}
                <RiwayatKolam kolamId={id} mulai={detail.kolam.waktu_mulai_sandbox} panen={status} />
            {/await}
        </div>

        <div role="tabpanel" id="isi-simulasi" aria-labelledby="tab-simulasi" hidden={tab !== 'simulasi'}>
            {#if simulasiDipasang}
                {#await import('@/components/kolam/simulasi/PanelSimulasi.svelte')}
                    <div class="kerangka" style="height:500px"></div>
                {:then { default: Panel }}
                    <Panel bind:this={panel} {detail} panen={status} onberubah={setelahBerubah} />
                {/await}
            {/if}
        </div>
        <SumberData />
    </div>

    {#if timbang}
        {#await import('@/components/kolam/FormTimbang.svelte') then { default: FormTimbang }}
            <FormTimbang kolam={{ id, nama: detail.kolam.nama, status_panen: status }} ontutup={() => (timbang = false)} ontersimpan={() => void penjadwal?.segarkan(true)} />
        {/await}
    {/if}
    {#if ubah}
        {#await import('@/components/kolam/FormKolam.svelte') then { default: FormKolam }}
            <FormKolam kolam={detail.kolam} ontutup={() => (ubah = false)} ontersimpan={() => void setelahBerubah({ kolam: true })} />
        {/await}
    {/if}
{/if}

<style>
    .kepala { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end; gap: 14px; }
    .kepala p { color: var(--muted); }
    .kepala :global(.kembali) { display: inline-flex; align-items: center; min-height: 44px; color: var(--green); font-weight: 600; }
    .aksi { display: flex; gap: 10px; }
    .tab { display: flex; gap: 4px; border-bottom: 1px solid var(--line2); }
    .tab button { min-height: 46px; padding: 0 18px; font-weight: 700; color: var(--muted); border-bottom: 3px solid transparent; }
    .tab button[aria-selected='true'] { color: var(--green); border-bottom-color: var(--green); }
    .unggahan { padding: 12px 14px; border-radius: var(--r3); background: var(--soft); color: var(--text2); }
    [hidden] { display: none; }
    section h2 { font-size: 18px; margin-bottom: 10px; }
</style>
