<script lang="ts">
    type StatusKey = 'belum siap' | 'hampir siap' | 'siap panen';

    type HasilPanen = {
        status: string;
        keputusan: string;
        kepastian: string;
        alasan: string;
        tanggal_sampling: string;
        umur_hari: number;
        bobot_sekarang_g: number;
        bobot_target_g: number;
        bobot_berikutnya_g: number;
        sgr_harian: number | null;
        hari_ke_target: number;
        tanggal_target: string;
        ikan_hidup_ekor: number;
        biomass_sekarang_kg: number;
        biomass_target_kg: number;
        harga_sekarang_rp: number;
        harga_target_rp: number;
        harga_target_bawah_rp: number | null;
        harga_target_atas_rp: number | null;
        sumber_harga_target: string;
        nilai_sekarang_rp: number;
        nilai_target_kotor_rp: number;
        nilai_target_bersih_rp: number;
        biaya_pakan_rp: number;
        harga_break_even_rp: number;
        margin_break_even_persen: number;
        harga_terakhir?: { tanggal: string; harga_rp: number };
        harga_ringkasan?: {
            tanggal_terakhir: string;
            harga_terakhir_rp: number;
            jumlah_hari: number;
            umur_hari: number;
            segar: boolean;
            diperbarui_pada: string | null;
            batas_segar_hari: number;
        };
        riwayat_sampling?: Array<{ tanggal: string; bobot_g: number }>;
        prakiraan_bobot?: Array<{ tanggal: string; bobot_g: number; jenis: string }>;
        lingkungan?: Record<string, number | null>;
        sumber_harga?: { komoditas: string; level_harga: string; wilayah: string; sumber?: string };
        peringatan?: string[];
        fitur_di_luar_rentang?: string[];
        penjelasan?: Penjelasan;
    };

    type Penjelasan = {
        waktu: { tanggal_evaluasi: string; kalender: string; catatan: string };
        harga: {
            nilai_rp: number;
            tanggal: string;
            umur_hari: number;
            status: string;
            sumber: string;
            level: string;
            wilayah: string;
            arti: string;
            catatan: string;
            segar?: boolean;
            umur_data_hari?: number;
            diperbarui_pada?: string | null;
            selisih_hari?: number;
        };
        harga_target: {
            nilai_rp: number;
            status: string;
            arti: string;
            batas_bawah_rp: number | null;
            batas_atas_rp: number | null;
            catatan: string;
        };
        break_even: {
            nilai_rp: number;
            margin_persen: number;
            rumus: string;
            contoh: {
                nilai_sekarang_rp: number;
                biaya_pakan_rp: number;
                biomass_target_kg: number;
                hasil_rp: number;
            };
            arti: string;
            cara_baca: string;
            catatan: string;
        };
        keputusan: {
            nilai: string;
            kepastian: string;
            fase?: string | null;
            catatan_fase?: string | null;
            ringkas: string;
            arti_kepastian: string;
        };
    };

    let {
        hasil = null,
        pesan = null,
        onperbarui = undefined,
    }: { hasil?: HasilPanen | null; pesan?: string | null; onperbarui?: () => void } = $props();

    let memperbarui = $state(false);
    let pesanHarga = $state<string | null>(null);
    let gagalHarga = $state(false);

    async function perbaruiHarga(): Promise<void> {
        if (memperbarui) return;
        memperbarui = true;
        pesanHarga = null;
        gagalHarga = false;

        try {
            const response = await fetch('/api/harga/perbarui', {
                method: 'POST',
                headers: { Accept: 'application/json' },
            });
            const body = (await response.json()) as {
                status?: string;
                pesan?: string;
                hasil?: { ditambah?: number; diperbarui?: number; total?: number };
                harga?: { tanggal_terakhir?: string; harga_terakhir_rp?: number };
            };

            if (!response.ok || body.status !== 'ok') {
                gagalHarga = true;
                pesanHarga = body.pesan ?? 'Harga gagal diperbarui. Coba lagi nanti.';
                return;
            }

            const tambah = body.hasil?.ditambah ?? 0;
            pesanHarga = tambah > 0
                ? `Harga diperbarui: ${tambah} hari baru (total ${body.hasil?.total ?? 0} hari).`
                : 'Harga sudah yang terbaru; tidak ada hari baru.';

            // Minta halaman memuat ulang hasil model dengan harga baru.
            onperbarui?.();
        } catch {
            gagalHarga = true;
            pesanHarga = 'Tidak dapat menghubungi server.';
        } finally {
            memperbarui = false;
        }
    }
    type StatusTone = 'wait' | 'near' | 'ready';
    type ForecastRow = { label: string; value: number };
    type StatusMock = {
        label: string;
        tone: StatusTone;
        range: string;
        rangeNote: string;
        reasons: string[];
        actual: number[];
        forecast: ForecastRow[];
        currentKg: number;
        targetKg: number;
    };

    const statusOrder: StatusKey[] = ['belum siap', 'hampir siap', 'siap panen'];
    const mockActualLabels = ['15 Okt', '25 Okt', '1 Nov', '6 Nov'];

    const statusMocks: Record<StatusKey, StatusMock> = {
        'belum siap': {
            label: 'Belum siap',
            tone: 'wait',
            range: '28 Nov – 5 Des 2026',
            rangeNote: 'Perkiraan masih lebar; menunggu pertumbuhan dan stabilitas air.',
            reasons: [
                'Bobot rata-rata baru 66 g, masih jauh dari target 100 g.',
                'DO pagi sempat 2,9 mg/L sehingga perlu dipantau sebelum panen.',
            ],
            actual: [30, 42, 55, 66],
            forecast: [
                { label: '13 Nov', value: 72 },
                { label: '20 Nov', value: 80 },
                { label: '27 Nov', value: 90 },
                { label: '4 Des', value: 98 },
            ],
            currentKg: 78,
            targetKg: 118,
        },
        'hampir siap': {
            label: 'Hampir siap',
            tone: 'near',
            range: '21–27 Nov 2026',
            rangeNote: 'Rentang tanggal, bukan tanggal pasti; bisa bergeser mengikuti pertumbuhan.',
            reasons: [
                'Bobot rata-rata 88,4 g, sudah 88% dari target 100 g.',
                'Kualitas air stabil 6 dari 7 hari terakhir; DO perlu dijaga pagi hari.',
            ],
            actual: [35, 53, 70, 88.4],
            forecast: [
                { label: '13 Nov', value: 92 },
                { label: '20 Nov', value: 97 },
                { label: '27 Nov', value: 100 },
            ],
            currentKg: 104,
            targetKg: 118,
        },
        'siap panen': {
            label: 'Siap panen',
            tone: 'ready',
            range: '18–20 Nov 2026',
            rangeNote: 'Jendela panen pendek; siapkan tenaga dan pembeli lebih awal.',
            reasons: [
                'Bobot rata-rata 101 g, sudah melewati target 100 g.',
                'Suhu dan DO berada di rentang aman untuk pengangkutan.',
            ],
            actual: [35, 55, 78, 101],
            forecast: [
                { label: '13 Nov', value: 103 },
                { label: '20 Nov', value: 104 },
            ],
            currentKg: 118,
            targetKg: 118,
        },
    };

    let activeStatus = $state<StatusKey>('hampir siap');

    const adaData = $derived(hasil !== null && hasil.status === 'ok');

    function tanggalPendek(iso: string): string {
        const tanggal = new Date(`${iso}T00:00:00`);
        return tanggal.toLocaleDateString('id-ID', { day: 'numeric', month: 'short' });
    }

    function tanggalLengkap(iso: string): string {
        const tanggal = new Date(`${iso}T00:00:00`);
        return tanggal.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
    }

    /** Ganti tanggal ISO di dalam teks penjelasan dari backend menjadi format Indonesia. */
    function rapikanTanggal(teks: string): string {
        return teks.replace(/\b(\d{4})-(\d{2})-(\d{2})\b/g, (_cocok, tahun, bulan, hari) =>
            tanggalLengkap(`${tahun}-${bulan}-${hari}`),
        );
    }

    function formatRupiah(value: number): string {
        return new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: 'IDR',
            maximumFractionDigits: 0,
        }).format(value);
    }

    /** Angka desimal gaya Indonesia (koma), bukan titik. */
    function angka(nilai: number, digit = 1): string {
        return nilai.toLocaleString('id-ID', {
            minimumFractionDigits: digit,
            maximumFractionDigits: digit,
        });
    }

    function toneDari(keputusan: string): StatusTone {
        if (keputusan === 'panen_sekarang') return 'ready';
        if (keputusan === 'menunggu') return 'near';
        return 'wait';
    }

    /**
     * Status dari model. Dipakai bila backend mengirim hasil; bila tidak,
     * komponen tetap menampilkan contoh seperti sebelumnya.
     */
    const realStatus = $derived.by((): StatusMock | null => {
        if (!adaData || hasil === null) return null;

        const h = hasil;
        const label = h.keputusan === 'panen_sekarang'
            ? 'Panen sekarang'
            : h.keputusan === 'menunggu'
                ? 'Tunggu ke target'
                : 'Belum pasti';

        const rentang = h.keputusan === 'panen_sekarang'
            ? 'Sekarang juga'
            : `${tanggalPendek(h.tanggal_sampling)} – ${tanggalPendek(h.tanggal_target)}`;
        const catatanRentang = h.kepastian === 'skenario'
            ? 'Tanggal mengikuti kalender sandbox. Belum ada harga nyata untuk tanggal target, jadi memakai pola musiman 2024–2026.'
            : h.kepastian === 'rentang'
                ? 'Harga break-even berada di dalam rentang prakiraan, jadi keputusan belum pasti.'
                : 'Dihitung dari harga break-even dan rentang prakiraan 90%.';

        const alasan: string[] = [
            `Bobot ${angka(h.bobot_sekarang_g)} g dari target ${angka(h.bobot_target_g)} g (${angka((h.bobot_sekarang_g / h.bobot_target_g) * 100, 0)}%).`,
            `Harga pasar ${formatRupiah(h.harga_sekarang_rp)}/kg (${h.penjelasan ? tanggalPendek(h.penjelasan.harga.tanggal) : 'terakhir'}), break-even ${formatRupiah(h.harga_break_even_rp)}/kg — margin ${angka(h.margin_break_even_persen)}%.`,
        ];

        if (h.sumber_harga_target === 'skenario_pola_musiman') {
            alasan.push('Harga di tanggal target memakai skenario musiman, bukan prakiraan.');
        } else if (h.harga_target_bawah_rp !== null && h.harga_target_atas_rp !== null) {
            alasan.push(`Rentang harga target ${formatRupiah(h.harga_target_bawah_rp)}–${formatRupiah(h.harga_target_atas_rp)}/kg.`);
        }

        return {
            label,
            tone: toneDari(h.keputusan),
            range: rentang,
            rangeNote: catatanRentang,
            reasons: alasan,
            actual: (h.riwayat_sampling ?? []).map((titik) => titik.bobot_g),
            forecast: (h.prakiraan_bobot ?? []).map((titik) => ({
                label: tanggalPendek(titik.tanggal),
                value: titik.bobot_g,
            })),
            currentKg: h.biomass_sekarang_kg,
            targetKg: h.biomass_target_kg,
        };
    });

    const currentStatus = $derived(realStatus ?? statusMocks[activeStatus]);

    const actualLabels = $derived(
        adaData && (hasil?.riwayat_sampling?.length ?? 0) > 0
            ? (hasil?.riwayat_sampling ?? []).map((titik) => tanggalPendek(titik.tanggal))
            : mockActualLabels,
    );

    type ChartPoint = { label: string; x: number; y: number; value: number };
    type ChartModel = {
        actualPoints: ChartPoint[];
        forecastPoints: ChartPoint[];
        actualPath: string;
        forecastPath: string;
        xLabels: Array<{ x: number; label: string }>;
        yLabels: Array<{ y: number; label: string }>;
        targetY: number;
        origin: { x: number; y: number };
    };

    const targetWeight = $derived(
        adaData && hasil !== null ? Math.round(hasil.bobot_target_g) : 100,
    );
    const population = $derived(
        adaData && hasil !== null ? hasil.ikan_hidup_ekor : 1180,
    );
    const latestPrice = $derived(
        adaData && hasil !== null ? hasil.harga_sekarang_rp : 24500,
    );
    const latestPriceDate = $derived(
        adaData && hasil?.harga_terakhir
            ? tanggalPendek(hasil.harga_terakhir.tanggal)
            : '6 Nov 2026',
    );
    const latestPriceSource = $derived(
        adaData && hasil?.sumber_harga
            ? `${hasil.sumber_harga.wilayah} · ${hasil.sumber_harga.level_harga}`
            : 'Pasar Induk Rau, Serang',
    );

    const CHART_WIDTH = 960;
    const CHART_HEIGHT = 290;
    const CHART_PAD = { left: 50, right: 24, top: 22, bottom: 38 };

    const chart = $derived.by((): ChartModel => {
        const chartLeft = CHART_PAD.left;
        const chartRight = CHART_WIDTH - CHART_PAD.right;
        const chartTop = CHART_PAD.top;
        const chartBottom = CHART_HEIGHT - CHART_PAD.bottom;
        const chartWidth = chartRight - chartLeft;
        const chartHeight = chartBottom - chartTop;
        const labels = [
            ...actualLabels,
            ...currentStatus.forecast.map((point) => point.label),
        ];
        const values = [
            ...currentStatus.actual,
            ...currentStatus.forecast.map((point) => point.value),
            targetWeight,
        ];
        const scaleMax = Math.max(1, ...values) * 1.08;
        const xFor = (index: number): number => labels.length === 1
            ? chartLeft + chartWidth / 2
            : chartLeft + (index / (labels.length - 1)) * chartWidth;
        const yFor = (value: number): number => chartBottom - (value / scaleMax) * chartHeight;
        const actualPoints: ChartPoint[] = currentStatus.actual.map((value, index) => ({
            label: actualLabels[index],
            x: xFor(index),
            y: yFor(value),
            value,
        }));
        const forecastPoints: ChartPoint[] = currentStatus.forecast.map((point, index) => ({
            label: point.label,
            x: xFor(actualLabels.length + index),
            y: yFor(point.value),
            value: point.value,
        }));
        const origin = { x: chartLeft, y: chartBottom };
        const actualPath = actualPoints.length > 0
            ? [
                `M ${origin.x.toFixed(2)} ${origin.y.toFixed(2)}`,
                ...actualPoints.map((point) => `L ${point.x.toFixed(2)} ${point.y.toFixed(2)}`),
            ].join(' ')
            : '';
        const forecastPath = actualPoints.length > 0 && forecastPoints.length > 0
            ? [
                `M ${actualPoints[actualPoints.length - 1].x.toFixed(2)} ${actualPoints[actualPoints.length - 1].y.toFixed(2)}`,
                ...forecastPoints.map((point) => `L ${point.x.toFixed(2)} ${point.y.toFixed(2)}`),
            ].join(' ')
            : '';
        const labelIndexes = Array.from(new Set([
            0,
            actualPoints.length - 1,
            actualPoints.length,
            labels.length - 1,
        ])).filter((index) => index >= 0 && index < labels.length);

        return {
            actualPoints,
            forecastPoints,
            actualPath,
            forecastPath,
            origin,
            targetY: yFor(targetWeight),
            xLabels: labelIndexes.map((index) => ({
                x: xFor(index),
                label: labels[index],
            })),
            yLabels: [0, scaleMax / 2, scaleMax].map((value) => ({
                y: yFor(value),
                label: `${Math.round(value)} g`,
            })),
        };
    });

    const prepItems = [
        { id: 'feed', label: 'Hentikan pakan 12–24 jam sebelum panen', note: 'Mengurangi sisa pakan dan stres saat sortir.' },
        { id: 'do', label: 'Cek DO dan suhu pagi hari', note: 'Pastikan air tetap aman saat ikan dikumpulkan.' },
        { id: 'aerator', label: 'Siapkan aerator cadangan', note: 'Antisipasi penurunan oksigen saat proses panen.' },
        { id: 'tools', label: 'Siapkan timbangan, keranjang, dan es', note: 'Untuk sortir dan menjaga kualitas hasil.' },
    ];
    let prepDone = $state<Record<string, boolean>>({});

    function togglePrep(id: string): void {
        prepDone = { ...prepDone, [id]: !prepDone[id] };
    }

    type EnvItem = { label: string; value: string; note: string; tone: 'ok' | 'warn' };

    const envItems = $derived.by((): EnvItem[] => {
        if (!adaData || hasil?.lingkungan === undefined) {
            return [
                { label: 'Suhu', value: '28,4 °C', note: 'Normal', tone: 'ok' },
                { label: 'DO', value: '4,8 mg/L', note: 'Aman', tone: 'ok' },
                { label: 'pH', value: '7,3', note: 'Normal', tone: 'ok' },
                { label: 'Amonia', value: '0,28 ppm', note: 'Pantau', tone: 'warn' },
            ];
        }

        const env = hasil.lingkungan;
        const angka = (nilai: number | null | undefined, digit = 1): string =>
            nilai === null || nilai === undefined ? '—' : nilai.toFixed(digit).replace('.', ',');

        const suhu = env.suhu;
        const doAir = env.do;
        const ph = env.ph;
        const amonia = env.amonia;

        return [
            {
                label: 'Suhu',
                value: `${angka(suhu)} °C`,
                note: suhu === null || suhu === undefined ? 'Tidak ada data' : (suhu >= 25 && suhu <= 32 ? 'Normal' : 'Pantau'),
                tone: suhu !== null && suhu !== undefined && (suhu < 25 || suhu > 32) ? 'warn' : 'ok',
            },
            {
                label: 'DO',
                value: `${angka(doAir)} mg/L`,
                note: doAir === null || doAir === undefined ? 'Tidak ada data' : (doAir >= 4 ? 'Aman' : doAir >= 3 ? 'Pantau' : 'Rendah'),
                tone: doAir !== null && doAir !== undefined && doAir < 4 ? 'warn' : 'ok',
            },
            {
                label: 'pH',
                value: angka(ph),
                note: ph === null || ph === undefined ? 'Tidak ada data' : (ph >= 6.5 && ph <= 8.5 ? 'Normal' : 'Pantau'),
                tone: ph !== null && ph !== undefined && (ph < 6.5 || ph > 8.5) ? 'warn' : 'ok',
            },
            {
                label: 'Amonia',
                value: `${angka(amonia, 2)} ppm`,
                note: amonia === null || amonia === undefined ? 'Tidak ada data' : (amonia <= 0.1 ? 'Aman' : 'Pantau'),
                tone: amonia !== null && amonia !== undefined && amonia > 0.1 ? 'warn' : 'ok',
            },
        ];
    });
