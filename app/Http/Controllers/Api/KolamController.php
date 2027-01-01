<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use App\Models\Ikan;
use App\Models\IkanLogHarian;
use App\Models\JenisPakan;
use App\Models\JenisPerangkat;
use App\Models\KeadaanZona;
use App\Models\Kolam;
use App\Models\PembacaanSensor;
use App\Models\ProfilLingkungan;
use App\Models\SiklusKolam;
use App\Models\ZonaKolam;
use App\Services\AmbangAirService;
use App\Services\KolamCycleService;
use App\Services\StatusPanenService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class KolamController extends Controller
{
    private const PESAN = [
        'required' => ':attribute wajib diisi.',
        'numeric' => ':attribute harus berupa angka.',
        'integer' => ':attribute harus bilangan bulat.',
        'gt' => ':attribute harus lebih dari :value.',
        'min' => ['numeric' => ':attribute paling sedikit :min.', 'array' => ':attribute paling sedikit :min.'],
        'max' => [
            'numeric' => ':attribute paling banyak :max.',
            'string' => ':attribute paling panjang :max huruf.',
            'array' => ':attribute paling banyak :max.',
            'file' => ':attribute paling besar :max KB.',
        ],
        'unique' => ':attribute sudah dipakai kolam lain.',
        'date' => ':attribute harus berupa tanggal, misalnya 2026-10-22.',
        'string' => ':attribute harus berupa teks.',
        'array' => ':attribute harus berupa daftar.',
        'image' => ':attribute harus berupa gambar JPG, PNG, atau WebP.',
        'mimes' => ':attribute harus berupa gambar JPG, PNG, atau WebP.',
        'uploaded' => ':attribute gagal diunggah. Coba berkas yang lebih kecil.',
    ];

    private const LABEL = [
        'kode' => 'Kode kolam',
        'nama' => 'Nama kolam',
        'panjang_m' => 'Panjang kolam',
        'lebar_m' => 'Lebar kolam',
        'tinggi_air_m' => 'Tinggi air',
        'jumlah_ikan_awal' => 'Jumlah ikan',
        'bobot_awal_rata_g' => 'Bobot bibit rata-rata',
        'bobot_awal_sd_g' => 'Sebaran bobot bibit',
        'panjang_awal_rata_cm' => 'Panjang bibit rata-rata',
        'kecepatan_waktu' => 'Kecepatan waktu',
        'waktu_mulai' => 'Waktu mulai',
        'dosis_harian_persen' => 'Dosis pakan harian',
        'bobot_target_panen_g' => 'Target bobot panen',
        'target_biomassa_kg' => 'Target biomassa',
        'siklus' => 'Rencana siklus',
        'siklus.*.jumlah_tebar' => 'Jumlah ikan siklus',
        'siklus.*.target_bobot_g' => 'Target bobot siklus',
        'siklus.*.target_biomassa_kg' => 'Target biomassa siklus',
        'foto' => 'Foto kolam',
    ];

    public function __construct(private readonly StatusPanenService $status) {}

    private function gauss(): float
    {
        $random_1 = (mt_rand() + 1) / (mt_getrandmax() + 1);
        $random_2 = mt_rand() / mt_getrandmax();

        return sqrt(-2 * log($random_1)) * cos(2 * M_PI * $random_2);
    }

    private function acak(): float
    {
        return mt_rand() / (mt_getrandmax() + 1);
    }

    public function index(): JsonResponse
    {
        $kolam = Kolam::query()->withCount(['ikans as jumlah_ikan_hidup' => fn (Builder $query) => $query->where('status', 'hidup'), 'zonas as jumlah_zona'])->withExists('ikans as punya_ikan')->orderByDesc('id')->get();
        $status = $this->status->evaluasiBanyak($kolam);

        return response()->json($kolam->map(fn (Kolam $item): array => $item->toArray() + [
            'hasil_unggahan' => ! $item->getAttribute('punya_ikan'),
            'status_panen' => $status[$item->id],
        ]));
    }

    /**
     * Data Beranda untuk semua kolam. Jumlah query tetap, berapa pun kolamnya.
     */
    public function ringkasan(): JsonResponse
    {
        $kolam = Kolam::query()->orderByDesc('id')->get();
        $status = $this->status->evaluasiBanyak($kolam);
        $alert = Alert::query()->where('status', 'baru');
        $jumlahAlert = (clone $alert)->groupBy('kolam_id')->selectRaw('kolam_id, COUNT(*) AS n')->pluck('n', 'kolam_id');

        return response()->json([
            'kolam' => $kolam->map(fn (Kolam $item): array => $item->only(['id', 'kode', 'nama', 'foto_url']) + [
                'alert_baru' => (int) ($jumlahAlert[$item->id] ?? 0),
                'status_panen' => $status[$item->id],
            ]),
            'alert_terbaru' => $alert
                ->with(['zona:id,nama', 'kolam:id,kode,nama'])
                ->orderByDesc('waktu')
                ->orderByDesc('id')
                ->limit(5)
                ->get()
                ->map(fn (Alert $a): array => [
                    'id' => $a->id,
                    'kolam_id' => $a->kolam_id,
                    'kolam' => $a->kolam?->nama,
                    'parameter' => AmbangAirService::NAMA[$a->parameter] ?? $a->parameter,
                    'zona' => $a->zona?->nama,
                    'nilai' => (float) $a->nilai,
                    'tingkat' => $a->tingkat,
                    'waktu' => $a->waktu->toDateTimeString(),
                ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kode' => 'required|string|max:20|unique:kolams,kode',
            'nama' => 'required|string|max:100',
            'panjang_m' => 'required|numeric|gt:0',
            'lebar_m' => 'required|numeric|gt:0',
            'tinggi_air_m' => 'required|numeric|gt:0',
            'jumlah_ikan_awal' => 'required|integer|min:1|max:20000',
            'bobot_awal_rata_g' => 'required|numeric|gt:0',
            'bobot_awal_sd_g' => 'required|numeric|min:0',
            'panjang_awal_rata_cm' => 'required|numeric|gt:0',
            'kecepatan_waktu' => 'nullable|numeric|gt:0',
            'waktu_mulai' => 'nullable|date',
            'dosis_harian_persen' => 'nullable|numeric|gt:0',
            'bobot_target_panen_g' => 'nullable|numeric|gt:0',
            'target_biomassa_kg' => 'nullable|numeric|gt:0|max:99999',
            'siklus' => 'nullable|array|min:1|max:200',
            'siklus.*.jumlah_tebar' => 'required|integer|min:1|max:20000',
            'siklus.*.target_bobot_g' => 'required|numeric|gt:0',
            'siklus.*.target_biomassa_kg' => 'nullable|numeric|gt:0|max:99999',
        ], self::PESAN, self::LABEL);

        $mulai = isset($data['waktu_mulai']) ? Carbon::parse($data['waktu_mulai']) : Carbon::today()->setTime(6, 0);

        $koefisien_a = $data['bobot_awal_rata_g'] / ($data['panjang_awal_rata_cm'] ** 3);

        $kolam = DB::transaction(function () use ($data, $mulai, $koefisien_a): Kolam {
            // 1. kolam e
            $kolam = Kolam::create([
                'kode' => $data['kode'],
                'nama' => $data['nama'],
                'jenis' => 'terpal',
                'panjang_m' => $data['panjang_m'],
                'lebar_m' => $data['lebar_m'],
                'tinggi_air_m' => $data['tinggi_air_m'],
                'jumlah_ikan_awal' => $data['jumlah_ikan_awal'],
                'bobot_awal_rata_g' => $data['bobot_awal_rata_g'],
                'bobot_awal_sd_g' => $data['bobot_awal_sd_g'],
                'panjang_awal_rata_cm' => $data['panjang_awal_rata_cm'],
                'koef_a' => round($koefisien_a, 8),
                'dosis_harian_persen' => $data['dosis_harian_persen'] ?? 5.0,
                'bobot_target_panen_g' => $data['bobot_target_panen_g'] ?? app(AmbangAirService::class)->targetBawaan(),
                'waktu_mulai_sandbox' => $mulai,
                'waktu_sandbox_sekarang' => $mulai,
                'waktu_sandbox_sinkron' => Carbon::now(),
                'kecepatan_waktu' => $data['kecepatan_waktu'] ?? 60,
            ]);

            $zona = $this->pasangPerlengkapan($kolam, $mulai);

            // 6. Populasi ikan - bulk insert per 500 baris

            $total = (int) $data['jumlah_ikan_awal'];
            $bobotAwal = (float) $data['bobot_awal_rata_g'];
            $baris = [];

            for ($i = 1; $i <= $total; $i++) {
                // Saat tebar pertama semua ikan seragam. Variasi ukuran
                // muncul setelah pertumbuhan harian berjalan.
                $bobot = $bobotAwal;

                $panjang = pow($bobot / $koefisien_a, 1 / 3);
                $genetik = max(0.7, min(1.3, 1 + 0.1 * $this->gauss()));
                $preferensi = 0.5 + ($this->acak() - 0.5) * 0.4;
                $zon = mt_rand(0, 1) === 1 ? $zona['atas'] : $zona['bawah'];

                $baris[] = [
                    'kolam_id' => $kolam->id,
                    'kode' => sprintf('%s-F%04d', $data['kode'], $i),
                    'faktor_genetik' => round($genetik, 3),
                    'preferensi_zona' => round($preferensi, 3),
                    'bobot_awal_g' => round($bobot, 3),
                    'panjang_awal_cm' => round($panjang, 3),
                    'bobot_g' => round($bobot, 3),
                    'panjang_cm' => round($panjang, 3),
                    'zona_id' => $zon->id,
                ];

                if (count($baris) === 500 || $i === $total) {
                    Ikan::insert($baris);
                    $baris = [];
                }
            }

            // 7. Nilai turunan

            $kolam->refresh(); // krn vol air m3 adl generated column

            $kolam->update([
                'biomassa_awal_g' => $kolam->ikans()->sum('bobot_awal_g'),
                'padat_tebar_per_m3' => round($kolam->jumlah_ikan_awal / $kolam->volume_air_m3, 2),
            ]);

            return $kolam;
        });

        $siklus = $data['siklus'] ?? [[
            'jumlah_tebar' => (int) $data['jumlah_ikan_awal'],
            'target_bobot_g' => (float) $kolam->bobot_target_panen_g,
            'target_biomassa_kg' => $data['target_biomassa_kg'] ?? null,
        ]];
        // Siklus pertama selalu memakai populasi awal yang benar-benar ditebar.
        $siklus[0]['jumlah_tebar'] = (int) $data['jumlah_ikan_awal'];
        app(KolamCycleService::class)->createConfigured($kolam, $siklus);
        $kolam->refresh();

        return response()->json($kolam->only([
            'id',
            'kode',
            'jumlah_ikan_awal',
            'volume_air_m3',
            'biomassa_awal_g',
            'padat_tebar_per_m3',
        ]), 201);
    }

    public function show(int $id): JsonResponse
    {
        $kolam = Kolam::query()
            ->withCount(['ikans as jumlah_ikan_hidup' => fn (Builder $query) => $query->where('status', 'hidup')])
            ->find($id);

        if (! $kolam) {
            return response()->json(['message' => 'Kolam tidak ditemukan'], 404);
        }

        $zona = $kolam->zonas()->orderBy('id')->get();

        $perangkat = $kolam->perangkats()->join('jenis_perangkats', 'jenis_perangkats.id', '=', 'perangkats.jenis_perangkat_id')->select(['perangkats.*', 'jenis_perangkats.nama as jenis_perangkat', 'jenis_perangkats.kode as kode_jenis'])->orderBy('perangkats.id')->get();

        $jadwalPakan = $kolam->jadwalPakans()->leftJoin('jenis_pakans', 'jenis_pakans.id', '=', 'jadwal_pakans.jenis_pakan_id')->select(['jadwal_pakans.*', 'jenis_pakans.merek as nama_pakan'])->orderBy('jadwal_pakans.jam')->get();

        return response()->json([
            'kolam' => $kolam->toArray() + ['hasil_unggahan' => $kolam->hasilUnggahan()],
            'zona' => $zona,
            'perangkat' => $perangkat,
            'jadwal_pakan' => $jadwalPakan,
            'status_panen' => $this->status->evaluasi($kolam),
        ]);
    }

    /**
     * Zona, perangkat, keadaan awal air, dan jadwal pakan sebuah kolam baru.
     *
     * @return EloquentCollection<string, ZonaKolam>
     */
    public function pasangPerlengkapan(Kolam $kolam, Carbon $mulai): EloquentCollection
    {
        // Zona, atas 10 cm bawah 40 cm

        $zona = $kolam->zonas()->createMany([
            [
                'nama' => 'atas',
                'kedalaman_cm' => 10,
                'porsi_volume' => 0.40,
            ],
            [
                'nama' => 'bawah',
                'kedalaman_cm' => 40,
                'porsi_volume' => 0.60,
            ],
        ])->keyBy('nama');

        // 3. perangkat: jenis zona dipasang 2x , jenis kolam 1x

        foreach (JenisPerangkat::query()->orderBy('id')->get() as $jenis) {
            if ($jenis->tingkat === 'zona') {
                foreach ($zona as $nama => $zon) {
                    $kolam->perangkats()->create([
                        'kode' => strtoupper("{$kolam->kode}-{$nama}-{$jenis->kode}"),
                        'zona_id' => $zon->id,
                        'jenis_perangkat_id' => $jenis->id,
                        'interval_menit' => $jenis->interval_default_menit,
                        'tanggal_kalibrasi' => $mulai->toDateString(),
                    ]);
                }

                continue;
            }

            $kolam->perangkats()->create([
                'kode' => strtoupper("{$kolam->kode}-{$jenis->kode}"),
                'zona_id' => null,
                'jenis_perangkat_id' => $jenis->id,
                'interval_menit' => $jenis->interval_default_menit,
                'tanggal_kalibrasi' => $mulai->toDateString(),
            ]);
        }

        // 4. profil lingkungan dan keadaan awal per zona; parameter : dasar, amplitudp, offset atas dan offset bawah

        $profil = [
            'suhu' => [29.0, 2.0, 0.0, -1.0],
            'ph' => [7.2,  0.0, 0.0, -0.1],
            'do' => [6.5,  0.0, 0.0, -0.3],
            'amonia' => [0.05, 0.0, 0.0,  0.02],
        ];

        /** @var array<string, array<string, float>> $awal */
        $awal = [];

        foreach ($profil as $parameter => [$dasar,$amplitudo, $offsetAtas, $offsetBawah]) {
            foreach (['atas' => $offsetAtas, 'bawah' => $offsetBawah] as $nama => $offset) {
                $kolam->profilLingkungans()->create([
                    'zona_id' => $zona[$nama]->id,
                    'parameter' => $parameter,
                    'nilai_dasar' => $dasar,
                    'amplitudo_harian' => $amplitudo,
                    'offset_zona' => $offset,
                ]);

                $awal[$nama][$parameter] = $dasar + $offset;
            }
        }

        foreach ($zona as $nama => $zon) {
            KeadaanZona::create([
                'zona_id' => $zon->id,
                'kolam_id' => $kolam->id,
                'suhu_asli' => $awal[$nama]['suhu'],
                'ph_asli' => $awal[$nama]['ph'],
                'do_asli' => $awal[$nama]['do'],
                'amonia_asli' => $awal[$nama]['amonia'],
                'sisa_pakan_g' => 0,
                'diperbarui_pada' => $mulai,
            ]);
        }

        // 5. pakan 3 kali sehari

        $pakan = JenisPakan::query()->orderBy('id')->firstOrFail();

        $kolam->jadwalPakans()->createMany([
            [
                'jenis_pakan_id' => $pakan->id,
                'jam' => '07:00:00',
                'porsi_dosis_persen' => 33.33,
                'aktif' => true,
            ],
            [
                'jenis_pakan_id' => $pakan->id,
                'jam' => '12:00:00',
                'porsi_dosis_persen' => 33.33,
                'aktif' => true,
            ],
            [
                'jenis_pakan_id' => $pakan->id,
                'jam' => '19:00:00',
                'porsi_dosis_persen' => 33.34,
                'aktif' => true,
            ],
        ]);

        return $zona;
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $kolam = Kolam::query()->find($id);

        if (! $kolam) {
            return response()->json(['message' => 'Kolam tidak ditemukan'], 404);
        }

        $data = $request->validate([
            'nama' => ['sometimes', 'required', 'string', 'max:100'],
            'panjang_m' => ['sometimes', 'required', 'numeric', 'gt:0'],
            'lebar_m' => ['sometimes', 'required', 'numeric', 'gt:0'],
            'tinggi_air_m' => ['sometimes', 'required', 'numeric', 'gt:0'],
            'kecepatan_waktu' => ['sometimes', 'required', 'numeric', 'gt:0'],
            'bobot_target_panen_g' => ['sometimes', 'required', 'numeric', 'gt:0'],
            'target_biomassa_kg' => ['nullable', 'numeric', 'gt:0', 'max:99999'],
            'siklus' => ['sometimes', 'array', 'min:1', 'max:200'],
            'siklus.*.jumlah_tebar' => ['required', 'integer', 'min:1', 'max:20000'],
            'siklus.*.target_bobot_g' => ['required', 'numeric', 'gt:0'],
            'siklus.*.target_biomassa_kg' => ['nullable', 'numeric', 'gt:0', 'max:99999'],
        ], self::PESAN, self::LABEL);

        $siklus = $data['siklus'] ?? null;
        $biomassa = array_intersect_key($data, ['target_biomassa_kg' => true]);
        unset($data['siklus'], $data['target_biomassa_kg']);

        $kolam->update($data);
        $kolam->refresh();

        if (is_array($siklus)) {
            app(KolamCycleService::class)->syncConfigured($kolam, $siklus);
            $kolam->refresh();
        }

        // Target kolam dan target siklus aktif harus selalu sama.
        $target = $biomassa + (is_array($siklus) || ! isset($data['bobot_target_panen_g'])
            ? []
            : ['target_bobot_g' => $data['bobot_target_panen_g']]);

        if ($target !== []) {
            SiklusKolam::query()->where('kolam_id', $kolam->id)->where('status', 'aktif')->update($target);
        }

        if ($kolam->volume_air_m3 > 0) {
            $kolam->update([
                'padat_tebar_per_m3' => round($kolam->jumlah_ikan_awal / $kolam->volume_air_m3, 2),
            ]);
        }

        return response()->json([
            'message' => 'Data kolam berhasil diperbarui.',
            'kolam' => $kolam->fresh(),
        ]);
    }

    public function reset(int $id): JsonResponse
    {
        $kolam = Kolam::query()->find($id);

        if (! $kolam) {
            return response()->json(['message' => 'Kolam tidak ditemukan'], 404);
        }

        app(KolamCycleService::class)->mulaiUlang($kolam);

        return response()->json([
            'message' => 'Kolam berhasil diperbarui dari awal.',
            'kolam' => $kolam->fresh(),
        ]);
    }

    /**
     * Mengembalikan ikan, sensor, dan lingkungan ke kondisi hari tebar.
     * Catatan per siklus tidak disentuh di sini.
     */
    public function tebarUlang(Kolam $kolam): void
    {
        DB::transaction(function () use ($kolam): void {
            $ikanIds = Ikan::query()->where('kolam_id', $kolam->id)->pluck('id');
            IkanLogHarian::query()->whereIn('ikan_id', $ikanIds)->delete();
            Ikan::query()->where('kolam_id', $kolam->id)->delete();
            PembacaanSensor::query()->where('kolam_id', $kolam->id)->delete();

            foreach ($kolam->zonas()->get() as $zona) {
                $profil = ProfilLingkungan::query()
                    ->where('kolam_id', $kolam->id)
                    ->where('zona_id', $zona->id)
                    ->get()
                    ->keyBy('parameter');

                KeadaanZona::query()->updateOrCreate(
                    ['zona_id' => $zona->id],
                    [
                        'kolam_id' => $kolam->id,
                        'suhu_asli' => (float) ($profil['suhu']->nilai_dasar ?? 0) + (float) ($profil['suhu']->offset_zona ?? 0),
                        'ph_asli' => (float) ($profil['ph']->nilai_dasar ?? 7) + (float) ($profil['ph']->offset_zona ?? 0),
                        'do_asli' => (float) ($profil['do']->nilai_dasar ?? 0) + (float) ($profil['do']->offset_zona ?? 0),
                        'amonia_asli' => (float) ($profil['amonia']->nilai_dasar ?? 0) + (float) ($profil['amonia']->offset_zona ?? 0),
                        'sisa_pakan_g' => 0,
                        'diperbarui_pada' => $kolam->waktu_mulai_sandbox,
                    ],
                );
            }

            $jenis = JenisPerangkat::query()->get()->keyBy('kode');
            $zona = $kolam->zonas()->get()->keyBy('nama');
            $total = (int) $kolam->jumlah_ikan_awal;
            $bobotAwal = (float) $kolam->bobot_awal_rata_g;
            $baris = [];

            for ($i = 1; $i <= $total; $i++) {
                // Reset mengembalikan ukuran ikan ke kondisi tebar seragam.
                $bobot = $bobotAwal;
                $panjang = pow($bobot / max(0.000001, (float) $kolam->koef_a), 1 / 3);
                $zonaIkan = mt_rand(0, 1) === 1 ? $zona['atas'] : $zona['bawah'];

                $baris[] = [
                    'kolam_id' => $kolam->id,
                    'kode' => sprintf('%s-F%04d', $kolam->kode, $i),
                    'faktor_genetik' => round(max(0.7, min(1.3, 1 + 0.1 * $this->gauss())), 3),
                    'preferensi_zona' => round(0.5 + ($this->acak() - 0.5) * 0.4, 3),
                    'bobot_awal_g' => round($bobot, 3),
                    'panjang_awal_cm' => round($panjang, 3),
                    'bobot_g' => round($bobot, 3),
                    'panjang_cm' => round($panjang, 3),
                    'zona_id' => $zonaIkan->id,
                ];

                if (count($baris) === 500 || $i === $total) {
                    Ikan::query()->insert($baris);
                    $baris = [];
                }
            }

            $kolam->update([
                'waktu_sandbox_sekarang' => $kolam->waktu_mulai_sandbox,
                'waktu_sandbox_sinkron' => Carbon::now(),
                'status' => 'aktif',
                'auto_pilot_aktif' => false,
            ]);
            $kolam->perangkats()->update([
                'terakhir_baca' => null,
                'baterai_persen' => 100,
                'status' => 'aktif',
            ]);
        });
    }

    public function uploadFoto(Request $request, int $id): JsonResponse
    {
        $kolam = Kolam::query()->find($id);

        if (! $kolam) {
            return response()->json(['message' => 'Kolam tidak ditemukan'], 404);
        }

        $data = $request->validate([
            'foto' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], self::PESAN, self::LABEL);

        $path = $data['foto']->store('kolam', 'public');

        if ($kolam->foto_path !== null) {
            Storage::disk('public')->delete($kolam->foto_path);
        }

        $kolam->update(['foto_path' => $path]);

        return response()->json([
            'message' => 'Foto kolam berhasil disimpan.',
            'foto_url' => $kolam->fresh()->foto_url,
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $kolam = Kolam::query()->find($id);

        if (! $kolam) {
            return response()->json(['message' => 'Kolam tidak ditemukan'], 404);
        }

        try {
            DB::transaction(fn () => $kolam->delete());
        } catch (QueryException $e) {
            return response()->json([
                'message' => 'Kolam belum dapat dihapus. Periksa foreign key dan relasi data turunannya.',
            ], 409);
        }

        if ($kolam->foto_path !== null) {
            Storage::disk('public')->delete($kolam->foto_path);
        }

        return response()->json(['message' => 'Kolam berhasil dihapus']);
    }
}
