<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $detail_peminjaman_id
 * @property int $user_id
 * @property string|float $jumlah_denda
 * @property Carbon|null $tanggal_dibayar
 */
class Denda extends Model
{
    protected $fillable = ['detail_peminjaman_id', 'user_id', 'jumlah_denda', 'tanggal_dibayar'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jumlah_denda' => 'decimal:2',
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
}
