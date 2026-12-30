<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'kode_kemendagri',
    'payload_json',
    'fetched_at',
    'expires_at',
])]
class BmkgWeatherCache extends Model
{
    protected $table = 'bmkg_weather_cache';

    protected $primaryKey = 'kode_kemendagri';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload_json' => 'array',
            'fetched_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }
}
