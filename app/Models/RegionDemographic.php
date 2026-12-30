<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'region_id',
    'tahun',
    'jumlah_penduduk',
    'luas_permukiman_km2',
    'rasio_jenis_kelamin',
    'rasio_kemiskinan',
    'rasio_umur_rentan',
    'rasio_disabilitas',
    'pdrb_juta_rp',
    'luas_lahan_prod_ha',
    'sumber_data',
])]
class RegionDemographic extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tahun' => 'integer',
            'jumlah_penduduk' => 'integer',
            'luas_permukiman_km2' => 'float',
            'rasio_jenis_kelamin' => 'float',
            'rasio_kemiskinan' => 'float',
            'rasio_umur_rentan' => 'float',
            'rasio_disabilitas' => 'float',
            'pdrb_juta_rp' => 'float',
            'luas_lahan_prod_ha' => 'float',
        ];
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(AdminBoundary::class, 'region_id');
    }
}
