<?php

namespace Database\Seeders;

use App\Models\AdminBoundary;
use App\Models\AgriCommodity;
use App\Models\AgriProductionStat;
use App\Models\BmkgWeatherCache;
use App\Models\DisasterRiskAssessment;
use App\Models\EtlSyncLog;
use App\Models\FacilityStandard;
use App\Models\HazardZone;
use App\Models\PublicFacility;
use App\Models\RegionDemographic;
use App\Models\SavedMapView;
use App\Models\User;
use App\Services\AgricultureAnalyticsService;
use App\Services\DisasterRiskService;
use App\Services\SpatialEngine;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class NusaPetaSeeder extends Seeder
{
    public function run(): void
    {
        $spatial = app(SpatialEngine::class);
        $disasterService = app(DisasterRiskService::class);
        $agriService = app(AgricultureAnalyticsService::class);

        // 1. Seed 3 RBAC Users
        $users = [
            [
                'name' => 'Warga Jombang',
                'email' => 'publik@nusapeta.id',
                'role' => 'publik',
                'instansi' => 'Masyarakat Umum',
                'password' => Hash::make('password'),
            ],
            [
                'name' => 'Analis Bappeda Jombang',
                'email' => 'analis@nusapeta.id',
                'role' => 'analis',
                'instansi' => 'Bappeda & BPBD Kab. Jombang',
                'password' => Hash::make('password'),
            ],
            [
                'name' => 'Admin Geospasial & ETL',
                'email' => 'admin@nusapeta.id',
                'role' => 'admin',
                'instansi' => 'Diskominfo & Tim SIG Kab. Jombang',
                'password' => Hash::make('password'),
            ],
        ];

        $userMap = [];
        foreach ($users as $u) {
            $userMap[$u['role']] = User::updateOrCreate(['email' => $u['email']], $u);
        }

        // 2. Build 4x3 contiguous grid of 12 Kecamatan in Kabupaten Jombang (EPSG:32749)
        // Grid coordinates: lon 112.12 -> 112.48 (4 cols), lat -7.42 -> -7.75 (3 rows)
        $cols = [112.12, 112.21, 112.30, 112.39, 112.48];
        $rows = [-7.42, -7.53, -7.64, -7.75];

        $kecamatanSpecs = [
            // Row 0 (Utara - Bengawan/Brantas & Perbukitan Kapur)
            ['row' => 0, 'col' => 0, 'nama' => 'Kec. Plandaan', 'kemendagri' => '35.17.16.2001', 'bps' => '3517160001', 'pop25' => 38400, 'permukiman' => 4.2, 'miskin' => 0.165, 'pdrb' => 640000, 'lahan' => 2850, 'banjir_h' => 0.58, 'kering_h' => 0.84, 'kapasitas' => 0.42, 'urban' => false],
            ['row' => 0, 'col' => 1, 'nama' => 'Kec. Ploso', 'kemendagri' => '35.17.15.2001', 'bps' => '3517150001', 'pop25' => 44800, 'permukiman' => 5.6, 'miskin' => 0.118, 'pdrb' => 1120000, 'lahan' => 2400, 'banjir_h' => 0.82, 'kering_h' => 0.52, 'kapasitas' => 0.58, 'urban' => true],
            ['row' => 0, 'col' => 2, 'nama' => 'Kec. Kabuh', 'kemendagri' => '35.17.17.2001', 'bps' => '3517170001', 'pop25' => 41200, 'permukiman' => 4.5, 'miskin' => 0.172, 'pdrb' => 610000, 'lahan' => 3100, 'banjir_h' => 0.34, 'kering_h' => 0.89, 'kapasitas' => 0.40, 'urban' => false],
            ['row' => 0, 'col' => 3, 'nama' => 'Kec. Kudu', 'kemendagri' => '35.17.18.2001', 'bps' => '3517180001', 'pop25' => 34900, 'permukiman' => 4.1, 'miskin' => 0.145, 'pdrb' => 720000, 'lahan' => 2950, 'banjir_h' => 0.62, 'kering_h' => 0.78, 'kapasitas' => 0.46, 'urban' => false],

            // Row 1 (Tengah - Koridor Perkotaan & Sungai Brantas/Gunting)
            ['row' => 1, 'col' => 0, 'nama' => 'Kec. Bandar Kedungmulyo', 'kemendagri' => '35.17.19.2001', 'bps' => '3517190001', 'pop25' => 52300, 'permukiman' => 6.1, 'miskin' => 0.132, 'pdrb' => 980000, 'lahan' => 3450, 'banjir_h' => 0.91, 'kering_h' => 0.38, 'kapasitas' => 0.48, 'urban' => false],
            ['row' => 1, 'col' => 1, 'nama' => 'Kec. Jombang', 'kemendagri' => '35.17.09.1001', 'bps' => '3517090001', 'pop25' => 142500, 'permukiman' => 14.8, 'miskin' => 0.082, 'pdrb' => 4250000, 'lahan' => 1950, 'banjir_h' => 0.79, 'kering_h' => 0.28, 'kapasitas' => 0.74, 'urban' => true],
            ['row' => 1, 'col' => 2, 'nama' => 'Kec. Peterongan', 'kemendagri' => '35.17.10.2001', 'bps' => '3517100001', 'pop25' => 68900, 'permukiman' => 8.4, 'miskin' => 0.095, 'pdrb' => 2180000, 'lahan' => 2700, 'banjir_h' => 0.74, 'kering_h' => 0.34, 'kapasitas' => 0.66, 'urban' => true],
            ['row' => 1, 'col' => 3, 'nama' => 'Kec. Mojoagung', 'kemendagri' => '35.17.12.2001', 'bps' => '3517120001', 'pop25' => 83400, 'permukiman' => 9.6, 'miskin' => 0.104, 'pdrb' => 2640000, 'lahan' => 2900, 'banjir_h' => 0.88, 'kering_h' => 0.32, 'kapasitas' => 0.56, 'urban' => true],

            // Row 2 (Selatan - Lumbung Padi & Lereng Anjasmoro)
            ['row' => 2, 'col' => 0, 'nama' => 'Kec. Perak', 'kemendagri' => '35.17.01.2001', 'bps' => '3517010001', 'pop25' => 56200, 'permukiman' => 6.8, 'miskin' => 0.112, 'pdrb' => 1340000, 'lahan' => 3600, 'banjir_h' => 0.71, 'kering_h' => 0.44, 'kapasitas' => 0.54, 'urban' => false],
            ['row' => 2, 'col' => 1, 'nama' => 'Kec. Diwek', 'kemendagri' => '35.17.08.2001', 'bps' => '3517080001', 'pop25' => 108400, 'permukiman' => 11.2, 'miskin' => 0.098, 'pdrb' => 2420000, 'lahan' => 3850, 'banjir_h' => 0.68, 'kering_h' => 0.36, 'kapasitas' => 0.62, 'urban' => true],
            ['row' => 2, 'col' => 2, 'nama' => 'Kec. Bareng', 'kemendagri' => '35.17.04.2001', 'bps' => '3517040001', 'pop25' => 57800, 'permukiman' => 6.4, 'miskin' => 0.138, 'pdrb' => 1150000, 'lahan' => 4100, 'banjir_h' => 0.42, 'kering_h' => 0.61, 'kapasitas' => 0.49, 'urban' => false],
            ['row' => 2, 'col' => 3, 'nama' => 'Kec. Wonosalam', 'kemendagri' => '35.17.05.2001', 'bps' => '3517050001', 'pop25' => 36100, 'permukiman' => 3.9, 'miskin' => 0.158, 'pdrb' => 780000, 'lahan' => 4350, 'banjir_h' => 0.29, 'kering_h' => 0.54, 'kapasitas' => 0.44, 'urban' => false],
        ];

        $regions = [];
        foreach ($kecamatanSpecs as $spec) {
            $minLon = $cols[$spec['col']];
            $maxLon = $cols[$spec['col'] + 1];
            $maxLat = $rows[$spec['row']];
            $minLat = $rows[$spec['row'] + 1];
            $midLon = round(($minLon + $maxLon) / 2, 6);
            $midLat = round(($minLat + $maxLat) / 2, 6);

            // MultiPolygon RFC 7946 [lon, lat] with 6-decimal precision
            $geometry = [
                'type' => 'MultiPolygon',
                'coordinates' => [[
                    [
                        [round($minLon, 6), round($maxLat, 6)],
                        [round($midLon, 6), round($maxLat, 6)],
                        [round($maxLon, 6), round($maxLat, 6)],
                        [round($maxLon, 6), round($midLat, 6)],
                        [round($maxLon, 6), round($minLat, 6)],
                        [round($midLon, 6), round($minLat, 6)],
                        [round($minLon, 6), round($minLat, 6)],
                        [round($minLon, 6), round($midLat, 6)],
                        [round($minLon, 6), round($maxLat, 6)],
                    ],
                ]],
            ];

            $simplified = [
                'type' => 'MultiPolygon',
                'coordinates' => [[
                    [
                        [round($minLon, 6), round($maxLat, 6)],
                        [round($maxLon, 6), round($maxLat, 6)],
                        [round($maxLon, 6), round($minLat, 6)],
                        [round($minLon, 6), round($minLat, 6)],
                        [round($minLon, 6), round($maxLat, 6)],
                    ],
                ]],
            ];

            $bbox = $spatial->computeBbox($geometry);
            $centroid = $spatial->computeCentroid($geometry);
            $luasHa = $spatial->computeAreaHectares($geometry, 32749);

            $region = AdminBoundary::updateOrCreate(
                ['kode_kemendagri' => $spec['kemendagri']],
                [
                    'level_admin' => 'kecamatan',
                    'kode_bps' => $spec['bps'],
                    'nama_wilayah' => $spec['nama'],
                    'utm_srid' => 32749,
                    'luas_ha' => $luasHa,
                    'geom_json' => json_encode($geometry),
                    'geom_simplified_json' => json_encode($simplified),
                    'centroid_lon' => $centroid['lon'],
                    'centroid_lat' => $centroid['lat'],
                    'bbox_min_lon' => $bbox['min_lon'],
                    'bbox_min_lat' => $bbox['min_lat'],
                    'bbox_max_lon' => $bbox['max_lon'],
                    'bbox_max_lat' => $bbox['max_lat'],
                ]
            );

            $regions[$spec['kemendagri']] = ['model' => $region, 'spec' => $spec];

            // 3. Seed Demographics (2024 & 2025)
            foreach ([2024 => 0.985, 2025 => 1.0] as $tahun => $factor) {
                RegionDemographic::updateOrCreate(
                    ['region_id' => $region->id, 'tahun' => $tahun],
                    [
                        'jumlah_penduduk' => (int) round($spec['pop25'] * $factor),
                        'luas_permukiman_km2' => $spec['permukiman'],
                        'rasio_jenis_kelamin' => 0.498,
                        'rasio_kemiskinan' => round($spec['miskin'] * ($tahun === 2024 ? 1.04 : 1.0), 4),
                        'rasio_umur_rentan' => $spec['urban'] ? 0.24 : 0.29,
                        'rasio_disabilitas' => 0.022,
                        'pdrb_juta_rp' => round($spec['pdrb'] * $factor, 2),
                        'luas_lahan_prod_ha' => $spec['lahan'],
                        'sumber_data' => 'BPS Kabupaten Jombang '.$tahun,
                    ]
                );
            }

            // 4. Seed Perka BNPB No. 2/2012 Disaster Risk Assessments (Banjir & Kekeringan, 2026-2030)
            $density = $spec['pop25'] / max(1.0, $spec['permukiman']);
            $sKepadatan = min(1.0, $density / 10000.0);
            $vSosial = $disasterService->calculateSocialVulnerability(
                $sKepadatan,
                0.50,
                min(1.0, $spec['miskin'] * 4.5),
                $spec['urban'] ? 0.55 : 0.68,
                0.35
            );
            $vEkonomi = $disasterService->calculateEconomicVulnerability(
                min(1.0, $spec['lahan'] / 4500.0),
                min(1.0, $spec['pdrb'] / 4500000.0)
            );
            $vFisik = $disasterService->calculatePhysicalVulnerability(
                $spec['urban'] ? 0.78 : 0.54,
                $spec['urban'] ? 0.72 : 0.48,
                $spec['urban'] ? 0.66 : 0.42
            );

            $envIndicators = $spec['urban']
                ? [
                    ['name' => 'Intensitas Curah Hujan', 'weight' => 25, 'score' => $spec['banjir_h']],
                    ['name' => 'Pengurangan Lahan Terbuka', 'weight' => 25, 'score' => 0.76],
                    ['name' => 'Ketinggian Topografi', 'weight' => 20, 'score' => 0.68],
                    ['name' => 'Jarak Bangunan dari Sungai', 'weight' => 20, 'score' => 0.72],
                    ['name' => 'Kondisi Drainase', 'weight' => 10, 'score' => 0.64],
                ]
                : [
                    ['name' => 'Ruang Terbuka Hijau / Hutan', 'weight' => 40, 'score' => 0.46],
                    ['name' => 'Kerapatan Vegetasi & Tutupan Lahan', 'weight' => 35, 'score' => 0.52],
                    ['name' => 'Jarak Sempadan Sungai', 'weight' => 25, 'score' => 0.58],
                ];
            $vLingkungan = $disasterService->calculateEnvironmentalVulnerability($envIndicators);
            $vTotal = $disasterService->calculateTotalVulnerability($vSosial, $vEkonomi, $vFisik, $vLingkungan);

            foreach (['banjir' => $spec['banjir_h'], 'kekeringan' => $spec['kering_h']] as $jenis => $hazardScore) {
                $riskIndex = $disasterService->calculateRiskIndex($hazardScore, $vTotal, $spec['kapasitas']);
                $riskClass = $disasterService->classifyRisk($riskIndex);
                $jiwaTerpapar = (int) round($spec['pop25'] * $hazardScore * 0.28);
                $rugiRp = round(($spec['pdrb'] * 1000000) * $riskIndex * 0.018, 2);

                DisasterRiskAssessment::updateOrCreate(
                    [
                        'region_id' => $region->id,
                        'jenis_bencana' => $jenis,
                        'periode_kajian' => '2026-2030',
                    ],
                    [
                        'skor_bahaya' => $hazardScore,
                        'skor_v_sosial' => $vSosial,
                        'skor_v_ekonomi' => $vEkonomi,
                        'skor_v_fisik' => $vFisik,
                        'skor_v_lingkungan' => $vLingkungan,
                        'skor_kerentanan' => $vTotal,
                        'skor_kapasitas' => $spec['kapasitas'],
                        'indeks_risiko' => $riskIndex,
                        'kelas_risiko' => $riskClass,
                        'jiwa_terpapar' => $jiwaTerpapar,
                        'estimasi_rugi_rp' => $rugiRp,
                        'bobot_config' => DisasterRiskService::DEFAULT_WEIGHTS,
                        'lingkungan_indicators' => $envIndicators,
                    ]
                );
            }

            // Pre-warm BMKG 3-day cache per kode_kemendagri (adm4)
            BmkgWeatherCache::updateOrCreate(
                ['kode_kemendagri' => $spec['kemendagri']],
                [
                    'payload_json' => [
                        'mode' => 'cached_bmkg_seed',
                        'lokasi' => $spec['nama'],
                        'days' => [
                            ['hari' => now()->format('D, d M'), 'cuaca' => $spec['banjir_h'] > 0.7 ? 'Hujan Sedang' : 'Berawan Tebal', 'suhu_c' => 27, 'kelembapan_pct' => 84, 'angin_kmj' => 14.5, 'curah_hujan_mm' => $spec['banjir_h'] > 0.7 ? 24.2 : 4.8],
                            ['hari' => now()->addDay()->format('D, d M'), 'cuaca' => 'Hujan Ringan', 'suhu_c' => 28, 'kelembapan_pct' => 81, 'angin_kmj' => 12.1, 'curah_hujan_mm' => 11.4],
                            ['hari' => now()->addDays(2)->format('D, d M'), 'cuaca' => 'Cerah Berawan', 'suhu_c' => 30, 'kelembapan_pct' => 73, 'angin_kmj' => 10.2, 'curah_hujan_mm' => 1.5],
                        ],
                    ],
                    'fetched_at' => now(),
                    'expires_at' => now()->addHours(6),
                ]
            );
        }

        // 5. Seed Hazard Zones (2 Flood zones along Brantas/Gunting corridor + 2 Drought zones in North hills)
        HazardZone::query()->delete();
        $hazardZones = [
            [
                'jenis_bencana' => 'banjir',
                'periode_kajian' => '2026-2030',
                'indeks_bahaya' => 0.86,
                'kelas_bahaya' => 'Tinggi',
                'parameter_json' => ['curah_hujan' => 'Tinggi (>2500mm)', 'kelerengan' => '0-3%', 'jenis_tanah' => 'Aluvial', 'elevasi_m' => 38, 'kerapatan_sungai' => 'Tinggi (DAS Brantas)'],
                'geom' => ['type' => 'MultiPolygon', 'coordinates' => [[[[112.13, -7.535], [112.29, -7.535], [112.29, -7.63], [112.13, -7.63], [112.13, -7.535]]]]],
            ],
            [
                'jenis_bencana' => 'banjir',
                'periode_kajian' => '2026-2030',
                'indeks_bahaya' => 0.81,
                'kelas_bahaya' => 'Tinggi',
                'parameter_json' => ['curah_hujan' => 'Tinggi', 'kelerengan' => '0-5%', 'jenis_tanah' => 'Aluvial', 'elevasi_m' => 44, 'kerapatan_sungai' => 'Tinggi (Kali Gunting)'],
                'geom' => ['type' => 'MultiPolygon', 'coordinates' => [[[[112.31, -7.54], [112.47, -7.54], [112.47, -7.63], [112.31, -7.63], [112.31, -7.54]]]]],
            ],
            [
                'jenis_bencana' => 'kekeringan',
                'periode_kajian' => '2026-2030',
                'indeks_bahaya' => 0.84,
                'kelas_bahaya' => 'Tinggi',
                'parameter_json' => ['curah_hujan' => 'Rendah (<1400mm)', 'tekstur_tanah' => 'Kapur / Grumusol', 'penggunaan_lahan' => 'Tegalan & Hutan Jati', 'kerapatan_vegetasi' => 'Sedang-Rendah'],
                'geom' => ['type' => 'MultiPolygon', 'coordinates' => [[[[112.13, -7.425], [112.47, -7.425], [112.47, -7.52], [112.13, -7.52], [112.13, -7.425]]]]],
            ],
        ];

        foreach ($hazardZones as $hz) {
            $bbox = $spatial->computeBbox($hz['geom']);
            HazardZone::create([
                'jenis_bencana' => $hz['jenis_bencana'],
                'periode_kajian' => $hz['periode_kajian'],
                'indeks_bahaya' => $hz['indeks_bahaya'],
                'kelas_bahaya' => $hz['kelas_bahaya'],
                'parameter_json' => $hz['parameter_json'],
                'geom_json' => json_encode($hz['geom']),
                'bbox_min_lon' => $bbox['min_lon'],
                'bbox_min_lat' => $bbox['min_lat'],
                'bbox_max_lon' => $bbox['max_lon'],
                'bbox_max_lat' => $bbox['max_lat'],
            ]);
        }

        // 6. Seed Agriculture Commodities & Production Stats (2024 & 2025)
        $commodities = [
            ['kode_komoditas' => 'PADI', 'nama_komoditas' => 'Padi Sawah', 'kategori' => 'Pangan'],
            ['kode_komoditas' => 'JAGUNG', 'nama_komoditas' => 'Jagung', 'kategori' => 'Pangan'],
            ['kode_komoditas' => 'KEDELAI', 'nama_komoditas' => 'Kedelai', 'kategori' => 'Pangan'],
            ['kode_komoditas' => 'TEBU', 'nama_komoditas' => 'Tebu Rakyat', 'kategori' => 'Perkebunan'],
            ['kode_komoditas' => 'CABAI', 'nama_komoditas' => 'Cabai Rawit', 'kategori' => 'Hortikultura'],
        ];

        $commModels = [];
        foreach ($commodities as $c) {
            $commModels[$c['kode_komoditas']] = AgriCommodity::updateOrCreate(
                ['kode_komoditas' => $c['kode_komoditas']],
                $c
            );
        }

        $agriProfiles = [
            '35.17.16.2001' => ['PADI' => [820, 4420], 'JAGUNG' => [1450, 9860], 'KEDELAI' => [320, 560], 'TEBU' => [210, 15200], 'CABAI' => [95, 760]],
            '35.17.15.2001' => ['PADI' => [1180, 7450], 'JAGUNG' => [680, 4420], 'KEDELAI' => [150, 255], 'TEBU' => [340, 26800], 'CABAI' => [65, 510]],
            '35.17.17.2001' => ['PADI' => [610, 3150], 'JAGUNG' => [1820, 12920], 'KEDELAI' => [480, 864], 'TEBU' => [180, 12900], 'CABAI' => [140, 1180]],
            '35.17.18.2001' => ['PADI' => [1260, 7680], 'JAGUNG' => [1150, 7590], 'KEDELAI' => [290, 510], 'TEBU' => [220, 16500], 'CABAI' => [85, 680]],
            '35.17.19.2001' => ['PADI' => [2480, 16860], 'JAGUNG' => [540, 3450], 'KEDELAI' => [240, 430], 'TEBU' => [190, 14600], 'CABAI' => [70, 540]],
            '35.17.09.1001' => ['PADI' => [1320, 8840], 'JAGUNG' => [310, 1980], 'KEDELAI' => [90, 155], 'TEBU' => [260, 21100], 'CABAI' => [45, 360]],
            '35.17.10.2001' => ['PADI' => [1890, 12660], 'JAGUNG' => [490, 3180], 'KEDELAI' => [180, 310], 'TEBU' => [310, 24800], 'CABAI' => [90, 740]],
            '35.17.12.2001' => ['PADI' => [2120, 14620], 'JAGUNG' => [520, 3390], 'KEDELAI' => [210, 380], 'TEBU' => [290, 23400], 'CABAI' => [110, 920]],
            '35.17.01.2001' => ['PADI' => [2640, 18210], 'JAGUNG' => [480, 3120], 'KEDELAI' => [260, 468], 'TEBU' => [240, 19200], 'CABAI' => [60, 480]],
            '35.17.08.2001' => ['PADI' => [2250, 15300], 'JAGUNG' => [640, 4220], 'KEDELAI' => [170, 295], 'TEBU' => [620, 52080], 'CABAI' => [125, 1050]],
            '35.17.04.2001' => ['PADI' => [1980, 13060], 'JAGUNG' => [920, 6160], 'KEDELAI' => [230, 414], 'TEBU' => [580, 47560], 'CABAI' => [240, 2160]],
            '35.17.05.2001' => ['PADI' => [960, 5760], 'JAGUNG' => [1120, 7390], 'KEDELAI' => [140, 238], 'TEBU' => [310, 23800], 'CABAI' => [360, 3420]],
        ];

        foreach ($agriProfiles as $kode => $commData) {
            $region = $regions[$kode]['model'];
            $spec = $regions[$kode]['spec'];

            foreach ($commData as $commCode => [$panenHa, $produksiTon]) {
                foreach ([2024 => 0.94, 2025 => 1.0] as $tahun => $factor) {
                    AgriProductionStat::updateOrCreate(
                        [
                            'region_id' => $region->id,
                            'commodity_id' => $commModels[$commCode]->id,
                            'tahun' => $tahun,
                        ],
                        [
                            'luas_tanam_ha' => round($panenHa * 1.06 * $factor, 2),
                            'luas_panen_ha' => round($panenHa * $factor, 2),
                            'produksi_ton' => round($produksiTon * $factor, 2),
                            'akses_irigasi' => $spec['kering_h'] > 0.7 ? 0.42 : ($spec['banjir_h'] > 0.7 ? 0.86 : 0.74),
                            'indeks_curah_hujan' => $spec['kering_h'] > 0.7 ? 0.48 : 0.82,
                        ]
                    );
                }
            }
        }

        $agriService->recalculateForYear(2024);
        $agriService->recalculateForYear(2025);

        // 7. Seed SNI 03-1733-2004 & Permen PU No. 5/2008 Facility Standards
        $standards = [
            ['jenis_fasilitas' => 'TK', 'sektor' => 'pendidikan', 'radius_sni_m' => 500, 'penduduk_pendukung' => 1250, 'luas_min_m2_jiwa' => null, 'satuan_kapasitas' => 'Ruang Kelas'],
            ['jenis_fasilitas' => 'SD', 'sektor' => 'pendidikan', 'radius_sni_m' => 1000, 'penduduk_pendukung' => 1600, 'luas_min_m2_jiwa' => null, 'satuan_kapasitas' => 'Ruang Kelas'],
            ['jenis_fasilitas' => 'SMP', 'sektor' => 'pendidikan', 'radius_sni_m' => 1000, 'penduduk_pendukung' => 4800, 'luas_min_m2_jiwa' => null, 'satuan_kapasitas' => 'Ruang Kelas'],
            ['jenis_fasilitas' => 'SMA', 'sektor' => 'pendidikan', 'radius_sni_m' => 3000, 'penduduk_pendukung' => 4800, 'luas_min_m2_jiwa' => null, 'satuan_kapasitas' => 'Ruang Kelas'],
            ['jenis_fasilitas' => 'Posyandu', 'sektor' => 'kesehatan', 'radius_sni_m' => 500, 'penduduk_pendukung' => 1250, 'luas_min_m2_jiwa' => null, 'satuan_kapasitas' => 'Kader/Unit'],
            ['jenis_fasilitas' => 'Pustu', 'sektor' => 'kesehatan', 'radius_sni_m' => 1500, 'penduduk_pendukung' => 30000, 'luas_min_m2_jiwa' => null, 'satuan_kapasitas' => 'Tenaga Medis'],
            ['jenis_fasilitas' => 'Puskesmas', 'sektor' => 'kesehatan', 'radius_sni_m' => 3000, 'penduduk_pendukung' => 120000, 'luas_min_m2_jiwa' => null, 'satuan_kapasitas' => 'Tempat Tidur/Poli'],
            ['jenis_fasilitas' => 'RS', 'sektor' => 'kesehatan', 'radius_sni_m' => 8000, 'penduduk_pendukung' => 240000, 'luas_min_m2_jiwa' => null, 'satuan_kapasitas' => 'Tempat Tidur (TT)'],
            ['jenis_fasilitas' => 'Musholla', 'sektor' => 'peribadatan', 'radius_sni_m' => 100, 'penduduk_pendukung' => 250, 'luas_min_m2_jiwa' => null, 'satuan_kapasitas' => 'Jamaah'],
            ['jenis_fasilitas' => 'Masjid Lingkungan', 'sektor' => 'peribadatan', 'radius_sni_m' => 1000, 'penduduk_pendukung' => 2500, 'luas_min_m2_jiwa' => null, 'satuan_kapasitas' => 'Jamaah'],
            ['jenis_fasilitas' => 'Masjid Kelurahan', 'sektor' => 'peribadatan', 'radius_sni_m' => 1500, 'penduduk_pendukung' => 30000, 'luas_min_m2_jiwa' => null, 'satuan_kapasitas' => 'Jamaah'],
            ['jenis_fasilitas' => 'Masjid Kecamatan', 'sektor' => 'peribadatan', 'radius_sni_m' => 3000, 'penduduk_pendukung' => 120000, 'luas_min_m2_jiwa' => null, 'satuan_kapasitas' => 'Jamaah'],
            ['jenis_fasilitas' => 'RTH', 'sektor' => 'rth', 'radius_sni_m' => 1000, 'penduduk_pendukung' => 30000, 'luas_min_m2_jiwa' => 0.300, 'satuan_kapasitas' => 'm² Taman'],
        ];

        $stdModels = [];
        foreach ($standards as $s) {
            $stdModels[$s['jenis_fasilitas']] = FacilityStandard::updateOrCreate(
                ['jenis_fasilitas' => $s['jenis_fasilitas']],
                $s
            );
        }

        // 8. Seed 32 Realistic Public Facilities (showing real urban bias in Jombang Kota/Peterongan/Diwek)
        PublicFacility::query()->delete();
        $facilitiesData = [
            // Rumah Sakit (RS)
            ['RS', '35.17.09.1001', 'RSUD Kabupaten Jombang', 410, 'Baik', 'Kemenkes', 112.2385, -7.5562],
            ['RS', '35.17.09.1001', 'RS Kristen Mojowarno / Cabang Kota', 165, 'Baik', 'Kemenkes', 112.2550, -7.5680],
            ['RS', '35.17.15.2001', 'RSUD Ploso', 120, 'Baik', 'Kemenkes', 112.2340, -7.4620],
            ['RS', '35.17.12.2001', 'RS PKU Muhammadiyah Mojoagung', 115, 'Baik', 'Kemenkes', 112.4210, -7.5720],

            // Puskesmas (showing urban concentration vs rural gaps)
            ['Puskesmas', '35.17.09.1001', 'Puskesmas Jelakombo', 32, 'Baik', 'Kemenkes', 112.2310, -7.5510],
            ['Puskesmas', '35.17.09.1001', 'Puskesmas Jabon', 28, 'Baik', 'Kemenkes', 112.2480, -7.5890],
            ['Puskesmas', '35.17.10.2001', 'Puskesmas Peterongan', 30, 'Baik', 'Kemenkes', 112.3340, -7.5620],
            ['Puskesmas', '35.17.12.2001', 'Puskesmas Mojoagung', 36, 'Baik', 'Kemenkes', 112.4320, -7.5810],
            ['Puskesmas', '35.17.08.2001', 'Puskesmas Cukir (Diwek)', 34, 'Baik', 'Kemenkes', 112.2420, -7.6680],
            ['Puskesmas', '35.17.01.2001', 'Puskesmas Perak', 24, 'Baik', 'Kemenkes', 112.1640, -7.6740],
            ['Puskesmas', '35.17.19.2001', 'Puskesmas Bandar Kedungmulyo', 22, 'Rusak Ringan', 'Kemenkes', 112.1590, -7.5820],
            ['Puskesmas', '35.17.15.2001', 'Puskesmas Bawangan Ploso', 26, 'Baik', 'Kemenkes', 112.2490, -7.4740],
            ['Puskesmas', '35.17.04.2001', 'Puskesmas Bareng', 20, 'Baik', 'Kemenkes', 112.3450, -7.6850],
            ['Puskesmas', '35.17.05.2001', 'Puskesmas Wonosalam', 16, 'Rusak Ringan', 'Kemenkes', 112.4350, -7.7020],

            // Sekolah (SD, SMP, SMA)
            ['SMA', '35.17.09.1001', 'SMAN 2 Jombang', 36, 'Baik', 'Dapodik', 112.2355, -7.5590],
            ['SMA', '35.17.09.1001', 'SMAN 3 Jombang', 30, 'Baik', 'Dapodik', 112.2260, -7.5710],
            ['SMA', '35.17.10.2001', 'SMAN Darul Ulum 2 Peterongan', 34, 'Baik', 'Dapodik', 112.3410, -7.5750],
            ['SMA', '35.17.12.2001', 'SMAN Mojoagung', 30, 'Baik', 'Dapodik', 112.4260, -7.5890],
            ['SMA', '35.17.15.2001', 'SMAN Ploso', 27, 'Baik', 'Dapodik', 112.2410, -7.4680],
            ['SMA', '35.17.08.2001', 'SMAN 1 Diwek / Tebuireng', 28, 'Baik', 'Dapodik', 112.2390, -7.6590],
            ['SMA', '35.17.04.2001', 'SMAN Bareng', 21, 'Baik', 'Dapodik', 112.3390, -7.6790],
            ['SMA', '35.17.19.2001', 'SMAN Bandar Kedungmulyo', 24, 'Baik', 'Dapodik', 112.1690, -7.5760],

            ['SMP', '35.17.09.1001', 'SMPN 1 Jombang', 30, 'Baik', 'Dapodik', 112.2330, -7.5540],
            ['SMP', '35.17.10.2001', 'SMPN 1 Peterongan', 27, 'Baik', 'Dapodik', 112.3290, -7.5690],
            ['SMP', '35.17.17.2001', 'SMPN 1 Kabuh', 18, 'Rusak Ringan', 'Dapodik', 112.3410, -7.4750],
            ['SMP', '35.17.16.2001', 'SMPN 1 Plandaan', 18, 'Baik', 'Dapodik', 112.1610, -7.4720],

            ['SD', '35.17.19.2001', 'SDN Banjarsari (Zona Banjir)', 12, 'Rusak Ringan', 'Dapodik', 112.1620, -7.5910],
            ['SD', '35.17.12.2001', 'SDN Kademangan Mojoagung', 14, 'Baik', 'Dapodik', 112.4180, -7.5690],

            // RTH & Masjid
            ['RTH', '35.17.09.1001', 'Alun-Alun & Kebon Ratu Jombang', 28500, 'Baik', 'Survei Lapangan', 112.2338, -7.5558],
            ['RTH', '35.17.12.2001', 'Taman Mojoagung', 12000, 'Baik', 'OSM', 112.4290, -7.5760],
            ['RTH', '35.17.10.2001', 'Taman Keplaksari Peterongan', 18400, 'Baik', 'Survei Lapangan', 112.3180, -7.5610],
            ['Masjid Kecamatan', '35.17.09.1001', 'Masjid Agung Baitul Mukminin', 3500, 'Baik', 'OSM', 112.2325, -7.5552],
        ];

        foreach ($facilitiesData as [$type, $kode, $nama, $cap, $kondisi, $sumber, $lon, $lat]) {
            PublicFacility::create([
                'standard_id' => $stdModels[$type]->id,
                'region_id' => $regions[$kode]['model']->id,
                'nama_fasilitas' => $nama,
                'kapasitas_layanan' => $cap,
                'kondisi' => $kondisi,
                'sumber_data' => $sumber,
                'lon' => $lon,
                'lat' => $lat,
            ]);
        }

        // 9. Seed Saved Map Views & ETL Sync Logs
        SavedMapView::query()->delete();
        SavedMapView::create([
            'user_id' => $userMap['analis']->id,
            'name' => 'Prioritas Risiko Banjir 2026–2030',
            'description' => 'Klasifikasi baku InaRISK BNPB (0.333 / 0.666) dengan overlay titik fasilitas kesehatan.',
            'config_json' => ['domain' => 'disaster', 'metric' => 'banjir', 'classification' => 'manual_bnpb', 'year' => 2025, 'showFacilities' => true, 'showInarisk' => false],
            'is_public' => true,
        ]);
        SavedMapView::create([
            'user_id' => $userMap['analis']->id,
            'name' => 'Sentra Komoditas Basis Padi (LQ > 1)',
            'description' => 'Zonasi Location Quotient komoditas Padi Sawah tahun 2025 di Kab. Jombang.',
            'config_json' => ['domain' => 'agriculture', 'metric' => 'nilai_lq', 'commodity' => 'PADI', 'classification' => 'manual_lq', 'year' => 2025, 'showFacilities' => false],
            'is_public' => true,
        ]);
        SavedMapView::create([
            'user_id' => $userMap['admin']->id,
            'name' => 'Ketimpangan Akses Puskesmas (2SFCA)',
            'description' => 'Analisis 2SFCA radius SNI 3.000 m untuk mendeteksi defisit wilayah perdesaan.',
            'config_json' => ['domain' => 'facilities', 'facility_type' => 'Puskesmas', 'method' => '2sfca', 'classification' => 'jenks', 'year' => 2025, 'showFacilities' => true],
            'is_public' => true,
        ]);

        EtlSyncLog::query()->delete();
        EtlSyncLog::create([
            'source' => 'BIG',
            'status' => 'success',
            'records_processed' => 12,
            'message' => 'Impor batas administrasi Kab. Jombang (EPSG:4326, UTM 32749, presisi 6 desimal) & bridging kode Kemendagri–BPS selesai.',
            'executed_by' => $userMap['admin']->id,
        ]);
        EtlSyncLog::create([
            'source' => 'BPS',
            'status' => 'success',
            'records_processed' => 120,
            'message' => 'Sinkronisasi demografi & produksi pertanian 2024–2025 melalui kode_bps berhasil.',
            'executed_by' => $userMap['admin']->id,
        ]);
        EtlSyncLog::create([
            'source' => 'BMKG',
            'status' => 'success',
            'records_processed' => 12,
            'message' => 'Cache prakiraan cuaca mikro 3 hari berbasis adm4 (TTL 6 jam) aktif.',
            'executed_by' => $userMap['admin']->id,
        ]);
    }
}
