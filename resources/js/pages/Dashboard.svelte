<script lang="ts">
    import { Link, router } from '@inertiajs/svelte';
    import { onMount } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import LencanaStatus from '@/components/kolam/LencanaStatus.svelte';
    import PanduanAwal from '@/components/PanduanAwal.svelte';
    import SumberData from '@/components/SumberData.svelte';
    import { ambil } from '@/lib/api';
    import { angka, TAMPILAN_AIR, type StatusPanen } from '@/lib/panen';
    import { buatPenjadwal } from '@/lib/penjadwal';
    import { formatWaktu, TANGGAL_JAM } from '@/lib/waktu';

    type Ringkasan = {
        kolam: Array<{ id: number; kode: string; nama: string; foto_url: string | null; alert_baru: number; status_panen: StatusPanen }>;
        alert_terbaru: Array<{ id: number; kolam_id: number; kolam: string; parameter: string; zona: string | null; nilai: number; tingkat: string; waktu: string }>;
    };

    let data = $state<Ringkasan | null>(null);
    let galat = $state('');
    let buat = $state(false);
    let penjadwal: ReturnType<typeof buatPenjadwal> | undefined;

    const siap = $derived(data?.kolam.filter((k) => k.status_panen.status === 'siap panen').length ?? 0);
    const perlu = $derived(data?.kolam.filter((k) => ['perlu evaluasi', 'data belum lengkap'].includes(k.status_panen.status)).length ?? 0);
    const judul = $derived(
        siap > 0 ? `${siap} kolam siap panen` : perlu > 0 ? `${perlu} kolam perlu kamu periksa` : 'Belum ada kolam yang siap panen',
    );

    async function muat(sinyal?: AbortSignal): Promise<void> {
        try {
            data = await ambil<Ringkasan>('/api/kolam/ringkasan', { signal: sinyal });
            galat = '';
        } catch (alasan) {
            if (!sinyal?.aborted) galat = alasan instanceof Error ? alasan.message : 'Ringkasan gagal dimuat.';
        }
    }

    onMount(() => {
        void muat();
        penjadwal = buatPenjadwal(muat, 60000);

        return () => penjadwal?.hentikan();
    });
</script>

<AppHead title="Beranda" />

{#if data === null && galat}
    <div class="card keadaan" role="alert">
        <h1>Ringkasan belum bisa dimuat</h1>
        <p>{galat}</p>
        <button type="button" class="btn pri" onclick={() => void muat()}>Coba lagi</button>
    </div>
{:else if data === null}
    <div class="tumpuk" role="status" aria-label="Memuat ringkasan">
        <div class="kerangka" style="height:60px"></div>
        <div class="kerangka" style="height:220px"></div>
    </div>
{:else}
    <div class="tumpuk">
        {#if data.kolam.length === 0}
            <div>
                <h1>Selamat datang</h1>
                <p>Belum ada kolam. Buat satu kolam untuk mulai melihat kapan ikan siap panen.</p>
            </div>
            <button type="button" class="btn pri mulai" onclick={() => (buat = true)}>Buat kolam pertama</button>
        {:else}
            <div>
                <h1>{judul}</h1>
                <p>Ketuk kolam untuk melihat rinciannya.</p>
            </div>
        {/if}
        {#if data.kolam.length <= 1}
            <PanduanAwal kolam={data.kolam[0] ?? null} onbuat={() => (buat = true)} />
        {/if}

        {#if data.kolam.length > 0}
            <ul class="daftar">
                {#each data.kolam as k (k.id)}
                    {@const s = k.status_panen}
                    <li>
                        <Link class="kolam-baris" href={`/kolam/${k.id}`}>
                            <span class="nama"><b>{k.nama}</b><LencanaStatus status={s.status} /></span>
                            <span class="alasan">{s.alasan}</span>
                            {#if s.bobot_g !== null}
                                <span class="batang" aria-hidden="true"><i style={`transform:scaleX(${Math.min(1, s.persen_target / 100)})`}></i></span>
                            {/if}
                            <span class="angka">
                                <span>{s.bobot_g === null ? 'Belum ditimbang' : `${angka(s.bobot_g)} dari ${angka(s.target_g)} g`}</span>
                                <span>{angka(s.ikan_hidup, 0)} ikan</span>
                                <span>Air {s.air.tingkat ? TAMPILAN_AIR[s.air.tingkat].teks.toLowerCase() : 'belum dibaca'}</span>
                            </span>
                        </Link>
                    </li>
                {/each}
            </ul>

            <section class="card" aria-labelledby="judul-alert">
                <h2 id="judul-alert">Peringatan air terbaru</h2>
                {#if data.alert_terbaru.length === 0}
                    <p>Tidak ada peringatan baru.</p>
                {:else}
                    <ul class="alert">
                        {#each data.alert_terbaru as a (a.id)}
                            <li>
                                <Link href={`/kolam/${a.kolam_id}`}>
                                    <b>{a.kolam}: {a.parameter} {TAMPILAN_AIR[a.tingkat]?.teks.toLowerCase() ?? a.tingkat}</b>
                                    <span>Nilai {angka(a.nilai, 2)}{a.zona ? ` di zona ${a.zona}` : ''}, {formatWaktu(a.waktu, TANGGAL_JAM)}</span>
                                </Link>
                            </li>
                        {/each}
                    </ul>
                {/if}
            </section>
        {/if}
        <SumberData />
    </div>
{/if}

{#if buat}
    {#await import('@/components/kolam/FormKolam.svelte') then { default: FormKolam }}
        <FormKolam ontutup={() => (buat = false)} ontersimpan={(id) => router.visit(`/kolam/${id}?tab=simulasi`)} />
    {/await}
{/if}

<style>
    h1 + p, section p { color: var(--muted); }
    h2 { font-size: 18px; margin-bottom: 6px; }
    ul { list-style: none; }
    .mulai { justify-self: start; }
    .daftar { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 340px), 1fr)); gap: 16px; }
    .daftar :global(.kolam-baris) { display: grid; gap: 10px; height: 100%; align-content: start; background: var(--card); border: 1px solid var(--line); border-radius: var(--r); padding: 18px; box-shadow: var(--sh); }
    .daftar :global(.kolam-baris:hover) { border-color: var(--green); }
    .nama { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px; }
    .nama b { font-size: 18px; }
    .alasan { color: var(--text2); }
    .batang { height: 8px; border-radius: 99px; background: #e3e9f5; overflow: hidden; }
    .batang i { display: block; height: 100%; background: var(--green); transform-origin: left; border-radius: inherit; }
    .angka { display: flex; flex-wrap: wrap; gap: 4px 16px; font-size: 14px; color: var(--muted); }
    .alert :global(a) { display: grid; min-height: 44px; padding: 10px 0; border-top: 1px solid var(--line); }
    .alert :global(a:hover b) { text-decoration: underline; }
    .alert span { font-size: 14px; color: var(--muted); }
</style>
