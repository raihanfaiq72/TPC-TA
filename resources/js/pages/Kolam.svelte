<script lang="ts">
    import { Link, router } from '@inertiajs/svelte';
    import { onMount } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import LencanaStatus from '@/components/kolam/LencanaStatus.svelte';
    import SumberData from '@/components/SumberData.svelte';
    import { ambil } from '@/lib/api';
    import { say } from '@/lib/aqua-ui.svelte';
    import { angka, type StatusPanen } from '@/lib/panen';

    type Kolam = {
        id: number;
        kode: string;
        nama: string;
        volume_air_m3: number;
        bobot_target_panen_g: number;
        foto_url: string | null;
        hasil_unggahan: boolean;
        status_panen: StatusPanen;
    };

    let kolam = $state<Kolam[] | null>(null);
    let galat = $state('');
    let buat = $state(false);
    let unggah = $state(new URLSearchParams(window.location.search).has('unggah'));
    let ubah = $state<Kolam | null>(null);
    let timbang = $state<Kolam | null>(null);
    let hapus = $state<Kolam | null>(null);
    let menghapus = $state(false);
    let galatHapus = $state('');

    async function muat(): Promise<void> {
        galat = '';
        try {
            kolam = await ambil<Kolam[]>('/api/kolam');
        } catch (alasan) {
            galat = alasan instanceof Error ? alasan.message : 'Daftar kolam gagal dimuat.';
        }
    }

    async function hapusKolam(): Promise<void> {
        if (!hapus || menghapus) return;
        menghapus = true;
        galatHapus = '';
        try {
            await ambil(`/api/kolam/${hapus.id}`, { method: 'DELETE' });
            say(`${hapus.nama} dihapus`);
            hapus = null;
            await muat();
        } catch (alasan) {
            galatHapus = alasan instanceof Error ? alasan.message : 'Kolam gagal dihapus. Coba lagi.';
        } finally {
            menghapus = false;
        }
    }

    function modal(elemen: HTMLDialogElement): void {
        elemen.showModal();
    }

    onMount(() => void muat());
</script>

<AppHead title="Daftar kolam" />

<div class="tumpuk">
    <div class="kepala">
        <h1>Daftar kolam</h1>
        <div class="aksi-kepala">
            <button type="button" class="btn" onclick={() => (unggah = true)}>Unggah CSV</button>
            {#if kolam && kolam.length > 0}<button type="button" class="btn pri" onclick={() => (buat = true)}>Buat kolam</button>{/if}
        </div>
    </div>

    {#if galat}
        <div class="card keadaan" role="alert">
            <h2>Daftar kolam belum bisa dimuat</h2>
            <p>{galat}</p>
            <button type="button" class="btn pri" onclick={() => void muat()}>Coba lagi</button>
        </div>
    {:else if kolam === null}
        <div class="kisi" role="status" aria-label="Memuat daftar kolam">
            <div class="kerangka" style="height:260px"></div>
            <div class="kerangka" style="height:260px"></div>
        </div>
    {:else if kolam.length === 0}
        <div class="card keadaan">
            <h2>Belum ada kolam</h2>
            <p>Buat kolam pertama, lalu jalankan simulasi atau timbang ikannya. Setelah itu status panen muncul di sini.</p>
            <button type="button" class="btn pri" onclick={() => (buat = true)}>Buat kolam pertama</button>
        </div>
    {:else}
        <ul class="kisi">
            {#each kolam as k (k.id)}
                <li class="card kartu">
                    {#if k.foto_url}<img src={k.foto_url} alt={`Foto ${k.nama}`} loading="lazy" />{/if}
                    <div class="isi">
                        <h2><Link href={`/kolam/${k.id}`}>{k.nama}</Link></h2>
                        <p class="kecil">{angka(k.status_panen.ikan_hidup, 0)} ikan hidup, air {angka(k.volume_air_m3)} m³</p>
                        <LencanaStatus status={k.status_panen.status} />
                        <p>{k.status_panen.alasan}</p>
                    </div>
                    <div class="aksi">
                        <Link class="btn pri" href={`/kolam/${k.id}`} aria-label={`Buka ${k.nama}`}>Buka</Link>
                        {#if !k.hasil_unggahan}<button type="button" class="btn" aria-label={`Timbang ikan ${k.nama}`} onclick={() => (timbang = k)}>Timbang</button>{/if}
                        <button type="button" class="btn" aria-label={`Ubah ${k.nama}`} onclick={() => (ubah = k)}>Ubah</button>
                        <button type="button" class="btn teks" aria-label={`Hapus ${k.nama}`} onclick={() => { galatHapus = ''; hapus = k; }}>Hapus</button>
                    </div>
                </li>
            {/each}
        </ul>
    {/if}
    <SumberData />
</div>

{#if buat || ubah}
    {#await import('@/components/kolam/FormKolam.svelte') then { default: FormKolam }}
        <FormKolam
            kolam={ubah}
            ontutup={() => { buat = false; ubah = null; }}
            ontersimpan={(id) => (ubah ? void muat() : router.visit(`/kolam/${id}?tab=simulasi`))}
        />
    {/await}
{/if}

{#if unggah}
    {#await import('@/components/kolam/UnggahCsv.svelte') then { default: UnggahCsv }}
        <UnggahCsv ontutup={() => (unggah = false)} ontersimpan={() => void muat()} />
    {/await}
{/if}

{#if timbang}
    {#await import('@/components/kolam/FormTimbang.svelte') then { default: FormTimbang }}
        {#if timbang}<FormTimbang kolam={timbang} ontutup={() => (timbang = null)} ontersimpan={() => void muat()} />{/if}
    {/await}
{/if}

{#if hapus}
    <dialog use:modal class="dialog-kolam" aria-labelledby="judul-hapus" onclose={() => (hapus = null)}>
        <form onsubmit={(e) => { e.preventDefault(); void hapusKolam(); }}>
            <h2 id="judul-hapus">Hapus {hapus.nama}?</h2>
            <p>Semua data ikan, sensor, pakan, timbangan, dan siklus kolam ini ikut terhapus dan tidak bisa dikembalikan.</p>
            {#if galatHapus}<p class="galat" role="alert">{galatHapus}</p>{/if}
            <footer>
                <button type="button" class="btn" onclick={() => (hapus = null)}>Batal</button>
                <button type="submit" class="btn danger" disabled={menghapus}>{menghapus ? 'Menghapus…' : 'Ya, hapus kolam'}</button>
            </footer>
        </form>
    </dialog>
{/if}

<style>
    .kepala { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; }
    .aksi-kepala { display: flex; flex-wrap: wrap; gap: 8px; }
    .kisi { list-style: none; display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 340px), 1fr)); gap: 16px; }
    .kartu { display: flex; flex-direction: column; padding: 0; overflow: hidden; }
    img { width: 100%; height: 130px; object-fit: cover; }
    .isi { display: grid; gap: 8px; padding: 18px 18px 14px; flex: 1; align-content: start; }
    .isi h2 :global(a:hover) { text-decoration: underline; }
    .kecil { color: var(--muted); font-size: 14px; }
    .aksi { display: flex; flex-wrap: wrap; gap: 8px; padding: 0 18px 18px; }
    .aksi :global(.btn) { padding: 0 15px; }
    .teks { border-color: transparent; background: none; color: var(--bad); }
    h2 :global(a) { display: inline-flex; align-items: center; min-height: 44px; }
</style>
