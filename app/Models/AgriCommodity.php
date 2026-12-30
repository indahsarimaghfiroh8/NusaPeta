<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'kode_komoditas',
    'nama_komoditas',
    'kategori',
])]
class AgriCommodity extends Model
{
    public function productionStats(): HasMany
    {
        return $this->hasMany(AgriProductionStat::class, 'commodity_id');
    }
}
