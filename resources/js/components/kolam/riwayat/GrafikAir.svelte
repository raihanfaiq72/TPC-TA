<script lang="ts">
    import { ambil } from '@/lib/api';
    import { angka } from '@/lib/panen';
    import { bacaWaktu, formatWaktu, TANGGAL_JAM } from '@/lib/waktu';

    let { kolamId, versi }: { kolamId: number; versi: string } = $props();

    type Baris = { waktu: string; zona: string | null; parameter: string; nilai: number };
    const PARAMETER = [
        { kunci: 'suhu', nama: 'Suhu', satuan: '°C' },
        { kunci: 'do', nama: 'Oksigen', satuan: 'mg/L' },
        { kunci: 'ph', nama: 'pH', satuan: '' },
        { kunci: 'amonia', nama: 'Amonia', satuan: 'ppm' },
        { kunci: 'level', nama: 'Tinggi air', satuan: 'cm' },
    ];
    const RENTANG = [
        { kunci: '1h', nama: '1 jam' },
        { kunci: '1d', nama: '1 hari' },
        { kunci: '1w', nama: '1 minggu' },
        { kunci: '1mo', nama: '1 bulan' },
        { kunci: '1y', nama: '1 tahun' },
    ];
    let lebar = $state(720);
    const L = $derived(Math.max(260, lebar));
    const T = 240;
    const PAD = { kiri: 46, kanan: 14, atas: 14, bawah: 28 };

    let parameter = $state('do');
    let rentang = $state('1w');
    let baris = $state<Baris[] | null>(null);
    let gagal = $state(false);
    let ulang = $state(0);
    let pilih = $state<number | null>(null);

    $effect(() => {
        void versi;
        void ulang;
        const kendali = new AbortController();
        ambil<Baris[]>(`/api/kolam/${kolamId}/sensor/grafik?range=${rentang}`, { signal: kendali.signal })
            .then((isi) => { baris = isi; gagal = false; })
            .catch(() => { if (!kendali.signal.aborted) gagal = true; });

        return () => kendali.abort();
    });

    const info = $derived(PARAMETER.find((p) => p.kunci === parameter) ?? PARAMETER[0]);
    const model = $derived.by(() => {
        const dipakai = (baris ?? []).filter((b) => b.parameter === parameter);
        const waktu = [...new Set(dipakai.map((b) => b.waktu))].sort();
        if (waktu.length < 2) return null;

        const nilai = dipakai.map((b) => b.nilai);
        const jarak = Math.max(Math.max(...nilai) - Math.min(...nilai), 0.2);
        const min = Math.min(...nilai) - jarak * 0.15;
        const maks = Math.max(...nilai) + jarak * 0.15;
        const t = (w: string): number => bacaWaktu(w)?.getTime() ?? 0;
        const awal = t(waktu[0]);
        const lebar = Math.max(1, t(waktu[waktu.length - 1]) - awal);
        const x = (w: string): number => PAD.kiri + ((t(w) - awal) / lebar) * (L - PAD.kiri - PAD.kanan);
        const y = (v: number): number => T - PAD.bawah - ((v - min) / (maks - min)) * (T - PAD.atas - PAD.bawah);
        const garis = [...new Set(dipakai.map((b) => b.zona))].map((zona) => ({
            zona,
            titik: dipakai.filter((b) => b.zona === zona).sort((a, b) => a.waktu.localeCompare(b.waktu)).map((b) => ({ ...b, x: x(b.waktu), y: y(b.nilai) })),
        }));

        return { waktu, x, garis, sumbu: [0, 0.5, 1].map((f) => ({ y: y(min + jarak * 1.3 * f), teks: angka(min + jarak * 1.3 * f, jarak < 2 ? 2 : 0) })) };
    });
    const terpilih = $derived(model === null || pilih === null ? null : (model.waktu[Math.min(pilih, model.waktu.length - 1)] ?? null));

    function arahkan(event: PointerEvent): void {
        if (!model) return;
        const kotak = (event.currentTarget as SVGSVGElement).getBoundingClientRect();
        const x = ((event.clientX - kotak.left) / kotak.width) * L;
        const jarak = model.waktu.map((w) => Math.abs(model.x(w) - x));
        pilih = jarak.indexOf(Math.min(...jarak));
    }
