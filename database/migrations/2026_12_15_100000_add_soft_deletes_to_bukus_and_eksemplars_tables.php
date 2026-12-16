<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Soft delete mencegah cascade delete pada foreign key lama
     * (bukus -> eksemplars -> detail_peminjaman) menghapus histori transaksi.
     */
    public function up(): void
    {
        Schema::table('bukus', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('eksemplars', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('bukus', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table('eksemplars', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
