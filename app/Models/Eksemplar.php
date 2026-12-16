<?php

namespace App\Models;

use Database\Factories\EksemplarFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

class Eksemplar extends Model
{
    /** @use HasFactory<EksemplarFactory> */
    use HasFactory, SoftDeletes;

    public const STATUS_TERSEDIA = 'tersedia';

    public const STATUS_DIPINJAM = 'dipinjam';

    public const STATUS_RUSAK = 'rusak';

    public const STATUS_HILANG = 'hilang';

    /** Status yang boleh diatur manual oleh Admin. Status dipinjam hanya diubah oleh transaksi. */
    public const STATUS_MANUAL = [self::STATUS_TERSEDIA, self::STATUS_RUSAK, self::STATUS_HILANG];

    protected $fillable = ['buku_id', 'rak_id', 'kode_eksemplar', 'status'];

    protected static function booted(): void
    {
        static::deleting(function (Eksemplar $eksemplar): void {
            if ($eksemplar->isSedangDipinjam() || $eksemplar->hasLoanHistory()) {
                throw new LogicException('Eksemplar sedang dipinjam atau memiliki histori peminjaman dan tidak boleh dihapus.');
            }
        });
    }

    /**
     * @return BelongsTo<Buku, $this>
     */
    public function buku(): BelongsTo
    {
        return $this->belongsTo(Buku::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Rak, $this>
     */
    public function rak(): BelongsTo
    {
        return $this->belongsTo(Rak::class);
    }

    /**
     * @return HasMany<Detail_Peminjaman, $this>
     */
    public function detailPeminjaman(): HasMany
    {
        return $this->hasMany(Detail_Peminjaman::class, 'eksemplar_id');
    }

    public function isSedangDipinjam(): bool
    {
        return $this->status === self::STATUS_DIPINJAM
            || $this->detailPeminjaman()->whereNull('tanggal_dikembalikan')->exists();
    }

    public function hasLoanHistory(): bool
    {
        return $this->detailPeminjaman()->exists();
    }
}
