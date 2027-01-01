<script lang="ts">
    import { angka, TAMPILAN_AIR, type StatusPanen } from '@/lib/panen';

    let { air }: { air: StatusPanen['air'] } = $props();

    const terbaru = $derived(air.parameter.map((p) => p.waktu_ukur ?? '').sort().at(-1) ?? '');

    function jam(nilai: string): string {
        const d = new Date(`${nilai.slice(0, 19).replace(' ', 'T')}Z`);

        return d.toLocaleString('id-ID', { day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit', timeZone: 'UTC' });
    }
</script>

<section class="card" id="kualitas-air" aria-labelledby="judul-air">
    <h2 id="judul-air">Kualitas air</h2>
    {#if terbaru === ''}
        <p class="sub">Belum ada pembacaan sensor. Jalankan simulasi supaya sensor mulai membaca.</p>
    {:else}
        <p class="sub">Dibaca {jam(terbaru)}. Yang ditampilkan adalah zona dengan kondisi terburuk.</p>
        <ul>
            {#each air.parameter as p (p.parameter)}
                {@const t = p.tingkat ? TAMPILAN_AIR[p.tingkat] : null}
                <li class={p.tingkat ?? 'kosong'}>
                    <div class="atas">
                        <span class="nama">{p.nama}</span>
                        <span class="lencana"><span aria-hidden="true">{t?.ikon ?? '–'}</span> {t?.teks ?? 'Belum ada data'}</span>
                    </div>
                    {#if p.nilai !== null}
                        <strong>{angka(p.nilai, 2)} <small>{p.satuan}{p.zona ? ` · zona ${p.zona}` : ''}</small></strong>
                    {/if}
                    {#if p.saran}<p>{p.saran}</p>{/if}
                </li>
            {/each}
        </ul>
    {/if}
</section>

<style>
    h2 { font-size: 18px; }
    .sub { color: var(--muted); font-size: 14px; margin: 2px 0 14px; }
    ul { list-style: none; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 210px), 1fr)); gap: 12px; }
    li { border: 1px solid var(--line); border-left: 5px solid var(--line2); border-radius: var(--r3); padding: 12px 14px; }
    li.aman { border-left-color: var(--ok); }
    li.waspada { border-left-color: var(--warn); background: var(--warn-bg); }
    li.kritis { border-left-color: var(--bad); background: var(--bad-bg); }
    .atas { display: flex; justify-content: space-between; gap: 8px; font-size: 14px; }
    .nama { font-weight: 700; }
    .lencana { font-weight: 700; color: var(--muted); }
    .aman .lencana { color: var(--ok); }
    .waspada .lencana { color: #7d4a04; }
    .kritis .lencana { color: #8f1c15; }
    strong { display: block; font-size: 22px; margin-top: 4px; }
    small { font-size: 13px; font-weight: 500; color: var(--text2); }
    li p { font-size: 14px; color: var(--text2); margin-top: 4px; }
</style>
