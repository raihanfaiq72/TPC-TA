<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $kode
 * @property string $nama
 * @property string $jenis
 * @property float $panjang_m
 * @property float $lebar_m
 * @property float $tinggi_air_m
 * @property-read float $volume_air_m3
 * @property int $jumlah_ikan_awal
 * @property float $bobot_awal_rata_g
 * @property float $bobot_awal_sd_g
 * @property float $panjang_awal_rata_cm
 * @property float $koef_a
 * @property float|null $biomassa_awal_g
 * @property float|null $padat_tebar_per_m3
 * @property float $dosis_harian_persen
 * @property float $bobot_target_panen_g
 * @property Carbon $waktu_mulai_sandbox
 * @property Carbon $waktu_sandbox_sekarang
 * @property Carbon|null $waktu_sandbox_sinkron
 * @property float $kecepatan_waktu
 * @property string $status
 * @property bool $auto_pilot_aktif
 * @property Carbon|null $created_at
 */
#[Fillable([
    'kode',
    'nama',
    'foto_path',
    'jenis',
    'panjang_m',
    'lebar_m',
    'tinggi_air_m',
    'jumlah_ikan_awal',
    'bobot_awal_rata_g',
    'bobot_awal_sd_g',
    'panjang_awal_rata_cm',
    'koef_a',
    'biomassa_awal_g',
    'padat_tebar_per_m3',
    'dosis_harian_persen',
    'bobot_target_panen_g',
    'waktu_mulai_sandbox',
    'waktu_sandbox_sekarang',
    'waktu_sandbox_sinkron',
    'kecepatan_waktu',
    'auto_pilot_aktif',

    'status',
])]
class Kolam extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'panjang_m' => 'float',
            'lebar_m' => 'float',
            'tinggi_air_m' => 'float',
            'volume_air_m3' => 'float',
            'jumlah_ikan_awal' => 'integer',
            'bobot_awal_rata_g' => 'float',
            'bobot_awal_sd_g' => 'float',
            'panjang_awal_rata_cm' => 'float',
            'koef_a' => 'float',
            'biomassa_awal_g' => 'float',
            'padat_tebar_per_m3' => 'float',
            'dosis_harian_persen' => 'float',
            'bobot_target_panen_g' => 'float',
            'waktu_mulai_sandbox' => 'datetime',
            'waktu_sandbox_sekarang' => 'datetime',
            'waktu_sandbox_sinkron' => 'datetime',
            'kecepatan_waktu' => 'float',
            'status' => 'string',
            'auto_pilot_aktif' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    protected $appends = ['foto_url'];

    public function getFotoUrlAttribute(): ?string
    {
        return $this->foto_path === null
            ? null
            : Storage::disk('public')->url($this->foto_path);
    }

    /** Kolam dari CSV tidak punya baris ikan per ekor, jadi tidak bisa disimulasikan. */
    public function hasilUnggahan(): bool
    {
        return ! $this->ikans()->exists();
    }

    /**
     * Waktu virtual saat ini: berjalan realtime sejak sinkronisasi terakhir,
     * berhenti bila kolam selesai. Tidak menyimpan apa pun.
     */
    public function waktuVirtual(): Carbon
    {
        $virtual = Carbon::parse($this->waktu_sandbox_sekarang);

        if ($this->status === 'selesai' || $this->waktu_sandbox_sinkron === null) {
            return $virtual;
        }

        return $virtual->copy()->addSeconds(max(
            0,
            Carbon::now()->getTimestamp() - Carbon::parse($this->waktu_sandbox_sinkron)->getTimestamp(),
        ));
    }

    /**
     * Jarak minimal antar-timbangan. Saat simulasi selesai jam kolam berhenti,
     * jadi timbangan panen cukup berjarak satu hari dari yang terakhir.
     */
    public function jarakTimbangHari(): int
    {
        return $this->status === 'selesai' ? 1 : (int) config('sandbox.sampling.jarak_minimal_hari');
    }

    /**
     * Siklus yang sedang dinilai: yang aktif, atau yang terakhir selesai.
     */
    public function siklusBerjalan(): ?SiklusKolam
    {
        return SiklusKolam::berjalanUntuk([$this->id])->get($this->id);
    }

    /**
     * @return HasMany<ZonaKolam, $this>
     */
    public function zonas(): HasMany
    {
        return $this->hasMany(ZonaKolam::class);
    }

    /**
     * @return HasMany<Perangkat, $this>
     */
    public function perangkats(): HasMany
    {
        return $this->hasMany(Perangkat::class);
    }

    /**
     * @return HasMany<PembacaanSensor, $this>
     */
    public function pembacaanSensors(): HasMany
    {
        return $this->hasMany(PembacaanSensor::class);
    }

    /**
     * @return HasMany<JadwalPakan, $this>
     */
    public function jadwalPakans(): HasMany
    {
        return $this->hasMany(JadwalPakan::class);
    }

    /**
     * @return HasMany<SiklusKolam, $this>
     */
    public function siklus(): HasMany
    {
        return $this->hasMany(SiklusKolam::class);
    }

    /**
     * @return HasMany<LogPakan, $this>
     */
    public function logPakans(): HasMany
    {
        return $this->hasMany(LogPakan::class);
    }

    /**
     * @return HasMany<Ikan, $this>
     */
    public function ikans(): HasMany
    {
        return $this->hasMany(Ikan::class);
    }

    /**
     * @return HasMany<ProfilLingkungan, $this>
     */
    public function profilLingkungans(): HasMany
    {
        return $this->hasMany(ProfilLingkungan::class);
    }

    /**
     * @return HasMany<SkenarioSimulasi, $this>
     */
    public function skenarioSimulasis(): HasMany
    {
        return $this->hasMany(SkenarioSimulasi::class);
    }

    /**
     * @return HasMany<SamplingPertumbuhan, $this>
     */
    public function samplingPertumbuhans(): HasMany
    {
        return $this->hasMany(SamplingPertumbuhan::class);
    }

    /**
     * @return HasMany<Alert, $this>
     */
    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class);
    }

    /**
     * @return HasMany<RekomendasiPanen, $this>
     */
    public function rekomendasiPanens(): HasMany
    {
        return $this->hasMany(RekomendasiPanen::class);
    }
}
