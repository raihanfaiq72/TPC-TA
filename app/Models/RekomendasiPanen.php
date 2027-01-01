<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $kolam_id
 * @property int|null $siklus_id
 * @property Carbon $tanggal_evaluasi
 * @property float $bobot_rata_g
 * @property float $skor_bobot
 * @property float $skor_air
 * @property float $skor_kesiapan
 * @property float|null $estimasi_hari_ke_target
 * @property string $status
 * @property string $alasan
 * @property float|null $harga_sekarang_rp
 * @property float|null $harga_target_rp
 * @property float|null $harga_break_even_rp
 * @property float|null $margin_break_even_persen
 * @property float|null $nilai_sekarang_rp
 * @property float|null $nilai_target_bersih_rp
 * @property string|null $keputusan
 * @property string|null $kepastian
 * @property string|null $sumber_harga_target
 */
#[Fillable([
    'kolam_id',
    'siklus_id',
    'tanggal_evaluasi',
    'bobot_rata_g',
    'skor_bobot',
    'skor_air',
    'skor_kesiapan',
    'estimasi_hari_ke_target',
    'status',
    'alasan',
    'harga_sekarang_rp',
    'harga_target_rp',
    'harga_break_even_rp',
    'margin_break_even_persen',
    'nilai_sekarang_rp',
    'nilai_target_bersih_rp',
    'keputusan',
    'kepastian',
    'sumber_harga_target',
])]
class RekomendasiPanen extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal_evaluasi' => 'datetime',
            'bobot_rata_g' => 'float',
            'skor_bobot' => 'float',
            'skor_air' => 'float',
            'skor_kesiapan' => 'float',
            'estimasi_hari_ke_target' => 'float',
            'harga_sekarang_rp' => 'float',
            'harga_target_rp' => 'float',
            'harga_break_even_rp' => 'float',
            'margin_break_even_persen' => 'float',
            'nilai_sekarang_rp' => 'float',
            'nilai_target_bersih_rp' => 'float',
        ];
    }

    /**
     * @return BelongsTo<Kolam, $this>
     */
    public function kolam(): BelongsTo
    {
        return $this->belongsTo(Kolam::class);
    }
}
