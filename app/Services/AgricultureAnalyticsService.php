<?php

namespace App\Services;

use App\Models\AgriProductionStat;
use InvalidArgumentException;

class AgricultureAnalyticsService
{
    /**
     * Safe productivity calculation (ton/ha). Prevents division by zero when luas_panen_ha == 0.
     */
    public function calculateProductivity(float $produksiTon, float $luasPanenHa): float
    {
        if ($luasPanenHa <= 0.0) {
            return 0.0;
        }

        return round(max(0.0, $produksiTon) / $luasPanenHa, 3);
    }

    /**
     * Location Quotient: LQ_ij = (X_ij / X_j) / (X_i / X)
     */
    public function calculateLocationQuotient(float $xij, float $xj, float $xi, float $x): float
    {
        if ($xj <= 0.0 || $xi <= 0.0 || $x <= 0.0) {
            return 0.0;
        }

        $localShare = $xij / $xj;
        $refShare = $xi / $x;

        if ($refShare <= 0.0) {
            return 0.0;
        }

        return round($localShare / $refShare, 4);
    }

    public function classifyBasisStatus(float $lq): string
    {
        return $lq > 1.0 ? 'Basis' : 'Non-Basis';
    }

    /**
     * Dynamic-weight SAW suitability scoring (0-1).
     * Validates that weights sum to exactly 100% (or 1.0).
     *
     * @param  array{produktivitas: float, irigasi: float, curah_hujan: float}  $weights
     */
    public function calculateSawSuitability(
        float $normProduktivitas,
        float $aksesIrigasi,
        float $indeksCurahHujan,
        array $weights
    ): float {
        $wProd = (float) ($weights['produktivitas'] ?? 0);
        $wIrig = (float) ($weights['irigasi'] ?? 0);
        $wHujan = (float) ($weights['curah_hujan'] ?? 0);
        $sum = $wProd + $wIrig + $wHujan;

        if ($sum > 1.5) {
            if (abs($sum - 100.0) > 0.01) {
                throw new InvalidArgumentException('Total persentase bobot kesesuaian pertanian harus tepat 100%.');
            }
            $wProd /= 100.0;
            $wIrig /= 100.0;
            $wHujan /= 100.0;
        } elseif (abs($sum - 1.0) > 0.001) {
            throw new InvalidArgumentException('Total bobot kesesuaian pertanian harus tepat 100%.');
        }

        $score = ($wProd * max(0.0, min(1.0, $normProduktivitas)))
            + ($wIrig * max(0.0, min(1.0, $aksesIrigasi)))
            + ($wHujan * max(0.0, min(1.0, $indeksCurahHujan)));

        return round(max(0.0, min(1.0, $score)), 4);
    }

    /**
     * Recalculate LQ, Basis status, productivity, and SAW suitability for all records in a given year.
     *
     * @param  array{produktivitas: float, irigasi: float, curah_hujan: float}|null  $weights
     */
    public function recalculateForYear(int $tahun, ?array $weights = null): int
    {
        $weights ??= ['produktivitas' => 45.0, 'irigasi' => 30.0, 'curah_hujan' => 25.0];
        $stats = AgriProductionStat::where('tahun', $tahun)->get();

        if ($stats->isEmpty()) {
            return 0;
        }

        $totalAll = (float) $stats->sum('produksi_ton');
        $byRegion = $stats->groupBy('region_id')->map(static fn ($g) => (float) $g->sum('produksi_ton'));
        $byCommodity = $stats->groupBy('commodity_id')->map(static fn ($g) => (float) $g->sum('produksi_ton'));
        $maxProdByComm = $stats->groupBy('commodity_id')->map(function ($g) {
            return (float) $g->max(fn (AgriProductionStat $s) => $this->calculateProductivity($s->produksi_ton, $s->luas_panen_ha));
        });

        $updated = 0;
        foreach ($stats as $stat) {
            $prod = $this->calculateProductivity($stat->produksi_ton, $stat->luas_panen_ha);
            $lq = $this->calculateLocationQuotient(
                $stat->produksi_ton,
                $byRegion[$stat->region_id] ?? 0.0,
                $byCommodity[$stat->commodity_id] ?? 0.0,
                $totalAll
            );
            $maxProd = $maxProdByComm[$stat->commodity_id] ?? 1.0;
            $normProd = $maxProd > 0 ? ($prod / $maxProd) : 0.0;
            $saw = $this->calculateSawSuitability($normProd, $stat->akses_irigasi, $stat->indeks_curah_hujan, $weights);

            $stat->update([
                'produktivitas_ton_ha' => $prod,
                'nilai_lq' => $lq,
                'status_basis' => $this->classifyBasisStatus($lq),
                'skor_kesesuaian' => $saw,
            ]);
            $updated++;
        }

        return $updated;
    }
}
