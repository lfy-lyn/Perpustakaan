<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('pengaturan_perpustakaans', function (Blueprint $table) {
            $table->id();
            $table->integer('maksimal_peminjaman');
            $table->integer('durasi_peminjaman');
            $table->integer('denda_per_hari');
            $table->integer('hari_sanksi_per_hari_terlambat');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pengaturan_perpustakaans');
    }
};
