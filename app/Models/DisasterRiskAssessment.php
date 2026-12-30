<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'region_id',
    'jenis_bencana',
    'periode_kajian',
    'skor_bahaya',
    'skor_v_sosial',
    'skor_v_ekonomi',
    'skor_v_fisik',
    'skor_v_lingkungan',
    'skor_kerentanan',
    'skor_kapasitas',
    'indeks_risiko',
    'kelas_risiko',
    'jiwa_terpapar',
    'estimasi_rugi_rp',
    'bobot_config',
    'lingkungan_indicators',
])]
class DisasterRiskAssessment extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'skor_bahaya' => 'float',
            'skor_v_sosial' => 'float',
            'skor_v_ekonomi' => 'float',
            'skor_v_fisik' => 'float',
            'skor_v_lingkungan' => 'float',
            'skor_kerentanan' => 'float',
            'skor_kapasitas' => 'float',
            'indeks_risiko' => 'float',
            'jiwa_terpapar' => 'integer',
            'estimasi_rugi_rp' => 'float',
            'bobot_config' => 'array',
            'lingkungan_indicators' => 'array',
        ];
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(AdminBoundary::class, 'region_id');
    }
}
