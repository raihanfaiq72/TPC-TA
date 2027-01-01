<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property int $kolam_id
 * @property int $urutan
 * @property int $jumlah_tebar
 * @property float $target_bobot_g
 * @property float|null $target_biomassa_kg
 * @property string $status
 * @property Carbon|null $tanggal_mulai
 * @property Carbon|null $tanggal_selesai
 * @property float|null $bobot_akhir_g
 * @property float|null $biomassa_akhir_g
 * @property int $jumlah_mati
 */
#[Fillable([
    'kolam_id',
    'urutan',
    'jumlah_tebar',
    'target_bobot_g',
    'target_biomassa_kg',
    'status',
    'tanggal_mulai',
    'tanggal_selesai',
    'bobot_akhir_g',
    'biomassa_akhir_g',
    'jumlah_mati',
])]
class SiklusKolam extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'urutan' => 'integer',
            'jumlah_tebar' => 'integer',
            'target_bobot_g' => 'float',
            'target_biomassa_kg' => 'float',
            'tanggal_mulai' => 'datetime',
            'tanggal_selesai' => 'datetime',
            'bobot_akhir_g' => 'float',
            'biomassa_akhir_g' => 'float',
            'jumlah_mati' => 'integer',
        ];
    }

    /**
     * Siklus berjalan tiap kolam dengan satu query, berkunci kolam_id.
     *
     * @param  array<int, int>  $kolamIds
     * @return Collection<int, self>
     */
    public static function berjalanUntuk(array $kolamIds): Collection
    {
        return self::query()
            ->whereIn('kolam_id', $kolamIds)
            ->whereIn('status', ['aktif', 'selesai'])
            ->orderByRaw("CASE WHEN status = 'aktif' THEN 1 ELSE 0 END")
            ->orderBy('urutan')
            ->get()
            ->toBase()
            ->keyBy('kolam_id');
    }

    /**
     * @return BelongsTo<Kolam, $this>
     */
    public function kolam(): BelongsTo
    {
        return $this->belongsTo(Kolam::class);
    }
}
