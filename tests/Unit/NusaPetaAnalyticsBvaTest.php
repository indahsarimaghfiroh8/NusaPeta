<?php

namespace Tests\Unit;

use App\Services\AgricultureAnalyticsService;
use App\Services\DisasterRiskService;
use App\Services\SpatialEngine;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class NusaPetaAnalyticsBvaTest extends TestCase
{
    public function test_bnpb_risk_classification_bva_thresholds(): void
    {
        $service = new DisasterRiskService;

        $this->assertSame('Rendah', $service->classifyRisk(0.000));
        $this->assertSame('Rendah', $service->classifyRisk(0.333));
        $this->assertSame('Sedang', $service->classifyRisk(0.334));
        $this->assertSame('Sedang', $service->classifyRisk(0.666));
        $this->assertSame('Tinggi', $service->classifyRisk(0.667));
        $this->assertSame('Tinggi', $service->classifyRisk(1.000));
    }

    public function test_bnpb_composite_vulnerability_formulas_and_weight_validation(): void
    {
        $service = new DisasterRiskService;

        $vSos = $service->calculateSocialVulnerability(0.8, 0.5, 0.4, 0.6, 0.2);
        $this->assertEqualsWithDelta(0.65, $vSos, 0.0001);

        $vEko = $service->calculateEconomicVulnerability(0.7, 0.5);
        $this->assertEqualsWithDelta(0.62, $vEko, 0.0001);

        $vFis = $service->calculatePhysicalVulnerability(0.8, 0.6, 0.5);
        $this->assertEqualsWithDelta(0.65, $vFis, 0.0001);

        $vLing = $service->calculateEnvironmentalVulnerability([
            ['name' => 'RTH', 'weight' => 30, 'score' => 0.4],
            ['name' => 'Hutan Rakyat', 'weight' => 30, 'score' => 0.5],
            ['name' => 'Mangrove', 'weight' => 40, 'score' => 0.6],
        ]);
        $this->assertEqualsWithDelta(0.51, $vLing, 0.0001);

        $vTotal = $service->calculateTotalVulnerability($vSos, $vEko, $vFis, $vLing);
        $this->assertEqualsWithDelta(0.6285, $vTotal, 0.0001);

        $this->expectException(InvalidArgumentException::class);
        $service->calculateTotalVulnerability($vSos, $vEko, $vFis, $vLing, [
            'sosial' => 40,
            'ekonomi' => 25,
            'fisik' => 25,
            'lingkungan' => 5, // sums to 95% != 100%
        ]);
    }

    public function test_agriculture_prevents_division_by_zero_and_validates_saw_weights(): void
    {
        $agri = new AgricultureAnalyticsService;

        $this->assertSame(0.0, $agri->calculateProductivity(1500.0, 0.0));
        $this->assertSame(6.5, $agri->calculateProductivity(650.0, 100.0));

        $lq = $agri->calculateLocationQuotient(500, 1000, 2000, 10000);
        $this->assertSame(2.5, $lq);
        $this->assertSame('Basis', $agri->classifyBasisStatus($lq));
        $this->assertSame('Non-Basis', $agri->classifyBasisStatus(1.0));

        $saw = $agri->calculateSawSuitability(0.8, 0.9, 0.7, [
            'produktivitas' => 45,
            'irigasi' => 30,
            'curah_hujan' => 25,
        ]);
        $this->assertEqualsWithDelta(0.805, $saw, 0.0001);

        $this->expectException(InvalidArgumentException::class);
        $agri->calculateSawSuitability(0.8, 0.9, 0.7, [
            'produktivitas' => 50,
            'irigasi' => 30,
            'curah_hujan' => 25, // sums to 105%
        ]);
    }

    public function test_spatial_coordinate_bva_and_metric_area(): void
    {
        $spatial = new SpatialEngine;

        $this->assertTrue($spatial->isValidCoordinate(180.0, 90.0));
        $this->assertTrue($spatial->isValidCoordinate(-180.0, -90.0));
        $this->assertFalse($spatial->isValidCoordinate(180.001, 0.0));
        $this->assertFalse($spatial->isValidCoordinate(0.0, -90.001));

        // 0.09 deg x 0.11 deg box around Jombang (~10km x 12km = ~12,000 ha)
        $geom = [
            'type' => 'Polygon',
            'coordinates' => [[[112.12, -7.42], [112.21, -7.42], [112.21, -7.53], [112.12, -7.53], [112.12, -7.42]]],
        ];
        $areaHa = $spatial->computeAreaHectares($geom, 32749);
        $this->assertGreaterThan(10000.0, $areaHa);
        $this->assertLessThan(15000.0, $areaHa);
    }
}
