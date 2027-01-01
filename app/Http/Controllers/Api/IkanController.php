<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ikan;
use App\Models\IkanLogHarian;
use App\Models\JadwalPakan;
use App\Models\KeadaanZona;
use App\Models\Kolam;
use App\Models\ZonaKolam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class IkanController extends Controller
{
    private const TICK_PER_JAM = 6.0;

    private const BARIS_PER_POTONG = 500;

    /** Cukup untuk menggambar kolam; ringkasan tetap dari seluruh ikan. */
    private const IKAN_KANVAS = 60;

    private const KOLOM_LAYAR = ['id', 'kode', 'zona_id', 'bobot_g', 'panjang_cm', 'isi_lambung_persen', 'stres', 'status', 'tanggal_mati', 'penyebab_mati'];

    public function __construct(private LingkunganController $lingkungan) {}

    public static function faktorSuhu(float $t): float
    {
        if ($t >= 28 && $t <= 31) {
            return 1.0;
        }

        return $t < 28
            ? max(0.0, ($t - 20) / 8)
            : max(0.0, (36 - $t) / 5);
    }

    public static function faktorDo(float $do): float
    {
        if ($do >= 5) {
            return 1.0;
        }

        if ($do >= 3) {
            return 0.5 + 0.5 * ($do - 3) / 2;
        }

        return max(0.05, 0.5 * $do / 3);
    }

    private static function faktorPh(float $ph): float
    {
        if ($ph >= 6.5 && $ph <= 8.5) {
            return 1.0;
        }

        return $ph < 6.5
            ? max(0.0, ($ph - 5) / 1.5)
            : max(0.0, (10 - $ph) / 1.5);
    }

    private static function faktorAmonia(float $amonia): float
    {
        if ($amonia <= 0.5) {
            return 1.0;
        }

        if ($amonia <= 1.5) {
            return 1 - 0.3 * ($amonia - 0.5);
        }

        return max(0.05, 0.7 - 0.5 * ($amonia - 1.5));
    }

    /**
     * @return array<string, float|int>
     */
    private function konfigurasiIkan(): array
    {
        /** @var array<string, float|int>|null $config */
        $config = config('sandbox.ikan');

        if (! is_array($config)) {
            throw new RuntimeException('Konfigurasi sandbox.ikan belum tersedia.');
        }

        return $config;
    }

    private function acak(): float
    {
        return mt_rand() / (mt_getrandmax() + 1);
    }

    public function gerak(int $kolamId, string $waktu): void
    {
        $c = $this->konfigurasiIkan();

        $zona = ZonaKolam::query()
            ->where('kolam_id', $kolamId)
            ->get(['id', 'nama'])
            ->keyBy('nama');

        $atas = $zona->get('atas');
        $bawah = $zona->get('bawah');

        if (! $atas instanceof ZonaKolam || ! $bawah instanceof ZonaKolam) {
            throw new RuntimeException("Zona atas/bawah kolam {$kolamId} tidak lengkap.");
        }

        $keadaan = KeadaanZona::query()
            ->where('kolam_id', $kolamId)
            ->get([
                'zona_id',
                'suhu_asli',
                'ph_asli',
                'do_asli',
                'amonia_asli',
            ])
            ->keyBy('zona_id');

        $keadaanAtas = $keadaan->get($atas->id);
        $keadaanBawah = $keadaan->get($bawah->id);

        if (! $keadaanAtas instanceof KeadaanZona || ! $keadaanBawah instanceof KeadaanZona) {
            throw new RuntimeException("Keadaan zona kolam {$kolamId} tidak lengkap.");
        }

        $bonusDo = (float) $keadaanBawah->do_asli < (float) $c['ambang_do_bawah']
            ? (float) $c['bonus_naik_do_bawah_rendah']
            : 0.0;

        $penaltiSuhu = (float) $keadaanAtas->suhu_asli > (float) $c['ambang_suhu_atas']
            ? (float) $c['penalti_naik_suhu_atas']
            : 0.0;

        $waktuCarbon = Carbon::parse($waktu);

        $dekatPakan = JadwalPakan::query()
            ->where('kolam_id', $kolamId)
            ->where('aktif', true)
            ->get(['jam'])
            ->contains(function (JadwalPakan $jadwal) use ($waktuCarbon): bool {
                $jamPakan = $waktuCarbon->copy()
                    ->startOfDay()
                    ->setTimeFromTimeString($jadwal->jam);

                return abs($waktuCarbon->diffInMinutes($jamPakan)) <= 30;
            });

        $bonusPakan = $dekatPakan ? (float) $c['bonus_naik_dekat_pakan'] : 0.0;
        $bonusLapar = (float) $c['bonus_naik_lapar'];
        $peluangPindah = (float) $c['peluang_pindah_tick'];

        $tickMenit = max(0.0001, (float) config('sandbox.tick_menit'));
        $jamLambungKosong = max(0.0001, (float) $c['jam_lambung_kosong']);
        $lajuLambung = 100 / ($jamLambungKosong * 60 / $tickMenit);

        $daftarIkan = Ikan::query()
            ->where('kolam_id', $kolamId)
            ->where('status', 'hidup')
            ->toBase()
            ->get([
                'id',
                'zona_id',
                'preferensi_zona',
                'isi_lambung_persen',
            ]);

        if ($daftarIkan->isEmpty()) {
            return;
        }

        $pindahAtas = [];
        $pindahBawah = [];

        foreach ($daftarIkan as $ikan) {
            $zonaAwal = (int) $ikan->zona_id;
            $zonaId = $zonaAwal;

            // 1) pindah zona
            if ($this->acak() < $peluangPindah) {
                $peluangAtas = (float) $ikan->preferensi_zona
                    + $bonusPakan
                    + $bonusLapar * (1 - ((float) $ikan->isi_lambung_persen / 100))
                    + $bonusDo
                    - $penaltiSuhu;

                $peluangAtas = max(0.0, min(1.0, $peluangAtas));

                $zonaId = $this->acak() < $peluangAtas
                    ? (int) $atas->id
                    : (int) $bawah->id;
            }

            if ($zonaId !== $zonaAwal) {
                if ($zonaId === (int) $atas->id) {
                    $pindahAtas[] = (int) $ikan->id;
                } else {
                    $pindahBawah[] = (int) $ikan->id;
                }
            }
        }

        // Perbarui zona ikan yang benar-benar berpindah. Ini hanya menyentuh
        // sebagian ikan, bukan satu UPDATE untuk setiap ikan setiap tick.
        if ($pindahAtas !== []) {
            Ikan::query()->whereIn('id', $pindahAtas)->update(['zona_id' => (int) $atas->id]);
        }

        if ($pindahBawah !== []) {
            Ikan::query()->whereIn('id', $pindahBawah)->update(['zona_id' => (int) $bawah->id]);
        }

        // 2-3) update massal lambung, jumlah tick, dan akumulasi paparan.
        // Nilai zona dibaca setelah perpindahan di atas, sehingga ikan yang
        // pindah langsung memakai kondisi zona barunya.
        $suhuAtas = $this->nilaiSql((float) $keadaanAtas->suhu_asli);
        $phAtas = $this->nilaiSql((float) $keadaanAtas->ph_asli);
        $doAtas = $this->nilaiSql((float) $keadaanAtas->do_asli);
        $amoniaAtas = $this->nilaiSql((float) $keadaanAtas->amonia_asli);
        $suhuBawah = $this->nilaiSql((float) $keadaanBawah->suhu_asli);
        $phBawah = $this->nilaiSql((float) $keadaanBawah->ph_asli);
        $doBawah = $this->nilaiSql((float) $keadaanBawah->do_asli);
        $amoniaBawah = $this->nilaiSql((float) $keadaanBawah->amonia_asli);
        $laju = $this->nilaiSql($lajuLambung);
        $idAtas = (int) $atas->id;

        Ikan::query()
            ->where('kolam_id', $kolamId)
            ->where('status', 'hidup')
            ->update([
                'isi_lambung_persen' => DB::raw(
                    "CASE WHEN isi_lambung_persen > {$laju} THEN isi_lambung_persen - {$laju} ELSE 0 END",
                ),
                'hari_tick_atas' => DB::raw("hari_tick_atas + (zona_id = {$idAtas})"),
                'hari_tick_bawah' => DB::raw("hari_tick_bawah + (zona_id <> {$idAtas})"),
                'hari_sum_suhu' => DB::raw(
                    "hari_sum_suhu + CASE WHEN zona_id = {$idAtas} THEN {$suhuAtas} ELSE {$suhuBawah} END",
                ),
                'hari_sum_ph' => DB::raw(
                    "hari_sum_ph + CASE WHEN zona_id = {$idAtas} THEN {$phAtas} ELSE {$phBawah} END",
                ),
                'hari_sum_do' => DB::raw(
                    "hari_sum_do + CASE WHEN zona_id = {$idAtas} THEN {$doAtas} ELSE {$doBawah} END",
                ),
                'hari_sum_amonia' => DB::raw(
                    "hari_sum_amonia + CASE WHEN zona_id = {$idAtas} THEN {$amoniaAtas} ELSE {$amoniaBawah} END",
                ),
            ]);
    }

    private function nilaiSql(float|int $nilai): string
    {
        if (is_int($nilai)) {
            return (string) $nilai;
        }

        if (! is_finite($nilai)) {
            return '0';
        }

        return rtrim(rtrim(number_format($nilai, 8, '.', ''), '0'), '.') ?: '0';
    }

    // ------------------------------------------------------------------------------------

    /**
     * Dipanggil saat tanggal virtual berganti.
     * $tanggal = hari yang BARU SELESAI (Y-m-d).
     */
    public function prosesHarian(int $kolamId, string $tanggal): void
    {
        $c = $this->konfigurasiIkan();

        $kolam = Kolam::query()
            ->select(['id', 'koef_a'])
            ->find($kolamId);

        if (! $kolam instanceof Kolam) {
            throw new RuntimeException("Kolam {$kolamId} tidak ditemukan.");
        }

        $koefA = (float) $kolam->koef_a;

        if ($koefA <= 0) {
            throw new RuntimeException("Koefisien a kolam {$kolamId} tidak valid.");
        }

        $tanggalLog = Carbon::parse($tanggal)->startOfDay()->toDateTimeString();

        $kebutuhanPakan = (float) $c['kebutuhan_pakan_harian'];
        $sgrRef = (float) $c['sgr_ref'];
        $bobotRef = max(0.0001, (float) $c['bobot_ref_g']);
        $sgrEksponen = (float) $c['sgr_eksponen'];
        $pemulihanStres = (float) $c['pemulihan_stres_per_hari'];

        $daftarIkan = Ikan::query()
            ->where('kolam_id', $kolamId)
            ->where('status', 'hidup')
            ->where(function (Builder $query): void {
                $query->where('hari_tick_atas', '>', 0)
                    ->orWhere('hari_tick_bawah', '>', 0);
            })
            ->toBase()
            ->get([
                'id',
                'bobot_g',
                'panjang_cm',
                'faktor_genetik',
                'stres',
                'hari_tick_atas',
                'hari_tick_bawah',
                'hari_pakan_g',
                'hari_sum_suhu',
                'hari_sum_ph',
                'hari_sum_do',
                'hari_sum_amonia',
            ]);

        $logRows = [];
        $hasil = [];

        foreach ($daftarIkan as $ikan) {
            $totalTick = (int) $ikan->hari_tick_atas + (int) $ikan->hari_tick_bawah;

            if ($totalTick <= 0) {
                continue;
            }

            $suhuAv = (float) $ikan->hari_sum_suhu / $totalTick;
            $phAv = (float) $ikan->hari_sum_ph / $totalTick;
            $doAv = (float) $ikan->hari_sum_do / $totalTick;
            $amoniaAv = (float) $ikan->hari_sum_amonia / $totalTick;

            $bobot = (float) $ikan->bobot_g;
            $bobotAman = max(0.0001, $bobot);
            $pakan = (float) $ikan->hari_pakan_g;

            $fRansum = $kebutuhanPakan > 0
                ? min(1.0, $pakan / ($kebutuhanPakan * $bobotAman))
                : 0.0;

            $fSuhu = self::faktorSuhu($suhuAv);
            $fDo = self::faktorDo($doAv);
            $fPh = self::faktorPh($phAv);
            $fAmonia = self::faktorAmonia($amoniaAv);

            $sgrMaks = $sgrRef * pow($bobotAman / $bobotRef, -$sgrEksponen);

            $stresNaikAir = 0.0;

            if ($doAv < 3) {
                $stresNaikAir += 15;
            } elseif ($doAv < 4) {
                $stresNaikAir += 5;
            }

            if ($amoniaAv > 1.5) {
                $stresNaikAir += 15;
            } elseif ($amoniaAv > 1) {
                $stresNaikAir += 5;
            }

            if ($suhuAv < 22 || $suhuAv > 34) {
                $stresNaikAir += 15;
            }

            if ($phAv < 5 || $phAv > 9) {
                $stresNaikAir += 15;
            }

            $sgrEff = $sgrMaks
                * $fRansum
                * $fSuhu
                * $fDo
                * $fPh
                * $fAmonia
                * (float) $ikan->faktor_genetik;

            $stresNaik = $stresNaikAir + ($fRansum < 0.3 ? 8 : 0);

            $bobotBaru = $bobot * exp($sgrEff / 100);
            $panjangBaru = max(
                (float) $ikan->panjang_cm,
                pow($bobotBaru / $koefA, 1.0 / 3.0),
            );
            $stresBaru = min(
                100.0,
                max(0.0, (float) $ikan->stres + $stresNaik - $pemulihanStres),
            );

            $logRows[] = [
                'ikan_id' => $ikan->id,
                'tanggal_sandbox' => $tanggalLog,
                'bobot_g' => $bobotBaru,
                'panjang_cm' => $panjangBaru,
                'sgr_hari_persen' => $sgrEff,
                'jam_di_atas' => (int) $ikan->hari_tick_atas / self::TICK_PER_JAM,
                'jam_di_bawah' => (int) $ikan->hari_tick_bawah / self::TICK_PER_JAM,
                'suhu_terpapar' => $suhuAv,
                'ph_terpapar' => $phAv,
                'do_terpapar' => $doAv,
                'amonia_terpapar' => $amoniaAv,
                'pakan_dimakan_g' => $pakan,
                'faktor_ransum' => $fRansum,
                'stres' => $stresBaru,
            ];

            $hasil[$ikan->id] = [
                'bobot_g' => $bobotBaru,
                'panjang_cm' => $panjangBaru,
                'stres' => $stresBaru,
                'faktor_ransum' => $fRansum,
            ];
        }

        // 1) simpan log harian secara massal, lalu salin hasilnya ke ikan dengan
        //    satu UPDATE. Presisi kolom kedua tabel sama, jadi nilainya sama.
        foreach (array_chunk($logRows, self::BARIS_PER_POTONG) as $potongan) {
            IkanLogHarian::query()->upsert($potongan, ['ikan_id', 'tanggal_sandbox']);
        }

        if ($logRows !== []) {
            $dariLog = fn (string $kolom): QueryBuilder => DB::table('ikan_log_harians as l')
                ->select("l.{$kolom}")
                ->whereColumn('l.ikan_id', 'ikans.id')
                ->where('l.tanggal_sandbox', $tanggalLog);

            Ikan::query()
                ->where('kolam_id', $kolamId)
                ->where('status', 'hidup')
                ->whereExists($dariLog('id'))
                ->update([
                    'bobot_g' => $dariLog('bobot_g'),
                    'panjang_cm' => $dariLog('panjang_cm'),
                    'stres' => $dariLog('stres'),
                ]);
        }

        // 2) kematian
        $bobotMaks = (float) Ikan::query()
            ->where('kolam_id', $kolamId)
            ->where('status', 'hidup')
            ->max('bobot_g');

        $ambangKecil = (float) $c['rasio_ukuran_kanibal'] * $bobotMaks;
        $ambangStres = (float) $c['ambang_stres_mati'];
        $denomStres = max(0.0001, 100 - $ambangStres);

        $mati = [];

        foreach ($hasil as $ikanId => $row) {
            $kecil = $row['bobot_g'] < $ambangKecil;

            $peluangMati = (float) $c['peluang_mati_dasar'];

            if ($row['stres'] > $ambangStres) {
                $peluangMati += (($row['stres'] - $ambangStres) / $denomStres)
                    * (float) $c['peluang_mati_stres_maks'];
            }

            if ($row['faktor_ransum'] < 0.3 && $kecil) {
                $peluangMati += (float) $c['peluang_kanibal'];
            }

            if ($this->acak() >= $peluangMati) {
                continue;
            }

            $penyebab = 'penyakit_acak';

            if ($row['faktor_ransum'] < 0.3 && $kecil) {
                $penyebab = 'kanibalisme';
            } elseif ($row['stres'] > $ambangStres) {
                $penyebab = 'stres_kualitas_air';
            }

            $mati[$penyebab][] = $ikanId;
        }

        foreach ($mati as $penyebab => $ids) {
            foreach (array_chunk($ids, self::BARIS_PER_POTONG) as $potongan) {
                Ikan::query()->whereKey($potongan)->update([
                    'status' => 'mati',
                    'tanggal_mati' => $tanggalLog,
                    'penyebab_mati' => $penyebab,
                ]);
            }
        }

        // 3) bangkai menambah amonia
        $bobotMati = (float) Ikan::query()
            ->where('kolam_id', $kolamId)
            ->where('status', 'mati')
            ->where('tanggal_mati', $tanggalLog)
            ->sum('bobot_g');

        $amoniaDariBangkai = (float) config('sandbox.lingkungan.amonia_dari_bangkai', 0);

        $this->lingkungan->tambahAmonia(
            $kolamId,
            $amoniaDariBangkai * $bobotMati,
        );

        // 4) reset akumulator harian
        Ikan::query()
            ->where('kolam_id', $kolamId)
            ->update([
                'hari_tick_atas' => 0,
                'hari_tick_bawah' => 0,
                'hari_sum_suhu' => 0,
                'hari_sum_ph' => 0,
                'hari_sum_do' => 0,
                'hari_sum_amonia' => 0,
                'hari_pakan_g' => 0,
            ]);
    }

    public function show(int $kolamId): JsonResponse
    {
        $kolam = Kolam::query()
            ->select(['id', 'kode', 'nama', 'volume_air_m3', 'waktu_sandbox_sekarang'])
            ->find($kolamId);

        if (! $kolam instanceof Kolam) {
            return response()->json([
                'message' => 'Kolam tidak ditemukan.',
            ], 404);
        }

        $r = self::ringkas($kolamId);

        return response()->json([
            'kolam' => $kolam,
            'ringkasan' => [
                'jumlah_total' => $r['total'],
                'jumlah_hidup' => $r['hidup'],
                'jumlah_mati' => $r['mati'],
                'biomassa_hidup_g' => round($r['biomassa_g'], 3),
                'bobot_rata_hidup_g' => round($r['bobot_rata_g'] ?? 0, 3),
                'stres_rata_hidup' => round($r['stres_rata'] ?? 0, 2),
            ],
            'ikan' => Ikan::query()
                ->where('kolam_id', $kolamId)
                ->where('status', 'hidup')
                ->with('zona:id,nama')
                ->orderBy('id')
                ->limit(self::IKAN_KANVAS)
                ->get(self::KOLOM_LAYAR),
        ]);
    }

    /**
     * Daftar lengkap ikan, per halaman.
     */
    public function daftar(Request $request, int $kolamId): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', 'in:hidup,mati'],
            'per_halaman' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        if (! Kolam::query()->whereKey($kolamId)->exists()) {
            return response()->json(['message' => 'Kolam tidak ditemukan.'], 404);
        }

        return response()->json(Ikan::query()
            ->where('kolam_id', $kolamId)
            ->when($data['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->with('zona:id,nama')
            ->orderBy('id')
            ->paginate((int) ($data['per_halaman'] ?? 50), self::KOLOM_LAYAR, 'halaman'));
    }

    /**
     * Ringkasan seluruh populasi sebuah kolam dalam satu query.
     *
     * @return array{total: int, hidup: int, mati: int, biomassa_g: float, bobot_rata_g: float|null, panjang_rata_cm: float|null, stres_rata: float|null, bobot_kuadrat_rata: float|null}
     */
    public static function ringkas(int $kolamId): array
    {
        $hidup = fn (string $kolom): string => "CASE WHEN status = 'hidup' THEN {$kolom} END";
        $r = DB::table('ikans')
            ->where('kolam_id', $kolamId)
            ->selectRaw("COUNT(*) AS total, COUNT({$hidup('1')}) AS hidup, COUNT(CASE WHEN status = 'mati' THEN 1 END) AS mati, "
                ."SUM({$hidup('bobot_g')}) AS biomassa_g, AVG({$hidup('bobot_g * 1e0')}) AS bobot_rata_g, "
                ."AVG({$hidup('panjang_cm * 1e0')}) AS panjang_rata_cm, AVG({$hidup('stres * 1e0')}) AS stres_rata, "
                ."AVG({$hidup('bobot_g * 1e0 * bobot_g')}) AS bobot_kuadrat_rata")
            ->first();
        $angka = fn (mixed $nilai): ?float => $nilai === null ? null : (float) $nilai;

        return [
            'total' => (int) $r->total,
            'hidup' => (int) $r->hidup,
            'mati' => (int) $r->mati,
            'biomassa_g' => (float) $r->biomassa_g,
            'bobot_rata_g' => $angka($r->bobot_rata_g),
            'panjang_rata_cm' => $angka($r->panjang_rata_cm),
            'stres_rata' => $angka($r->stres_rata),
            'bobot_kuadrat_rata' => $angka($r->bobot_kuadrat_rata),
        ];
    }

    public function riwayat(int $kolamId): JsonResponse
    {
        if (! Kolam::query()->whereKey($kolamId)->exists()) {
            return response()->json(['message' => 'Kolam tidak ditemukan.'], 404);
        }

        $kematian = DB::table('ikans')
            ->where('kolam_id', $kolamId)
            ->where('status', 'mati')
            ->groupBy('tanggal_mati', 'penyebab_mati')
            ->orderByRaw('MIN(id)')
            ->selectRaw('tanggal_mati, penyebab_mati, COUNT(*) AS jumlah')
            ->get()
            ->map(fn (object $r): array => [
                'tanggal' => substr((string) $r->tanggal_mati, 0, 10),
                'penyebab' => $r->penyebab_mati ?? 'tidak diketahui',
                'jumlah' => (int) $r->jumlah,
            ]);
        $perHari = $kematian->groupBy('tanggal');

        $rows = DB::table('ikan_log_harians as l')
            ->join('ikans as i', 'i.id', '=', 'l.ikan_id')
            ->where('i.kolam_id', $kolamId)
            ->groupBy('l.tanggal_sandbox')
            ->orderBy('l.tanggal_sandbox')
            ->selectRaw('l.tanggal_sandbox AS tanggal, AVG(l.bobot_g * 1e0) AS bobot, SUM(l.bobot_g) AS biomassa, AVG(l.stres * 1e0) AS stres')
            ->get()
            ->map(function (object $r) use ($perHari): array {
                $tanggal = substr((string) $r->tanggal, 0, 10);
                $mati = $perHari->get($tanggal, collect());

                return [
                    'tanggal' => $tanggal,
                    'bobot_rata_g' => round((float) $r->bobot, 2),
                    'biomassa_g' => round((float) $r->biomassa, 2),
                    'stres_rata' => round((float) $r->stres, 2),
                    'jumlah_mati' => $mati->sum('jumlah'),
                    'penyebab_mati' => $mati->map(fn (array $m): array => [
                        'penyebab' => $m['penyebab'],
                        'jumlah' => $m['jumlah'],
                    ])->values(),
                ];
            });

        return response()->json([
            'riwayat' => $rows,
            'kematian' => $kematian
                ->groupBy('penyebab')
                ->map(fn ($baris, string $penyebab): array => [
                    'penyebab' => $penyebab,
                    'jumlah' => $baris->sum('jumlah'),
                ])
                ->values(),
        ]);
    }

    public function gerakIkan(Request $request, int $kolamId): JsonResponse
    {
        $data = $request->validate([
            'waktu' => ['required', 'date'],
        ]);

        if (! is_array(config('sandbox.ikan'))) {
            return response()->json([
                'message' => 'Konfigurasi sandbox.ikan belum tersedia.',
            ], 503);
        }

        if (! Kolam::query()->whereKey($kolamId)->exists()) {
            return response()->json([
                'message' => 'Kolam tidak ditemukan.',
            ], 404);
        }

        $this->gerak($kolamId, Carbon::parse($data['waktu'])->format('Y-m-d H:i:s'));

        return $this->show($kolamId);
    }

    public function prosesHarianIkan(Request $request, int $kolamId): JsonResponse
    {
        $data = $request->validate([
            'tanggal' => ['required', 'date_format:Y-m-d'],
        ]);

        if (! is_array(config('sandbox.ikan'))) {
            return response()->json([
                'message' => 'Konfigurasi sandbox.ikan belum tersedia.',
            ], 503);
        }

        if (! Kolam::query()->whereKey($kolamId)->exists()) {
            return response()->json([
                'message' => 'Kolam tidak ditemukan.',
            ], 404);
        }

        $this->prosesHarian($kolamId, $data['tanggal']);

        return $this->show($kolamId);
    }
}
