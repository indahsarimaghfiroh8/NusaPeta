<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdminBoundary;
use App\Models\PublicFacility;
use App\Services\AgricultureAnalyticsService;
use App\Services\CrossDomainOverlayService;
use App\Services\FacilityAccessibilityService;
use App\Services\SpatialEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class AnalysisController extends Controller
{
    public function __construct(
        public FacilityAccessibilityService $facilityService,
        public CrossDomainOverlayService $overlayService,
        public AgricultureAnalyticsService $agriService,
        public SpatialEngine $spatial
    ) {}

    public function facilityAccessibility(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'facility_type' => ['nullable', 'string', 'max:50'],
            'method' => ['nullable', 'in:sni_buffer,2sfca,e2sfca'],
            'radius_m' => ['nullable', 'integer', 'min:100', 'max:50000'],
            'year' => ['nullable', 'integer', 'min:2020', 'max:2030'],
        ]);

        $facilityType = $validated['facility_type'] ?? 'Puskesmas';
        $method = $validated['method'] ?? '2sfca';
        $radiusM = $validated['radius_m'] ?? null;
        $year = (int) ($validated['year'] ?? 2025);

        $analysis = $this->facilityService->analyze($facilityType, $method, $radiusM, $year);
        $regions = AdminBoundary::where('level_admin', 'kecamatan')->get()->keyBy('id');

        $features = [];
        foreach ($analysis['regions'] as $regionId => $row) {
            $boundary = $regions->get($regionId);
            if ($boundary === null) {
                continue;
            }
            $features[] = [
                'type' => 'Feature',
                'id' => $boundary->kode_kemendagri,
                'geometry' => $boundary->getGeometryForZoom(),
                'properties' => $row,
            ];
        }

        $facilities = PublicFacility::with('standard')
            ->whereHas('standard', static fn ($q) => $q->where('jenis_fasilitas', $facilityType))
            ->get()
            ->map(static fn (PublicFacility $f) => [
                'type' => 'Feature',
                'id' => 'fac-'.$f->id,
                'geometry' => ['type' => 'Point', 'coordinates' => [$f->lon, $f->lat]],
                'properties' => [
                    'id' => $f->id,
                    'nama_fasilitas' => $f->nama_fasilitas,
                    'jenis_fasilitas' => $f->standard?->jenis_fasilitas,
                    'kapasitas_layanan' => $f->kapasitas_layanan,
                    'kondisi' => $f->kondisi,
                    'sumber_data' => $f->sumber_data,
                ],
            ])->values()->all();

        return response()->json([
            'type' => 'FeatureCollection',
            'metadata' => [
                'standard' => $analysis['standard'],
                'method' => $analysis['method'],
                'summary' => $analysis['summary'],
                'crs' => 'EPSG:4326',
            ],
            'features' => $features,
            'facilities' => [
                'type' => 'FeatureCollection',
                'features' => $facilities,
            ],
        ]);
    }

    public function simulateFacility(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lon' => ['required', 'numeric', 'between:-180,180'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'facility_type' => ['required', 'string', 'exists:facility_standards,jenis_fasilitas'],
            'capacity' => ['required', 'integer', 'min:1', 'max:100000'],
            'method' => ['nullable', 'in:sni_buffer,2sfca,e2sfca'],
            'year' => ['nullable', 'integer', 'min:2020', 'max:2030'],
        ]);

        $result = $this->facilityService->simulateNewFacility(
            (float) $validated['lon'],
            (float) $validated['lat'],
            $validated['facility_type'],
            (int) $validated['capacity'],
            $validated['method'] ?? '2sfca',
            (int) ($validated['year'] ?? 2025)
        );

        return response()->json($result);
    }

    public function crossOverlay(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'hazard_type' => ['nullable', 'in:banjir,kekeringan'],
            'target_domain' => ['nullable', 'in:facilities,agri,hotspots'],
            'min_risk' => ['nullable', 'numeric', 'between:0,1'],
            'year' => ['nullable', 'integer', 'min:2020', 'max:2030'],
        ]);

        $result = $this->overlayService->analyze(
            $validated['hazard_type'] ?? 'banjir',
            $validated['target_domain'] ?? 'hotspots',
            (float) ($validated['min_risk'] ?? 0.667),
            '2026-2030',
            (int) ($validated['year'] ?? 2025)
        );

        return response()->json($result);
    }

    public function recalculateAgricultureSaw(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'year' => ['nullable', 'integer', 'min:2020', 'max:2030'],
            'produktivitas' => ['required', 'numeric', 'min:0', 'max:100'],
            'irigasi' => ['required', 'numeric', 'min:0', 'max:100'],
            'curah_hujan' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        try {
            $updated = $this->agriService->recalculateForYear(
                (int) ($validated['year'] ?? 2025),
                [
                    'produktivitas' => (float) $validated['produktivitas'],
                    'irigasi' => (float) $validated['irigasi'],
                    'curah_hujan' => (float) $validated['curah_hujan'],
                ]
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Skor kesesuaian lahan SAW berhasil diperbarui.',
            'records_updated' => $updated,
            'weights' => [
                'produktivitas' => (float) $validated['produktivitas'],
                'irigasi' => (float) $validated['irigasi'],
                'curah_hujan' => (float) $validated['curah_hujan'],
            ],
        ]);
    }
}
