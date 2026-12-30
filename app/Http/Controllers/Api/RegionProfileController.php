<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdminBoundary;
use App\Models\AgriProductionStat;
use App\Models\DisasterRiskAssessment;
use App\Models\PublicFacility;
use App\Models\RegionDemographic;
use App\Services\BmkgWeatherService;
use App\Services\FacilityAccessibilityService;
use App\Services\SpatialEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RegionProfileController extends Controller
{
    public function __construct(
        public BmkgWeatherService $bmkgService,
        public FacilityAccessibilityService $facilityService,
        public SpatialEngine $spatial
    ) {}

    public function profile(Request $request, string $kodeKemendagri): JsonResponse
    {
        $year = (int) $request->integer('year', 2025);
        $forceWeather = $request->boolean('refresh_weather', false);

        $region = AdminBoundary::where('kode_kemendagri', $kodeKemendagri)->firstOrFail();
        $demographic = RegionDemographic::where('region_id', $region->id)
            ->where('tahun', $year)
            ->first();

        $disasters = DisasterRiskAssessment::where('region_id', $region->id)
            ->where('periode_kajian', '2026-2030')
            ->get()
            ->keyBy('jenis_bencana');

        $agriStats = AgriProductionStat::with('commodity')
            ->where('region_id', $region->id)
            ->where('tahun', $year)
            ->orderByDesc('nilai_lq')
            ->get()
            ->map(static fn (AgriProductionStat $s) => [
                'kode_komoditas' => $s->commodity?->kode_komoditas,
                'nama_komoditas' => $s->commodity?->nama_komoditas,
                'kategori' => $s->commodity?->kategori,
                'luas_panen_ha' => $s->luas_panen_ha,
                'produksi_ton' => $s->produksi_ton,
                'produktivitas_ton_ha' => $s->produktivitas_ton_ha,
                'nilai_lq' => $s->nilai_lq,
                'status_basis' => $s->status_basis,
                'skor_kesesuaian' => $s->skor_kesesuaian,
            ]);

        $facilities = PublicFacility::with('standard')
            ->where('region_id', $region->id)
            ->get()
            ->map(static fn (PublicFacility $f) => [
                'id' => $f->id,
                'nama_fasilitas' => $f->nama_fasilitas,
                'jenis_fasilitas' => $f->standard?->jenis_fasilitas,
                'sektor' => $f->standard?->sektor,
                'kapasitas_layanan' => $f->kapasitas_layanan,
                'satuan_kapasitas' => $f->standard?->satuan_kapasitas,
                'kondisi' => $f->kondisi,
                'sumber_data' => $f->sumber_data,
                'lon' => $f->lon,
                'lat' => $f->lat,
            ]);

        $puskesmas2sfca = $this->facilityService->analyze('Puskesmas', '2sfca', null, $year);
        $weather = $this->bmkgService->getForecastByAdm4($region->kode_kemendagri, $forceWeather);

        return response()->json([
            'region' => [
                'id' => $region->id,
                'nama_wilayah' => $region->nama_wilayah,
                'level_admin' => $region->level_admin,
                'kode_kemendagri' => $region->kode_kemendagri,
                'kode_bps' => $region->kode_bps,
                'utm_srid' => $region->utm_srid,
                'luas_ha' => $region->luas_ha,
                'centroid' => [$region->centroid_lon, $region->centroid_lat],
            ],
            'demographics' => $demographic,
            'disasters' => $disasters,
            'agriculture' => $agriStats,
            'facilities' => [
                'items' => $facilities,
                'puskesmas_2sfca' => $puskesmas2sfca['regions'][$region->id] ?? null,
            ],
            'weather_bmkg' => $weather,
        ]);
    }

    /**
     * Public GPS location check: returns hazard status & nearest education/health facilities.
     */
    public function nearest(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lon' => ['required', 'numeric', 'between:-180,180'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
        ]);

        $lon = (float) $validated['lon'];
        $lat = (float) $validated['lat'];

        $regions = AdminBoundary::where('level_admin', 'kecamatan')->get();
        $matched = null;
        $minDist = INF;

        foreach ($regions as $region) {
            if ($this->spatial->pointInPolygon($lon, $lat, $region->getGeometryForZoom())) {
                $matched = $region;
                break;
            }
            $dist = $this->spatial->haversineDistanceMeters($lon, $lat, $region->centroid_lon, $region->centroid_lat);
            if ($dist < $minDist) {
                $minDist = $dist;
                $matched = $region;
            }
        }

        $disasters = $matched
            ? DisasterRiskAssessment::where('region_id', $matched->id)->where('periode_kajian', '2026-2030')->get()->keyBy('jenis_bencana')
            : collect();

        $nearestFacilities = PublicFacility::with('standard')
            ->get()
            ->map(function (PublicFacility $f) use ($lon, $lat) {
                return [
                    'id' => $f->id,
                    'nama_fasilitas' => $f->nama_fasilitas,
                    'jenis_fasilitas' => $f->standard?->jenis_fasilitas,
                    'sektor' => $f->standard?->sektor,
                    'kapasitas_layanan' => $f->kapasitas_layanan,
                    'distance_m' => round($this->spatial->haversineDistanceMeters($lon, $lat, $f->lon, $f->lat)),
                    'lon' => $f->lon,
                    'lat' => $f->lat,
                ];
            })
            ->sortBy('distance_m')
            ->take(6)
            ->values();

        return response()->json([
            'query_point' => ['lon' => $lon, 'lat' => $lat],
            'region' => $matched ? [
                'kode_kemendagri' => $matched->kode_kemendagri,
                'kode_bps' => $matched->kode_bps,
                'nama_wilayah' => $matched->nama_wilayah,
            ] : null,
            'disasters' => $disasters,
            'nearest_facilities' => $nearestFacilities,
        ]);
    }
}
