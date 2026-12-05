<?php

namespace App\Services;

use App\Support\ModelPanen;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Mencatat prakiraan harga harian dan menilainya setelah tanggal target lewat.
 *
 * Ini bagian yang menjawab pertanyaan "bagaimana kita tahu prakiraannya
 * berhasil?". Tanpa pencatatan, kita hanya punya skor backtest. Dengan
 * pencatatan, setiap ramalan yang benar-benar dibuat bisa dibandingkan dengan
 * harga yang kemudian terjadi.
 *
 * Hanya prakiraan bersumber `prakiraan` yang dicatat. Skenario musiman tidak
 * dicatat karena memang bukan ramalan.
 */
class PrakiraanHargaService
{
    public function __construct(
        private readonly ModelPanen $model,
        private readonly HargaPasarService $harga,
        private readonly int $horizonMaks = 45,
        private readonly int $minimumPenilaian = 20,
    ) {}

    /**
     * Mencatat prakiraan untuk seluruh horizon dari tanggal data terakhir.
     *
     * @return array{tanggal_acuan: string, dicatat: int, dilewati: int}
     */
    public function catatHarian(?string $tanggalAcuan = null): array
    {
        $acuan = $tanggalAcuan === null
            ? Carbon::parse($this->harga->tanggalTerakhir())
            : Carbon::parse($tanggalAcuan);

        $hargaHarian = $this->harga->nTerakhir();
        $tanggalDataTerakhir = $this->harga->tanggalTerakhir();
        $sekarang = Carbon::now();

        $siap = [];
        $dilewati = 0;

        for ($horizon = 1; $horizon <= $this->horizonMaks; $horizon++) {
            $prakiraan = $this->model->prakiraanHarga(
                $hargaHarian,
                $acuan,
                $horizon,
                $tanggalDataTerakhir,
            );

            if ($prakiraan['sumber'] !== 'prakiraan') {
                $dilewati++;

                continue;
            }

            $siap[] = [
                'tanggal_acuan' => $acuan->toDateString(),
                'horizon_hari' => $horizon,
                'tanggal_target' => $prakiraan['tanggal'],
                'harga_ramalan_rp' => $prakiraan['harga_rp'],
                'batas_bawah_rp' => $prakiraan['batas_bawah_rp'],
                'batas_atas_rp' => $prakiraan['batas_atas_rp'],
                'model' => 'rata-rata 30 hari',
                'created_at' => $sekarang,
                'updated_at' => $sekarang,
            ];
        }

        if ($siap !== []) {
            DB::table('prakiraan_harga_logs')->upsert(
                $siap,
                ['tanggal_acuan', 'horizon_hari', 'model'],
                ['tanggal_target', 'harga_ramalan_rp', 'batas_bawah_rp', 'batas_atas_rp', 'updated_at'],
            );
        }

        return [
            'tanggal_acuan' => $acuan->toDateString(),
            'dicatat' => count($siap),
            'dilewati' => $dilewati,
        ];
    }

    /**
     * Mengisi harga aktual pada prakiraan yang tanggal targetnya sudah lewat.
     *
     * @return array{dinilai: int, menunggu: int}
     */
    public function nilai(): array
    {
        $hariIni = Carbon::today()->toDateString();

        $tertunda = DB::table('prakiraan_harga_logs')
            ->whereNull('harga_aktual_rp')
            ->whereDate('tanggal_target', '<=', $hariIni)
            ->get(['id', 'tanggal_target', 'harga_ramalan_rp', 'batas_bawah_rp', 'batas_atas_rp']);

        $dinilai = 0;
        $sekarang = Carbon::now();

        foreach ($tertunda as $baris) {
            $aktual = DB::table('harga_pasars')
                ->whereDate('tanggal', $baris->tanggal_target)
                ->value('harga_rp');

            if ($aktual === null) {
                continue;
            }

            $aktual = (float) $aktual;
            $ramalan = (float) $baris->harga_ramalan_rp;
            $galat = $ramalan - $aktual;

            DB::table('prakiraan_harga_logs')->where('id', $baris->id)->update([
                'harga_aktual_rp' => $aktual,
                'galat_rp' => $galat,
                'ape_persen' => $aktual > 0 ? abs($galat) / $aktual * 100 : null,
                'dalam_rentang' => $baris->batas_bawah_rp !== null
                    && $baris->batas_atas_rp !== null
                    && $aktual >= (float) $baris->batas_bawah_rp
                    && $aktual <= (float) $baris->batas_atas_rp,
                'dinilai_pada' => $sekarang,
                'updated_at' => $sekarang,
            ]);

            $dinilai++;
        }

        $menunggu = DB::table('prakiraan_harga_logs')
            ->whereNull('harga_aktual_rp')
            ->count();

        return ['dinilai' => $dinilai, 'menunggu' => $menunggu];
    }

    /**
     * Ringkasan akurasi prakiraan yang sudah dinilai.
     *
     * @return array<string, mixed>
     */
    public function ringkasanAkurasi(): array
    {
        $dinilai = DB::table('prakiraan_harga_logs')
            ->whereNotNull('harga_aktual_rp')
            ->orderByDesc('tanggal_target')
            ->get(['horizon_hari', 'galat_rp', 'ape_persen', 'dalam_rentang']);

        $jumlah = $dinilai->count();

        if ($jumlah === 0) {
            return [
                'jumlah_dinilai' => 0,
                'layak_dilaporkan' => false,
                'minimum_penilaian' => $this->minimumPenilaian,
                'mape_persen' => null,
                'cakupan_rentang_persen' => null,
                'bias_rp' => null,
                'per_horizon' => [],
            ];
        }

        $mape = $dinilai->avg('ape_persen');
        $cakupan = $dinilai->whereNotNull('dalam_rentang')->avg(
            static fn (object $baris): float => $baris->dalam_rentang ? 1.0 : 0.0,
        );
        $bias = $dinilai->avg('galat_rp');

        $perHorizon = $dinilai
            ->groupBy('horizon_hari')
            ->map(static fn ($baris, $horizon): array => [
                'horizon_hari' => (int) $horizon,
                'jumlah' => $baris->count(),
                'mape_persen' => round((float) $baris->avg('ape_persen'), 2),
            ])
            ->sortKeys()
            ->values()
            ->all();

        return [
            'jumlah_dinilai' => $jumlah,
            'layak_dilaporkan' => $jumlah >= $this->minimumPenilaian,
            'minimum_penilaian' => $this->minimumPenilaian,
            'mape_persen' => $mape === null ? null : round((float) $mape, 2),
            'cakupan_rentang_persen' => $cakupan === null ? null : round((float) $cakupan * 100, 1),
            'bias_rp' => $bias === null ? null : round((float) $bias, 0),
            'per_horizon' => $perHorizon,
        ];
    }
}
