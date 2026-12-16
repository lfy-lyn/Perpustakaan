<?php

namespace App\Models;

use Database\Factories\PenerbitFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Penerbit extends Model
{
    /** @use HasFactory<PenerbitFactory> */
    use HasFactory;

    protected $fillable = ['nama', 'alamat', 'no_telp'];

    protected static function booted(): void
    {
        static::deleting(function (Penerbit $penerbit): void {
            if ($penerbit->isInUse()) {
                throw new LogicException('Penerbit masih digunakan oleh buku.');
            }
        });
    }

    /**
     * @return HasMany<Buku, $this>
     */
    public function buku(): HasMany
    {
        return $this->hasMany(Buku::class);
    }

    public function isInUse(): bool
    {
        return $this->buku()->withTrashed()->exists();
    }
}
