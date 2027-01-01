<script lang="ts">
    import type { PengaturanPilot } from './autoPilot';

    let { awal, onmulai, ontutup }: { awal: PengaturanPilot; onmulai: (isi: PengaturanPilot) => void; ontutup: () => void } = $props();

    // svelte-ignore state_referenced_locally
    let isi = $state<PengaturanPilot>($state.snapshot(awal));
    let dialog: HTMLDialogElement;

    function buka(elemen: HTMLDialogElement): void {
        dialog = elemen;
        elemen.showModal();
    }

    function mulai(event: SubmitEvent): void {
        event.preventDefault();
        onmulai({ ...$state.snapshot(isi), jamPakan: isi.jamPakan.filter((jam) => jam !== '') });
        dialog.close();
    }
</script>

<dialog use:buka class="dialog-kolam" aria-labelledby="judul-pilot" onclose={ontutup}>
    <form onsubmit={mulai}>
        <header>
            <h2 id="judul-pilot">Jalankan otomatis</h2>
            <button type="button" class="tutup" aria-label="Tutup" onclick={() => dialog.close()}>×</button>
        </header>
        <p class="info">Waktu dipercepat, ikan diberi pakan dan ditimbang tiap 7 hari, sampai bobot rata-rata mencapai target. Siklus berikutnya lanjut sendiri. Biarkan halaman ini terbuka.</p>
        <div>
            <b>Jam pakan</b>
            {#each isi.jamPakan as _, i}
                <div class="baris">
                    <input type="time" aria-label={`Jam pakan ${i + 1}`} bind:value={isi.jamPakan[i]} required />
                    <button type="button" class="btn" aria-label={`Hapus jam pakan ${i + 1}`} disabled={isi.jamPakan.length <= 1} onclick={() => isi.jamPakan.splice(i, 1)}>Hapus</button>
                </div>
            {/each}
            <button type="button" class="btn" disabled={isi.jamPakan.length >= 6} onclick={() => isi.jamPakan.push('12:00')}>Tambah jam pakan</button>
        </div>
        <div class="dua">
            <label>Jam timbang<input type="time" bind:value={isi.jamTimbang} required /></label>
            <label>Ikan ditimbang (ekor)<input type="number" min="1" max="200" step="1" inputmode="numeric" bind:value={isi.jumlahTimbang} required /></label>
        </div>
        <footer>
            <button type="button" class="btn" onclick={() => dialog.close()}>Batal</button>
            <button type="submit" class="btn pri">Mulai</button>
        </footer>
    </form>
</dialog>

<style>
    .baris { display: flex; gap: 10px; margin: 8px 0; }
</style>
