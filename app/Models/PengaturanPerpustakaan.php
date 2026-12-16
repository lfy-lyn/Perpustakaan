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
        ];
    }

    public static function current(): self
    {
        return static::query()->latest('id')->first() ?? new self([
            'maksimal_peminjaman' => self::DEFAULT_MAKSIMAL_PEMINJAMAN,
            'durasi_peminjaman' => self::DEFAULT_DURASI_PEMINJAMAN,
            'denda_per_hari' => self::DEFAULT_DENDA_PER_HARI,
            'hari_sanksi_per_hari_terlambat' => self::DEFAULT_HARI_SANKSI_PER_HARI_TERLAMBAT,
        ]);
    }
}
