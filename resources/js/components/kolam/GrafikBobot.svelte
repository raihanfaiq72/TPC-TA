<script lang="ts">
    import { angka, tanggal } from '@/lib/panen';

    type Titik = { tanggal: string; bobot_g: number };
    let { riwayat, prakiraan = [], target }: { riwayat: Titik[]; prakiraan?: Titik[]; target: number } = $props();

    /** Mengikuti lebar layar supaya tulisan grafik tidak ikut mengecil di HP. */
    let lebar = $state(640);
    const L = $derived(Math.max(260, lebar));
    const T = 240;
    const PAD = { kiri: 44, kanan: 18, atas: 18, bawah: 30 };

    const model = $derived.by(() => {
        const semua = [...riwayat, ...prakiraan];
        if (semua.length === 0) return null;

        const waktu = (t: string): number => Date.parse(`${t.slice(0, 10)}T00:00:00Z`);
        const awal = waktu(semua[0].tanggal);
        const rentang = Math.max(1, waktu(semua[semua.length - 1].tanggal) - awal);
        const maks = Math.max(target, ...semua.map((t) => t.bobot_g)) * 1.1;
        const x = (t: string): number =>
            PAD.kiri + (semua.length === 1 ? 0.5 : (waktu(t) - awal) / rentang) * (L - PAD.kiri - PAD.kanan);
        const y = (v: number): number => T - PAD.bawah - (v / maks) * (T - PAD.atas - PAD.bawah);
        const petakan = (t: Titik) => ({ ...t, x: x(t.tanggal), y: y(t.bobot_g) });
        const jalur = (t: Array<{ x: number; y: number }>): string =>
            t.map((p, i) => `${i === 0 ? 'M' : 'L'} ${p.x.toFixed(1)} ${p.y.toFixed(1)}`).join(' ');
        const nyata = riwayat.map(petakan);
        const kira = prakiraan.map(petakan);
        const ujung = nyata.at(-1);

        return {
            nyata,
            kira,
            jalurNyata: jalur(nyata),
            jalurKira: ujung && kira.length > 0 ? jalur([ujung, ...kira]) : '',
            targetY: y(target),
            sumbuY: [0, maks / 2].map((v) => ({ y: y(v), teks: angka(v, 0) })),
        };
    });
</script>

{#if model}
    <div bind:clientWidth={lebar}>
    <svg viewBox={`0 0 ${L} ${T}`} role="img" aria-label={`Grafik bobot ikan menuju target ${angka(target)} gram. ${riwayat.map((t) => `${tanggal(t.tanggal)}: ${angka(t.bobot_g)} gram`).join(', ')}.`}>
        {#each model.sumbuY as s}
            <line class="kisi" x1={PAD.kiri} x2={L - PAD.kanan} y1={s.y} y2={s.y} />
            <text class="sumbu" x={PAD.kiri - 8} y={s.y + 4} text-anchor="end">{s.teks}</text>
        {/each}
        <line class="target" x1={PAD.kiri} x2={L - PAD.kanan} y1={model.targetY} y2={model.targetY} />
        <text class="teks-target" x={PAD.kiri + 6} y={model.targetY - 6}>Target {angka(target)} g</text>
        <path class="nyata" d={model.jalurNyata} />
        <path class="kira" d={model.jalurKira} />
        {#each model.nyata as p, i (p.tanggal)}
            <circle class="titik" cx={p.x} cy={p.y} r="4.5"><title>{tanggal(p.tanggal)}: {angka(p.bobot_g)} g</title></circle>
            {#if i === model.nyata.length - 1}
                <text class="nilai" x={p.x} y={p.y + 20} text-anchor="middle">{angka(p.bobot_g)} g</text>
            {/if}
            {#if i === 0 || i === model.nyata.length - 1}
                <text class="sumbu" x={p.x} y={T - 8} text-anchor={i === 0 && model.nyata.length > 1 ? 'start' : 'middle'}>{tanggal(p.tanggal)}</text>
            {/if}
        {/each}
        {#each model.kira as p (p.tanggal)}
            <circle class="titik-kira" cx={p.x} cy={p.y} r="4"><title>Perkiraan {tanggal(p.tanggal)}: {angka(p.bobot_g)} g</title></circle>
        {/each}
    </svg>
    </div>
    <p class="legenda">
        <span><i class="l-nyata"></i>Hasil timbang</span>
        {#if model.kira.length > 0}<span><i class="l-kira"></i>Perkiraan</span>{/if}
    </p>
{:else}
    <p class="kosong">Grafik muncul setelah ikan pertama kali ditimbang.</p>
{/if}

<style>
    svg { width: 100%; height: auto; }
    .kisi { stroke: var(--line); }
    .sumbu { fill: var(--muted); font-size: 13px; }
    .target { stroke: var(--ok); stroke-width: 2; stroke-dasharray: 3 5; }
    .teks-target { fill: var(--ok); font-size: 13px; font-weight: 700; }
    .nyata, .kira { fill: none; stroke: var(--green); stroke-width: 3; stroke-linejoin: round; stroke-linecap: round; }
    .kira { stroke-dasharray: 7 6; stroke-width: 2.5; opacity: 0.65; }
    .titik { fill: var(--green); stroke: var(--card); stroke-width: 2; }
    .titik-kira { fill: var(--card); stroke: var(--green); stroke-width: 2; }
    .nilai { fill: var(--text); font-size: 14px; font-weight: 800; }
    .legenda { display: flex; flex-wrap: wrap; gap: 6px 18px; margin-top: 8px; font-size: 13px; color: var(--muted); }
    .legenda span { display: inline-flex; align-items: center; gap: 8px; }
    .legenda i { width: 22px; border-top: 3px solid var(--green); }
    .legenda .l-kira { border-top-style: dashed; opacity: 0.65; }
    .kosong { color: var(--muted); padding: 24px 0; text-align: center; }
</style>
