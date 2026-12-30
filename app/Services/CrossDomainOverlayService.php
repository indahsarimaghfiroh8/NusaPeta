<?php

namespace App\Services;

use App\Models\AdminBoundary;
use App\Models\AgriProductionStat;
use App\Models\DisasterRiskAssessment;
use App\Models\HazardZone;
use App\Models\PublicFacility;

class CrossDomainOverlayService
{
    public function __construct(
        public SpatialEngine $spatial,
        public FacilityAccessibilityService $facilityAccessibility
    ) {}

    /**
     * Cross-domain spatial overlay & multi-risk hotspot detector.
     *
     * @return array<string, mixed>
     */
    public function analyze(
        string $hazardType = 'banjir',
        string $targetDomain = 'hotspots',
        float $minRisk = 0.667,
        string $periodeKajian = '2026-2030',
        int $tahun = 2025
    ): array {
        $zones = HazardZone::where('jenis_bencana', $hazardType)
            ->where('periode_kajian', $periodeKajian)
            ->where('indeks_bahaya', '>=', $minRisk)
            ->get();

        $highRiskAssessments = DisasterRiskAssessment::with('region')
            ->where('jenis_bencana', $hazardType)
            ->where('periode_kajian', $periodeKajian)
            ->where('indeks_risiko', '>=', $minRisk)
            ->get()
            ->keyBy('region_id');

        $exposedFacilities = [];
        if (in_array($targetDomain, ['facilities', 'hotspots'], true)) {
            $facilities = PublicFacility::with(['standard', 'region'])->get();
            foreach ($facilities as $fac) {
                $matchedZone = null;
                foreach ($zones as $zone) {
                    if ($this->spatial->pointInPolygon($fac->lon, $fac->lat, $zone->getGeometry())) {
                        $matchedZone = $zone;
                        break;
                    }
                }

                $regionRisk = $fac->region_id ? $highRiskAssessments->get($fac->region_id) : null;
                if ($matchedZone !== null || $regionRisk !== null) {
                    $exposedFacilities[] = [
                        'id' => $fac->id,
                        'nama_fasilitas' => $fac->nama_fasilitas,
                        'jenis_fasilitas' => $fac->standard?->jenis_fasilitas,
                        'sektor' => $fac->standard?->sektor,
                        'kapasitas_layanan' => $fac->kapasitas_layanan,
                        'wilayah' => $fac->region?->nama_wilayah,
                        'kode_kemendagri' => $fac->region?->kode_kemendagri,
                        'indeks_bahaya' => $matchedZone?->indeks_bahaya ?? $regionRisk?->skor_bahaya,
                        'indeks_risiko' => $regionRisk?->indeks_risiko,
                        'lon' => $fac->lon,
                        'lat' => $fac->lat,
                    ];
                }
            }
        }

        $exposedAgri = [];
        $totalAffectedHarvestHa = 0.0;
        if (in_array($targetDomain, ['agri', 'hotspots'], true)) {
            $basisStats = AgriProductionStat::with(['region', 'commodity'])
                ->where('tahun', $tahun)
                ->where('status_basis', 'Basis')
                ->whereIn('region_id', $highRiskAssessments->keys())
                ->get();

            foreach ($basisStats as $stat) {
                $risk = $highRiskAssessments->get($stat->region_id);
                $totalAffectedHarvestHa += $stat->luas_panen_ha;
                $exposedAgri[] = [
                    'region_id' => $stat->region_id,
                    'kode_kemendagri' => $stat->region?->kode_kemendagri,
                    'nama_wilayah' => $stat->region?->nama_wilayah,
                    'komoditas' => $stat->commodity?->nama_komoditas,
                    'nilai_lq' => $stat->nilai_lq,
                    'luas_panen_ha' => $stat->luas_panen_ha,
                    'produksi_ton' => $stat->produksi_ton,
                    'indeks_risiko' => $risk?->indeks_risiko,
                    'kelas_risiko' => $risk?->kelas_risiko,
                ];
            }
        }

        // Multi-Risk Hotspot Intersect: High Risk + Agri Basis + Low Health Accessibility
        $hotspots = [];
        if ($targetDomain === 'hotspots') {
            $puskesmasAccess = $this->facilityAccessibility->analyze('Puskesmas', '2sfca', null, $tahun);
            $avgAccess = $puskesmasAccess['summary']['avg_accessibility_per_1000'];

            foreach ($highRiskAssessments as $regionId => $risk) {
                $region = $risk->region;
                if (! $region instanceof AdminBoundary) {
                    continue;
                }

                $regionBasis = array_values(array_filter(
                    $exposedAgri,
                    static fn (array $a) => $a['region_id'] === $regionId
                ));
                $accessRow = $puskesmasAccess['regions'][$regionId] ?? null;
                $lowHealthAccess = $accessRow !== null && $accessRow['accessibility_index'] < $avgAccess;

                $triggers = ['Risiko '.ucfirst($hazardType).' Tinggi ('.number_format($risk->indeks_risiko, 3).')'];
                if (! empty($regionBasis)) {
                    $triggers[] = 'Sentra Komoditas Basis ('.implode(', ', array_column($regionBasis, 'komoditas')).')';
                }
                if ($lowHealthAccess) {
                    $triggers[] = 'Aksesibilitas Puskesmas di Bawah Rata-rata';
                }

                if (count($triggers) >= 2) {
                    $hotspots[] = [
                        'region_id' => $regionId,
                        'kode_kemendagri' => $region->kode_kemendagri,
                        'nama_wilayah' => $region->nama_wilayah,
                        'indeks_risiko' => $risk->indeks_risiko,
                        'jiwa_terpapar' => $risk->jiwa_terpapar,
                        'estimasi_rugi_rp' => $risk->estimasi_rugi_rp,
                        'komoditas_basis' => array_column($regionBasis, 'komoditas'),
                        'skor_2sfca_puskesmas' => $accessRow['accessibility_index'] ?? 0,
                        'priority_score' => count($triggers),
                        'triggers' => $triggers,
                        'centroid' => [$region->centroid_lon, $region->centroid_lat],
                    ];
                }
            }

            usort($hotspots, static fn (array $a, array $b) => $b['priority_score'] <=> $a['priority_score'] ?: $b['indeks_risiko'] <=> $a['indeks_risiko']);
        }

        return [
            'parameters' => [
                'hazard_type' => $hazardType,
                'target_domain' => $targetDomain,
                'min_risk' => $minRisk,
                'periode_kajian' => $periodeKajian,
                'tahun' => $tahun,
            ],
            'summary' => [
                'high_risk_regions_count' => $highRiskAssessments->count(),
                'exposed_facilities_count' => count($exposedFacilities),
                'exposed_agri_basis_count' => count($exposedAgri),
                'affected_harvest_ha' => round($totalAffectedHarvestHa, 2),
                'multi_risk_hotspots_count' => count($hotspots),
            ],
            'exposed_facilities' => $exposedFacilities,
            'exposed_agri' => $exposedAgri,
            'hotspots' => $hotspots,
        ];
    }
}
