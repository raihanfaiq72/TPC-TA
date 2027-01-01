<script lang="ts">
    import FishIcon from '@/components/FishIcon.svelte';
    import SensorIcon from '@/components/SensorIcon.svelte';
    import { angka } from '@/lib/panen';
    import { formatWaktu, TANGGAL_JAM } from '@/lib/waktu';
    import DaftarIkan from './DaftarIkan.svelte';
    import KanvasIkan from './KanvasIkan.svelte';
    import type { Bacaan, Detail, Ikan, Perangkat } from './tipe';

    let { detail, bacaan, ikan, jumlahHidup, cepat, pakan, sibukAlat, onalat, onbaca }: {
        detail: Detail;
        bacaan: Bacaan[];
        ikan: Ikan[];
        jumlahHidup: number;
        cepat: number;
        pakan: string | null;
        sibukAlat: boolean;
        onalat: (alat: Perangkat) => void;
        onbaca: () => void;
    } = $props();

    const SINGKAT: Record<string, string> = { suhu: 'Suhu', ph: 'pH', do: 'Oksigen', amonia: 'Amonia', level: 'Tinggi air', feeder: 'Pakan' };
    const LETAK: Record<string, [number, number]> = {
        'suhu-atas': [19, 26], 'suhu-bawah': [19, 72], 'ph-atas': [32, 17], 'ph-bawah': [32, 80],
        'do-atas': [68, 17], 'do-bawah': [68, 80], 'amonia-atas': [81, 27], 'amonia-bawah': [81, 72],
        feeder: [88, 10], level: [11, 90],
    };

    let kodeAlat = $state<string | null>(null);
    let bukaIkan = $state(false);
    let ikanDipilih = $state<Ikan | null>(null);

    const alat = $derived(detail.perangkat.find((p) => p.kode === kodeAlat) ?? null);
    const baca = (p: Perangkat): Bacaan | undefined => bacaan.find((b) => b.perangkat === p.kode);
    const zona = (p: Perangkat): string | undefined => detail.zona.find((z) => z.id === p.zona_id)?.nama;

    function letak(p: Perangkat): string {
        const jenis = p.kode_jenis.toLowerCase();
        const [kiri, atas] = LETAK[jenis] ?? LETAK[`${jenis}-${zona(p)}`] ?? [50, 50];

        return `left:${kiri}%;top:${atas}%`;
    }

    /** Penilaian berasal dari backend; di sini hanya dipetakan ke warna dan teks. */
    function nada(p: Perangkat): { kelas: string; teks: string } {
        const b = baca(p);
        if (p.status !== 'aktif') return { kelas: 'warn', teks: 'Dimatikan' };
        if (p.kode_jenis === 'feeder') return { kelas: 'ok', teks: 'Siap' };
        if (!b || b.kualitas_data === 'gagal') return { kelas: 'bad', teks: 'Belum terbaca' };
        if (b.kualitas_data === 'outlier') return { kelas: 'warn', teks: 'Bacaan meragukan' };

        return b.tingkat === 'kritis' ? { kelas: 'bad', teks: 'Kritis' } : b.tingkat === 'waspada' ? { kelas: 'warn', teks: 'Waspada' } : { kelas: 'ok', teks: 'Normal' };
    }

    /** Dialog bawaan browser: fokus terkurung di dalam dan Escape menutup. */
    function modal(elemen: HTMLDialogElement): void {
        elemen.showModal();
    }
</script>

