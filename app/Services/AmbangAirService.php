<?php

namespace App\Services;

use App\Models\AturanAmbang;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya tempat menilai parameter air terhadap tabel `aturan_ambangs`.
 */
class AmbangAirService
{
    public const PARAMETER = ['suhu', 'ph', 'do', 'amonia'];

    public const NAMA = ['suhu' => 'Suhu', 'ph' => 'pH', 'do' => 'Oksigen', 'amonia' => 'Amonia'];

    /** Makin besar makin buruk. */
    public const URUTAN = ['aman' => 0, 'waspada' => 1, 'kritis' => 2];

    /**
     * @return Collection<string, Collection<int, AturanAmbang>> pita per parameter
     */
    public function pita(): Collection
    {
        return AturanAmbang::query()
            ->whereIn('parameter', self::PARAMETER)
            ->orderBy('id')
            ->get()
            ->toBase()
            ->groupBy('parameter');
    }

    /**
     * Pita yang memuat nilai. Batas bawah inklusif, batas atas eksklusif.
     *
     * @param  Collection<string, Collection<int, AturanAmbang>>  $pita
     */
    public function cocok(Collection $pita, string $parameter, ?string $zona, ?float $nilai): ?AturanAmbang
    {
        if ($nilai === null) {
            return null;
        }

        return $pita->get($parameter, collect())
            ->filter(fn (AturanAmbang $a): bool => ($a->zona === null || $a->zona === $zona)
                && ($a->batas_min === null || $nilai >= $a->batas_min)
                && ($a->batas_maks === null || $nilai < $a->batas_maks))
            ->sortByDesc(fn (AturanAmbang $a): int => self::URUTAN[$a->tingkat])
            ->first();
    }

    /**
     * Saran tindakan, atau null bila parameter aman.
     *
     * @param  Collection<string, Collection<int, AturanAmbang>>  $pita
     */
    public function saran(Collection $pita, AturanAmbang $aturan, float $nilai): ?string
    {
        if ($aturan->tingkat === 'aman') {
            return null;
        }

        $batasAman = $pita->get($aturan->parameter, collect())->firstWhere('tingkat', 'aman')?->batas_min;
        $arah = $batasAman !== null && $nilai < $batasAman ? 'rendah' : 'tinggi';

        return config("sandbox.saran_air.{$aturan->parameter}.{$arah}");
    }

    /**
     * Persentase pembacaan di pita aman per kolam dalam satu query agregat.
     *
     * @param  array<int, string>  $mulaiPerKolam  kolam_id => batas waktu awal
     * @param  array<int, string>  $akhirPerKolam  kolam_id => batas waktu akhir
     * @param  Collection<string, Collection<int, AturanAmbang>>  $pita
     * @return array<int, float>
     */
    public function skor(array $mulaiPerKolam, array $akhirPerKolam, Collection $pita): array
    {
        $syarat = [];
        $ikatan = [];

        foreach ($pita->flatten(1)->where('tingkat', 'aman') as $a) {
            $bagian = ['ps.parameter = ?'];
            $ikatan[] = $a->parameter;
            foreach ([['z.nama = ?', $a->zona], ['ps.nilai >= ?', $a->batas_min], ['ps.nilai < ?', $a->batas_maks]] as [$sql, $nilai]) {
                if ($nilai !== null) {
                    $bagian[] = $sql;
                    $ikatan[] = $nilai;
                }
            }
            $syarat[] = '('.implode(' AND ', $bagian).')';
        }

        if ($syarat === [] || $mulaiPerKolam === []) {
            return [];
        }

        return DB::table('pembacaan_sensors as ps')
            ->leftJoin('zona_kolams as z', 'z.id', '=', 'ps.zona_id')
            ->whereIn('ps.parameter', self::PARAMETER)
            ->where('ps.kualitas_data', 'normal')
            ->whereNotNull('ps.nilai')
            ->where(function ($q) use ($mulaiPerKolam, $akhirPerKolam): void {
                foreach ($mulaiPerKolam as $id => $mulai) {
                    $q->orWhere(fn ($w) => $w->where('ps.kolam_id', $id)
                        ->where('ps.waktu_ukur', '>', $mulai)
                        ->where('ps.waktu_ukur', '<=', $akhirPerKolam[$id]));
                }
            })
            ->groupBy('ps.kolam_id')
            ->selectRaw('ps.kolam_id, COUNT(*) AS total, SUM(CASE WHEN '.implode(' OR ', $syarat).' THEN 1 ELSE 0 END) AS aman', $ikatan)
            ->get()
            ->mapWithKeys(fn (object $b): array => [(int) $b->kolam_id => $b->aman / $b->total * 100])
            ->all();
    }
}
