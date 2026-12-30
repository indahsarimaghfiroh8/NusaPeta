<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\NusaPetaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NusaPetaApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(NusaPetaSeeder::class);
    }

    public function test_webgis_homepage_loads_successfully(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('NusaPeta WebGIS');
        $response->assertSee('EPSG:32749');
    }

    public function test_choropleth_endpoints_return_rfc7946_geojson_across_all_three_domains(): void
    {
        foreach (['disaster', 'agriculture', 'facilities'] as $domain) {
            $res = $this->getJson("/api/v1/layers/{$domain}/choropleth?level=kecamatan&year=2025");

            $res->assertOk()
                ->assertJsonPath('type', 'FeatureCollection')
                ->assertJsonPath('metadata.crs', 'EPSG:4326')
                ->assertJsonCount(12, 'features');
        }
    }

    public function test_region_profile_returns_bridged_codes_three_domains_and_bmkg_cache(): void
    {
        $res = $this->getJson('/api/v1/regions/35.17.09.1001/profile?year=2025');

        $res->assertOk()
            ->assertJsonPath('region.kode_kemendagri', '35.17.09.1001')
            ->assertJsonPath('region.kode_bps', '3517090001')
            ->assertJsonPath('region.utm_srid', 32749)
            ->assertJsonStructure([
                'region',
                'demographics',
                'disasters' => ['banjir', 'kekeringan'],
                'agriculture',
                'facilities' => ['items', 'puskesmas_2sfca'],
                'weather_bmkg' => ['source', 'forecast' => ['days']],
            ]);
    }

    public function test_what_if_facility_simulator_validates_coordinates_and_computes_2sfca_impact(): void
    {
        // BVA: Invalid longitude (> 180) and latitude (< -90)
        $invalid = $this->postJson('/api/v1/analysis/simulate-facility', [
            'lon' => 181.5,
            'lat' => -91.2,
            'facility_type' => 'Puskesmas',
            'capacity' => 30,
        ]);
        $invalid->assertUnprocessable()->assertJsonValidationErrors(['lon', 'lat']);

        // Valid rural placement in Kec. Kabuh (underserved northern area)
        $valid = $this->postJson('/api/v1/analysis/simulate-facility', [
            'lon' => 112.345,
            'lat' => -7.475,
            'facility_type' => 'Puskesmas',
            'capacity' => 30,
            'method' => '2sfca',
        ]);

        $valid->assertOk()
            ->assertJsonStructure([
                'simulated_facility',
                'impact_summary' => [
                    'served_population_before',
                    'served_population_after',
                    'newly_served_population',
                    'avg_score_before',
                    'avg_score_after',
                ],
                'affected_regions',
            ]);

        $this->assertGreaterThan(
            $valid->json('impact_summary.avg_score_before'),
            $valid->json('impact_summary.avg_score_after')
        );
    }

    public function test_cross_domain_overlay_and_saw_weight_validation(): void
    {
        $overlay = $this->getJson('/api/v1/analysis/cross-overlay?hazard_type=banjir&target_domain=hotspots&min_risk=0.667');
        $overlay->assertOk()
            ->assertJsonStructure(['parameters', 'summary', 'exposed_facilities', 'exposed_agri', 'hotspots']);

        $analis = User::where('email', 'analis@nusapeta.id')->firstOrFail();

        $badSaw = $this->actingAs($analis)->postJson('/api/v1/analysis/agriculture/saw', [
            'year' => 2025,
            'produktivitas' => 40,
            'irigasi' => 40,
            'curah_hujan' => 10, // 90% != 100%
        ]);
        $badSaw->assertUnprocessable();

        $goodSaw = $this->actingAs($analis)->postJson('/api/v1/analysis/agriculture/saw', [
            'year' => 2025,
            'produktivitas' => 50,
            'irigasi' => 30,
            'curah_hujan' => 20,
        ]);
        $goodSaw->assertOk()->assertJsonPath('records_updated', 60);
    }

    public function test_export_csv_and_geojson_endpoints(): void
    {
        $csv = $this->get('/api/v1/export/csv?year=2025');
        $csv->assertOk();
        $this->assertStringContainsString('kode_kemendagri,kode_bps', $csv->getContent());

        $geojson = $this->get('/api/v1/export/geojson?year=2025');
        $geojson->assertOk();
        $decoded = json_decode($geojson->getContent(), true);
        $this->assertSame('FeatureCollection', $decoded['type']);
        $this->assertCount(12, $decoded['features']);
    }
}
