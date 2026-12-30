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
        Schema::create('bmkg_weather_cache', function (Blueprint $table): void {
            $table->string('kode_kemendagri', 16)->primary();
            $table->json('payload_json');
            $table->timestamp('fetched_at');
            $table->timestamp('expires_at')->index();
        });

        Schema::create('saved_map_views', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 120);
            $table->string('description', 255)->nullable();
            $table->json('config_json');
            $table->boolean('is_public')->default(true);
            $table->timestamps();
        });

        Schema::create('etl_sync_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('source', 50); // BMKG, BPS, BIG, InaRISK, OSM, 2SFCA_Refresh
            $table->string('status', 20); // success, warning, failed
            $table->integer('records_processed')->default(0);
            $table->text('message')->nullable();
            $table->foreignId('executed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('etl_sync_logs');
        Schema::dropIfExists('saved_map_views');
        Schema::dropIfExists('bmkg_weather_cache');
    }
};