<div class="pond-stage" class:playing={cepat > 0} class:simulating={cepat > 0} class:feed-active={pakan !== null}>
                <svg class="pond-illustration" viewBox="0 0 1000 600" preserveAspectRatio="none" aria-hidden="true">
                    <defs>
                        <linearGradient id="pond-bank-gradient" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="#d8c39c" />
                            <stop offset="100%" stop-color="#b89a6b" />
                        </linearGradient>
                        <linearGradient id="pond-water-gradient" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="#a9dff3" />
                            <stop offset="48%" stop-color="#62bddc" />
                            <stop offset="52%" stop-color="#3f9fc5" />
                            <stop offset="100%" stop-color="#24769c" />
                        </linearGradient>
                        <radialGradient id="pond-water-glow" cx="45%" cy="28%" r="72%">
                            <stop offset="0%" stop-color="#e0f7ff" stop-opacity=".7" />
                            <stop offset="100%" stop-color="#b4ecff" stop-opacity="0" />
                        </radialGradient>
                        <filter id="pond-shadow" x="-20%" y="-20%" width="140%" height="150%">
                            <feDropShadow dx="0" dy="16" stdDeviation="18" flood-color="#173c66" flood-opacity=".24" />
                        </filter>
                    </defs>

                    <ellipse cx="500" cy="350" rx="462" ry="243" fill="#e8f1fb" />
                    <path class="pond-bank" d="M100 185C260 83 740 83 900 185l30 235C735 548 265 548 70 420Z" fill="url(#pond-bank-gradient)" filter="url(#pond-shadow)" />
                    <path class="pond-bank-lip" d="M138 192C288 110 712 110 862 192l23 218C704 508 296 508 115 410Z" fill="#cbb185" />
                    <path class="pond-water-body" d="M165 205C306 132 694 132 835 205l36 196C702 492 298 492 129 401Z" fill="url(#pond-water-gradient)" />
                    <path class="pond-water-glow" d="M210 220C345 166 655 166 790 220l21 145C660 440 340 440 171 365Z" fill="url(#pond-water-glow)" />
                    <path class="pond-ripple" d="M225 250C375 203 625 203 775 250" />
                    <path class="pond-ripple pond-ripple-two" d="M190 300C355 252 645 252 810 300" />
                    <path class="pond-ripple pond-ripple-three" d="M245 400C390 446 610 446 755 400" />
                    <circle class="pond-bubble" cx="310" cy="250" r="5" />
                    <circle class="pond-bubble" cx="335" cy="238" r="3" />
                    <circle class="pond-bubble" cx="675" cy="360" r="4" />
                    <circle class="pond-bubble" cx="700" cy="348" r="2.5" />
                    <path class="pond-grass" d="M116 205c-12-20-9-35 2-48 2 17 8 29 14 42M135 191c-5-17 0-29 10-38 0 14 4 25 9 35M865 190c13-19 11-35 2-49-3 17-9 29-15 42M883 202c5-14 12-24 24-30-4 12-9 22-15 32" />
                    <path class="pond-depth-mark" d="M70 315h35M87 295v40" />
                    <g class="pond-links">
                        <line x1="190" y1="156" x2="245" y2="238" />
                        <line x1="290" y1="126" x2="335" y2="225" />
                        <line x1="710" y1="126" x2="665" y2="225" />
                        <line x1="810" y1="162" x2="755" y2="240" />
                        <line x1="190" y1="432" x2="245" y2="370" />
                        <line x1="290" y1="468" x2="335" y2="390" />
                        <line x1="710" y1="468" x2="665" y2="390" />
                        <line x1="810" y1="432" x2="755" y2="370" />
                        <line x1="860" y1="84" x2="810" y2="220" />
                        <line x1="140" y1="516" x2="190" y2="370" />
                    </g>
                </svg>
                <div class="pond-effects" aria-hidden="true">
                    <span class="effect-bubble e1"></span>
                    <span class="effect-bubble e2"></span>
                    <span class="effect-bubble e3"></span>
                    <span class="effect-bubble e4"></span>
                    <span class="effect-ripple er1"></span>
                    <span class="effect-ripple er2"></span>
                </div>
                {#if pakan}
                    <div class="feed-animation" aria-hidden="true">
                        <span class="feed-pellet fp1"></span>
                        <span class="feed-pellet fp2"></span>
                        <span class="feed-pellet fp3"></span>
                        <span class="feed-pellet fp4"></span>
                        <span class="feed-pellet fp5"></span>
                        <b>{pakan}</b>
                    </div>
                {/if}
    <div class="pond-water">
        <KanvasIkan {ikan} {cepat} bobotAwal={detail.kolam.bobot_awal_rata_g} onpilih={(satu) => { ikanDipilih = satu; bukaIkan = true; }} />
        <button type="button" class="pond-population" onclick={() => { ikanDipilih = null; bukaIkan = true; }}>
            <span class="pond-population-main"><FishIcon size={14} /><b>{angka(jumlahHidup, 0)}</b> ikan hidup</span>
            <small>lihat daftar</small>
        </button>
    </div>
    {#each detail.perangkat as p (p.id)}
        <button
            type="button"
            class="device-node {nada(p).kelas} {p.kode_jenis}"
            class:offline={p.status !== 'aktif'}
            style={letak(p)}
            aria-label={`${p.jenis_perangkat} ${zona(p) ? `zona ${zona(p)}` : ''}: ${nada(p).teks}`}
            onclick={() => (kodeAlat = p.kode)}
        >
            <SensorIcon name={p.kode_jenis} size={19} />
            <span>{SINGKAT[p.kode_jenis.toLowerCase()] ?? p.jenis_perangkat}</span>
        </button>
    {/each}
</div>

{#if alat}
    {@const b = baca(alat)}
    <dialog use:modal class="dialog-kolam" aria-labelledby="judul-alat" onclose={() => (kodeAlat = null)}>
        <form method="dialog">
            <header>
                <h2 id="judul-alat">{alat.jenis_perangkat}{zona(alat) ? `, zona ${zona(alat)}` : ''}</h2>
                <button class="tutup" aria-label="Tutup">×</button>
            </header>
            {#if alat.kode_jenis !== 'feeder'}
                <p class="rata">
                    <b>{b?.nilai == null ? 'Belum terbaca' : `${angka(b.nilai, 2)} ${b.satuan}`}</b>
                    <small>{nada(alat).teks}{b ? `, dibaca ${formatWaktu(b.waktu_ukur, TANGGAL_JAM)}` : ''}</small>
                </p>
            {/if}
            <p class="info">Kode {alat.kode}. Baterai {alat.baterai_persen}%. Membaca tiap {alat.interval_menit} menit.</p>
            <footer>
                <button type="button" class="btn" disabled={sibukAlat} onclick={() => onalat(alat)}>{alat.status === 'aktif' ? 'Matikan sensor' : 'Aktifkan sensor'}</button>
                <button type="button" class="btn pri" onclick={onbaca}>Baca sekarang</button>
            </footer>
        </form>
    </dialog>
{/if}

{#if bukaIkan}
    <dialog use:modal class="dialog-kolam" aria-labelledby="judul-ikan" onclose={() => (bukaIkan = false)}>
        <form method="dialog">
            <header>
                <h2 id="judul-ikan">{ikanDipilih ? `Ikan ${ikanDipilih.kode}` : `${angka(jumlahHidup, 0)} ikan hidup`}</h2>
                <button class="tutup" aria-label="Tutup">×</button>
            </header>
            {#if ikanDipilih}
                <p class="rata">
                    <b>{angka(ikanDipilih.bobot_g)} g</b>
                    <small>Panjang {angka(ikanDipilih.panjang_cm)} cm, zona {ikanDipilih.zona?.nama ?? '—'}, stres {angka(ikanDipilih.stres, 0)}%, isi lambung {angka(ikanDipilih.isi_lambung_persen, 0)}%</small>
                </p>
            {:else}
                {#if jumlahHidup > ikan.length}<p class="info">Peta menggambar {ikan.length} ikan sebagai contoh. Daftar di bawah memuat semuanya.</p>{/if}
                <DaftarIkan kolamId={detail.kolam.id} />
            {/if}
        </form>
    </dialog>
{/if}
