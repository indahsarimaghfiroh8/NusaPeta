<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'jenis_fasilitas',
    'sektor',
    'radius_sni_m',
    'penduduk_pendukung',
    'luas_min_m2_jiwa',
    'satuan_kapasitas',
])]
class FacilityStandard extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'radius_sni_m' => 'integer',
            'penduduk_pendukung' => 'integer',
            'luas_min_m2_jiwa' => 'float',
        ];
    }

    public function facilities(): HasMany
    {
        return $this->hasMany(PublicFacility::class, 'standard_id');
    }
}
