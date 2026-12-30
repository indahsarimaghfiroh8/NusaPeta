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
        Schema::create('region_demographics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('region_id')->constrained('admin_boundaries')->cascadeOnDelete();
            $table->smallInteger('tahun');
            $table->integer('jumlah_penduduk');
            $table->decimal('luas_permukiman_km2', 10, 4)->nullable();
            $table->decimal('rasio_jenis_kelamin', 6, 4)->default(0.5);
            $table->decimal('rasio_kemiskinan', 6, 4)->default(0.1);
            $table->decimal('rasio_umur_rentan', 6, 4)->default(0.25);
            $table->decimal('rasio_disabilitas', 6, 4)->default(0.02);
            $table->decimal('pdrb_juta_rp', 16, 2)->nullable();
            $table->decimal('luas_lahan_prod_ha', 12, 2)->nullable();
            $table->string('sumber_data', 100)->default('BPS Kabupaten Jombang');
            $table->timestamps();

            $table->unique(['region_id', 'tahun']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('region_demographics');
    }
};
