<script lang="ts">
    import { onDestroy, onMount } from 'svelte';
    import { ambil } from '@/lib/api';
    import { say } from '@/lib/aqua-ui.svelte';
    import { angka, type StatusPanen } from '@/lib/panen';
    import { formatWaktu } from '@/lib/waktu';
    import { bacaPengaturan, hentikanPilot, jalankanPilot, type PengaturanPilot } from './autoPilot';
    import FormAutoPilot from './FormAutoPilot.svelte';
    import PetaKolam from './PetaKolam.svelte';
    import type { Bacaan, Detail, HasilTick, Ikan, Perangkat, StatusSimulasi } from './tipe';

    let { detail, panen, onberubah }: {
        detail: Detail;
        panen: StatusPanen;
        /** Memberi tahu halaman bahwa data berubah. `kolam` berarti siklus atau perangkat ikut berubah. */
        onberubah: (apa: { kolam: boolean }) => Promise<void>;
    } = $props();

    const MENIT_PER_LANGKAH = 10;
    const JEDA_LANGKAH_MS = 3000;
    const id = $derived(detail.kolam.id);

    let simulasi = $state<StatusSimulasi | null>(null);
    let bacaan = $state<Bacaan[]>([]);
    let ikan = $state<Ikan[]>([]);
    let hariIkan = '';
    let kelipatan = $state(1);
    let berjalan = $state(false);
    let sibuk = $state(false);
    let pilot = $state(false);
    let pilotBuka = $state(false);
    let resetBuka = $state(false);
    let pesan = $state('');
    let galat = $state('');
    let pakan = $state<string | null>(null);
    let timerPakan: ReturnType<typeof setTimeout> | undefined;
    let timerLangkah: ReturnType<typeof setTimeout> | undefined;

    const selesai = $derived(simulasi?.kolam.status === 'selesai' || simulasi?.ikan.target_tercapai === true);
    const waktu = $derived(simulasi?.kolam.waktu_sandbox_sekarang ?? panen.waktu_virtual);
    const hidup = $derived(simulasi?.ikan.jumlah_hidup ?? panen.ikan_hidup);
    const keadaan = $derived(pilot ? 'Berjalan otomatis' : selesai ? 'Selesai' : berjalan ? 'Berjalan' : 'Dijeda');

    /** Dipanggil penjadwal halaman; ikan hanya dimuat ulang saat hari berganti. */
    export async function segarkan(sinyal?: AbortSignal): Promise<void> {
        const [s, b] = await Promise.all([
            ambil<StatusSimulasi>(`/api/kolam/${id}/simulasi`, { signal: sinyal }),
            ambil<Bacaan[]>(`/api/kolam/${id}/sensor/terbaru`, { signal: sinyal }),
        ]);
        simulasi = s;
        bacaan = b;
        const hari = `${panen.siklus_id}-${s.kolam.waktu_sandbox_sekarang.slice(0, 10)}`;
        if (hari !== hariIkan) {
            ikan = (await ambil<{ ikan: Ikan[] }>(`/api/kolam/${id}/ikan`, { signal: sinyal })).ikan;
            hariIkan = hari;
        }
    }

    onMount(() => {
        void segarkan()
            .then(() => {
                // Halaman dimuat ulang saat auto pilot berjalan: lanjutkan dengan pengaturan terakhir.
                if (simulasi?.kolam.auto_pilot_aktif) void mulaiPilot(bacaPengaturan(id) ?? pengaturanAwal());
            })
            .catch((alasan) => (galat = alasan instanceof Error ? alasan.message : 'Simulasi belum bisa dimuat.'));
    });
    onDestroy(() => {
        berjalan = false;
        pilot = false;
        clearTimeout(timerLangkah);
        clearTimeout(timerPakan);
    });

    function catatTick(hasil: HasilTick): void {
        if (simulasi) {
            simulasi.kolam.waktu_sandbox_sekarang = hasil.waktu_sekarang;
            simulasi.ikan.bobot_rata_hidup_g = hasil.bobot_rata_hidup_g;
        }
        const terakhir = hasil.pakan_events.at(-1);
        if (terakhir) {
            pakan = `Pakan ${angka(terakhir.gram)} g`;
            clearTimeout(timerPakan);
            timerPakan = setTimeout(() => (pakan = null), 1200);
        }
        if (hasil.alert_baru > 0) window.dispatchEvent(new Event('aqua:refresh-alerts'));
    }

    async function langkah(): Promise<void> {
        if (sibuk || pilot) return;
        if (document.hidden) {
            timerLangkah = setTimeout(() => void langkah(), JEDA_LANGKAH_MS);
            return;
        }
        sibuk = true;
        galat = '';
        try {
            const hasil = await ambil<HasilTick>(`/api/kolam/${id}/simulasi/tick`, {
                method: 'POST',
                body: { menit: MENIT_PER_LANGKAH * kelipatan },
            });
            catatTick(hasil);
            await onberubah({ kolam: false });
            if (hasil.target_tercapai) {
                berjalan = false;
                say('Ikan simulasi mencapai target. Timbang untuk memastikan status panen.');
            }
        } catch (alasan) {
            berjalan = false;
            galat = alasan instanceof Error ? alasan.message : 'Simulasi gagal dilanjutkan.';
        } finally {
            sibuk = false;
        }
        if (berjalan) timerLangkah = setTimeout(() => void langkah(), JEDA_LANGKAH_MS);
    }

    function putarJeda(): void {
        berjalan = !berjalan;
        clearTimeout(timerLangkah);
        if (berjalan) void langkah();
    }

    function pengaturanAwal(): PengaturanPilot {
        const jam = detail.jadwal_pakan.map((j) => j.jam.slice(0, 5)).slice(0, 6);

        return { jamPakan: jam.length > 0 ? jam : ['07:00', '12:00', '19:00'], jamTimbang: '08:00', jumlahTimbang: 25 };
    }

    async function mulaiPilot(isi: PengaturanPilot): Promise<void> {
        if (pilot) return;
        berjalan = false;
        clearTimeout(timerLangkah);
        pilot = true;
        galat = '';
        pesan = 'Menyiapkan…';
        try {
            const tuntas = await jalankanPilot(
                id,
                isi,
                { sekarang: waktu, acuanTimbang: panen.tanggal_sampling ?? detail.kolam.waktu_mulai_sandbox },
                {
                    berhenti: () => !pilot,
                    setelahLangkah: async (hasil) => {
                        catatTick(hasil);
                        pesan = `Bobot rata-rata ikan simulasi ${angka(hasil.bobot_rata_hidup_g)} g dari target ${angka(hasil.target_bobot_g)} g`;
                        await onberubah({ kolam: false });
                    },
                    siklusBaru: async (urutan) => {
                        pesan = `Siklus ${urutan} dimulai`;
                        await onberubah({ kolam: true });
                        // Diambil langsung: saat tab tersembunyi layar tidak disegarkan.
                        const { kolam } = await ambil<Detail>(`/api/kolam/${id}`);

                        return { sekarang: kolam.waktu_sandbox_sekarang, mulai: kolam.waktu_mulai_sandbox };
                    },
                },
            );
            pesan = tuntas ? 'Semua siklus simulasi selesai.' : 'Simulasi otomatis dihentikan.';
            if (tuntas) say(pesan);
        } catch (alasan) {
            pesan = '';
            galat = alasan instanceof Error ? alasan.message : 'Simulasi otomatis berhenti.';
        } finally {
            pilot = false;
            await onberubah({ kolam: true });
        }
    }

    async function hentikan(): Promise<void> {
        pilot = false;
        pesan = 'Menghentikan…';
        try {
            await hentikanPilot(id);
        } catch (alasan) {
            galat = alasan instanceof Error ? alasan.message : 'Gagal menghentikan. Coba lagi.';
        }
    }

    /** Aksi sekali klik: jalankan, segarkan halaman, tampilkan galat bila ada. */
    async function kerjakan(aksi: () => Promise<unknown>, sukses: string, kolam: boolean): Promise<void> {
        if (sibuk) return;
        sibuk = true;
        galat = '';
        try {
            await aksi();
            await onberubah({ kolam });
            say(sukses);
        } catch (alasan) {
            galat = alasan instanceof Error ? alasan.message : 'Gagal. Coba lagi.';
        } finally {
            sibuk = false;
        }
    }

    const bacaSensor = (): Promise<void> =>
        kerjakan(() => ambil(`/api/kolam/${id}/sensor/baca`, { method: 'POST', body: { waktu, paksa: true } }), 'Sensor sudah dibaca', false);
    const ubahAlat = (alat: Perangkat): Promise<void> => {
        const status = alat.status === 'aktif' ? 'mati' : 'aktif';

        return kerjakan(() => ambil(`/api/kolam/${id}/sensor/${alat.id}`, { method: 'PATCH', body: { status } }), status === 'aktif' ? 'Sensor diaktifkan' : 'Sensor dimatikan', true);
    };

    function modal(elemen: HTMLDialogElement): void {
        elemen.showModal();
    }
