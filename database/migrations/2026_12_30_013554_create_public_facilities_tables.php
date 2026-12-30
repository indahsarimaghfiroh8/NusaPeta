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
        Schema::create('facility_standards', function (Blueprint $table): void {
            $table->id();
            $table->string('jenis_fasilitas', 50)->unique();
            $table->string('sektor', 32); // pendidikan, kesehatan, peribadatan, rth
            $table->integer('radius_sni_m');
            $table->integer('penduduk_pendukung');
            $table->decimal('luas_min_m2_jiwa', 6, 3)->nullable();
            $table->string('satuan_kapasitas', 40)->default('Unit');
            $table->timestamps();
        });

        Schema::create('public_facilities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('standard_id')->constrained('facility_standards')->cascadeOnDelete();
            $table->foreignId('region_id')->nullable()->constrained('admin_boundaries')->nullOnDelete();
            $table->string('nama_fasilitas', 180);
            $table->integer('kapasitas_layanan')->default(1);
            $table->string('kondisi', 24)->default('Baik');
            $table->string('sumber_data', 50)->default('Survei Lapangan');
            $table->json('atribut_tambahan')->nullable();
            $table->decimal('lon', 10, 6);
            $table->decimal('lat', 10, 6);
            $table->timestamps();

            $table->index('standard_id', 'idx_facilities_std');
            $table->index(['lon', 'lat'], 'idx_facilities_lonlat');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE public_facilities ADD COLUMN geom GEOMETRY(Point, 4326)');
            DB::statement('CREATE INDEX idx_facilities_geom ON public_facilities USING GIST (geom)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('public_facilities');
        Schema::dropIfExists('facility_standards');
    }
};
