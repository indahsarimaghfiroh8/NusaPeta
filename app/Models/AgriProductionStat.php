<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'region_id',
    'commodity_id',
    'tahun',
    'luas_tanam_ha',
    'luas_panen_ha',
    'produksi_ton',
    'produktivitas_ton_ha',
    'akses_irigasi',
    'indeks_curah_hujan',
    'nilai_lq',
    'status_basis',
    'skor_kesesuaian',
])]
class AgriProductionStat extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tahun' => 'integer',
            'luas_tanam_ha' => 'float',
            'luas_panen_ha' => 'float',
            'produksi_ton' => 'float',
            'produktivitas_ton_ha' => 'float',
            'akses_irigasi' => 'float',
            'indeks_curah_hujan' => 'float',
            'nilai_lq' => 'float',
            'skor_kesesuaian' => 'float',
        ];
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(AdminBoundary::class, 'region_id');
    }

    public function commodity(): BelongsTo
    {
        return $this->belongsTo(AgriCommodity::class, 'commodity_id');
    }
}