</script>

<section class="harvest-plan" aria-labelledby="harvest-plan-title">
    <div class="harvest-plan-head">
        <div>
            <span class="harvest-kicker">{adaData ? 'MODEL · KEPUTUSAN PANEN' : pesan ? 'MODEL · KEPUTUSAN PANEN' : 'MOCKUP · KEPUTUSAN PANEN'}</span>
            <h2 id="harvest-plan-title">Rencana panen</h2>
            {#if adaData && hasil}
                <p>
                    Pertumbuhan mengikuti kalender sandbox ({tanggalLengkap(hasil.tanggal_sampling)}); harga pasar
                    nyata s.d. {hasil.penjelasan ? tanggalLengkap(hasil.penjelasan.harga.tanggal) : latestPriceDate}
                    ({hasil.sumber_harga?.wilayah ?? 'pasar'} · {hasil.sumber_harga?.level_harga ?? ''}).
                </p>
            {:else if pesan}
                <p>{pesan}</p>
            {:else}
                <p>Pratinjau alur keputusan panen. Seluruh angka dan status di bagian ini adalah data contoh, belum terhubung ke backend.</p>
            {/if}
        </div>
        <span class="harvest-mock-badge" class:live={adaData} class:blocked={!adaData && pesan !== null}>
            {adaData ? 'Data model' : pesan ? 'Belum tersedia' : 'Data contoh'}
        </span>
    </div>

    {#if !adaData && pesan}
        <div class="harvest-blocked">
            <b>Rekomendasi belum bisa dihitung</b>
            <p>{pesan}</p>
            <p class="harvest-explain-note">
                Sistem sengaja tidak menampilkan angka perkiraan agar tidak menyesatkan.
                Lengkapi data yang diminta, lalu muat ulang halaman.
            </p>
        </div>
    {/if}

    {#if adaData && hasil?.penjelasan}
        {@const p = hasil.penjelasan}
        <div class="harvest-explain">
            <div class="harvest-explain-item">
                <span class="harvest-label">DARI MANA ANGKA INI</span>
                <p><b>Pertumbuhan</b> — {rapikanTanggal(p.waktu.catatan)}</p>
                <p><b>Harga</b> — {rapikanTanggal(p.harga.catatan)}</p>
                {#if p.harga_target.status === 'skenario'}
                    <p class="harvest-explain-warn"><b>Harga di tanggal target</b> — {rapikanTanggal(p.harga_target.arti)}</p>
                {:else}
                    <p><b>Harga di tanggal target</b> — {rapikanTanggal(p.harga_target.arti)}</p>
                {/if}
            </div>

            <div class="harvest-explain-item">
                <span class="harvest-label">CARA MEMBACA HARGA BREAK-EVEN</span>
                <p>{p.break_even.arti}</p>
                <p class="harvest-formula">{p.break_even.rumus}</p>
                <p class="harvest-explain-strong">{p.break_even.cara_baca}</p>
                <p class="harvest-explain-note">{p.break_even.catatan}</p>
            </div>

            <div class="harvest-explain-item">
                <span class="harvest-label">SUMBER HARGA</span>
                <p>
                    <b>{p.harga.sumber}</b> — {p.harga.level} {p.harga.wilayah}.
                    {#if p.harga.diperbarui_pada}
                        Diambil otomatis pada {rapikanTanggal(p.harga.diperbarui_pada.slice(0, 10))}.
                    {:else}
                        Belum pernah diperbarui otomatis; memakai data awal.
                    {/if}
                </p>
                <p>{p.harga.arti}</p>
                <p class="harvest-explain-note">
                    Harga diambil sekali sehari dari {p.harga.sumber}. Tombol “Perbarui harga”
                    mengambil data terbaru saat itu juga, lalu prakiraan dihitung ulang.
                </p>
            </div>
        </div>
    {/if}

    {#if adaData || !pesan}
    <div class="card harvest-status-card {currentStatus.tone}">
        <div class="harvest-status-top">
            <div>
                <span class="harvest-label">STATUS PANEN</span>
                <h3>{currentStatus.label}</h3>
            </div>
            <span class="harvest-status-pill {currentStatus.tone}"><i></i>{currentStatus.label}</span>
        </div>

        <div class="harvest-status-range">
            <span>{adaData ? 'Perkiraan rentang panen (kalender sandbox)' : 'Perkiraan rentang panen'}</span>
            <strong>{currentStatus.range}</strong>
            <small>{currentStatus.rangeNote}</small>
        </div>

        <div class="harvest-reasons">
            {#each currentStatus.reasons as reason, index}
                <div class="harvest-reason">
                    <span>{index + 1}</span>
                    <p>{reason}</p>
                </div>
            {/each}
        </div>

        <div class="harvest-status-tabs" role="group" aria-label="Pratinjau status panen">
            {#if adaData}
                <span>Dasar keputusan</span>
                {#if hasil}
                    <span class="harvest-certainty">
                        {hasil.penjelasan?.keputusan.fase === 'awal'
                            ? 'fase awal'
                            : hasil.kepastian === 'pasti' ? 'rentang harga sepakat'
                            : hasil.kepastian === 'rentang' ? 'di sekitar titik impas'
                            : 'skenario musiman'}
                    </span>
                {/if}
            {:else}
                <span>Pratinjau status</span>
                {#each statusOrder as status}
                    <button
                        type="button"
                        class:active={activeStatus === status}
                        onclick={() => (activeStatus = status)}
                    >{statusMocks[status].label}</button>
                {/each}
            {/if}
        </div>
    </div>

    <div class="card harvest-growth-card">
        <div class="harvest-card-head">
            <div>
                <span class="harvest-label">PERTUMBUHAN IKAN</span>
                <h3>Bobot sampling &amp; perkiraan ke depan</h3>
                <p>{adaData ? 'Tanggal pada grafik mengikuti kalender sandbox. Titik pengukuran dan garis prediksi dipisahkan agar tidak tertukar dengan target panen.' : 'Titik pengukuran dan garis prediksi dipisahkan agar tidak tertukar dengan target panen.'}</p>
            </div>
            <span class="harvest-target-pill">Target {targetWeight} g</span>
        </div>

        <div class="harvest-chart-scroll">
            <svg
                viewBox={`0 0 ${CHART_WIDTH} ${CHART_HEIGHT}`}
                role="img"
                aria-label="Grafik bobot hasil sampling dan prediksi pertumbuhan"
            >
                {#each chart.yLabels as label}
                    <line
                        class="harvest-chart-grid"
                        x1={CHART_PAD.left}
                        x2={CHART_WIDTH - CHART_PAD.right}
                        y1={label.y}
                        y2={label.y}
                    />
                    <text class="harvest-chart-y-label" x={CHART_PAD.left - 8} y={label.y + 3} text-anchor="end">{label.label}</text>
                {/each}

                <line
                    class="harvest-chart-target"
                    x1={CHART_PAD.left}
                    x2={CHART_WIDTH - CHART_PAD.right}
                    y1={chart.targetY}
                    y2={chart.targetY}
                />
                <text
                    class="harvest-chart-target-label"
                    x={CHART_WIDTH - CHART_PAD.right}
                    y={chart.targetY - 6}
                    text-anchor="end"
                >Target {targetWeight} g</text>

                <path class="harvest-chart-actual" d={chart.actualPath} fill="none" />
                <path class="harvest-chart-forecast" d={chart.forecastPath} fill="none" />

                {#each chart.actualPoints as point}
                    <circle class="harvest-chart-actual-point" cx={point.x} cy={point.y} r="4.5" />
                {/each}
                {#each chart.forecastPoints as point}
                    <circle class="harvest-chart-forecast-point" cx={point.x} cy={point.y} r="4" />
                {/each}

                <circle class="harvest-chart-origin" cx={chart.origin.x} cy={chart.origin.y} r="3.4" />

                {#each chart.xLabels as label}
                    <text class="harvest-chart-x-label" x={label.x} y={CHART_HEIGHT - 15} text-anchor="middle">{label.label}</text>
                {/each}
                <text
                    class="harvest-chart-axis-title"
                    x={(CHART_PAD.left + CHART_WIDTH - CHART_PAD.right) / 2}
                    y={CHART_HEIGHT - 2}
                    text-anchor="middle"
                >Tanggal sampling / prediksi</text>
            </svg>
        </div>

        <div class="harvest-chart-legend">
            <span><i class="actual"></i> Hasil pengukuran</span>
            <span><i class="forecast"></i> Garis prediksi</span>
            <span><i class="target"></i> Target bobot {targetWeight} g</span>
        </div>
    </div>
    <div class="harvest-lower-grid">
        <div class="card harvest-price-card">
            <div class="harvest-card-head">
                <div>
                    <span class="harvest-label">HARGA &amp; WAKTU PANEN</span>
                    <h3>Harga terbaru dan perbandingan</h3>
                </div>
                <div class="harvest-price-head-right">
                    <span class="harvest-source-badge">{adaData ? 'Harga pasar nyata' : 'Harga terakhir'}</span>
                    <div class="harvest-price-actions">
                        {#if adaData && hasil?.harga_ringkasan}
                            {@const hr = hasil.harga_ringkasan}
                            {@const selisih = hasil.penjelasan?.harga.selisih_hari ?? 0}
                            <span
                                class="harvest-fresh {selisih > 0 ? 'stale' : hr.diperbarui_pada === null ? 'awal' : hr.segar ? 'ok' : 'stale'}"
                                title={selisih > 0
                                    ? `Harga pasar terakhir ${selisih} hari sebelum tanggal sandbox`
                                    : `Batas segar ${hr.batas_segar_hari} hari`}
                            >
                                {selisih > 0
                                    ? `Harga ${selisih} hari sebelum sandbox`
                                    : hr.diperbarui_pada === null
                                        ? 'Data awal'
                                        : hr.segar
                                            ? 'Data terbaru'
                                            : `Data ${hr.umur_hari} hari lalu`}
                            </span>
                        {/if}
                        <button
                            type="button"
                            class="harvest-refresh"
                            onclick={perbaruiHarga}
                            disabled={memperbarui}
                        >
                            {memperbarui ? 'Memperbarui…' : 'Perbarui harga'}
                        </button>
                    </div>
                </div>
            </div>

            <div class="harvest-price-latest">
                <div>
                    <strong>{formatRupiah(latestPrice)}<small>/kg</small></strong>
                    <span>
                        {latestPriceSource} · {latestPriceDate}
                        {#if adaData && hasil?.penjelasan}
                            <em class="harvest-price-tag">{hasil.penjelasan.harga.status === 'historis' ? 'harga nyata terakhir' : 'harga nyata'}</em>
                        {/if}
                    </span>
                </div>
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M4 19V5M4 19h16" />
                    <path d="m7.5 15 4-4 3 2.6L19 8" />
                </svg>
            </div>

            <div class="harvest-table-wrap">
                <table class="harvest-price-table">
                    <thead>
                        <tr>
                            <th>Pilihan</th>
                            <th>Bobot/hasil</th>
                            <th>Asumsi harga</th>
                            <th>Nilai kotor</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><b>Panen sekarang</b><small>{population.toLocaleString('id-ID')} ekor</small></td>
                            <td>{angka(currentStatus.currentKg, 2)} kg</td>
                            <td>Harga terbaru<br /><small>{formatRupiah(latestPrice)}/kg</small></td>
                            <td><b>{formatRupiah(currentStatus.currentKg * latestPrice)}</b></td>
                        </tr>
                        {#if adaData && hasil}
                            <tr class:not-comparable={hasil.sumber_harga_target === 'skenario_pola_musiman'}>
                                <td><b>Menunggu target</b><small>target {angka(currentStatus.targetKg, 2)} kg · {angka(hasil.hari_ke_target, 0)} hari lagi</small></td>
                                <td>{angka(currentStatus.targetKg, 2)} kg</td>
                                <td>
                                    {hasil.sumber_harga_target === 'skenario_pola_musiman' ? 'Skenario musiman' : 'Prakiraan'}
                                    <br /><small>{formatRupiah(hasil.harga_target_rp)}/kg</small>
                                </td>
                                <td>
                                    <b>{formatRupiah(hasil.nilai_target_kotor_rp)}</b>
                                    <small>bersih {formatRupiah(hasil.nilai_target_bersih_rp)}</small>
                                </td>
                            </tr>
                            <tr class="harvest-breakeven-row">
                                <td colspan="2">
                                    <b>Harga break-even</b>
                                    <small>batas agar menunggu tidak lebih buruk</small>
                                </td>
                                <td colspan="2">
                                    <b>{formatRupiah(hasil.harga_break_even_rp)}/kg</b>
                                    <small>margin {angka(hasil.margin_break_even_persen)}%</small>
                                </td>
                            </tr>
                            {#if hasil.penjelasan}
                                <tr class="harvest-calc-row">
                                    <td colspan="4">
                                        <b>Perhitungan</b>
                                        <small>
                                            ({formatRupiah(hasil.penjelasan.break_even.contoh.nilai_sekarang_rp)}
                                            + {formatRupiah(hasil.penjelasan.break_even.contoh.biaya_pakan_rp)} pakan)
                                            ÷ {angka(hasil.penjelasan.break_even.contoh.biomass_target_kg, 2)} kg
                                            = <b>{formatRupiah(hasil.penjelasan.break_even.contoh.hasil_rp)}/kg</b>
                                        </small>
                                    </td>
                                </tr>
                            {/if}
                        {:else}
                            <tr class="not-comparable">
                                <td><b>Menunggu target</b><small>target {currentStatus.targetKg} kg</small></td>
                                <td>{currentStatus.targetKg} kg</td>
                                <td>Prediksi harga<br /><small>belum tersedia</small></td>
                                <td><span class="harvest-unavailable">—</span><small>belum dapat dibandingkan</small></td>
                            </tr>
                        {/if}
                    </tbody>
                </table>
            </div>

            <div class="harvest-price-note">
                <b>{adaData ? 'Kenapa keputusannya begini' : 'Catatan forecast harga'}</b>
                {#if adaData && hasil}
                    <p>{hasil.penjelasan?.keputusan.ringkas ?? hasil.alasan} {hasil.penjelasan?.keputusan.arti_kepastian ?? ''}</p>
                    {#if hasil.penjelasan?.keputusan.catatan_fase}
                        <p class="harvest-phase-note">{hasil.penjelasan.keputusan.catatan_fase}</p>
                    {/if}
                    {#if (hasil.penjelasan?.harga.selisih_hari ?? 0) > 0}
                        <p class="harvest-gap-note">
                            Kalender sandbox sudah di {tanggalLengkap(hasil.tanggal_sampling)}, sedangkan harga pasar
                            nyata baru tercatat sampai {tanggalLengkap(hasil.penjelasan!.harga.tanggal)}
                            ({hasil.penjelasan!.harga.selisih_hari} hari sebelumnya). Harga itu tetap dipakai sebagai
                            acuan terakhir, tetapi nilai “panen sekarang” bersifat perkiraan.
                            Setiap kali tombol perbarui ditekan, data harga masuk dan selisih ini mengecil.
                        </p>
                    {/if}
                    {#if hasil.sumber_harga_target === 'skenario_pola_musiman'}
                        <p>Harga di tanggal target ({tanggalPendek(hasil.tanggal_target)}) belum ada. Angka "menunggu target" memakai pola musiman 2024–2026 — arahnya bisa dipakai, angkanya jangan dijadikan patokan pasti.</p>
                    {:else}
                        <p>Prakiraan harga memakai rata-rata bergerak 30 hari dengan rentang 90%. Selama harga diperkirakan masih di atas {formatRupiah(hasil.harga_break_even_rp)}/kg, menunggu tetap lebih untung.</p>
                    {/if}
                    {#each hasil.peringatan ?? [] as pesan}
                        <p class="harvest-warning">{pesan}</p>
                    {/each}
                {:else}
                    <p>Prediksi harga belum layak dibuat karena data historis masih kurang. Harga terakhir tetap ditampilkan pada tanggal {latestPriceDate}; skenario “menunggu target” belum dapat dibandingkan dengan prediksi harga.</p>
                {/if}
            </div>
            <p class="harvest-table-footnote">Nilai kotor = perkiraan bobot × asumsi harga, belum termasuk biaya panen dan transportasi.</p>
            {#if pesanHarga}
                <p class="harvest-refresh-note {gagalHarga ? 'gagal' : 'ok'}">{pesanHarga}</p>
            {/if}
        </div>


        <div class="card harvest-env-card">
            <div class="harvest-card-head">
                <div>
                    <span class="harvest-label">KONDISI LINGKUNGAN</span>
                    <h3>Siapkan panen dengan aman</h3>
                </div>
                <span class="harvest-source-badge">{adaData ? 'Sensor' : 'Mockup'}</span>
            </div>

            <div class="harvest-env-grid">
                {#each envItems as item}
                    <div class="harvest-env-item {item.tone}">
                        <span>{item.label}</span><strong>{item.value}</strong><small>{item.note}</small>
                    </div>
                {/each}
            </div>

            <div class="harvest-prep-head">
                <b>Persiapan panen</b>
                <span>{Object.values(prepDone).filter(Boolean).length}/{prepItems.length} selesai</span>
            </div>
            <div class="harvest-prep-list">
                {#each prepItems as item}
                    <label class="harvest-prep-item" class:done={prepDone[item.id]}>
                        <input type="checkbox" checked={prepDone[item.id] ?? false} onchange={() => togglePrep(item.id)} />
                        <span class="harvest-prep-check"></span>
                        <span>
                            <b>{item.label}</b>
                            <small>{item.note}</small>
                        </span>
                    </label>
                {/each}
            </div>
        </div>
    </div>
    {/if}
</section>


<style>
    .harvest-plan { min-width: 0; max-width: 100%; margin-top: 28px; }
    .harvest-plan-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 18px;
        margin-bottom: 12px;
    }
    .harvest-kicker {
        display: block;
        margin-bottom: 5px;
        color: #7b8aa6;
        font-size: 9px;
        font-weight: 900;
        letter-spacing: 0.1em;
    }
    .harvest-plan-head h2 {
        margin: 0;
        color: #14235c;
        font-size: 20px;
        font-weight: 900;
        letter-spacing: -0.03em;
    }
    .harvest-plan-head p {
        max-width: 760px;
        margin: 4px 0 0;
        color: #64748b;
        font-size: 11px;
        line-height: 1.55;
    }
    .harvest-mock-badge,
    .harvest-source-badge,
    .harvest-target-pill {
        display: inline-flex;
        align-items: center;
        flex: 0 0 auto;
        padding: 5px 8px;
        border: 1px solid #d7e2f2;
        border-radius: 999px;
        color: #52647e;
        background: #f8fbff;
        font-size: 8px;
        font-weight: 900;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        white-space: nowrap;
    }
    .harvest-mock-badge { color: #805000; border-color: #ecd797; background: #fffaf0; }
    .harvest-label {
        display: block;
        margin-bottom: 4px;
        color: #7b8aa6;
        font-size: 8px;
        font-weight: 900;
        letter-spacing: 0.09em;
    }
    .harvest-card-head {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-start;
        justify-content: space-between;
        gap: 10px 14px;
        margin-bottom: 12px;
    }
    .harvest-card-head > div:first-child { flex: 1 1 200px; min-width: 0; }
    .harvest-card-head h3 {
        margin: 0;
        color: #14235c;
        font-size: 15px;
        font-weight: 900;
        letter-spacing: -0.02em;
    }
    .harvest-card-head p {
        margin: 4px 0 0;
        color: #64748b;
        font-size: 10px;
        line-height: 1.45;
    }
    .harvest-status-card {
        position: relative;
        overflow: hidden;
        padding: 20px 22px;
        border-radius: 18px;
        background: #f8fbff;
    }
    .harvest-status-card::after {
        content: '';
        position: absolute;
        top: -70px;
        right: -40px;
        width: 250px;
        height: 250px;
        border-radius: 50%;
        background: rgba(255, 255, 255, 0.5);
        pointer-events: none;
    }
    .harvest-status-card.wait { border-color: #ecd797; background: #fffaf0; }
    .harvest-status-card.near { border-color: #d7e2f2; background: #f4f8ff; }
    .harvest-status-card.ready { border-color: #b9dcc9; background: #f1faf5; }
    .harvest-status-top {
        position: relative;
        z-index: 1;
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 14px;
    }
    .harvest-status-top h3 {
        margin: 0;
        color: #14235c;
        font-size: 28px;
        font-weight: 900;
        letter-spacing: -0.04em;
    }
    .harvest-status-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 9px;
        border-radius: 999px;
        font-size: 9px;
        font-weight: 900;
    }
    .harvest-status-pill i { width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
    .harvest-status-pill.wait { color: #9a6500; background: #fff0c8; }
    .harvest-status-pill.near { color: #263c92; background: #e8efff; }
    .harvest-status-pill.ready { color: #11633a; background: #dff4e8; }

    .harvest-status-range {
        position: relative;
        z-index: 1;
        display: grid;
        gap: 3px;
        margin-top: 18px;
        padding-top: 13px;
        border-top: 1px solid rgba(100, 116, 139, 0.16);
    }
    .harvest-status-range > span {
        color: #64748b;
        font-size: 9px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.05em;
    }
    .harvest-status-range strong {
        color: #14235c;
        font-size: 23px;
        font-weight: 900;
        letter-spacing: -0.03em;
        overflow-wrap: anywhere;
    }
    .harvest-status-range small { color: #64748b; font-size: 10px; }
    .harvest-reasons {
        position: relative;
        z-index: 1;
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 8px;
        margin-top: 14px;
    }
    .harvest-reason {
        display: flex;
        align-items: flex-start;
        gap: 8px;
        padding: 9px 10px;
        border: 1px solid rgba(100, 116, 139, 0.14);
        border-radius: 9px;
        color: #52647e;
        background: rgba(255, 255, 255, 0.55);
        font-size: 10px;
        line-height: 1.45;
    }
    .harvest-reason > span {
        display: grid;
        place-items: center;
        flex: 0 0 auto;
        width: 17px;
        height: 17px;
        border-radius: 50%;
        color: #ffffff;
        background: #263c92;
        font-size: 8px;
        font-weight: 900;
    }
    .harvest-reason p { margin: 0; }
    .harvest-status-tabs {
        position: relative;
        z-index: 1;
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 5px;
        margin-top: 16px;
    }
    .harvest-status-tabs > span { margin-right: 4px; color: #7b8aa6; font-size: 9px; font-weight: 800; }
    .harvest-status-tabs button {
        padding: 6px 9px;
        border: 1px solid #d7e2f2;
        border-radius: 7px;
        color: #64748b;
        background: rgba(255, 255, 255, 0.6);
        font-size: 9px;
        font-weight: 800;
    }
    .harvest-status-tabs button:hover { border-color: #9fb6e7; color: #263c92; }
    .harvest-status-tabs button.active { border-color: #263c92; color: #ffffff; background: #263c92; }

    .harvest-growth-card { margin-top: 14px; padding: 18px 20px 13px; min-width: 0; }
    .harvest-target-pill { color: #11633a; border-color: #b9dcc9; background: #eef8f2; }
    .harvest-chart-scroll { max-width: 100%; min-width: 0; overflow-x: auto; }
    .harvest-chart-scroll svg { display: block; width: 100%; min-width: 560px; height: auto; }
    .harvest-chart-grid { stroke: #e6edf7; stroke-width: 1; stroke-dasharray: 3 5; }
    .harvest-chart-y-label, .harvest-chart-x-label, .harvest-chart-target-label {
        fill: #7b8aa6;
        font-size: 9px;
        font-weight: 700;
    }
    .harvest-chart-target-label { fill: #a06b00; font-size: 8px; }
    .harvest-chart-axis-title { fill: #52647e; font-size: 9px; font-weight: 800; letter-spacing: 0.03em; }
    .harvest-chart-target { stroke: #d9a62e; stroke-width: 1.3; stroke-dasharray: 5 5; }
    .harvest-chart-actual { stroke: #263c92; stroke-width: 2.6; stroke-linecap: round; stroke-linejoin: round; }
    .harvest-chart-forecast { stroke: #8b5cf6; stroke-width: 2.2; stroke-dasharray: 7 5; stroke-linecap: round; }
    .harvest-chart-actual-point { fill: #ffffff; stroke: #263c92; stroke-width: 2.3; }
    .harvest-chart-forecast-point { fill: #ffffff; stroke: #8b5cf6; stroke-width: 2; }
    .harvest-chart-origin { fill: #d9a62e; stroke: #ffffff; stroke-width: 1.5; }
    .harvest-chart-legend { display: flex; align-items: center; flex-wrap: wrap; gap: 7px 15px; margin-top: 4px; color: #7b8aa6; font-size: 9px; }
    .harvest-chart-legend span { display: inline-flex; align-items: center; gap: 5px; }
    .harvest-chart-legend i { display: inline-block; width: 20px; height: 0; border-top: 2px solid #52647e; }
    .harvest-chart-legend i.actual { border-color: #263c92; }
    .harvest-chart-legend i.forecast { border-color: #8b5cf6; border-top-style: dashed; }
    .harvest-chart-legend i.target { border-color: #d9a62e; border-top-style: dashed; }

    .harvest-lower-grid {
        display: grid;
        grid-template-columns: minmax(0, 1.35fr) minmax(300px, 0.85fr);
        gap: 14px;
        margin-top: 14px;
        min-width: 0;
    }
    .harvest-lower-grid > * { min-width: 0; }
    .harvest-price-card, .harvest-env-card { min-width: 0; padding: 18px 20px; }
    .harvest-price-latest {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        justify-content: space-between;
        gap: 14px;
        padding: 11px 13px;
        border: 1px solid #dbe7f5;
        border-radius: 11px;
        background: #f8fbff;
    }
    .harvest-price-latest > div { min-width: 0; }
    .harvest-price-latest strong { color: #14235c; font-size: 21px; font-weight: 900; letter-spacing: -0.03em; }
    .harvest-price-latest strong small { margin-left: 3px; color: #64748b; font-size: 10px; font-weight: 700; letter-spacing: 0; }
    .harvest-price-latest span { display: block; margin-top: 2px; color: #64748b; font-size: 9px; }
    .harvest-price-latest svg { width: 22px; height: 22px; fill: none; stroke: #16a34a; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
    .harvest-table-wrap { min-width: 0; max-width: 100%; overflow-x: auto; margin-top: 13px; }
    .harvest-price-table { width: 100%; min-width: 480px; border-collapse: collapse; table-layout: fixed; font-size: 9px; }
    .harvest-price-table th {
        padding: 7px 8px;
        border-bottom: 1px solid #dbe7f5;
        color: #7b8aa6;
        font-size: 8px;
        font-weight: 900;
        letter-spacing: 0.03em;
        text-align: left;
        text-transform: uppercase;
        overflow-wrap: anywhere;
    }
    .harvest-price-table td { padding: 9px 8px; border-bottom: 1px solid #edf2f8; color: #52647e; vertical-align: top; overflow-wrap: anywhere; }
    .harvest-price-table tbody tr:last-child td { border-bottom: 0; }
    .harvest-price-table td b { color: #14235c; font-size: 10px; font-weight: 900; }    .harvest-price-table td small { display: block; margin-top: 2px; color: #7b8aa6; font-size: 8px; line-height: 1.35; }
    .harvest-price-table tbody tr.not-comparable td { color: #94a3b8; background: #f8fafc; }
    .harvest-price-table tbody tr.not-comparable td b { color: #64748b; }
    .harvest-unavailable { color: #9a6500; font-size: 13px; font-weight: 900; }
    .harvest-price-note {
        margin-top: 12px;
        padding: 9px 10px;
        border: 1px solid #f0dfb1;
        border-radius: 8px;
        color: #805000;
        background: #fffaf0;
        font-size: 9px;
        line-height: 1.45;
    }
    .harvest-price-note b { font-size: 9px; font-weight: 900; }    .harvest-price-note p { margin: 3px 0 0; }
    .harvest-table-footnote { margin: 8px 0 0; color: #94a3b8; font-size: 8px; line-height: 1.4; }

    .harvest-env-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 7px; }
    .harvest-env-item {
        display: grid;
        gap: 2px;
        padding: 9px 10px;
        border: 1px solid #dbe7f5;
        border-radius: 9px;
        background: #f8fbff;
    }
    .harvest-env-item span { color: #7b8aa6; font-size: 8px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.04em; }
    .harvest-env-item strong { color: #14235c; font-size: 13px; font-weight: 900; }
    .harvest-env-item small { color: #16a34a; font-size: 8px; font-weight: 800; }
    .harvest-env-item.warn { border-color: #f0dfb1; background: #fffaf0; }
    .harvest-env-item.warn small { color: #a06b00; }
    .harvest-prep-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin: 15px 0 7px; }
    .harvest-prep-head b { color: #14235c; font-size: 11px; font-weight: 900; }
    .harvest-prep-head span { color: #7b8aa6; font-size: 8px; font-weight: 800; }
    .harvest-prep-list { display: grid; gap: 5px; }
    .harvest-prep-item {
        display: flex;
        align-items: flex-start;
        gap: 7px;
        padding: 6px 7px;
        border-radius: 7px;
        color: #52647e;
        cursor: pointer;
    }
    .harvest-prep-item:hover { background: #f8fbff; }
    .harvest-prep-item input { position: absolute; opacity: 0; pointer-events: none; }
    .harvest-prep-check {
        flex: 0 0 auto;
        width: 14px;
        height: 14px;
        margin-top: 1px;
        border: 1.5px solid #b8c9e4;
        border-radius: 4px;
        background: #ffffff;
    }
    .harvest-prep-item.done .harvest-prep-check {
        border-color: #263c92;
        background: #263c92;
        box-shadow: inset 0 0 0 3px #ffffff;
    }
    .harvest-prep-item.done b { color: #7b8aa6; text-decoration: line-through; }
    .harvest-prep-item > span:last-child { display: grid; gap: 2px; }
    .harvest-prep-item b { color: #14235c; font-size: 9px; font-weight: 800; line-height: 1.35; }
    .harvest-prep-item small { color: #7b8aa6; font-size: 8px; line-height: 1.35; }
    .harvest-mock-badge.live { color: #0f6b46; border-color: #b6e3cd; background: #f1fbf6; }
    .harvest-mock-badge.blocked { color: #8a5200; border-color: #f0dfb1; background: #fffaf0; }
    .harvest-blocked {
        padding: 16px 18px;
        border: 1px solid #f0dfb1;
        border-radius: 12px;
        background: #fffaf0;
    }
    .harvest-blocked b { display: block; margin-bottom: 6px; color: #8a5200; font-size: 12px; font-weight: 900; }
    .harvest-blocked p { margin: 0 0 6px; color: #7a5a1e; font-size: 10px; line-height: 1.55; }
    .harvest-blocked p:last-child { margin-bottom: 0; }
    .harvest-explain {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
        gap: 10px;
        margin-bottom: 12px;
    }
    .harvest-explain-item {
        padding: 12px 14px;
        border: 1px solid #e3ecf7;
        border-radius: 12px;
        background: #fbfdff;
    }
    .harvest-explain-item p {
        margin: 0 0 6px;
        color: #52647e;
        font-size: 9.5px;
        line-height: 1.55;
    }
    .harvest-explain-item p:last-child { margin-bottom: 0; }
    .harvest-explain-item b { color: #14235c; font-weight: 800; }
    .harvest-explain-strong { color: #14235c !important; font-weight: 700; }
    .harvest-explain-note { color: #7b8aa6 !important; font-size: 9px !important; }
    .harvest-explain-warn { color: #8a5200 !important; }
    .harvest-formula {
        padding: 6px 8px;
        border-radius: 6px;
        background: #eef4fd;
        color: #263c92 !important;
        font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
        font-size: 9px !important;
    }
    .harvest-price-tag {
        display: inline-block;
        margin-left: 5px;
        padding: 1px 6px;
        border-radius: 999px;
        background: #eef4fd;
        color: #263c92;
        font-size: 7.5px;
        font-style: normal;
        font-weight: 800;
        letter-spacing: 0.03em;
        text-transform: uppercase;
    }
    .harvest-calc-row td { background: #fbfdff; }
    .harvest-calc-row small { line-height: 1.6; }
    .harvest-calc-row b { font-size: 9px; }
    .harvest-certainty {
        display: inline-flex;
        align-items: center;
        padding: 4px 9px;
        border-radius: 999px;
        color: #263c92;
        background: #eaf0ff;
        font-size: 8px;
        font-weight: 900;
        letter-spacing: 0.05em;
        text-transform: uppercase;
    }
    .harvest-breakeven-row td { background: #f6f9ff; }
    .harvest-breakeven-row td:last-child { text-align: right; }
    .harvest-price-table th:nth-child(1),
    .harvest-price-table td:nth-child(1) { width: 26%; }
    .harvest-price-table th:nth-child(2),
    .harvest-price-table td:nth-child(2) { width: 22%; }
    .harvest-price-table th:nth-child(3),
    .harvest-price-table td:nth-child(3) { width: 24%; }
    .harvest-price-table th:nth-child(4),
    .harvest-price-table td:nth-child(4) { width: 28%; }
    .harvest-warning { color: #9a5b00; }
    .harvest-phase-note { color: #263c92 !important; font-weight: 700; }
    .harvest-gap-note {
        color: #8a5200 !important;
        border-left: 3px solid #ecd797;
        padding-left: 8px;
    }
    .harvest-price-head-right {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: flex-end;
        gap: 6px;
        flex: 0 1 auto;
        min-width: 0;
    }
    .harvest-price-actions {
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .harvest-fresh {
        display: inline-flex;
        align-items: center;
        padding: 3px 8px;
        border-radius: 999px;
        font-size: 8px;
        font-weight: 800;
        letter-spacing: 0.03em;
        white-space: nowrap;
    }
    .harvest-fresh.ok { color: #0f6b46; background: #f1fbf6; border: 1px solid #b6e3cd; }
    .harvest-fresh.stale { color: #8a5200; background: #fffaf0; border: 1px solid #f0dfb1; }
    .harvest-fresh.awal { color: #52647e; background: #f8fbff; border: 1px solid #d7e2f2; }
    .harvest-refresh {
        padding: 5px 10px;
        border: 1px solid #c9d8ee;
        border-radius: 999px;
        color: #263c92;
        background: #ffffff;
        font-family: inherit;
        font-size: 8.5px;
        font-weight: 800;
        letter-spacing: 0.03em;
        cursor: pointer;
        transition: background 120ms ease, border-color 120ms ease;
    }
    .harvest-refresh:hover:not(:disabled) { background: #eef4fd; border-color: #9db8dd; }
    .harvest-refresh:disabled { color: #94a3b8; border-color: #e2e8f0; cursor: progress; }
    .harvest-refresh-note {
        margin-top: 8px;
        font-size: 8.5px;
        line-height: 1.5;
    }
    .harvest-refresh-note.ok { color: #0f6b46; }
    .harvest-refresh-note.gagal { color: #b42318; }
    @media (max-width: 1100px) {
        .harvest-lower-grid { grid-template-columns: minmax(0, 1fr); }
    }
    @media (max-width: 620px) {
        .harvest-reasons { grid-template-columns: minmax(0, 1fr); }
        .harvest-plan-head { flex-direction: column; gap: 7px; }
        .harvest-card-head { flex-wrap: wrap; }
        .harvest-status-card { padding: 16px; }
        .harvest-growth-card, .harvest-price-card, .harvest-env-card { padding: 15px 13px 12px; }
        .harvest-status-top h3 { font-size: 24px; }
        .harvest-status-range strong { font-size: 19px; }
        /* Tabel harga menyesuaikan lebar layar tanpa perlu digeser. */
        .harvest-price-table { min-width: 0; font-size: 8px; }
        .harvest-price-table th { padding: 5px 4px; font-size: 7px; letter-spacing: 0; }
        .harvest-price-table td { padding: 6px 4px; }
        .harvest-price-table td b { font-size: 8.5px; }
        .harvest-price-table td small { font-size: 7px; }
        .harvest-price-table th:nth-child(1), .harvest-price-table td:nth-child(1) { width: 24%; }
        .harvest-price-table th:nth-child(2), .harvest-price-table td:nth-child(2) { width: 20%; }
        .harvest-price-table th:nth-child(3), .harvest-price-table td:nth-child(3) { width: 26%; }
        .harvest-price-table th:nth-child(4), .harvest-price-table td:nth-child(4) { width: 30%; }
        .harvest-explain { grid-template-columns: minmax(0, 1fr); }
        .harvest-price-head-right { width: 100%; justify-content: flex-start; }
    }
</style>

