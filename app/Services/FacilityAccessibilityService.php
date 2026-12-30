<?php

namespace App\Services;

use App\Models\AdminBoundary;
use App\Models\FacilityStandard;
use App\Models\PublicFacility;
use App\Models\RegionDemographic;

class FacilityAccessibilityService
{
    public function __construct(public SpatialEngine $spatial) {}

    /**
     * Compute facility accessibility across all regions using SNI Buffer, 2SFCA, or E2SFCA.
     * Optionally injects a virtual facility for What-If simulation.
     *
     * @param  array{lon: float, lat: float, capacity: int, nama?: string}|null  $simulatedFacility
     * @return array<string, mixed>
     */
    public function analyze(
        string $facilityType,
        string $method = '2sfca',
        ?int $radiusOverrideM = null,
        int $tahun = 2025,
        ?array $simulatedFacility = null
    ): array {
        $standard = FacilityStandard::where('jenis_fasilitas', $facilityType)->firstOrFail();
        $d0 = $radiusOverrideM ?? $standard->radius_sni_m;

        $regions = AdminBoundary::where('level_admin', 'kecamatan')->orderBy('nama_wilayah')->get();
        $demographics = RegionDemographic::where('tahun', $tahun)->get()->keyBy('region_id');

        $facilities = PublicFacility::where('standard_id', $standard->id)
            ->get()
            ->map(static fn (PublicFacility $f) => [
                'id' => $f->id,
                'nama_fasilitas' => $f->nama_fasilitas,
                'kapasitas_layanan' => max(1, (int) $f->kapasitas_layanan),
                'lon' => (float) $f->lon,
                'lat' => (float) $f->lat,
                'kondisi' => $f->kondisi,
                'sumber_data' => $f->sumber_data,
                'is_simulated' => false,
            ])
            ->values()
            ->all();

        if ($simulatedFacility !== null) {
            $facilities[] = [
                'id' => -1,
                'nama_fasilitas' => $simulatedFacility['nama'] ?? ('Calon '.$facilityType.' (Simulasi)'),
                'kapasitas_layanan' => max(1, (int) $simulatedFacility['capacity']),
                'lon' => (float) $simulatedFacility['lon'],
                'lat' => (float) $simulatedFacility['lat'],
                'kondisi' => 'Simulasi',
                'sumber_data' => 'What-If Simulator',
                'is_simulated' => true,
            ];
        }

        // Step 1: Compute supply-to-demand ratio R_j for each facility j
        $facilityRatios = [];
        foreach ($facilities as $idx => $fac) {
            $weightedDemand = 0.0;
            foreach ($regions as $region) {
                $pop = (int) ($demographics[$region->id]->jumlah_penduduk ?? 0);
                if ($pop <= 0) {
                    continue;
                }

                $dist = $this->spatial->haversineDistanceMeters(
                    $fac['lon'],
                    $fac['lat'],
                    $region->centroid_lon,
                    $region->centroid_lat
                );

                if ($dist <= $d0) {
                    $w = $this->distanceWeight($dist, $d0, $method);
                    $weightedDemand += $pop * $w;
                }
            }

            $facilityRatios[$idx] = $weightedDemand > 0.0
                ? ($fac['kapasitas_layanan'] / $weightedDemand)
                : 0.0;
        }

        // Step 2: Sum R_j * W(d_ij) for each population centroid i + SNI capacity deficit
        $results = [];
        $totalPopulation = 0;
        $servedPopulation = 0;

        foreach ($regions as $region) {
            $pop = (int) ($demographics[$region->id]->jumlah_penduduk ?? 0);
            $totalPopulation += $pop;

            $accessibilityIndex = 0.0;
            $reachableFacilities = [];
            $existingCapacityInRegion = 0;

            foreach ($facilities as $idx => $fac) {
                $dist = $this->spatial->haversineDistanceMeters(
                    $fac['lon'],
                    $fac['lat'],
                    $region->centroid_lon,
                    $region->centroid_lat
                );

                if ($dist <= $d0) {
                    $w = $this->distanceWeight($dist, $d0, $method);
                    if ($method === 'sni_buffer') {
                        $accessibilityIndex += 1.0;
                    } else {
                        $accessibilityIndex += $facilityRatios[$idx] * $w;
                    }

                    $reachableFacilities[] = [
                        'id' => $fac['id'],
                        'nama_fasilitas' => $fac['nama_fasilitas'],
                        'kapasitas_layanan' => $fac['kapasitas_layanan'],
                        'distance_m' => round($dist),
                        'is_simulated' => $fac['is_simulated'],
                    ];
                }

                if ($this->spatial->pointInPolygon($fac['lon'], $fac['lat'], $region->getGeometryForZoom())) {
                    $existingCapacityInRegion += $fac['kapasitas_layanan'];
                }
            }

            if (count($reachableFacilities) > 0) {
                $servedPopulation += $pop;
            }

            // Ideal units per SNI 03-1733-2004
            $idealUnits = $standard->penduduk_pendukung > 0
                ? (int) ceil($pop / $standard->penduduk_pendukung)
                : 1;
            $existingInRegionCount = count(array_filter(
                $reachableFacilities,
                static fn (array $rf) => $rf['distance_m'] <= $d0
            ));
            $deficitUnits = max(0, $idealUnits - $existingInRegionCount);

            $bedBenchmarks = null;
            if ($facilityType === 'RS') {
                $bedBenchmarks = [
                    'who_min_beds' => (int) ceil(($pop / 1000.0) * 1.0),
                    'jatim_ratio_beds' => (int) ceil(($pop / 1000.0) * 1.24),
                    'nasional_ratio_beds' => (int) ceil(($pop / 1000.0) * 1.40),
                    'existing_beds' => $existingCapacityInRegion,
                ];
            }

            $rthRequirementM2 = $standard->luas_min_m2_jiwa !== null
                ? round($pop * $standard->luas_min_m2_jiwa, 2)
                : null;

            $results[$region->id] = [
                'region_id' => $region->id,
                'kode_kemendagri' => $region->kode_kemendagri,
                'kode_bps' => $region->kode_bps,
                'nama_wilayah' => $region->nama_wilayah,
                'jumlah_penduduk' => $pop,
                'accessibility_index' => round($accessibilityIndex * 1000, 5), // per 1,000 residents for readability
                'raw_2sfca_score' => round($accessibilityIndex, 6),
                'reachable_count' => count($reachableFacilities),
                'ideal_units_sni' => $idealUnits,
                'deficit_units' => $deficitUnits,
                'rth_min_m2' => $rthRequirementM2,
                'bed_benchmarks' => $bedBenchmarks,
                'reachable_facilities' => $reachableFacilities,
            ];
        }

        return [
            'standard' => [
                'jenis_fasilitas' => $standard->jenis_fasilitas,
                'sektor' => $standard->sektor,
                'radius_sni_m' => $d0,
                'penduduk_pendukung' => $standard->penduduk_pendukung,
                'luas_min_m2_jiwa' => $standard->luas_min_m2_jiwa,
                'satuan_kapasitas' => $standard->satuan_kapasitas,
            ],
            'method' => $method,
            'summary' => [
                'total_facilities' => count($facilities),
                'total_population' => $totalPopulation,
                'served_population' => $servedPopulation,
                'coverage_pct' => $totalPopulation > 0 ? round(($servedPopulation / $totalPopulation) * 100, 2) : 0.0,
                'avg_accessibility_per_1000' => count($results) > 0
                    ? round(array_sum(array_column($results, 'accessibility_index')) / count($results), 4)
                    : 0.0,
            ],
            'regions' => $results,
        ];
    }

