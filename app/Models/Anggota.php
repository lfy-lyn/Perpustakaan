<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\AnggotaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property string $no_anggota
 * @property string $nama
 * @property string|null $alamat
 * @property string|null $no_telp
 * @property Carbon $tanggal_daftar
 * @property Carbon|null $diblokir_sampai
 * @property string $status
 */
class Anggota extends Model
{
    /** @use HasFactory<AnggotaFactory> */
    use HasFactory;

    public const STATUS_AKTIF = 'aktif';

    public const STATUS_NONAKTIF = 'nonaktif';

    protected $fillable = [
        'no_anggota',
        'nama',
        'alamat',
        'no_telp',
        'tanggal_daftar',
        'diblokir_sampai',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal_daftar' => 'date',
            'diblokir_sampai' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (Anggota $anggota): void {
            if ($anggota->hasLoanHistory()) {
                throw new LogicException('Anggota yang memiliki histori transaksi tidak boleh dihapus permanen.');
            }
        });
    }

    /**
     * @return HasMany<Peminjaman, $this>
     */
    public function peminjaman(): HasMany
    {
        return $this->hasMany(Peminjaman::class);
    }

    /**
     * @return HasManyThrough<Detail_Peminjaman, Peminjaman, $this>
     */
    public function detailPeminjaman(): HasManyThrough
    {
        return $this->hasManyThrough(
            Detail_Peminjaman::class,
            Peminjaman::class,
            'anggota_id',
            'peminjaman_id',
        );
    }

    public function isAktif(): bool
    {
        return $this->status === self::STATUS_AKTIF;
    }

    public function isDiblokir(?CarbonInterface $asOf = null): bool
    {
        if ($this->diblokir_sampai === null) {
            return false;
        }

        $tanggalPembanding = ($asOf ?? now())->startOfDay();

        return $this->diblokir_sampai->startOfDay()->gte($tanggalPembanding);
    }

    public function hasActiveLoan(): bool
    {
        return $this->detailPeminjaman()
            ->whereNull('detail__peminjaman.tanggal_dikembalikan')
            ->exists();
    }

    public function hasUnpaidDenda(): bool
    {
        return Denda::query()
            ->whereNull('tanggal_dibayar')
            ->whereHas('detail_peminjaman.peminjaman', function ($query): void {
                $query->where('anggota_id', $this->id);
            })
            ->exists();
    }

    public function hasLoanHistory(): bool
    {
        return $this->peminjaman()->exists();
    }
}
