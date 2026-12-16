<?php

namespace App\Models;

use Database\Factories\PengaturanPerpustakaanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $maksimal_peminjaman
 * @property int $durasi_peminjaman
 * @property int $denda_per_hari
 * @property int $hari_sanksi_per_hari_terlambat
 * @property int|null $persentase_rusak_ringan
 * @property int|null $persentase_rusak_sedang
 * @property int|null $persentase_rusak_berat
 */
class PengaturanPerpustakaan extends Model
{
    /** @use HasFactory<PengaturanPerpustakaanFactory> */
    use HasFactory;

    public const DEFAULT_MAKSIMAL_PEMINJAMAN = 3;

    public const DEFAULT_DURASI_PEMINJAMAN = 7;

    public const DEFAULT_DENDA_PER_HARI = 1000;

    public const DEFAULT_HARI_SANKSI_PER_HARI_TERLAMBAT = 1;

    protected $fillable = [
        'maksimal_peminjaman',
        'durasi_peminjaman',
        'denda_per_hari',
        'hari_sanksi_per_hari_terlambat',
        'persentase_rusak_ringan',
        'persentase_rusak_sedang',
        'persentase_rusak_berat',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'maksimal_peminjaman' => 'integer',
            'durasi_peminjaman' => 'integer',
            'denda_per_hari' => 'integer',
            'hari_sanksi_per_hari_terlambat' => 'integer',
            'persentase_rusak_ringan' => 'integer',
            'persentase_rusak_sedang' => 'integer',
            'persentase_rusak_berat' => 'integer',
        ];
    }

    public static function current(): self
    {
        return static::query()->latest('id')->first() ?? new self([
            'maksimal_peminjaman' => self::DEFAULT_MAKSIMAL_PEMINJAMAN,
            'durasi_peminjaman' => self::DEFAULT_DURASI_PEMINJAMAN,
            'denda_per_hari' => self::DEFAULT_DENDA_PER_HARI,
            'hari_sanksi_per_hari_terlambat' => self::DEFAULT_HARI_SANKSI_PER_HARI_TERLAMBAT,
            'persentase_rusak_ringan' => null,
            'persentase_rusak_sedang' => null,
            'persentase_rusak_berat' => null,
        ]);
    }
}
