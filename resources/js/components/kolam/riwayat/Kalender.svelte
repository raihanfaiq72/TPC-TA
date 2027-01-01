<script lang="ts">
    import { angka } from '@/lib/panen';
    import { formatWaktu } from '@/lib/waktu';
    import type { HariIkan, Timbang } from './tipe';

    let { hariIni, mulai, timbang, harian }: { hariIni: string; mulai: string; timbang: Timbang[]; harian: HariIkan[] } = $props();

    let geser = $state(0);
    let pilih = $state<string | null>(null);

    const bulan = $derived.by(() => {
        const [t, b] = hariIni.split('-').map(Number);

        return new Date(Date.UTC(t, b - 1 + geser, 1));
    });
    const sel = $derived.by(() => {
        const t = bulan.getUTCFullYear();
        const b = bulan.getUTCMonth();
        const kosong = (bulan.getUTCDay() + 6) % 7;
        const jumlah = new Date(Date.UTC(t, b + 1, 0)).getUTCDate();

        return [
            ...Array.from({ length: kosong }, () => null),
            ...Array.from({ length: jumlah }, (_, i) => `${t}-${String(b + 1).padStart(2, '0')}-${String(i + 1).padStart(2, '0')}`),
        ];
    });
    const sesi = (hari: string): Timbang | undefined => timbang.find((s) => s.tanggal.slice(0, 10) === hari);
    const kondisi = $derived(pilih === null ? undefined : harian.find((h) => h.tanggal === pilih));
    const sesiPilih = $derived(pilih === null ? undefined : sesi(pilih));
</script>

<div class="kepala">
    <button type="button" class="btn" aria-label="Bulan sebelumnya" onclick={() => (geser -= 1)}>‹</button>
    <b aria-live="polite">{formatWaktu(bulan, { month: 'long', year: 'numeric' })}</b>
    <button type="button" class="btn" aria-label="Bulan berikutnya" onclick={() => (geser += 1)}>›</button>
</div>
<div class="kisi">
    {#each ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as h (h)}<span class="nama">{h}</span>{/each}
    {#each sel as hari, i (hari ?? `k${i}`)}
        {#if hari}
            {@const s = sesi(hari)}
            <button
                type="button"
                class:timbang={s}
                class:kini={hari === hariIni}
                class:pilih={hari === pilih}
                disabled={hari < mulai || hari > hariIni}
                aria-label={`${formatWaktu(hari, { day: 'numeric', month: 'long' })}${s ? `, ditimbang ${angka(s.bobot_rata_g)} gram` : ''}`}
                aria-pressed={hari === pilih}
                onclick={() => (pilih = pilih === hari ? null : hari)}
            >{Number(hari.slice(8))}{#if s}<small aria-hidden="true">{angka(s.bobot_rata_g, 0)} g</small>{/if}</button>
        {:else}<span></span>{/if}
    {/each}
</div>
<p class="rinci" role="status">
    {#if pilih === null}
        Hari berwarna biru adalah hari timbang. Ketuk tanggal untuk melihat catatannya.
    {:else}
        <b>{formatWaktu(pilih, { day: 'numeric', month: 'long', year: 'numeric' })}.</b>
        {sesiPilih ? `Ditimbang ${sesiPilih.jumlah_sampel} ekor, rata-rata ${angka(sesiPilih.bobot_rata_g)} g.` : 'Tidak ada timbangan.'}
        {kondisi ? `Ikan simulasi rata-rata ${angka(kondisi.bobot_rata_g)} g, mati ${kondisi.jumlah_mati} ekor, stres ${angka(kondisi.stres_rata, 0)}%.` : ''}
    {/if}
</p>

<style>
    .kepala { display: flex; align-items: center; justify-content: space-between; gap: 10px; max-width: 460px; margin-bottom: 8px; }
    .kepala .btn { width: 44px; padding: 0; font-size: 20px; }
    .kisi { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 3px; max-width: 460px; }
    .nama { text-align: center; font-size: 13px; color: var(--muted); }
    .kisi button { min-height: 46px; border-radius: 9px; font-size: 15px; display: grid; place-content: center; line-height: 1.15; border: 1px solid transparent; }
    .kisi button:disabled { color: #9aa6b8; cursor: default; }
    .kisi button:hover:not(:disabled) { background: var(--soft); }
    .kisi small { font-size: 11px; }
    .timbang, .kisi .timbang:hover:not(:disabled) { background: var(--green); color: #fff; font-weight: 700; }
    .kisi .kini { border-color: var(--green); }
    .kisi .pilih { outline: 3px solid var(--gold-d); }
    .rinci { margin-top: 12px; font-size: 14px; color: var(--text2); min-height: 42px; }
</style>
