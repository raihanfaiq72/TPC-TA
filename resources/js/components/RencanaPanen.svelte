<script lang="ts">
    import { ambil } from '@/lib/api';
    import { angka, rapikanTanggal, rupiah, tanggal, type HasilPanen } from '@/lib/panen';

    let { hasil, onperbarui }: { hasil: HasilPanen; onperbarui?: () => void } = $props();

    let memperbarui = $state(false);
    let pesan = $state('');
    let gagal = $state(false);

    const ok = $derived(hasil.status === 'ok');
    const skenario = $derived(hasil.sumber_harga_target === 'skenario_pola_musiman');
    const sekarang = $derived((hasil.hari_ke_target ?? 0) <= 0);
    const judul = $derived(
        hasil.keputusan === 'menunggu' ? 'Lebih untung menunggu'
            : hasil.keputusan === 'panen_sekarang' ? (sekarang ? 'Bobot sudah cukup untuk dijual' : 'Lebih untung jual sekarang')
                : 'Untung ruginya masih berimbang',
    );

    async function perbaruiHarga(): Promise<void> {
        if (memperbarui) return;
        memperbarui = true;
        pesan = '';
        gagal = false;

        try {
            const isi = await ambil<{ pesan?: string; hasil?: { ditambah?: number } }>('/api/harga/perbarui', { method: 'POST' });
            const tambah = isi.hasil?.ditambah ?? 0;
            pesan = tambah > 0 ? `Harga diperbarui, ${tambah} hari baru.` : 'Harga sudah yang terbaru.';
            onperbarui?.();
        } catch (alasan) {
            gagal = true;
            pesan = alasan instanceof Error ? alasan.message : 'Harga gagal diperbarui. Coba lagi nanti.';
        } finally {
            memperbarui = false;
        }
    }
</script>

<section class="card" id="rencana-panen" aria-labelledby="judul-rencana">
    <div class="kepala">
        <div>
            <h2 id="judul-rencana">Rencana panen dan harga</h2>
            {#if hasil.harga_terakhir}
                <p class="sub">
                    Harga lele {rupiah(hasil.harga_terakhir.harga_rp)}/kg, tercatat {tanggal(hasil.harga_terakhir.tanggal, true)}
                </p>
            {/if}
        </div>
        <button type="button" class="btn" onclick={() => void perbaruiHarga()} disabled={memperbarui}>
            {memperbarui ? 'Memperbarui…' : 'Perbarui harga'}
        </button>
    </div>
    {#if pesan}<p class="pesan" class:gagal role="status">{pesan}</p>{/if}

    {#if !ok}
        <div class="tahan">
            <b>Perkiraan belum ditampilkan</b>
            <p>{rapikanTanggal(hasil.alasan)}</p>
        </div>
    {:else}
        <h3>{judul}</h3>
        {#if !sekarang}
            <p class="inti">
                Perkiraan mencapai target sekitar {Math.round(hasil.hari_ke_target ?? 0)}{hasil.hari_terpotong_batas ? ' hari atau lebih' : ' hari'}
                setelah timbang terakhir{hasil.hari_terpotong_batas ? '' : `, yaitu ${tanggal(hasil.tanggal_target, true)}`}.
            </p>
        {/if}
        {#if hasil.penjelasan?.keputusan.catatan_fase}
            <p class="catatan">{hasil.penjelasan.keputusan.catatan_fase}</p>
        {/if}
        <div class="pilihan">
            <div>
                <span>Jual sekarang</span>
                <strong>{rupiah(hasil.nilai_sekarang_rp)}</strong>
                <small>{angka(hasil.biomass_sekarang_kg)} kg × {rupiah(hasil.harga_sekarang_rp)}</small>
            </div>
            {#if !sekarang}
                <div>
                    <span>Tunggu sampai target</span>
                    <strong>{rupiah(hasil.nilai_target_bersih_rp)}</strong>
                    <small>{angka(hasil.biomass_target_kg)} kg × {rupiah(hasil.harga_target_rp)}, dikurangi pakan {rupiah(hasil.biaya_pakan_rp)}</small>
                </div>
            {/if}
        </div>
        {#if skenario && !sekarang}
            <p class="catatan">Belum ada harga untuk tanggal target, jadi dipakai pola musiman 2024–2026. Anggap sebagai arah, bukan janji angka.</p>
        {/if}
    {/if}

    {#each hasil.peringatan ?? [] as p}
        <p class="catatan"><b>Perhatian:</b> {p}</p>
    {/each}

    {#if ok && hasil.penjelasan}
        {@const p = hasil.penjelasan}
        <details>
            <summary>Lihat cara hitung</summary>
            <dl>
                <dt>Harga impas {rupiah(hasil.harga_break_even_rp)}/kg</dt>
                <dd>{p.break_even.arti} Rumus: {p.break_even.rumus}.</dd>
                {#if !sekarang}<dd>{p.break_even.cara_baca}</dd>{/if}
                <dd>{p.break_even.catatan}</dd>
                <dt>Harga pada tanggal target</dt>
                <dd>{rapikanTanggal(p.harga_target.arti)}</dd>
                {#if hasil.harga_target_bawah_rp && hasil.harga_target_atas_rp}
                    <dd>Rentang {rupiah(hasil.harga_target_bawah_rp)} sampai {rupiah(hasil.harga_target_atas_rp)}/kg. {p.harga_target.catatan}</dd>
                {/if}
                <dt>Harga sekarang</dt>
                <dd>{rapikanTanggal(p.harga.catatan)}</dd>
                <dd>{p.harga.arti}</dd>
            </dl>
        </details>
    {/if}
</section>

<style>
    .kepala { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 12px; margin-bottom: 14px; }
    .kepala .btn { min-height: 44px; }
    h2 { font-size: 18px; }
    h3 { font-size: 17px; margin-bottom: 4px; }
    .sub, small { color: var(--muted); font-size: 14px; }
    .inti { color: var(--text2); }
    .pesan { color: var(--ok); font-weight: 600; margin-bottom: 10px; }
    .pesan.gagal { color: var(--bad); }
    .tahan { background: var(--soft); border-radius: var(--r3); padding: 14px 16px; }
    .pilihan { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr)); gap: 12px; margin-top: 14px; }
    .pilihan > div { border: 1px solid var(--line); border-radius: var(--r3); padding: 12px 14px; }
    .pilihan span { font-size: 14px; font-weight: 600; }
    .pilihan strong { display: block; font-size: 22px; }
    .pilihan small { display: block; }
    .catatan { margin-top: 12px; font-size: 14px; color: #7d4a04; background: var(--warn-bg); border-radius: var(--r3); padding: 10px 12px; }
    details { margin-top: 14px; border-top: 1px solid var(--line); }
    summary { min-height: 44px; display: flex; align-items: center; cursor: pointer; font-weight: 700; color: var(--green); }
    summary::before { content: '▸'; margin-right: 8px; }
    details[open] summary::before { content: '▾'; }
    dt { font-weight: 700; margin-top: 10px; }
    dd { color: var(--text2); font-size: 14px; margin-top: 2px; }
</style>
