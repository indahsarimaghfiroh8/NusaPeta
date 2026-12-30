<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'standard_id',
    'region_id',
    'nama_fasilitas',
    'kapasitas_layanan',
    'kondisi',
    'sumber_data',
    'atribut_tambahan',
    'lon',
    'lat',
])]
class PublicFacility extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kapasitas_layanan' => 'integer',
            'atribut_tambahan' => 'array',
            'lon' => 'float',
            'lat' => 'float',
        ];
    }

    public function standard(): BelongsTo
    {
        return $this->belongsTo(FacilityStandard::class, 'standard_id');
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(AdminBoundary::class, 'region_id');
    }
}
