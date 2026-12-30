<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'jenis_bencana',
    'periode_kajian',
    'indeks_bahaya',
    'kelas_bahaya',
    'parameter_json',
    'geom_json',
    'bbox_min_lon',
    'bbox_min_lat',
    'bbox_max_lon',
    'bbox_max_lat',
])]
class HazardZone extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'indeks_bahaya' => 'float',
            'parameter_json' => 'array',
            'bbox_min_lon' => 'float',
            'bbox_min_lat' => 'float',
            'bbox_max_lon' => 'float',
            'bbox_max_lat' => 'float',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getGeometry(): array
    {
        return json_decode($this->geom_json, true) ?? ['type' => 'MultiPolygon', 'coordinates' => []];
    }
}
