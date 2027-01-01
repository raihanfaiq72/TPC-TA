<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import type { StatusPanen } from '@/lib/panen';

    let { kolam, onbuat }: { kolam: { id: number; status_panen: StatusPanen } | null; onbuat: () => void } = $props();

    const KUNCI = 'aqua-panduan-selesai';

    function sudahLewat(): boolean {
        try {
            return window.localStorage.getItem(KUNCI) === '1';
        } catch {
            return false;
        }
    }

    let tutup = $state(sudahLewat());
    const sudahTimbang = $derived((kolam?.status_panen.jumlah_sampling ?? 0) > 0);

    function lewati(): void {
        tutup = true;
        try {
            window.localStorage.setItem(KUNCI, '1');
        } catch {
            // Panduan hanya tertutup sampai halaman dimuat ulang.
        }
    }
</script>

{#if !tutup}
    <section class="card" aria-labelledby="judul-panduan">
        <h2 id="judul-panduan">Mulai dalam 3 langkah</h2>
        <ol>
            <li class:beres={kolam !== null}>
                <b>Buat kolam{kolam ? ' (sudah)' : ''}</b>
                <p>Isi nama, jumlah ikan, dan ukuran kolam.</p>
                {#if kolam === null}<button type="button" class="btn pri" onclick={onbuat}>Buat kolam</button>{/if}
            </li>
            <li class:beres={sudahTimbang}>
                <b>Jalankan simulasi atau timbang ikan{sudahTimbang ? ' (sudah)' : ''}</b>
                <p>Simulasi menumbuhkan ikan. Timbang tiap 7 hari supaya bobotnya tercatat.</p>
                {#if kolam && !sudahTimbang}<Link class="btn pri" href={`/kolam/${kolam.id}?tab=simulasi`}>Buka simulasi</Link>{/if}
            </li>
            <li>
                <b>Baca keputusan</b>
                <p>Bagian paling atas halaman kolam menjawab apakah ikan siap panen dan kenapa.</p>
                {#if kolam && sudahTimbang}<Link class="btn pri" href={`/kolam/${kolam.id}`}>Lihat keputusan</Link>{/if}
            </li>
        </ol>
        <button type="button" class="btn" onclick={lewati}>Lewati panduan</button>
    </section>
{/if}

<style>
    ol { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 230px), 1fr)); gap: 18px; margin: 14px 0; padding-left: 20px; list-style: decimal; }
    li::marker { font-weight: 800; color: var(--green); }
    li.beres b { color: var(--ok); }
    li p { color: var(--text2); font-size: 14px; margin: 2px 0 10px; }
</style>
