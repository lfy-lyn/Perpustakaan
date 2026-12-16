<?php

namespace App\Models;

use Database\Factories\KategoriFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Kategori extends Model
{
    /** @use HasFactory<KategoriFactory> */
    use HasFactory;

    protected $fillable = ['nama'];

    protected static function booted(): void
    {
        static::deleting(function (Kategori $kategori): void {
            if ($kategori->isInUse()) {
                throw new LogicException('Kategori masih digunakan oleh buku.');
            }
        });
    }

    /**
     * @return HasMany<Buku, $this>
     */
    public function bukus(): HasMany
    {
        return $this->hasMany(Buku::class, 'kategori_id');
    }

    /**
     * Buku yang diarsipkan (soft delete) tetap dihitung agar cascade tidak menghapusnya.
     */
    public function isInUse(): bool
    {
        return $this->bukus()->withTrashed()->exists();
    }
}
