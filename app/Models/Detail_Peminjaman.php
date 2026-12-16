<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $peminjaman_id
 * @property int $eksemplar_id
 * @property Carbon|null $tanggal_dikembalikan
 * @property Carbon|null $tanggal_jatuh_tempo
 */
class Detail_Peminjaman extends Model
{
    protected $table = 'detail__peminjaman';

    protected $fillable = ['peminjaman_id', 'eksemplar_id', 'tanggal_dikembalikan', 'tanggal_jatuh_tempo'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal_dikembalikan' => 'datetime',
            'tanggal_jatuh_tempo' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Peminjaman, $this>
     */
    public function peminjaman(): BelongsTo
    {
        return $this->belongsTo(Peminjaman::class);
    }

    /**
     * @return BelongsTo<Eksemplar, $this>
     */
    public function eksemplar(): BelongsTo
    {
        return $this->belongsTo(Eksemplar::class)->withTrashed();
    }

    /**
     * @return HasMany<Denda, $this>
     */
    public function dendas(): HasMany
    {
        return $this->hasMany(Denda::class, 'detail_peminjaman_id');
    }

    public function isDikembalikan(): bool
    {
        return $this->tanggal_dikembalikan !== null;
    }

    public function isTerlambat(?CarbonInterface $asOf = null): bool
    {
        return $this->hariTerlambat($asOf) > 0;
    }

    public function hariTerlambat(?CarbonInterface $asOf = null): int
    {
        if ($this->tanggal_jatuh_tempo === null) {
            return 0;
        }

        $tanggalPembanding = ($asOf ?? $this->tanggal_dikembalikan ?? now())->startOfDay();
        $jatuhTempo = $this->tanggal_jatuh_tempo->startOfDay();

        if ($tanggalPembanding->lte($jatuhTempo)) {
            return 0;
        }

        return (int) $jatuhTempo->diffInDays($tanggalPembanding);
    }
}
