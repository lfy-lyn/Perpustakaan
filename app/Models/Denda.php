<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $detail_peminjaman_id
 * @property int $user_id
 * @property string $jenis
 * @property string|null $tingkat_kerusakan
 * @property string|float $jumlah_denda
 * @property string|float|null $persentase
 * @property string|float|null $nilai_dasar
 * @property Carbon|null $tanggal_dibayar
 */
class Denda extends Model
{
    public const JENIS_KETERLAMBATAN = 'keterlambatan';

    public const JENIS_KERUSAKAN = 'kerusakan';

    public const JENIS_KEHILANGAN = 'kehilangan';

    public const TINGKAT_RINGAN = 'ringan';

    public const TINGKAT_SEDANG = 'sedang';

    public const TINGKAT_BERAT = 'berat';

    protected $fillable = [
        'detail_peminjaman_id',
        'user_id',
        'jenis',
        'tingkat_kerusakan',
        'jumlah_denda',
        'persentase',
        'nilai_dasar',
        'tanggal_dibayar',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jumlah_denda' => 'decimal:2',
            'persentase' => 'decimal:2',
            'nilai_dasar' => 'decimal:2',
            'tanggal_dibayar' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Detail_Peminjaman, $this>
     */
    public function detail_peminjaman(): BelongsTo
    {
        return $this->belongsTo(Detail_Peminjaman::class, 'detail_peminjaman_id');
    }

    /**
     * @return BelongsTo<Detail_Peminjaman, $this>
     */
    public function detailPeminjaman(): BelongsTo
    {
        return $this->belongsTo(Detail_Peminjaman::class, 'detail_peminjaman_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isLunas(): bool
    {
        return $this->tanggal_dibayar !== null;
    }

    public function labelJenis(): string
    {
        return match ($this->jenis) {
            self::JENIS_KETERLAMBATAN => 'Denda Keterlambatan',
            self::JENIS_KERUSAKAN => 'Kompensasi Kerusakan',
            self::JENIS_KEHILANGAN => 'Kompensasi Kehilangan',
            default => ucfirst((string) $this->jenis),
        };
    }
}
