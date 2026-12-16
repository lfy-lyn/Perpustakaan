<?php

namespace App\Models;

use Database\Factories\BukuFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

class Buku extends Model
{
    /** @use HasFactory<BukuFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = ['isbn', 'judul', 'pengarang', 'tahun_terbit', 'jumlah_halaman', 'penerbit_id', 'kategori_id', 'harga_penggantian'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'harga_penggantian' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (Buku $buku): void {
            if ($buku->hasLoanHistory()) {
                throw new LogicException('Buku memiliki histori peminjaman dan tidak boleh dihapus.');
            }
        });
    }

    /**
     * @return BelongsTo<Penerbit, $this>
     */
    public function penerbit(): BelongsTo
    {
        return $this->belongsTo(Penerbit::class);
    }

    /**
     * @return BelongsTo<Kategori, $this>
     */
    public function kategori(): BelongsTo
    {
        return $this->belongsTo(Kategori::class);
    }

    /**
     * @return HasMany<Eksemplar, $this>
     */
    public function eksemplar(): HasMany
    {
        return $this->hasMany(Eksemplar::class);
    }

    public function hasLoanHistory(): bool
    {
        return Detail_Peminjaman::query()
            ->whereIn('eksemplar_id', Eksemplar::withTrashed()->where('buku_id', $this->id)->select('id'))
            ->exists();
    }
}
