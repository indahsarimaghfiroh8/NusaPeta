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
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE EXTENSION IF NOT EXISTS postgis');
        }

        Schema::create('admin_boundaries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('admin_boundaries')->nullOnDelete();
            $table->string('level_admin', 16)->index(); // provinsi, kabkota, kecamatan, desa
            $table->string('kode_kemendagri', 16)->unique();
            $table->string('kode_bps', 16)->nullable()->unique();
            $table->string('nama_wilayah', 150);
            $table->integer('utm_srid')->default(32749);
            $table->decimal('luas_ha', 12, 2)->nullable();
            $table->longText('geom_json');
            $table->longText('geom_simplified_json')->nullable();
            $table->decimal('centroid_lon', 10, 6);
            $table->decimal('centroid_lat', 10, 6);
            $table->decimal('bbox_min_lon', 10, 6);
            $table->decimal('bbox_min_lat', 10, 6);
            $table->decimal('bbox_max_lon', 10, 6);
            $table->decimal('bbox_max_lat', 10, 6);
            $table->timestamps();

            $table->index(['kode_kemendagri', 'kode_bps'], 'idx_admin_codes');
            $table->index(['bbox_min_lon', 'bbox_max_lon', 'bbox_min_lat', 'bbox_max_lat'], 'idx_admin_bbox');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE admin_boundaries ADD COLUMN geom GEOMETRY(MultiPolygon, 4326)');
            DB::statement('ALTER TABLE admin_boundaries ADD COLUMN geom_simplified GEOMETRY(MultiPolygon, 4326)');
            DB::statement('ALTER TABLE admin_boundaries ADD COLUMN centroid GEOMETRY(Point, 4326)');
            DB::statement('CREATE INDEX idx_admin_geom ON admin_boundaries USING GIST (geom)');
            DB::statement('CREATE INDEX idx_admin_geom_simp ON admin_boundaries USING GIST (geom_simplified)');
            DB::statement('CREATE INDEX idx_admin_centroid ON admin_boundaries USING GIST (centroid)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('admin_boundaries');
    }
};
