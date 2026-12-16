<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bukus', function (Blueprint $table) {
            $table->decimal('harga_penggantian', 12, 2)->nullable();
        });

        Schema::table('pengaturan_perpustakaans', function (Blueprint $table) {
            $table->unsignedTinyInteger('persentase_rusak_ringan')->nullable();
            $table->unsignedTinyInteger('persentase_rusak_sedang')->nullable();
            $table->unsignedTinyInteger('persentase_rusak_berat')->nullable();
        });

        Schema::table('dendas', function (Blueprint $table) {
            $table->enum('jenis', ['keterlambatan', 'kerusakan', 'kehilangan'])
                ->default('keterlambatan');
            $table->enum('tingkat_kerusakan', ['ringan', 'sedang', 'berat'])->nullable();
            $table->decimal('persentase', 5, 2)->nullable();
            $table->decimal('nilai_dasar', 12, 2)->nullable();
            $table->unique(['detail_peminjaman_id', 'jenis'], 'dendas_detail_jenis_unique');
        });
    }

    public function down(): void
    {
        Schema::table('dendas', function (Blueprint $table) {
            // MySQL memakai indeks unik gabungan ini untuk foreign key detail_peminjaman_id,
            // sehingga foreign key harus dilepas lebih dulu sebelum indeks dapat dihapus.
            $table->dropForeign(['detail_peminjaman_id']);
            $table->dropUnique('dendas_detail_jenis_unique');
            $table->dropColumn(['jenis', 'tingkat_kerusakan', 'persentase', 'nilai_dasar']);
        });

        Schema::table('dendas', function (Blueprint $table) {
            $table->foreign('detail_peminjaman_id')
                ->references('id')
                ->on('detail__peminjaman')
                ->onDelete('cascade');
        });

        Schema::table('pengaturan_perpustakaans', function (Blueprint $table) {
            $table->dropColumn([
                'persentase_rusak_ringan',
                'persentase_rusak_sedang',
                'persentase_rusak_berat',
            ]);
        });

        Schema::table('bukus', function (Blueprint $table) {
            $table->dropColumn('harga_penggantian');
        });
    }
};
