<?php

namespace App\Models;

use Database\Factories\RakFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Rak extends Model
{
    /** @use HasFactory<RakFactory> */
    use HasFactory;

    protected $fillable = ['kode_rak', 'nama_rak', 'lokasi'];

    protected static function booted(): void
    {
        static::deleting(function (Rak $rak): void {
            if ($rak->isInUse()) {
                throw new LogicException('Rak masih digunakan oleh eksemplar.');
            }
        });
    }

    /**
     * @return HasMany<Eksemplar, $this>
     */
    public function eksemplar(): HasMany
    {
        return $this->hasMany(Eksemplar::class);
    }

    public function isInUse(): bool
    {
        return $this->eksemplar()->withTrashed()->exists();
    }
}
