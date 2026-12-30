<?php

namespace App\Services;

use InvalidArgumentException;

class DisasterRiskService
{
    /**
     * Perka BNPB No. 2 Tahun 2012 default vulnerability dimension weights.
     *
     * @var array<string, float>
     */
    public const DEFAULT_WEIGHTS = [
        'sosial' => 0.40,
        'ekonomi' => 0.25,
        'fisik' => 0.25,
        'lingkungan' => 0.10,
    ];

    /**
     * Calculate Social Vulnerability (V_sosial):
     * 0.60*Kepadatan + 0.10*Gender + 0.10*Miskin + 0.10*Umur + 0.10*Disabilitas
     */
    public function calculateSocialVulnerability(
        float $sKepadatan,
        float $sGender,
        float $sMiskin,
        float $sUmur,
        float $sDisabilitas
    ): float {
        $score = (0.60 * $sKepadatan)
            + (0.10 * $sGender)
            + (0.10 * $sMiskin)
            + (0.10 * $sUmur)
            + (0.10 * $sDisabilitas);

        return round($this->clamp01($score), 4);
    }

    /**
     * Calculate Economic Vulnerability (V_ekonomi): 0.60*Lahan + 0.40*PDRB
     */
    public function calculateEconomicVulnerability(float $sLahan, float $sPdrb): float
    {
        return round($this->clamp01((0.60 * $sLahan) + (0.40 * $sPdrb)), 4);
    }

    /**
     * Calculate Physical Vulnerability (V_fisik): 0.40*Rumah + 0.30*Fasum + 0.30*Faskritis
     */
    public function calculatePhysicalVulnerability(float $sRumah, float $sFasum, float $sFaskritis): float
    {
        return round($this->clamp01((0.40 * $sRumah) + (0.30 * $sFasum) + (0.30 * $sFaskritis)), 4);
    }

    /**
     * Calculate parameter-driven Environmental Vulnerability (V_lingkungan).
     * Each indicator: ['name' => string, 'weight' => float (0..100 or 0..1), 'score' => float (0..1)]
     *
     * @param  array<int, array{name: string, weight: float, score: float}>  $indicators
     */
    public function calculateEnvironmentalVulnerability(array $indicators): float
    {
        if (empty($indicators)) {
            return 0.0;
        }

        $totalWeight = array_sum(array_column($indicators, 'weight'));
        $isPercentage = $totalWeight > 1.5;

        if ($isPercentage && abs($totalWeight - 100.0) > 0.01) {
            throw new InvalidArgumentException('Total bobot indikator lingkungan harus tepat 100%.');
        }

        if (! $isPercentage && abs($totalWeight - 1.0) > 0.001) {
            throw new InvalidArgumentException('Total bobot indikator lingkungan harus tepat 1.0 (100%).');
        }

        $score = 0.0;
        foreach ($indicators as $indicator) {
            $w = $isPercentage ? ($indicator['weight'] / 100.0) : $indicator['weight'];
            $score += $w * $this->clamp01((float) $indicator['score']);
        }

        return round($this->clamp01($score), 4);
    }

    /**
     * Calculate Composite Vulnerability (V_total):
     * 0.40*V_sosial + 0.25*V_ekonomi + 0.25*V_fisik + 0.10*V_lingkungan
     *
     * @param  array<string, float>|null  $weights
     */
    public function calculateTotalVulnerability(
        float $vSosial,
        float $vEkonomi,
        float $vFisik,
        float $vLingkungan,
        ?array $weights = null
    ): float {
        $w = $weights ?? self::DEFAULT_WEIGHTS;
        $sum = ($w['sosial'] ?? 0) + ($w['ekonomi'] ?? 0) + ($w['fisik'] ?? 0) + ($w['lingkungan'] ?? 0);

        if ($sum > 1.5) {
            if (abs($sum - 100.0) > 0.01) {
                throw new InvalidArgumentException('Total bobot kerentanan harus tepat 100%.');
            }
            $w = array_map(static fn (float $v) => $v / 100.0, $w);
        } elseif (abs($sum - 1.0) > 0.001) {
            throw new InvalidArgumentException('Total bobot kerentanan harus tepat 100%.');
        }

        $total = ($w['sosial'] * $vSosial)
            + ($w['ekonomi'] * $vEkonomi)
            + ($w['fisik'] * $vFisik)
            + ($w['lingkungan'] * $vLingkungan);

        return round($this->clamp01($total), 4);
    }

    /**
     * BNPB Risk Index R = (H * V) / C, normalized and clamped to [0, 1].
     */
    public function calculateRiskIndex(float $hazard, float $vulnerability, float $capacity): float
    {
        $safeCapacity = max(0.10, min(1.0, $capacity));
        $raw = ($this->clamp01($hazard) * $this->clamp01($vulnerability)) / $safeCapacity;

        return round($this->clamp01($raw), 4);
    }

    /**
     * Classify normalized risk index (0-1) using strict InaRISK BNPB thresholds:
     * Rendah: 0 - 0.333 | Sedang: 0.334 - 0.666 | Tinggi: 0.667 - 1.0
     */
    public function classifyRisk(float $index): string
    {
        $rounded = round($index, 3);

        if ($rounded <= 0.333) {
            return 'Rendah';
        }

        if ($rounded <= 0.666) {
            return 'Sedang';
        }

        return 'Tinggi';
    }

    private function clamp01(float $value): float
    {
        return max(0.0, min(1.0, $value));
    }
}