</script>

<div class="alat">
    <label>Yang dilihat<select bind:value={parameter}>{#each PARAMETER as p (p.kunci)}<option value={p.kunci}>{p.nama}</option>{/each}</select></label>
    <label>Rentang<select bind:value={rentang}>{#each RENTANG as r (r.kunci)}<option value={r.kunci}>{r.nama}</option>{/each}</select></label>
</div>

{#if gagal}
    <p class="kosong" role="alert">Grafik gagal dimuat. <button type="button" class="btn" onclick={() => (ulang += 1)}>Coba lagi</button></p>
{:else if baris === null}
    <div class="kerangka" role="status" aria-label="Memuat grafik"></div>
{:else if model === null}
    <p class="kosong">Belum cukup pembacaan {info.nama.toLowerCase()} pada rentang ini. Pilih rentang lebih panjang atau jalankan simulasi.</p>
{:else}
    <div bind:clientWidth={lebar}>
    <svg viewBox={`0 0 ${L} ${T}`} role="img" aria-label={`Grafik ${info.nama}, ${formatWaktu(model.waktu[0], TANGGAL_JAM)} sampai ${formatWaktu(model.waktu.at(-1), TANGGAL_JAM)}`} onpointermove={arahkan} onpointerleave={() => (pilih = null)}>
        {#each model.sumbu as s (s.y)}
            <line class="kisi" x1={PAD.kiri} x2={L - PAD.kanan} y1={s.y} y2={s.y} />
            <text x={PAD.kiri - 8} y={s.y + 4} text-anchor="end">{s.teks}</text>
        {/each}
        {#each model.garis as g (g.zona)}
            <polyline class:bawah={g.zona === 'bawah'} points={g.titik.map((p) => `${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' ')} />
            {#each g.titik.filter((p) => p.waktu === terpilih) as p (p.waktu)}<circle cx={p.x} cy={p.y} r="4.5" class:bawah={g.zona === 'bawah'} />{/each}
        {/each}
        <text x={PAD.kiri} y={T - 8}>{formatWaktu(model.waktu[0], TANGGAL_JAM)}</text>
        <text x={L - PAD.kanan} y={T - 8} text-anchor="end">{formatWaktu(model.waktu.at(-1), TANGGAL_JAM)}</text>
    </svg>
    </div>
    <p class="legenda" aria-live="off">
        {#each model.garis as g (g.zona)}
            {@const p = g.titik.find((t) => t.waktu === terpilih) ?? g.titik.at(-1)}
            <span><i class:bawah={g.zona === 'bawah'}></i>{g.zona ? `Zona ${g.zona}` : info.nama} <b>{angka(p?.nilai, 2)} {info.satuan}</b></span>
        {/each}
        <span>{formatWaktu(terpilih ?? model.waktu.at(-1), TANGGAL_JAM)}</span>
    </p>
{/if}

<style>
    .alat { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 12px; }
    label { display: grid; gap: 4px; font-size: 14px; font-weight: 600; }
    select { min-height: 44px; min-width: 130px; border: 1px solid #8090ab; border-radius: var(--r3); padding: 0 10px; background: var(--card); }
    svg { width: 100%; height: auto; touch-action: pan-y; }
    text { fill: var(--muted); font-size: 13px; }
    .kisi { stroke: var(--line); }
    polyline { fill: none; stroke: #0759b5; stroke-width: 2.5; stroke-linejoin: round; }
    polyline.bawah { stroke: #a8480a; stroke-dasharray: 7 5; }
    circle { fill: #0759b5; }
    circle.bawah { fill: #a8480a; }
    .legenda { display: flex; flex-wrap: wrap; gap: 6px 18px; font-size: 14px; color: var(--text2); }
    .legenda span { display: inline-flex; gap: 7px; align-items: center; }
    .legenda i { width: 22px; border-top: 3px solid #0759b5; }
    .legenda i.bawah { border-top: 3px dashed #a8480a; }
    .kosong { padding: 24px 0; color: var(--muted); }
    .kerangka { height: 220px; border-radius: var(--r3); background: var(--soft); }
</style>
