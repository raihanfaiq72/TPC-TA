<script lang="ts">
    import { ambil } from '@/lib/api';
    import { angka, tanggal, type StatusPanen } from '@/lib/panen';
    import GrafikAir from './GrafikAir.svelte';
    import Kalender from './Kalender.svelte';
    import type { HariIkan, Siklus, Timbang } from './tipe';

    let { kolamId, mulai, panen }: { kolamId: number; mulai: string; panen: StatusPanen } = $props();

    let timbang = $state<Timbang[] | null>(null);
    let harian = $state<HariIkan[]>([]);
    let siklus = $state<Siklus[]>([]);
    let gagal = $state(false);
    let ulang = $state(0);

    const hari = $derived(panen.waktu_virtual.slice(0, 10));
    const kunciTimbang = $derived(`${panen.siklus_id}-${panen.jumlah_sampling}-${panen.tanggal_sampling}-${panen.bobot_g}`);
    const kunciHari = $derived(`${panen.siklus_id}-${hari}`);

    $effect(() => {
        void kunciTimbang;
        void ulang;
        const kendali = new AbortController();
        Promise.all([
            ambil<Timbang[]>(`/api/kolam/${kolamId}/sampling`, { signal: kendali.signal }),
            ambil<Siklus[]>(`/api/kolam/${kolamId}/siklus`, { signal: kendali.signal }),
        ])
            .then(([t, s]) => { timbang = t; siklus = s; gagal = false; })
            .catch(() => { if (!kendali.signal.aborted) gagal = true; });

        return () => kendali.abort();
    });

    // Riwayat ikan hanya berubah saat hari di kolam berganti.
    $effect(() => {
        void kunciHari;
        const kendali = new AbortController();
        ambil<{ riwayat: HariIkan[] }>(`/api/kolam/${kolamId}/ikan/riwayat`, { signal: kendali.signal })
            .then((isi) => (harian = isi.riwayat))
            .catch(() => undefined);

        return () => kendali.abort();
    });
</script>

<section class="card" aria-labelledby="judul-riwayat">
    <h2 id="judul-riwayat">Riwayat</h2>
    {#if gagal}
        <p role="alert">Riwayat gagal dimuat. <button type="button" class="btn" onclick={() => (ulang += 1)}>Coba lagi</button></p>
    {:else if timbang === null}
        <div class="kerangka" role="status" aria-label="Memuat riwayat"></div>
    {:else}
        <h3>Hasil timbang</h3>
        {#if timbang.length === 0}
            <p class="kosong">Belum ada timbangan pada siklus ini. Hasil timbang pertama akan muncul di sini.</p>
        {:else}
            <ul class="timbang">
                {#each timbang.slice(0, 5) as t (t.id)}
                    <li><span>{tanggal(t.tanggal, true)}</span><b>{angka(t.bobot_rata_g)} g</b><span>{t.jumlah_sampel} ekor</span></li>
                {/each}
            </ul>
        {/if}
    {/if}

    <details>
        <summary>Kalender kolam</summary>
        <Kalender hariIni={hari} mulai={mulai.slice(0, 10)} timbang={timbang ?? []} {harian} />
    </details>
    <details>
        <summary>Grafik kualitas air</summary>
        <GrafikAir {kolamId} versi={`${kunciHari}-${panen.air.parameter[0]?.waktu_ukur}`} />
    </details>
    <details>
        <summary>Siklus kolam ({siklus.length})</summary>
        <ul class="siklus">
            {#each siklus as s (s.id)}
                <li>
                    <b>Siklus {s.urutan}</b>
                    <span>{s.status === 'aktif' ? 'Sedang berjalan' : s.status === 'selesai' ? 'Selesai' : 'Menunggu'}</span>
                    <p>
                        {angka(s.jumlah_tebar, 0)} ekor, target {angka(s.target_bobot_g)} g{s.target_biomassa_kg ? ` dan total ${angka(s.target_biomassa_kg)} kg` : ''}.
                        {s.tanggal_mulai ? `Mulai ${tanggal(s.tanggal_mulai, true)}.` : ''}
                        {s.status === 'selesai' ? `Selesai ${tanggal(s.tanggal_selesai, true)}, bobot akhir ${angka(s.bobot_akhir_g)} g, total ${angka((s.biomassa_akhir_g ?? 0) / 1000)} kg, mati ${s.jumlah_mati} ekor.` : ''}
                    </p>
                </li>
            {/each}
        </ul>
    </details>
    <details>
        <summary>Unduh data</summary>
        <p class="kosong">Berisi seluruh riwayat siklus yang sedang berjalan.</p>
        <div class="unduh">
            <a class="btn" href={`/api/kolam/${kolamId}/export/ringkas?format=csv`} download>Ringkas harian (CSV)</a>
            <a class="btn" href={`/api/kolam/${kolamId}/export/lengkap?format=csv`} download>Semua pembacaan sensor (CSV)</a>
            <a class="btn" href={`/api/kolam/${kolamId}/export/lengkap?format=json`} download>Lengkap (JSON)</a>
        </div>
    </details>
</section>

<style>
    h2 { font-size: 18px; margin-bottom: 10px; }
    ul { list-style: none; }
    .timbang li { display: grid; grid-template-columns: 1fr auto 70px; gap: 14px; padding: 9px 0; border-bottom: 1px solid var(--line); }
    .timbang span:last-child { text-align: right; color: var(--muted); }
    .kosong, .siklus span, .siklus p { color: var(--muted); font-size: 14px; }
    .siklus li { padding: 10px 0; border-bottom: 1px solid var(--line); }
    .siklus span { margin-left: 8px; }
    .kerangka { height: 120px; border-radius: var(--r3); background: var(--soft); }
    details { border-top: 1px solid var(--line); }
    details:first-of-type { margin-top: 16px; }
    details[open] { padding-bottom: 16px; }
    summary { min-height: 48px; display: flex; align-items: center; cursor: pointer; font-weight: 700; }
    summary::before { content: '▸'; margin-right: 8px; }
    details[open] > summary::before { content: '▾'; }
    .unduh { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 8px; }
</style>
