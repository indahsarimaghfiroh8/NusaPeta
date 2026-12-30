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
        Schema::create('agri_commodities', function (Blueprint $table): void {
            $table->id();
            $table->string('kode_komoditas', 32)->unique();
            $table->string('nama_komoditas', 100);
            $table->string('kategori', 50); // Pangan, Hortikultura, Perkebunan
            $table->timestamps();
        });

        Schema::create('agri_production_stats', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('region_id')->constrained('admin_boundaries')->cascadeOnDelete();
            $table->foreignId('commodity_id')->constrained('agri_commodities')->cascadeOnDelete();
            $table->smallInteger('tahun');
            $table->decimal('luas_tanam_ha', 12, 2)->nullable();
            $table->decimal('luas_panen_ha', 12, 2)->default(0);
            $table->decimal('produksi_ton', 14, 2)->default(0);
            $table->decimal('produktivitas_ton_ha', 8, 3)->default(0);
            $table->decimal('akses_irigasi', 5, 4)->default(0.5);
            $table->decimal('indeks_curah_hujan', 5, 4)->default(0.5);
            $table->decimal('nilai_lq', 8, 4)->nullable();
            $table->string('status_basis', 16)->default('Non-Basis');
            $table->decimal('skor_kesesuaian', 5, 4)->nullable();
            $table->timestamps();

            $table->unique(['region_id', 'commodity_id', 'tahun'], 'uq_agri_region_comm_year');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('agri_production_stats');
        Schema::dropIfExists('agri_commodities');
    }
};
