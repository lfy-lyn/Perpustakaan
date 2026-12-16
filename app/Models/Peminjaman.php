<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $anggota_id
 * @property int|null $user_id
 * @property Carbon $tanggal_pinjam
 */
class Peminjaman extends Model
{
    protected $table = 'peminjaman';

    protected $fillable = ['user_id', 'anggota_id', 'tanggal_pinjam'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal_pinjam' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Anggota, $this>
     */
    public function anggota(): BelongsTo
    {
        return $this->belongsTo(Anggota::class);
    }

    /**
     * @return HasMany<Detail_Peminjaman, $this>
     */
    public function detailPeminjaman(): HasMany
    {
        return $this->hasMany(Detail_Peminjaman::class, 'peminjaman_id');
    }

    public function nomorTransaksi(): string
    {
        return sprintf('TRX-%05d', $this->id);
    }

    public function isSelesai(): bool
    {
        if ($this->relationLoaded('detailPeminjaman')) {
            return $this->detailPeminjaman->every(fn (Detail_Peminjaman $detail): bool => $detail->tanggal_dikembalikan !== null);
        }

        return ! $this->detailPeminjaman()->whereNull('tanggal_dikembalikan')->exists();
    }
}
