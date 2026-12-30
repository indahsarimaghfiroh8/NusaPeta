<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdminBoundary;
use App\Models\AgriCommodity;
use App\Models\AgriProductionStat;
use App\Models\DisasterRiskAssessment;
use App\Models\HazardZone;
use App\Models\RegionDemographic;
use App\Services\AgricultureAnalyticsService;
use App\Services\FacilityAccessibilityService;
use App\Services\SpatialEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class SpatialLayerController extends Controller
{
    public function __construct(
        public SpatialEngine $spatial,
        public FacilityAccessibilityService $facilityService,
        public AgricultureAnalyticsService $agriService
    ) {}

    public function choropleth(Request $request, string $domain): JsonResponse
    {
        $level = $request->string('level', 'kecamatan')->toString();
        $year = (int) $request->integer('year', 2025);
        $zoom = $request->filled('zoom') ? (float) $request->input('zoom') : null;
        $classes = max(2, min(6, (int) $request->integer('classes', 4)));
        $bboxParam = $request->string('bbox')->toString();

        $query = AdminBoundary::where('level_admin', $level)->orderBy('nama_wilayah');

        if ($bboxParam !== '') {
            $parts = array_map('floatval', explode(',', $bboxParam));
            if (count($parts) === 4) {
                [$minLon, $minLat, $maxLon, $maxLat] = $parts;
                $query->where('bbox_max_lon', '>=', $minLon)
                    ->where('bbox_min_lon', '<=', $maxLon)
                    ->where('bbox_max_lat', '>=', $minLat)
                    ->where('bbox_min_lat', '<=', $maxLat);
            }
        }

        $regions = $query->get();
        $demographics = RegionDemographic::where('tahun', $year)->get()->keyBy('region_id');

        if ($domain === 'disaster' || $domain === 'disaster_risk') {
            return $this->buildDisasterChoropleth($request, $regions, $demographics, $zoom, $classes);
        }

        if ($domain === 'agriculture') {
            return $this->buildAgricultureChoropleth($request, $regions, $demographics, $year, $zoom, $classes);
        }

        if ($domain === 'facilities') {
            return $this->buildFacilityChoropleth($request, $regions, $year, $zoom, $classes);
        }

        return response()->json(['message' => 'Domain tidak dikenal. Gunakan disaster, agriculture, atau facilities.'], 422);
    }

    public function hazardZones(Request $request): JsonResponse
    {
        $type = $request->string('jenis_bencana', 'banjir')->toString();
        $zones = HazardZone::where('jenis_bencana', $type)->get();

        $features = $zones->map(static fn (HazardZone $z) => [
            'type' => 'Feature',
            'id' => 'hz-'.$z->id,
            'geometry' => $z->getGeometry(),
            'properties' => [
                'id' => $z->id,
                'jenis_bencana' => $z->jenis_bencana,
                'periode_kajian' => $z->periode_kajian,
                'indeks_bahaya' => $z->indeks_bahaya,
                'kelas_bahaya' => $z->kelas_bahaya,
                'parameter' => $z->parameter_json,
            ],
        ])->values()->all();

        return response()->json([
            'type' => 'FeatureCollection',
            'metadata' => ['domain' => 'hazard_zones', 'jenis_bencana' => $type, 'crs' => 'EPSG:4326'],
            'features' => $features,
        ]);
    }

    /**
     * @param  Collection<int, AdminBoundary>  $regions
     * @param  Collection<int, RegionDemographic>  $demographics
     */
    private function buildDisasterChoropleth(
        Request $request,
        $regions,
        $demographics,
        ?float $zoom,
        int $classes
    ): JsonResponse {
        $jenis = $request->string('metric', 'banjir')->toString();
        if (! in_array($jenis, ['banjir', 'kekeringan'], true)) {
            $jenis = 'banjir';
        }
        $classification = $request->string('classification', 'manual_bnpb')->toString();

        $risks = DisasterRiskAssessment::where('jenis_bencana', $jenis)
            ->where('periode_kajian', '2026-2030')
            ->get()
            ->keyBy('region_id');

        $values = [];
        $features = [];
        foreach ($regions as $region) {
            $risk = $risks->get($region->id);
            $demo = $demographics->get($region->id);
            $val = $risk?->indeks_risiko ?? 0.0;
            $values[] = $val;

            $features[] = [
                'type' => 'Feature',
                'id' => $region->kode_kemendagri,
                'geometry' => $region->getGeometryForZoom($zoom),
                'properties' => [
                    'kode_kemendagri' => $region->kode_kemendagri,
                    'kode_bps' => $region->kode_bps,
                    'nama_wilayah' => $region->nama_wilayah,
                    'utm_srid' => $region->utm_srid,
                    'luas_ha' => $region->luas_ha,
                    'jumlah_penduduk' => $demo?->jumlah_penduduk ?? 0,
                    'jenis_bencana' => $jenis,
                    'skor_bahaya' => $risk?->skor_bahaya ?? 0,
                    'skor_kerentanan' => $risk?->skor_kerentanan ?? 0,
                    'skor_kapasitas' => $risk?->skor_kapasitas ?? 0,
                    'indeks_risiko' => $val,
                    'kelas_risiko' => $risk?->kelas_risiko ?? 'Rendah',
                    'jiwa_terpapar' => $risk?->jiwa_terpapar ?? 0,
                    'estimasi_rugi_rp' => $risk?->estimasi_rugi_rp ?? 0,
                    'metric_value' => $val,
                ],
            ];
        }

        $breaks = $this->spatial->classifyBreaks($values, $classification, $classes);

        return response()->json([
            'type' => 'FeatureCollection',
            'metadata' => [
                'domain' => 'disaster_risk',
                'metric' => 'indeks_risiko_'.$jenis,
                'classification_used' => $classification,
                'classification_recommended' => 'manual_bnpb',
                'breaks' => $breaks,
                'crs' => 'EPSG:4326',
                'unit' => 'Indeks (0–1)',
            ],
            'features' => $features,
        ]);
    }

    /**
     * @param  Collection<int, AdminBoundary>  $regions
     * @param  Collection<int, RegionDemographic>  $demographics
     */
    private function buildAgricultureChoropleth(
        Request $request,
        $regions,
        $demographics,
        int $year,
        ?float $zoom,
        int $classes
    ): JsonResponse {
        $metric = $request->string('metric', 'nilai_lq')->toString();
        $commCode = strtoupper($request->string('commodity', 'PADI')->toString());
        $classification = $request->string('classification', $metric === 'nilai_lq' ? 'manual_lq' : 'jenks')->toString();

        $commodity = AgriCommodity::where('kode_komoditas', $commCode)->first()
            ?? AgriCommodity::first();

        $stats = $commodity
            ? AgriProductionStat::where('commodity_id', $commodity->id)->where('tahun', $year)->get()->keyBy('region_id')
            : collect();

        $values = [];
        $features = [];
        foreach ($regions as $region) {
            $stat = $stats->get($region->id);
            $demo = $demographics->get($region->id);
            $val = match ($metric) {
                'produktivitas_ton_ha' => $stat?->produktivitas_ton_ha ?? 0.0,
                'skor_kesesuaian' => $stat?->skor_kesesuaian ?? 0.0,
                'produksi_ton' => $stat?->produksi_ton ?? 0.0,
                default => $stat?->nilai_lq ?? 0.0,
            };
            $values[] = $val;

            $features[] = [
                'type' => 'Feature',
                'id' => $region->kode_kemendagri,
                'geometry' => $region->getGeometryForZoom($zoom),
                'properties' => [
                    'kode_kemendagri' => $region->kode_kemendagri,
                    'kode_bps' => $region->kode_bps,
                    'nama_wilayah' => $region->nama_wilayah,
                    'luas_ha' => $region->luas_ha,
                    'jumlah_penduduk' => $demo?->jumlah_penduduk ?? 0,
                    'komoditas' => $commodity?->nama_komoditas,
                    'kode_komoditas' => $commodity?->kode_komoditas,
                    'tahun' => $year,
                    'luas_panen_ha' => $stat?->luas_panen_ha ?? 0,
                    'produksi_ton' => $stat?->produksi_ton ?? 0,
                    'produktivitas_ton_ha' => $stat?->produktivitas_ton_ha ?? 0,
                    'nilai_lq' => $stat?->nilai_lq ?? 0,
                    'status_basis' => $stat?->status_basis ?? 'Non-Basis',
                    'skor_kesesuaian' => $stat?->skor_kesesuaian ?? 0,
                    'metric_value' => $val,
                ],
            ];
        }

        $breaks = $this->spatial->classifyBreaks($values, $classification, $classes);

        return response()->json([
            'type' => 'FeatureCollection',
            'metadata' => [
                'domain' => 'agriculture',
                'metric' => $metric,
                'commodity' => $commodity?->nama_komoditas,
                'classification_used' => $classification,
                'classification_recommended' => $metric === 'nilai_lq' ? 'manual_lq' : 'jenks',
                'breaks' => $breaks,
                'crs' => 'EPSG:4326',
                'unit' => match ($metric) {
                    'produktivitas_ton_ha' => 'Ton / Ha',
                    'skor_kesesuaian' => 'Skor SAW (0–1)',
                    'produksi_ton' => 'Ton',
                    default => 'Location Quotient (LQ)',
                },
            ],
            'features' => $features,
        ]);
    }

    /**
     * @param  Collection<int, AdminBoundary>  $regions
     */
    private function buildFacilityChoropleth(
        Request $request,
        $regions,
        int $year,
        ?float $zoom,
        int $classes
    ): JsonResponse {
        $facilityType = $request->string('facility_type', 'Puskesmas')->toString();
        $method = $request->string('method', '2sfca')->toString();
        $radiusM = $request->filled('radius_m') ? (int) $request->integer('radius_m') : null;
        $classification = $request->string('classification', 'jenks')->toString();

        $analysis = $this->facilityService->analyze($facilityType, $method, $radiusM, $year);

        $values = [];
        $features = [];
        foreach ($regions as $region) {
            $row = $analysis['regions'][$region->id] ?? null;
            $val = $row['accessibility_index'] ?? 0.0;
            $values[] = $val;

            $features[] = [
                'type' => 'Feature',
                'id' => $region->kode_kemendagri,
                'geometry' => $region->getGeometryForZoom($zoom),
                'properties' => [
                    'kode_kemendagri' => $region->kode_kemendagri,
                    'kode_bps' => $region->kode_bps,
                    'nama_wilayah' => $region->nama_wilayah,
                    'jumlah_penduduk' => $row['jumlah_penduduk'] ?? 0,
                    'accessibility_index' => $val,
                    'reachable_count' => $row['reachable_count'] ?? 0,
                    'ideal_units_sni' => $row['ideal_units_sni'] ?? 0,
                    'deficit_units' => $row['deficit_units'] ?? 0,
                    'rth_min_m2' => $row['rth_min_m2'] ?? null,
                    'bed_benchmarks' => $row['bed_benchmarks'] ?? null,
                    'metric_value' => $val,
                ],
            ];
        }

        $breaks = $this->spatial->classifyBreaks($values, $classification, $classes);

        return response()->json([
            'type' => 'FeatureCollection',
            'metadata' => [
                'domain' => 'facilities',
                'metric' => 'accessibility_index',
                'facility_type' => $facilityType,
                'method' => $method,
                'standard' => $analysis['standard'],
                'summary' => $analysis['summary'],
                'classification_used' => $classification,
                'classification_recommended' => 'jenks',
                'breaks' => $breaks,
                'crs' => 'EPSG:4326',
                'unit' => $method === 'sni_buffer' ? 'Jumlah Fasilitas Terjangkau' : 'Kapasitas / 1.000 Jiwa',
            ],
            'features' => $features,
        ]);
    }
}
