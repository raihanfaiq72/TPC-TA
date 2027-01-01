<script lang="ts">
    import { ambil } from '@/lib/api';
    import { angka } from '@/lib/panen';
    import type { Ikan } from './tipe';

    let { kolamId }: { kolamId: number } = $props();

    type Halaman = { data: Ikan[]; current_page: number; last_page: number };
    let nomor = $state(1);
    const isi = $derived(ambil<Halaman>(`/api/kolam/${kolamId}/ikan/daftar?status=hidup&per_halaman=20&halaman=${nomor}`));
</script>

{#await isi}
    <p role="status">Memuat daftar ikan…</p>
{:then hasil}
    <table>
        <thead><tr><th>Ikan</th><th>Bobot</th><th>Panjang</th></tr></thead>
        <tbody>
            {#each hasil.data as satu (satu.id)}
                <tr><td>{satu.kode}</td><td>{angka(satu.bobot_g)} g</td><td>{angka(satu.panjang_cm)} cm</td></tr>
            {/each}
        </tbody>
    </table>
    <footer>
        <button type="button" class="btn" disabled={hasil.current_page <= 1} onclick={() => (nomor -= 1)}>Sebelumnya</button>
        <span>Halaman {hasil.current_page} dari {hasil.last_page}</span>
        <button type="button" class="btn" disabled={hasil.current_page >= hasil.last_page} onclick={() => (nomor += 1)}>Berikutnya</button>
    </footer>
{:catch}
    <p class="galat" role="alert">Daftar ikan gagal dimuat. Tutup lalu buka lagi untuk mencoba ulang.</p>
{/await}

<style>
    table { width: 100%; border-collapse: collapse; font-size: 14px; }
    th, td { text-align: left; padding: 7px 4px; border-bottom: 1px solid var(--line); }
    footer { align-items: center; }
</style>
