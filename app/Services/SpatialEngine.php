<?php

namespace App\Services;

class SpatialEngine
{
    private const EARTH_RADIUS_M = 6371000.0;

    public function isValidCoordinate(float $lon, float $lat): bool
    {
        return $lon >= -180.0 && $lon <= 180.0 && $lat >= -90.0 && $lat <= 90.0;
    }

    /**
     * Geodesic Haversine distance in meters between two EPSG:4326 points ([lon, lat]).
     */
    public function haversineDistanceMeters(float $lon1, float $lat1, float $lon2, float $lat2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return 2 * self::EARTH_RADIUS_M * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));
    }

    /**
     * Check whether point [lon, lat] lies inside a GeoJSON Polygon or MultiPolygon.
     *
     * @param  array<string, mixed>  $geometry
     */
    public function pointInPolygon(float $lon, float $lat, array $geometry): bool
    {
        $type = $geometry['type'] ?? '';
        $coords = $geometry['coordinates'] ?? [];

        if ($type === 'Polygon') {
            return $this->pointInRings($lon, $lat, $coords);
        }

        if ($type === 'MultiPolygon') {
            foreach ($coords as $polygonRings) {
                if ($this->pointInRings($lon, $lat, $polygonRings)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array<int, array<int, array{0: float, 1: float}>>  $rings
     */
    private function pointInRings(float $lon, float $lat, array $rings): bool
    {
        if (empty($rings)) {
            return false;
        }

        if (! $this->pointInLinearRing($lon, $lat, $rings[0])) {
            return false;
        }

        for ($i = 1, $count = count($rings); $i < $count; $i++) {
            if ($this->pointInLinearRing($lon, $lat, $rings[$i])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Ray-casting algorithm for a single linear ring [[lon, lat], ...].
     *
     * @param  array<int, array{0: float, 1: float}>  $ring
     */
    private function pointInLinearRing(float $lon, float $lat, array $ring): bool
    {
        $inside = false;
        $n = count($ring);

        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            $xi = (float) $ring[$i][0];
            $yi = (float) $ring[$i][1];
            $xj = (float) $ring[$j][0];
            $yj = (float) $ring[$j][1];

            $intersects = (($yi > $lat) !== ($yj > $lat))
                && ($lon < ($xj - $xi) * ($lat - $yi) / (($yj - $yi) ?: 1e-12) + $xi);

            if ($intersects) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    /**
     * Compute bounding box [min_lon, min_lat, max_lon, max_lat] for GeoJSON geometry.
     *
     * @param  array<string, mixed>  $geometry
     * @return array{min_lon: float, min_lat: float, max_lon: float, max_lat: float}
     */
    public function computeBbox(array $geometry): array
    {
        $points = $this->extractOuterPoints($geometry);
        if (empty($points)) {
            return ['min_lon' => 0.0, 'min_lat' => 0.0, 'max_lon' => 0.0, 'max_lat' => 0.0];
        }

        $lons = array_column($points, 0);
        $lats = array_column($points, 1);

        return [
            'min_lon' => round((float) min($lons), 6),
            'min_lat' => round((float) min($lats), 6),
            'max_lon' => round((float) max($lons), 6),
            'max_lat' => round((float) max($lats), 6),
        ];
    }

    /**
     * Compute centroid [lon, lat] of GeoJSON Polygon/MultiPolygon.
     *
     * @param  array<string, mixed>  $geometry
     * @return array{lon: float, lat: float}
     */
    public function computeCentroid(array $geometry): array
    {
        $points = $this->extractOuterPoints($geometry);
        if (empty($points)) {
            return ['lon' => 0.0, 'lat' => 0.0];
        }

        $count = count($points);
        $sumLon = array_sum(array_column($points, 0));
        $sumLat = array_sum(array_column($points, 1));

        return [
            'lon' => round($sumLon / $count, 6),
            'lat' => round($sumLat / $count, 6),
        ];
    }

    /**
     * Compute metric area in hectares using local metric projection (never raw EPSG:4326 degree^2).
     *
     * @param  array<string, mixed>  $geometry
     */
    public function computeAreaHectares(array $geometry, int $utmSrid = 32749): float
    {
        $rings = $this->extractOuterRings($geometry);
        $totalSqMeters = 0.0;

        foreach ($rings as $ring) {
            if (count($ring) < 3) {
                continue;
            }

            $avgLat = array_sum(array_column($ring, 1)) / count($ring);
            $metersPerDegLat = 111132.92 - 559.82 * cos(2 * deg2rad($avgLat)) + 1.175 * cos(4 * deg2rad($avgLat));
            $metersPerDegLon = 111412.84 * cos(deg2rad($avgLat)) - 93.5 * cos(3 * deg2rad($avgLat));

            $area = 0.0;
            $n = count($ring);
            for ($i = 0; $i < $n; $i++) {
                $j = ($i + 1) % $n;
                $x1 = $ring[$i][0] * $metersPerDegLon;
                $y1 = $ring[$i][1] * $metersPerDegLat;
                $x2 = $ring[$j][0] * $metersPerDegLon;
                $y2 = $ring[$j][1] * $metersPerDegLat;
                $area += ($x1 * $y2) - ($x2 * $y1);
            }

            $totalSqMeters += abs($area) / 2.0;
        }

        return round($totalSqMeters / 10000.0, 2);
    }

    /**
     * Compute choropleth class breaks using Manual, Jenks Natural Breaks, Quantile, or Equal Interval.
     *
     * @param  array<int, float>  $values
     * @param  array<int, float>|null  $manualBreaks
     * @return array<int, float>
     */
    public function classifyBreaks(array $values, string $method = 'jenks', int $classes = 4, ?array $manualBreaks = null): array
    {
        if ($method === 'manual_bnpb') {
            return [0.333, 0.666, 1.0];
        }

        if ($method === 'manual_lq') {
            return [0.75, 1.0, 1.5, 2.5];
        }

        if ($method === 'manual' && ! empty($manualBreaks)) {
            return $manualBreaks;
        }

        $clean = array_values(array_filter($values, static fn ($v) => is_numeric($v)));
        if (empty($clean)) {
            return [0.333, 0.666, 1.0];
        }

        sort($clean, SORT_NUMERIC);
        $count = count($clean);
        $k = max(2, min($classes, $count));

        if ($method === 'equal_interval') {
            $min = $clean[0];
            $max = $clean[$count - 1];
            if ($max <= $min) {
                return [round($min + 0.001, 4)];
            }
            $step = ($max - $min) / $k;
            $breaks = [];
            for ($i = 1; $i <= $k; $i++) {
                $breaks[] = round($min + ($step * $i), 4);
            }

            return $this->ensureStrictlyAscendingBreaks($breaks);
        }

        if ($method === 'quantile') {
            $breaks = [];
            for ($i = 1; $i <= $k; $i++) {
                $idx = (int) min($count - 1, ceil(($i / $k) * $count) - 1);
                $breaks[] = round((float) $clean[$idx], 4);
            }

            return $this->ensureStrictlyAscendingBreaks($breaks);
        }

        return $this->ensureStrictlyAscendingBreaks($this->jenksNaturalBreaks($clean, $k));
    }

    /**
     * Guarantee strictly ascending unique numeric breaks so MapLibre GL JS step expressions never fail.
     *
     * @param  array<int, float>  $breaks
     * @return array<int, float>
     */
    private function ensureStrictlyAscendingBreaks(array $breaks): array
    {
        $numeric = array_map(static fn ($v) => round((float) $v, 4), $breaks);
        sort($numeric, SORT_NUMERIC);
        $unique = array_values(array_unique($numeric));

        if (empty($unique)) {
            return [0.333, 0.666, 1.0];
        }

        return $unique;
    }

    /**
     * Fisher-Jenks optimal natural breaks algorithm.
     *
     * @param  array<int, float>  $sorted
     * @return array<int, float>
     */
    private function jenksNaturalBreaks(array $sorted, int $classes): array
    {
        $n = count($sorted);
        if ($n <= $classes) {
            return array_map(static fn (float $v) => round($v, 4), $sorted);
        }

        $lowerClassLimits = array_fill(0, $n + 1, array_fill(0, $classes + 1, 0));
        $varianceCombinations = array_fill(0, $n + 1, array_fill(0, $classes + 1, INF));

        for ($i = 1; $i <= $classes; $i++) {
            $lowerClassLimits[1][$i] = 1;
            $varianceCombinations[1][$i] = 0.0;
        }

        for ($l = 2; $l <= $n; $l++) {
            $sum = 0.0;
            $sumSquares = 0.0;
            $w = 0;

            for ($m = 1; $m <= $l; $m++) {
                $lowerClassLimit = $l - $m + 1;
                $val = $sorted[$lowerClassLimit - 1];
                $w++;
                $sum += $val;
                $sumSquares += $val * $val;
                $variance = $sumSquares - ($sum * $sum) / $w;

                $i4 = $lowerClassLimit - 1;
                if ($i4 !== 0) {
                    for ($j = 2; $j <= $classes; $j++) {
                        if ($varianceCombinations[$l][$j] >= ($variance + $varianceCombinations[$i4][$j - 1])) {
                            $lowerClassLimits[$l][$j] = $lowerClassLimit;
                            $varianceCombinations[$l][$j] = $variance + $varianceCombinations[$i4][$j - 1];
                        }
                    }
                }
            }

            $lowerClassLimits[$l][1] = 1;
            $varianceCombinations[$l][1] = $variance;
        }

        $k = $n;
        $breaks = array_fill(0, $classes, 0.0);
        $breaks[$classes - 1] = round($sorted[$n - 1], 4);

        for ($countNum = $classes; $countNum >= 2; $countNum--) {
            $idx = max(0, (int) $lowerClassLimits[$k][$countNum] - 2);
            $breaks[$countNum - 2] = round($sorted[$idx], 4);
            $k = max(1, (int) $lowerClassLimits[$k][$countNum] - 1);
        }

        return $breaks;
    }

    /**
     * @param  array<string, mixed>  $geometry
     * @return array<int, array<int, array{0: float, 1: float}>>
     */
    private function extractOuterRings(array $geometry): array
    {
        $type = $geometry['type'] ?? '';
        $coords = $geometry['coordinates'] ?? [];

        if ($type === 'Polygon' && isset($coords[0])) {
            return [$coords[0]];
        }

        if ($type === 'MultiPolygon') {
            $rings = [];
            foreach ($coords as $polygon) {
                if (isset($polygon[0])) {
                    $rings[] = $polygon[0];
                }
            }

            return $rings;
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $geometry
     * @return array<int, array{0: float, 1: float}>
     */
    private function extractOuterPoints(array $geometry): array
    {
        $points = [];
        foreach ($this->extractOuterRings($geometry) as $ring) {
            foreach ($ring as $pt) {
                $points[] = [(float) $pt[0], (float) $pt[1]];
            }
        }

        return $points;
    }
}
