<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ikan;
use App\Models\Kolam;
use App\Models\SamplingPertumbuhan;
use App\Models\SiklusKolam;
use App\Services\PanenRecommendationService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class SamplingController extends Controller
{
    private const PESAN = [
        'tanggal.required' => 'Tanggal timbang wajib diisi.',
        'tanggal.date' => 'Tanggal timbang harus berupa tanggal, misalnya 2026-10-22.',
        'jumlah_sampel.required' => 'Jumlah ikan ditimbang wajib diisi, minimal 1 ekor.',
        'jumlah_sampel.integer' => 'Jumlah ikan ditimbang harus bilangan bulat, misalnya 25.',
        'jumlah_sampel.min' => 'Jumlah ikan ditimbang minimal 1 ekor.',
        'jumlah_mati.required' => 'Jumlah ikan mati wajib diisi, 0 bila tidak ada.',
        'jumlah_mati.integer' => 'Jumlah ikan mati harus bilangan bulat, 0 bila tidak ada.',
        'jumlah_mati.min' => 'Jumlah ikan mati minimal 0 ekor.',
        'bobot_total_sampel_g.required' => 'Bobot total sampel wajib diisi dalam gram.',
        'bobot_total_sampel_g.numeric' => 'Bobot total sampel harus berupa angka dalam gram.',
        'bobot_total_sampel_g.gt' => 'Bobot total sampel harus lebih dari 0 gram.',
        'panjang_rata_cm.required' => 'Panjang rata-rata wajib diisi dalam sentimeter.',
        'panjang_rata_cm.numeric' => 'Panjang rata-rata harus berupa angka dalam sentimeter.',
        'panjang_rata_cm.gt' => 'Panjang rata-rata harus lebih dari 0 cm.',
        'konfirmasi.boolean' => 'Konfirmasi harus bernilai true atau false.',
    ];

    public function __construct(private readonly PanenRecommendationService $panen) {}

    public function ambilSampel(Request $request, int $id): JsonResponse
    {
        $kolam = Kolam::query()->find($id);

        if (! $kolam instanceof Kolam) {
            return response()->json([
                'message' => 'Kolam tidak ditemukan.',
            ], 404);
        }

        $n = max(1, min(200, (int) $request->query('n', 30)));

        $ikan = Ikan::query()
            ->where('kolam_id', $id)
            ->where('status', 'hidup')
            ->inRandomOrder()
            ->limit($n)
            ->get(['kode', 'bobot_g', 'panjang_cm']);

        $jumlah = $ikan->count();
        $bobotTotal = (float) $ikan->sum('bobot_g');
        $panjangRata = $jumlah > 0
            ? (float) $ikan->avg('panjang_cm')
            : 0.0;

        return response()->json([
            'jumlah_sampel' => $jumlah,
            'bobot_total_sampel_g' => round($bobotTotal, 2),
            'panjang_rata_cm' => round($panjangRata, 2),
            'ikan' => $ikan->map(fn (Ikan $sampel): array => [
                'kode' => $sampel->kode,
                'bobot_g' => (float) $sampel->bobot_g,
                'panjang_cm' => (float) $sampel->panjang_cm,
            ])->values(),
        ]);
    }

    public function store(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'tanggal' => ['required', 'date'],
            'jumlah_sampel' => ['required', 'integer', 'min:1'],
            'jumlah_mati' => ['sometimes', 'integer', 'min:0'],
            'bobot_total_sampel_g' => ['required', 'numeric', 'gt:0'],
            'panjang_rata_cm' => ['required', 'numeric', 'gt:0'],
            'konfirmasi' => ['sometimes', 'boolean'],
        ], self::PESAN);

        $kolam = Kolam::query()->find($id);

        if (! $kolam instanceof Kolam) {
            return response()->json(['message' => 'Kolam tidak ditemukan.'], 404);
        }

        $siklus = $kolam->siklusBerjalan();
        $waktu = $kolam->waktuVirtual();
        $jarak = (int) config('sandbox.sampling.jarak_minimal_hari');
        $tanggal = Carbon::parse($data['tanggal'])->toDateString();
        $tanggalTebar = Carbon::parse($kolam->waktu_mulai_sandbox)->toDateString();
        $tanggalMinimalPertama = Carbon::parse($tanggalTebar)->addDays($jarak)->toDateString();
        $tanggalMaksimal = $waktu->toDateString();
        $terakhir = $this->samplingSiklus($kolam, $siklus)->first();
        $tanggalMinimal = $terakhir instanceof SamplingPertumbuhan
            ? Carbon::parse($terakhir->tanggal)->addDays($jarak)->toDateString()
            : $tanggalMinimalPertama;

        $galatTanggal = match (true) {
            $tanggal < $tanggalTebar => "Tanggal timbang tidak boleh sebelum tanggal tebar ({$tanggalTebar}).",
            $tanggal < $tanggalMinimalPertama => "Timbangan pertama minimal {$jarak} hari setelah tebar ({$tanggalMinimalPertama}).",
            $tanggal > $tanggalMaksimal => "Tanggal timbang tidak boleh melewati tanggal virtual kolam ({$tanggalMaksimal}).",
            $tanggal < $tanggalMinimal => "Timbangan berikutnya minimal {$jarak} hari setelah timbangan terakhir ({$tanggalMinimal}).",
            default => null,
        };

        if ($galatTanggal !== null) {
            return $this->galat('tanggal', $galatTanggal);
        }

        $tolak = $this->periksaIsian(
            (int) $data['jumlah_sampel'],
            (int) ($data['jumlah_mati'] ?? 0),
            (float) $data['bobot_total_sampel_g'],
            $this->ikanHidup($kolam, $siklus),
        ) ?? $this->mintaKonfirmasi(
            $terakhir,
            Carbon::parse($tanggal),
            (float) $data['bobot_total_sampel_g'] / (int) $data['jumlah_sampel'],
            $request->boolean('konfirmasi'),
        );

        if ($tolak !== null) {
            return $tolak;
        }

        try {
            SamplingPertumbuhan::query()->create([
                'kolam_id' => $kolam->id,
                'siklus_id' => $siklus?->id,
                'tanggal' => $tanggal,
                'jumlah_sampel' => (int) $data['jumlah_sampel'],
                'jumlah_mati' => (int) ($data['jumlah_mati'] ?? 0),
                'bobot_total_sampel_g' => (float) $data['bobot_total_sampel_g'],
                'panjang_rata_cm' => (float) $data['panjang_rata_cm'],
            ]);
        } catch (UniqueConstraintViolationException) {
            return $this->galat('tanggal', "Timbangan tanggal {$tanggal} sudah tercatat pada siklus ini.");
        }

        return response()->json([
            'tanggal' => $tanggal,
            'rekomendasi' => $this->panen->simpan($kolam, $waktu),
        ]);
    }

    private function galat(string $kolom, string $pesan): JsonResponse
    {
        return response()->json(['message' => $pesan, 'errors' => [$kolom => [$pesan]]], 422);
    }

    /**
     * Sampling siklus berjalan, terbaru lebih dulu.
     *
     * @return Builder<SamplingPertumbuhan>
     */
    private function samplingSiklus(Kolam $kolam, ?SiklusKolam $siklus): Builder
    {
        return SamplingPertumbuhan::query()
            ->where('kolam_id', $kolam->id)
            ->where('siklus_id', $siklus?->id)
            ->orderByDesc('tanggal')
            ->orderByDesc('id');
    }

    /**
     * Ikan hidup sebelum kematian yang sedang dicatat. Kolam tanpa catatan ikan
     * per ekor memakai jumlah tebar dikurangi kematian pada timbangan lain.
     */
    private function ikanHidup(Kolam $kolam, ?SiklusKolam $siklus, ?int $kecualiSamplingId = null): int
    {
        $ikan = Ikan::query()->where('kolam_id', $kolam->id);

        if ((clone $ikan)->exists()) {
            return $ikan->where('status', 'hidup')->count();
        }

        return max(0, (int) ($siklus->jumlah_tebar ?? $kolam->jumlah_ikan_awal)
            - (int) $this->samplingSiklus($kolam, $siklus)->whereKeyNot($kecualiSamplingId)->sum('jumlah_mati'));
    }

    private function periksaIsian(int $sampel, int $mati, float $bobotTotal, int $hidup): ?JsonResponse
    {
        $min = (float) config('sandbox.sampling.bobot_min_g');
        $maks = (float) config('sandbox.sampling.bobot_maks_g');
        $rata = $bobotTotal / $sampel;

        return match (true) {
            $sampel > $hidup => $this->galat('jumlah_sampel', "Jumlah ikan ditimbang paling banyak {$hidup} ekor, sesuai ikan hidup."),
            $mati > $hidup => $this->galat('jumlah_mati', "Jumlah ikan mati paling banyak {$hidup} ekor, sesuai ikan hidup."),
            $rata < $min || $rata > $maks => $this->galat('bobot_total_sampel_g', sprintf(
                'Bobot rata-rata %s g per ekor tidak wajar. Isi antara %s g dan %s g per ekor.',
                $this->angka($rata), $this->angka($min), $this->angka($maks),
            )),
            default => null,
        };
    }

    /**
     * Bobot yang turun, atau naik lebih cepat dari laju tumbuh yang mungkin,
     * tidak ditolak dan tidak diterima diam-diam: pengguna diminta memastikan.
     */
    private function mintaKonfirmasi(?SamplingPertumbuhan $sebelumnya, CarbonInterface $tanggal, float $rata, bool $sudah): ?JsonResponse
    {
        if ($sebelumnya === null || $sudah) {
            return null;
        }

        $lama = (float) $sebelumnya->bobot_rata_g;
        $hari = max(1, (int) Carbon::parse($sebelumnya->tanggal)->startOfDay()->diffInDays($tanggal->copy()->startOfDay()));
        $ikan = config('sandbox.ikan');
        $laju = (float) $ikan['sgr_ref'] / 100
            * ($lama / (float) $ikan['bobot_ref_g']) ** -(float) $ikan['sgr_eksponen']
            * (float) config('sandbox.sampling.toleransi_laju_naik');
        $maks = $lama * exp($laju * $hari);

        if ($rata >= $lama && $rata <= $maks) {
            return null;
        }

        return response()->json([
            'perlu_konfirmasi' => true,
            'message' => sprintf(
                'Bobot rata-rata %s g %s dari timbangan sebelumnya (%s g, %d hari sebelumnya). '
                .'Biasanya antara %s g dan %s g. Periksa lagi, lalu simpan bila sudah benar.',
                $this->angka($rata), $rata < $lama ? 'turun' : 'naik terlalu cepat',
                $this->angka($lama), $hari, $this->angka($lama), $this->angka($maks),
            ),
            'bobot_rata_g' => round($rata, 2),
            'bobot_sebelumnya_g' => round($lama, 2),
            'bobot_wajar_maks_g' => round($maks, 1),
        ], 409);
    }

    private function angka(float $nilai): string
    {
        $teks = number_format($nilai, 1, ',', '.');

        return str_ends_with($teks, ',0') ? substr($teks, 0, -2) : $teks;
    }

    public function index(int $id): JsonResponse
    {
        $kolam = Kolam::query()->find($id);

        if (! $kolam instanceof Kolam) {
            return response()->json([
                'message' => 'Kolam tidak ditemukan',
            ], 404);
        }

        return response()->json($this->samplingSiklus($kolam, $kolam->siklusBerjalan())->get());
    }

    public function show(int $id, int $samplingId): JsonResponse
    {
        $sampling = SamplingPertumbuhan::query()
            ->where('id', $samplingId)
            ->where('kolam_id', $id)
            ->first();

        if (! $sampling instanceof SamplingPertumbuhan) {
            return response()->json([
                'message' => 'Data sampling tidak ditemukan',
            ], 404);
        }

        return response()->json($sampling);
    }

    public function update(Request $request, int $id, int $samplingId): JsonResponse
    {
        [$kolam, $siklus, $sampling, $galat] = $this->cariUntukDiubah($id, $samplingId);

        if ($galat !== null) {
            return $galat;
        }

        $data = $request->validate([
            'jumlah_sampel' => ['sometimes', 'required', 'integer', 'min:1'],
            'jumlah_mati' => ['sometimes', 'required', 'integer', 'min:0'],
            'bobot_total_sampel_g' => ['sometimes', 'required', 'numeric', 'gt:0'],
            'panjang_rata_cm' => ['sometimes', 'required', 'numeric', 'gt:0'],
            'konfirmasi' => ['sometimes', 'boolean'],
        ], self::PESAN);
        unset($data['konfirmasi']);

        if ($data === []) {
            return response()->json(['message' => 'Tidak ada data yang diubah'], 422);
        }

        $sampel = (int) ($data['jumlah_sampel'] ?? $sampling->jumlah_sampel);
        $bobotTotal = (float) ($data['bobot_total_sampel_g'] ?? $sampling->bobot_total_sampel_g);
        $bobotBerubah = abs($bobotTotal / $sampel - (float) $sampling->bobot_rata_g) > 0.001;

        $tolak = $this->periksaIsian(
            $sampel,
            (int) ($data['jumlah_mati'] ?? $sampling->jumlah_mati),
            $bobotTotal,
            $this->ikanHidup($kolam, $siklus, $sampling->id),
        );

        // Mengubah panjang atau kematian saja tidak perlu konfirmasi bobot.
        if ($tolak === null && $bobotBerubah) {
            $tolak = $this->mintaKonfirmasi(
                $this->samplingSiklus($kolam, $siklus)
                    ->whereDate('tanggal', '<', $sampling->tanggal->toDateString())
                    ->first(),
                $sampling->tanggal,
                $bobotTotal / $sampel,
                $request->boolean('konfirmasi'),
            );
        }

        if ($tolak !== null) {
            return $tolak;
        }

        $sampling->update($data);

        return response()->json([
            'message' => 'Data sampling berhasil diperbarui',
            'rekomendasi' => $this->panen->simpan($kolam),
        ]);
    }

    public function destroy(int $id, int $samplingId): JsonResponse
    {
        [$kolam, , $sampling, $galat] = $this->cariUntukDiubah($id, $samplingId);

        if ($galat !== null) {
            return $galat;
        }

        $sampling->delete();

        return response()->json([
            'message' => 'Data sampling berhasil dihapus',
            'rekomendasi' => $this->panen->simpan($kolam),
            'catatan' => 'Rekomendasi panen yang sudah tersimpan tetap menjadi riwayat evaluasi sebelumnya.',
        ]);
    }

    /**
     * Timbangan siklus berjalan. Riwayat siklus yang sudah selesai hanya bisa
     * dibaca, karena jumlah ikan hidupnya tidak lagi tercatat.
     *
     * @return array{0: Kolam|null, 1: SiklusKolam|null, 2: SamplingPertumbuhan|null, 3: JsonResponse|null}
     */
    private function cariUntukDiubah(int $id, int $samplingId): array
    {
        $kolam = Kolam::query()->find($id);
        $sampling = SamplingPertumbuhan::query()->where('id', $samplingId)->where('kolam_id', $id)->first();

        if (! $kolam instanceof Kolam || ! $sampling instanceof SamplingPertumbuhan) {
            return [null, null, null, response()->json(['message' => 'Data sampling tidak ditemukan'], 404)];
        }

        $siklus = $kolam->siklusBerjalan();

        if ($sampling->siklus_id !== $siklus?->id) {
            return [null, null, null, response()->json([
                'message' => 'Timbangan dari siklus yang sudah selesai tidak bisa diubah.',
            ], 422)];
        }

        return [$kolam, $siklus, $sampling, null];
    }
}
