<?php

namespace Tests\Feature;

use App\Models\PublicFacility;
use App\Models\User;
use App\Services\AgricultureAnalyticsService;
use App\Services\DisasterRiskService;
use Database\Seeders\NusaPetaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BlackBoxTestingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(NusaPetaSeeder::class);
    }

    public function test_bb01_login_logout_and_invalid_credentials(): void
    {
        // GET /login renders form
        $this->get('/login')
            ->assertOk()
            ->assertSee('Masuk ke NusaPeta WebGIS');

        // POST /login with invalid password fails
        $this->post('/login', [
            'email' => 'admin@nusapeta.id',
            'password' => 'salah-password',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        // POST /login with valid credentials authenticates & redirects to /
        $this->post('/login', [
            'email' => 'admin@nusapeta.id',
            'password' => 'password',
        ])->assertRedirect(route('webgis.index'));
        $this->assertAuthenticated();

        // POST /logout signs user out
        $this->post('/logout')->assertRedirect(route('webgis.index'));
        $this->assertGuest();
    }

    public function test_bb02_main_webgis_page_renders_core_elements(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('NusaPeta WebGIS');
        $response->assertSee('OpenStreetMap (Standar)');
        $response->assertSee('R = (H × V) / C');
        $response->assertSee('Masuk');

        $admin = User::where('email', 'admin@nusapeta.id')->firstOrFail();
        $this->actingAs($admin)->get('/')
            ->assertOk()
            ->assertSee($admin->name)
            ->assertSee('Keluar');
    }

    public function test_bb03_rbac_middleware_enforces_401_and_403_on_protected_routes(): void
    {
        $publik = User::where('email', 'publik@nusapeta.id')->firstOrFail();
        $analis = User::where('email', 'analis@nusapeta.id')->firstOrFail();

        // Guest -> 401
        $this->postJson('/api/v1/facilities', [])->assertStatus(401);
        $this->postJson('/api/v1/analysis/agriculture/saw', [])->assertStatus(401);

        // Publik -> 403 on Analis & Admin routes
        $this->actingAs($publik)->postJson('/api/v1/analysis/agriculture/saw', [
            'year' => 2025,
            'produktivitas' => 45,
            'irigasi' => 30,
            'curah_hujan' => 25,
        ])->assertStatus(403);
        $this->actingAs($publik)->postJson('/api/v1/admin/sync/agri_lq')->assertStatus(403);

        // Analis -> 403 on Admin-only route
        $this->actingAs($analis)->postJson('/api/v1/admin/sync/agri_lq')->assertStatus(403);
    }

    public function test_bb04_choropleth_valid_and_invalid_domains(): void
    {
        $this->getJson('/api/v1/layers/disaster/choropleth?metric=banjir&year=2025')
            ->assertOk()
            ->assertJsonPath('type', 'FeatureCollection')
            ->assertJsonPath('metadata.crs', 'EPSG:4326')
            ->assertJsonCount(12, 'features');

        $this->getJson('/api/v1/layers/agriculture/choropleth?commodity=PADI&metric=nilai_lq&year=2025')
            ->assertOk()
            ->assertJsonPath('metadata.domain', 'agriculture')
            ->assertJsonCount(12, 'features');

        $this->getJson('/api/v1/layers/facilities/choropleth?facility_type=Puskesmas&method=2sfca&year=2025')
            ->assertOk()
            ->assertJsonPath('metadata.domain', 'facilities')
            ->assertJsonCount(12, 'features');

        $this->getJson('/api/v1/layers/unknown_domain/choropleth')
            ->assertStatus(422);
    }

    public function test_bb05_bnpb_risk_classification_bva(): void
    {
        $service = new DisasterRiskService;

        $this->assertSame('Rendah', $service->classifyRisk(0.333));
        $this->assertSame('Sedang', $service->classifyRisk(0.334));
        $this->assertSame('Sedang', $service->classifyRisk(0.666));
        $this->assertSame('Tinggi', $service->classifyRisk(0.667));
    }

    public function test_bb06_agriculture_division_by_zero_and_saw_weights(): void
    {
        $agri = new AgricultureAnalyticsService;
        $this->assertSame(0.0, $agri->calculateProductivity(500.0, 0.0));

        $analis = User::where('email', 'analis@nusapeta.id')->firstOrFail();

        // Invalid SAW weights (total = 90%)
        $this->actingAs($analis)->postJson('/api/v1/analysis/agriculture/saw', [
            'year' => 2025,
            'produktivitas' => 40,
            'irigasi' => 30,
            'curah_hujan' => 20,
        ])->assertStatus(422);

        // Valid SAW weights (total = 100%)
        $this->actingAs($analis)->postJson('/api/v1/analysis/agriculture/saw', [
            'year' => 2025,
            'produktivitas' => 45,
            'irigasi' => 30,
            'curah_hujan' => 25,
        ])->assertOk()->assertJsonPath('records_updated', 60);
    }

    public function test_bb07_public_facility_crud_lifecycle_and_validation(): void
    {
        $admin = User::where('email', 'admin@nusapeta.id')->firstOrFail();

        // READ
        $list = $this->getJson('/api/v1/facilities');
        $list->assertOk()->assertJsonPath('type', 'FeatureCollection');
        $this->assertSame(32, count($list->json('features')));

        // CREATE (Invalid BVA coordinates)
        $this->actingAs($admin)->postJson('/api/v1/facilities', [
            'jenis_fasilitas' => 'Puskesmas',
            'nama_fasilitas' => 'Puskesmas Invalid',
            'kapasitas_layanan' => 20,
            'lon' => 185.0,
            'lat' => -95.0,
        ])->assertStatus(422)->assertJsonValidationErrors(['lon', 'lat']);

        // CREATE (Valid)
        $created = $this->actingAs($admin)->postJson('/api/v1/facilities', [
            'jenis_fasilitas' => 'Puskesmas',
            'nama_fasilitas' => 'Puskesmas Uji Kabuh',
            'kapasitas_layanan' => 25,
            'kondisi' => 'Baik',
            'lon' => 112.345,
            'lat' => -7.475,
        ]);
        $created->assertCreated()->assertJsonPath('data.nama_fasilitas', 'Puskesmas Uji Kabuh');
        $facilityId = $created->json('data.id');
        $this->assertDatabaseHas('public_facilities', ['id' => $facilityId, 'nama_fasilitas' => 'Puskesmas Uji Kabuh']);

        // DELETE
        $this->actingAs($admin)->deleteJson("/api/v1/facilities/{$facilityId}")->assertOk();
        $this->assertNull(PublicFacility::find($facilityId));
    }

    public function test_bb08_saved_map_views_crud(): void
    {
        $analis = User::where('email', 'analis@nusapeta.id')->firstOrFail();

        $this->getJson('/api/v1/saved-views')->assertOk()->assertJsonCount(3, 'data');

        $this->actingAs($analis)->postJson('/api/v1/saved-views', [
            'name' => 'Tampilan Uji Bencana',
            'config_json' => ['domain' => 'disaster', 'metric' => 'banjir', 'year' => 2025],
        ])->assertCreated()->assertJsonPath('data.name', 'Tampilan Uji Bencana');

        $this->getJson('/api/v1/saved-views')->assertOk()->assertJsonCount(4, 'data');
    }

    public function test_bb09_what_if_simulator_and_cross_overlay(): void
    {
        // Out-of-bounds BVA
        $this->postJson('/api/v1/analysis/simulate-facility', [
            'lon' => -181.0,
            'lat' => 91.0,
            'facility_type' => 'Puskesmas',
            'capacity' => 0,
        ])->assertStatus(422)->assertJsonValidationErrors(['lon', 'lat', 'capacity']);

        // Valid What-If
        $sim = $this->postJson('/api/v1/analysis/simulate-facility', [
            'lon' => 112.345,
            'lat' => -7.475,
            'facility_type' => 'Puskesmas',
            'capacity' => 30,
            'method' => '2sfca',
        ]);
        $sim->assertOk();
        $this->assertGreaterThan(
            $sim->json('impact_summary.avg_score_before'),
            $sim->json('impact_summary.avg_score_after')
        );

        // Cross-Domain Overlay
        $this->getJson('/api/v1/analysis/cross-overlay?hazard_type=banjir&target_domain=hotspots&min_risk=0.667')
            ->assertOk()
            ->assertJsonStructure(['summary', 'exposed_facilities', 'exposed_agri', 'hotspots']);
    }

    public function test_bb10_region_profile_nearest_gps_export_and_etl_sync(): void
    {
        $admin = User::where('email', 'admin@nusapeta.id')->firstOrFail();

        // Profile valid & 404 invalid
        $this->getJson('/api/v1/regions/35.17.09.1001/profile?year=2025')
            ->assertOk()
            ->assertJsonPath('region.kode_bps', '3517090001');
        $this->getJson('/api/v1/regions/99.99.99.9999/profile')->assertNotFound();

        // Nearest GPS valid & invalid
        $this->getJson('/api/v1/regions/nearest?lon=112.2385&lat=-7.5562')
            ->assertOk()
            ->assertJsonPath('region.kode_kemendagri', '35.17.09.1001');
        $this->getJson('/api/v1/regions/nearest?lon=200&lat=100')->assertStatus(422);

        // Export CSV, GeoJSON, and invalid format
        $this->get('/api/v1/export/csv?year=2025')->assertOk();
        $this->get('/api/v1/export/geojson?year=2025')->assertOk();
        $this->get('/api/v1/export/xlsx?year=2025')->assertStatus(422);

        // ETL Sync valid & invalid (Admin-only)
        $this->actingAs($admin)->postJson('/api/v1/admin/sync/agri_lq')->assertOk();
        $this->actingAs($admin)->postJson('/api/v1/admin/sync/2sfca_refresh')->assertOk();
        $this->actingAs($admin)->postJson('/api/v1/admin/sync/invalid_source')->assertStatus(422);
    }

    public function test_bb11_all_facility_types_classifications_hazard_zones_and_dashboard(): void
    {
        // Hazard zones for both disaster types
        foreach (['banjir', 'kekeringan'] as $jenis) {
            $this->getJson("/api/v1/layers/hazard-zones?jenis_bencana={$jenis}")
                ->assertOk()
                ->assertJsonPath('type', 'FeatureCollection');
        }

        // All facility types & methods must yield strictly ascending unique breaks (MapLibre step safety)
        foreach (['Puskesmas', 'RS', 'SMA', 'SMP', 'SD', 'RTH', 'Masjid Kecamatan', 'TK'] as $type) {
            foreach (['2sfca', 'e2sfca', 'sni_buffer'] as $method) {
                $res = $this->getJson("/api/v1/layers/facilities/choropleth?facility_type={$type}&method={$method}&classification=jenks&year=2025");
                $res->assertOk();
                $breaks = $res->json('metadata.breaks');
                $this->assertNotEmpty($breaks);
                $this->assertSame(count($breaks), count(array_unique($breaks)), "Duplicate breaks found for {$type} ({$method})");
            }
        }

        // All 5 commodities across 2024 & 2025
        foreach (['PADI', 'JAGUNG', 'KEDELAI', 'TEBU', 'CABAI'] as $comm) {
            foreach ([2024, 2025] as $yr) {
                $res = $this->getJson("/api/v1/layers/agriculture/choropleth?commodity={$comm}&metric=produktivitas_ton_ha&year={$yr}");
                $res->assertOk()->assertJsonCount(12, 'features');
                $breaks = $res->json('metadata.breaks');
                $this->assertSame(count($breaks), count(array_unique($breaks)), "Duplicate breaks found for {$comm} {$yr}");
            }
        }

        // Dashboard summary endpoint
        $this->getJson('/api/v1/dashboard/summary?year=2025')
            ->assertOk()
            ->assertJsonStructure([
                'year',
                'totals' => ['total_regions', 'total_population', 'total_jiwa_terpapar_banjir', 'total_estimasi_rugi_banjir_rp', 'total_facilities'],
                'commodities',
                'facility_standards',
                'comparison',
                'saved_views',
                'etl_logs',
            ])
            ->assertJsonCount(12, 'comparison');
    }
}
