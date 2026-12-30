<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'parent_id',
    'level_admin',
    'kode_kemendagri',
    'kode_bps',
    'nama_wilayah',
    'utm_srid',
    'luas_ha',
    'geom_json',
    'geom_simplified_json',
    'centroid_lon',
    'centroid_lat',
    'bbox_min_lon',
    'bbox_min_lat',
    'bbox_max_lon',
    'bbox_max_lat',
])]
class AdminBoundary extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'utm_srid' => 'integer',
            'luas_ha' => 'float',
            'centroid_lon' => 'float',
            'centroid_lat' => 'float',
            'bbox_min_lon' => 'float',
            'bbox_min_lat' => 'float',
            'bbox_max_lon' => 'float',
            'bbox_max_lat' => 'float',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function demographics(): HasMany
    {
        return $this->hasMany(RegionDemographic::class, 'region_id');
    }

    public function disasterRisks(): HasMany
    {
        return $this->hasMany(DisasterRiskAssessment::class, 'region_id');
    }

    public function agriProductionStats(): HasMany
    {
        return $this->hasMany(AgriProductionStat::class, 'region_id');
    }

    public function publicFacilities(): HasMany
    {
        return $this->hasMany(PublicFacility::class, 'region_id');
    }

    /**
     * Decode geometry GeoJSON array, selecting simplified version on lower zoom levels.
     *
     * @return array<string, mixed>
     */
    public function getGeometryForZoom(?float $zoom = null): array
    {
        $raw = ($zoom !== null && $zoom < 12.0 && ! empty($this->geom_simplified_json))
            ? $this->geom_simplified_json
            : $this->geom_json;

        return json_decode($raw, true) ?? ['type' => 'MultiPolygon', 'coordinates' => []];
    }
}
