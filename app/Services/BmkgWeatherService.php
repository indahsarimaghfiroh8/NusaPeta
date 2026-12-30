<?php

namespace App\Services;

use App\Models\BmkgWeatherCache;
use Illuminate\Support\Facades\Http;

class BmkgWeatherService
{
    private const TTL_HOURS = 6;

    /**
     * Fetch 3-day micro-weather forecast by Kemendagri adm4 code with 6-hour backend cache.
     *
     * @return array<string, mixed>
     */
    public function getForecastByAdm4(string $kodeKemendagri, bool $forceRefresh = false): array
    {
        $cached = BmkgWeatherCache::find($kodeKemendagri);

        if (! $forceRefresh && $cached !== null && $cached->expires_at->isFuture()) {
            return [
                'source' => 'cache',
                'kode_kemendagri' => $kodeKemendagri,
                'fetched_at' => $cached->fetched_at->toIso8601String(),
                'expires_at' => $cached->expires_at->toIso8601String(),
                'forecast' => $cached->payload_json,
            ];
        }

        $payload = $this->fetchFromBmkgApi($kodeKemendagri) ?? $this->buildFallbackForecast($kodeKemendagri);
        $now = now();
        $expiresAt = $now->copy()->addHours(self::TTL_HOURS);

        BmkgWeatherCache::updateOrCreate(
            ['kode_kemendagri' => $kodeKemendagri],
            [
                'payload_json' => $payload,
                'fetched_at' => $now,
                'expires_at' => $expiresAt,
            ]
        );

        return [
            'source' => $payload['mode'] ?? 'live_bmkg',
            'kode_kemendagri' => $kodeKemendagri,
            'fetched_at' => $now->toIso8601String(),
            'expires_at' => $expiresAt->toIso8601String(),
            'forecast' => $payload,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchFromBmkgApi(string $adm4): ?array
    {
        try {
            $response = Http::timeout(3)
                ->acceptJson()
                ->get('https://api.bmkg.go.id/publik/prakiraan-cuaca', ['adm4' => $adm4]);

            if (! $response->successful()) {
                return null;
            }

            $json = $response->json();
            $days = [];
            $cuacaGroups = $json['data'][0]['cuaca'] ?? [];

            foreach (array_slice($cuacaGroups, 0, 3) as $dayIdx => $slots) {
                $mid = $slots[(int) floor(count($slots) / 2)] ?? ($slots[0] ?? null);
                if (! is_array($mid)) {
                    continue;
                }
                $days[] = [
                    'hari' => now()->addDays($dayIdx)->translatedFormat('D, d M'),
                    'cuaca' => $mid['weather_desc'] ?? 'Berawan',
                    'suhu_c' => (int) ($mid['t'] ?? 29),
                    'kelembapan_pct' => (int) ($mid['hu'] ?? 78),
                    'angin_kmj' => (float) ($mid['ws'] ?? 12.0),
                    'curah_hujan_mm' => (float) ($mid['tp'] ?? 0.0),
                ];
            }

            if (empty($days)) {
                return null;
            }

            return [
                'mode' => 'live_bmkg',
                'lokasi' => $json['lokasi']['desa'] ?? $adm4,
                'days' => $days,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Deterministic fallback when BMKG API is rate-limited or offline.
     *
     * @return array<string, mixed>
     */
    private function buildFallbackForecast(string $adm4): array
    {
        $seed = abs(crc32($adm4));
        $conditions = [
            ['cuaca' => 'Hujan Ringan', 'suhu' => 27, 'hu' => 84, 'ws' => 14.2, 'tp' => 12.4],
            ['cuaca' => 'Berawan Tebal', 'suhu' => 29, 'hu' => 78, 'ws' => 11.5, 'tp' => 3.2],
            ['cuaca' => 'Hujan Sedang', 'suhu' => 26, 'hu' => 88, 'ws' => 18.6, 'tp' => 28.5],
            ['cuaca' => 'Cerah Berawan', 'suhu' => 31, 'hu' => 70, 'ws' => 9.8, 'tp' => 0.4],
        ];

        $days = [];
        for ($i = 0; $i < 3; $i++) {
            $c = $conditions[($seed + $i) % count($conditions)];
            $days[] = [
                'hari' => now()->addDays($i)->format('D, d M'),
                'cuaca' => $c['cuaca'],
                'suhu_c' => $c['suhu'],
                'kelembapan_pct' => $c['hu'],
                'angin_kmj' => $c['ws'],
                'curah_hujan_mm' => $c['tp'],
            ];
        }

        return [
            'mode' => 'cached_fallback',
            'lokasi' => $adm4,
            'days' => $days,
        ];
    }
}