</script>

<section class="card" aria-labelledby="judul-simulasi">
    <header>
        <div>
            <h2 id="judul-simulasi">Simulasi kolam</h2>
            <p>Percepat waktu untuk melihat ikan tumbuh. Semua data kolam di aplikasi ini berasal dari sini.</p>
        </div>
        <span class="badge" class:acc={berjalan || pilot}><span class="d"></span>{keadaan}</span>
    </header>

    <dl>
        <div><dt>Waktu di kolam</dt><dd>{formatWaktu(waktu, { day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' })}</dd></div>
        <div><dt>Bobot rata-rata sebenarnya</dt><dd>{angka(simulasi?.ikan.bobot_rata_hidup_g)} g</dd></div>
    </dl>

    {#if galat}<p class="galat" role="alert">{galat}</p>{/if}
    {#if selesai && !pilot && panen.status === 'siap panen'}
        <p class="pesan">Siklus ini sudah mencapai target dan siap panen. Tekan "Mulai ulang" untuk siklus baru.</p>
    {:else if selesai && !pilot}
        <p class="pesan">Ikan simulasi sudah mencapai target, jadi waktunya berhenti. Timbang ikan untuk memastikan status panen, atau mulai ulang.</p>
    {:else if pesan}
        <p class="pesan" role="status">{pesan}</p>
    {/if}

    <div class="kendali">
        {#if pilot}
            <button type="button" class="btn pri" onclick={() => void hentikan()}>Hentikan otomatis</button>
        {:else}
            <button type="button" class="btn pri" disabled={selesai} onclick={putarJeda}>{berjalan ? 'Jeda' : 'Jalankan'}</button>
            <label>
                Kecepatan
                <select bind:value={kelipatan} disabled={selesai}>
                    {#each [1, 2, 5, 10, 36] as k (k)}
                        <option value={k}>{k * MENIT_PER_LANGKAH >= 60 ? `${angka((k * MENIT_PER_LANGKAH) / 60)} jam` : `${k * MENIT_PER_LANGKAH} menit`} per langkah</option>
                    {/each}
                </select>
            </label>
            <button type="button" class="btn" disabled={selesai || berjalan || sibuk} onclick={() => (pilotBuka = true)}>Jalankan otomatis</button>
            <button type="button" class="btn" disabled={sibuk} onclick={() => void bacaSensor()}>Baca sensor</button>
            <button type="button" class="btn" disabled={berjalan || sibuk} onclick={() => (resetBuka = true)}>Mulai ulang</button>
        {/if}
    </div>

    <PetaKolam {detail} {bacaan} {ikan} {pakan} jumlahHidup={hidup} cepat={berjalan || pilot ? kelipatan : 0} sibukAlat={sibuk} onalat={(alat) => void ubahAlat(alat)} onbaca={() => void bacaSensor()} />
    <p class="petunjuk">Ketuk sensor untuk melihat angkanya. Ketuk ikan untuk melihat ukurannya.</p>
</section>

{#if pilotBuka}
    <FormAutoPilot awal={bacaPengaturan(id) ?? pengaturanAwal()} onmulai={(isi) => void mulaiPilot(isi)} ontutup={() => (pilotBuka = false)} />
{/if}

{#if resetBuka}
    <dialog use:modal class="dialog-kolam" aria-labelledby="judul-reset" onclose={() => (resetBuka = false)}>
        <form method="dialog">
            <h2 id="judul-reset">Mulai ulang kolam ini?</h2>
            <p>Ikan ditebar ulang dan waktu kembali ke awal. Timbangan, catatan pakan, dan rekomendasi <b>siklus yang sedang berjalan dihapus</b> dan tidak bisa dikembalikan. Siklus yang sudah selesai tetap tersimpan.</p>
            <footer>
                <button class="btn">Batal</button>
                <button class="btn danger" onclick={() => void kerjakan(() => ambil(`/api/kolam/${id}/reset`, { method: 'POST' }), 'Kolam dimulai ulang', true)}>Ya, mulai ulang</button>
            </footer>
        </form>
    </dialog>
{/if}

<style>
    header { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 10px; align-items: flex-start; }
    header p, .petunjuk, dt { color: var(--muted); font-size: 14px; }
    dl { display: flex; flex-wrap: wrap; gap: 8px 32px; margin: 14px 0; }
    dd { font-weight: 700; font-size: 17px; }
    .galat { color: var(--bad); font-weight: 600; margin-bottom: 12px; }
    .pesan { background: var(--green-l); border-radius: var(--r3); padding: 10px 14px; margin-bottom: 12px; }
    .kendali { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-bottom: 16px; }
    label { display: inline-flex; align-items: center; gap: 8px; font-size: 14px; font-weight: 600; }
    select { min-height: 44px; border: 1px solid #8090ab; border-radius: var(--r3); padding: 0 10px; background: var(--card); }
    .petunjuk { margin-top: 10px; }
</style>
