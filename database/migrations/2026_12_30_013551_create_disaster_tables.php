<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('hazard_zones', function (Blueprint $table): void {
            $table->id();
            $table->string('jenis_bencana', 32); // banjir, kekeringan
            $table->string('periode_kajian', 16); // e.g. 2026-2030
            $table->decimal('indeks_bahaya', 5, 4);
            $table->string('kelas_bahaya', 16); // Rendah, Sedang, Tinggi
            $table->json('parameter_json')->nullable();
            $table->longText('geom_json');
            $table->decimal('bbox_min_lon', 10, 6);
            $table->decimal('bbox_min_lat', 10, 6);
            $table->decimal('bbox_max_lon', 10, 6);
            $table->decimal('bbox_max_lat', 10, 6);
            $table->timestamps();

            $table->index(['jenis_bencana', 'periode_kajian'], 'idx_hazard_type');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE hazard_zones ADD COLUMN geom GEOMETRY(MultiPolygon, 4326)');
            DB::statement('CREATE INDEX idx_hazard_geom ON hazard_zones USING GIST (geom)');
        }

        Schema::create('disaster_risk_assessments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('region_id')->constrained('admin_boundaries')->cascadeOnDelete();
            $table->string('jenis_bencana', 32);
            $table->string('periode_kajian', 16);
            $table->decimal('skor_bahaya', 5, 4);
            $table->decimal('skor_v_sosial', 5, 4);
            $table->decimal('skor_v_ekonomi', 5, 4);
            $table->decimal('skor_v_fisik', 5, 4);
            $table->decimal('skor_v_lingkungan', 5, 4);
            $table->decimal('skor_kerentanan', 5, 4);
            $table->decimal('skor_kapasitas', 5, 4);
            $table->decimal('indeks_risiko', 5, 4);
            $table->string('kelas_risiko', 16);
            $table->integer('jiwa_terpapar');
            $table->decimal('estimasi_rugi_rp', 18, 2);
            $table->json('bobot_config')->nullable();
            $table->json('lingkungan_indicators')->nullable();
            $table->timestamps();

            $table->unique(['region_id', 'jenis_bencana', 'periode_kajian'], 'uq_disaster_risk_region');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('disaster_risk_assessments');
        Schema::dropIfExists('hazard_zones');
    }
};