    /**
     * What-If Facility Placement Simulator: compares baseline vs simulated new facility.
     *
     * @return array<string, mixed>
     */
    public function simulateNewFacility(
        float $lon,
        float $lat,
        string $facilityType,
        int $capacity,
        string $method = '2sfca',
        int $tahun = 2025
    ): array {
        $before = $this->analyze($facilityType, $method, null, $tahun, null);
        $after = $this->analyze($facilityType, $method, null, $tahun, [
            'lon' => $lon,
            'lat' => $lat,
            'capacity' => $capacity,
        ]);

        $affectedRegions = [];
        foreach ($after['regions'] as $regionId => $afterRow) {
            $beforeRow = $before['regions'][$regionId];
            $delta = round($afterRow['accessibility_index'] - $beforeRow['accessibility_index'], 5);
            if ($delta > 0) {
                $affectedRegions[] = [
                    'kode_kemendagri' => $afterRow['kode_kemendagri'],
                    'nama_wilayah' => $afterRow['nama_wilayah'],
                    'jumlah_penduduk' => $afterRow['jumlah_penduduk'],
                    'before_score' => $beforeRow['accessibility_index'],
                    'after_score' => $afterRow['accessibility_index'],
                    'delta_score' => $delta,
                    'deficit_before' => $beforeRow['deficit_units'],
                    'deficit_after' => $afterRow['deficit_units'],
                ];
            }
        }

        usort($affectedRegions, static fn (array $a, array $b) => $b['delta_score'] <=> $a['delta_score']);

        return [
            'simulated_facility' => [
                'lon' => $lon,
                'lat' => $lat,
                'facility_type' => $facilityType,
                'capacity' => $capacity,
                'method' => $method,
            ],
            'impact_summary' => [
                'served_population_before' => $before['summary']['served_population'],
                'served_population_after' => $after['summary']['served_population'],
                'newly_served_population' => max(0, $after['summary']['served_population'] - $before['summary']['served_population']),
                'coverage_pct_before' => $before['summary']['coverage_pct'],
                'coverage_pct_after' => $after['summary']['coverage_pct'],
                'avg_score_before' => $before['summary']['avg_accessibility_per_1000'],
                'avg_score_after' => $after['summary']['avg_accessibility_per_1000'],
                'affected_regions_count' => count($affectedRegions),
            ],
            'affected_regions' => $affectedRegions,
        ];
    }

    private function distanceWeight(float $distanceM, int $d0, string $method): float
    {
        if ($distanceM > $d0) {
            return 0.0;
        }

        if ($method !== 'e2sfca') {
            return 1.0;
        }

        $ratio = $distanceM / max(1, $d0);
        if ($ratio <= 0.333) {
            return 1.0;
        }
        if ($ratio <= 0.666) {
            return 0.68;
        }

        return 0.22;
    }
}
