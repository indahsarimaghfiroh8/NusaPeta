<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdminBoundary;
use App\Models\AgriCommodity;
use App\Models\AgriProductionStat;
use App\Models\DisasterRiskAssessment;
use App\Models\EtlSyncLog;
use App\Models\FacilityStandard;
use App\Models\PublicFacility;
use App\Models\RegionDemographic;
use App\Models\SavedMapView;
use App\Services\AgricultureAnalyticsService;
use App\Services\BmkgWeatherService;
use App\Services\FacilityAccessibilityService;
use App\Services\SpatialEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminEtlController extends Controller
{
    public function __construct(
        public SpatialEngine $spatial,
        public BmkgWeatherService $bmkgService,
        public AgricultureAnalyticsService $agriService,
        public FacilityAccessibilityService $facilityService
    ) {}

    public function dashboardSummary(Request $request): JsonResponse
    {
        $year = (int) $request->integer('year', 2025);
        $regions = AdminBoundary::where('level_admin', 'kecamatan')->orderBy('nama_wilayah')->get();
        $demographics = RegionDemographic::where('tahun', $year)->get()->keyBy('region_id');
        $banjir = DisasterRiskAssessment::where('jenis_bencana', 'banjir')->where('periode_kajian', '2026-2030')->get()->keyBy('region_id');
        $kering = DisasterRiskAssessment::where('jenis_bencana', 'kekeringan')->where('periode_kajian', '2026-2030')->get()->keyBy('region_id');
        $padi = AgriCommodity::where('kode_komoditas', 'PADI')->first();
        $padiStats = $padi
            ? AgriProductionStat::where('commodity_id', $padi->id)->where('tahun', $year)->get()->keyBy('region_id')
            : collect();
        $puskesmasAccess = $this->facilityService->analyze('Puskesmas', '2sfca', null, $year);

        $comparison = [];
        foreach ($regions as $r) {
            $b = $banjir->get($r->id);
            $k = $kering->get($r->id);
            $p = $padiStats->get($r->id);
            $acc = $puskesmasAccess['regions'][$r->id] ?? null;
            $demo = $demographics->get($r->id);

            $comparison[] = [
                'kode_kemendagri' => $r->kode_kemendagri,
                'kode_bps' => $r->kode_bps,
                'nama_wilayah' => $r->nama_wilayah,
                'jumlah_penduduk' => $demo?->jumlah_penduduk ?? 0,
                'risiko_banjir' => $b?->indeks_risiko ?? 0,
                'kelas_banjir' => $b?->kelas_risiko ?? 'Rendah',
                'jiwa_terpapar_banjir' => $b?->jiwa_terpapar ?? 0,
                'estimasi_rugi_banjir_rp' => $b?->estimasi_rugi_rp ?? 0,
                'risiko_kekeringan' => $k?->indeks_risiko ?? 0,
                'lq_padi' => $p?->nilai_lq ?? 0,
                'produktivitas_padi' => $p?->produktivitas_ton_ha ?? 0,
                'skor_2sfca_puskesmas' => $acc['accessibility_index'] ?? 0,
                'defisit_puskesmas' => $acc['deficit_units'] ?? 0,
            ];
        }

        usort($comparison, static fn (array $a, array $b) => $b['risiko_banjir'] <=> $a['risiko_banjir']);

        return response()->json([
            'year' => $year,
            'totals' => [
                'total_regions' => $regions->count(),
                'total_population' => $demographics->sum('jumlah_penduduk'),
                'total_jiwa_terpapar_banjir' => $banjir->sum('jiwa_terpapar'),
                'total_estimasi_rugi_banjir_rp' => round((float) $banjir->sum('estimasi_rugi_rp'), 2),
                'total_facilities' => PublicFacility::count(),
                'high_risk_banjir_count' => $banjir->where('kelas_risiko', 'Tinggi')->count(),
                'high_risk_kering_count' => $kering->where('kelas_risiko', 'Tinggi')->count(),
            ],
            'commodities' => AgriCommodity::orderBy('id')->get(),
            'facility_standards' => FacilityStandard::orderBy('sektor')->orderBy('radius_sni_m')->get(),
            'comparison' => $comparison,
            'saved_views' => SavedMapView::latest()->get(),
            'etl_logs' => EtlSyncLog::latest()->limit(15)->get(),
        ]);
    }

    public function listFacilities(Request $request): JsonResponse
    {
        $query = PublicFacility::with(['standard', 'region'])->orderBy('id', 'desc');
        if ($request->filled('sektor')) {
            $sektor = $request->string('sektor')->toString();
            $query->whereHas('standard', static fn ($q) => $q->where('sektor', $sektor));
        }
        if ($request->filled('jenis_fasilitas')) {
            $jenis = $request->string('jenis_fasilitas')->toString();
            $query->whereHas('standard', static fn ($q) => $q->where('jenis_fasilitas', $jenis));
        }

        $facilities = $query->get();

        $features = $facilities->map(static fn (PublicFacility $f) => [
            'type' => 'Feature',
            'id' => 'fac-'.$f->id,
            'geometry' => ['type' => 'Point', 'coordinates' => [$f->lon, $f->lat]],
            'properties' => [
                'id' => $f->id,
                'nama_fasilitas' => $f->nama_fasilitas,
                'jenis_fasilitas' => $f->standard?->jenis_fasilitas,
                'sektor' => $f->standard?->sektor,
                'kapasitas_layanan' => $f->kapasitas_layanan,
                'satuan_kapasitas' => $f->standard?->satuan_kapasitas,
                'kondisi' => $f->kondisi,
                'sumber_data' => $f->sumber_data,
                'wilayah' => $f->region?->nama_wilayah,
                'lon' => $f->lon,
                'lat' => $f->lat,
            ],
        ])->values()->all();

        return response()->json([
            'type' => 'FeatureCollection',
            'metadata' => ['total' => count($features), 'crs' => 'EPSG:4326'],
            'features' => $features,
        ]);
    }

    public function storeFacility(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'jenis_fasilitas' => ['required', 'string', 'exists:facility_standards,jenis_fasilitas'],
            'nama_fasilitas' => ['required', 'string', 'max:180'],
            'kapasitas_layanan' => ['required', 'integer', 'min:1', 'max:500000'],
            'kondisi' => ['nullable', 'in:Baik,Rusak Ringan,Rusak Berat'],
            'sumber_data' => ['nullable', 'string', 'max:50'],
            'lon' => ['required', 'numeric', 'between:-180,180'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
        ]);

        $standard = FacilityStandard::where('jenis_fasilitas', $validated['jenis_fasilitas'])->firstOrFail();

        $regionId = null;
        foreach (AdminBoundary::where('level_admin', 'kecamatan')->get() as $region) {
            if ($this->spatial->pointInPolygon((float) $validated['lon'], (float) $validated['lat'], $region->getGeometryForZoom())) {
                $regionId = $region->id;
                break;
            }
        }

        $facility = PublicFacility::create([
            'standard_id' => $standard->id,
            'region_id' => $regionId,
            'nama_fasilitas' => $validated['nama_fasilitas'],
            'kapasitas_layanan' => $validated['kapasitas_layanan'],
            'kondisi' => $validated['kondisi'] ?? 'Baik',
            'sumber_data' => $validated['sumber_data'] ?? 'Survei Lapangan',
            'lon' => round((float) $validated['lon'], 6),
            'lat' => round((float) $validated['lat'], 6),
        ]);

        return response()->json([
            'message' => 'Fasilitas publik berhasil ditambahkan.',
            'data' => $facility->load(['standard', 'region']),
        ], 201);
    }

    public function destroyFacility(PublicFacility $facility): JsonResponse
    {
        $facility->delete();

        return response()->json(['message' => 'Fasilitas publik berhasil dihapus.']);
    }

    public function listSavedViews(): JsonResponse
    {
        return response()->json(['data' => SavedMapView::latest()->get()]);
    }

    public function storeSavedView(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'config_json' => ['required', 'array'],
        ]);

        $view = SavedMapView::create([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'config_json' => $validated['config_json'],
            'is_public' => true,
        ]);

        return response()->json(['message' => 'Tampilan peta tersimpan.', 'data' => $view], 201);
    }

    public function exportData(Request $request, string $format): Response
    {
        $year = (int) $request->integer('year', 2025);
        $regions = AdminBoundary::where('level_admin', 'kecamatan')->orderBy('nama_wilayah')->get();
        $demographics = RegionDemographic::where('tahun', $year)->get()->keyBy('region_id');
        $banjir = DisasterRiskAssessment::where('jenis_bencana', 'banjir')->where('periode_kajian', '2026-2030')->get()->keyBy('region_id');
        $kering = DisasterRiskAssessment::where('jenis_bencana', 'kekeringan')->where('periode_kajian', '2026-2030')->get()->keyBy('region_id');

        if ($format === 'geojson') {
            $features = $regions->map(static function (AdminBoundary $r) use ($demographics, $banjir, $kering) {
                $b = $banjir->get($r->id);
                $k = $kering->get($r->id);

                return [
                    'type' => 'Feature',
                    'id' => $r->kode_kemendagri,
                    'geometry' => $r->getGeometryForZoom(),
                    'properties' => [
                        'kode_kemendagri' => $r->kode_kemendagri,
                        'kode_bps' => $r->kode_bps,
                        'nama_wilayah' => $r->nama_wilayah,
                        'utm_srid' => $r->utm_srid,
                        'luas_ha' => $r->luas_ha,
                        'jumlah_penduduk' => $demographics->get($r->id)?->jumlah_penduduk ?? 0,
                        'indeks_risiko_banjir' => $b?->indeks_risiko ?? 0,
                        'kelas_risiko_banjir' => $b?->kelas_risiko ?? 'Rendah',
                        'jiwa_terpapar_banjir' => $b?->jiwa_terpapar ?? 0,
                        'indeks_risiko_kekeringan' => $k?->indeks_risiko ?? 0,
                    ],
                ];
            })->values()->all();

            return response(json_encode([
                'type' => 'FeatureCollection',
                'crs' => 'EPSG:4326',
                'features' => $features,
            ], JSON_PRETTY_PRINT), 200, [
                'Content-Type' => 'application/geo+json',
                'Content-Disposition' => 'attachment; filename="nusapeta-jombang-'.$year.'.geojson"',
            ]);
        }

        if ($format === 'csv') {
            $lines = ['kode_kemendagri,kode_bps,nama_wilayah,luas_ha,jumlah_penduduk,risiko_banjir,kelas_banjir,jiwa_terpapar_banjir,estimasi_rugi_banjir_rp,risiko_kekeringan'];
            foreach ($regions as $r) {
                $b = $banjir->get($r->id);
                $k = $kering->get($r->id);
                $demo = $demographics->get($r->id);
                $lines[] = implode(',', [
                    $r->kode_kemendagri,
                    $r->kode_bps,
                    '"'.$r->nama_wilayah.'"',
                    $r->luas_ha,
                    $demo?->jumlah_penduduk ?? 0,
                    $b?->indeks_risiko ?? 0,
                    $b?->kelas_risiko ?? 'Rendah',
                    $b?->jiwa_terpapar ?? 0,
                    $b?->estimasi_rugi_rp ?? 0,
                    $k?->indeks_risiko ?? 0,
                ]);
            }

            return response(implode("\n", $lines), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="nusapeta-jombang-'.$year.'.csv"',
            ]);
        }

        return response()->json(['message' => 'Format ekspor harus csv atau geojson.'], 422);
    }

    public function runSync(string $source): JsonResponse
    {
        if ($source === 'bmkg') {
            $regions = AdminBoundary::where('level_admin', 'kecamatan')->get();
            foreach ($regions as $r) {
                $this->bmkgService->getForecastByAdm4($r->kode_kemendagri, true);
            }
            $log = EtlSyncLog::create([
                'source' => 'BMKG',
                'status' => 'success',
                'records_processed' => $regions->count(),
                'message' => 'Pembaruan cache prakiraan cuaca 3 hari BMKG (adm4, TTL 6 jam) selesai.',
            ]);

            return response()->json(['message' => $log->message, 'log' => $log]);
        }

        if ($source === 'agri_lq') {
            $updated = $this->agriService->recalculateForYear(2025);
            $log = EtlSyncLog::create([
                'source' => 'BPS',
                'status' => 'success',
                'records_processed' => $updated,
                'message' => 'Rekalkulasi Location Quotient (LQ), produktivitas, dan SAW pertanian tahun 2025 selesai.',
            ]);

            return response()->json(['message' => $log->message, 'log' => $log]);
        }

        if ($source === '2sfca_refresh') {
            $res = $this->facilityService->analyze('Puskesmas', '2sfca', null, 2025);
            $log = EtlSyncLog::create([
                'source' => '2SFCA_Refresh',
                'status' => 'success',
                'records_processed' => count($res['regions']),
                'message' => 'Pra-komputasi indeks aksesibilitas 2SFCA & defisit SNI 03-1733-2004 diperbarui.',
            ]);

            return response()->json(['message' => $log->message, 'log' => $log]);
        }

        return response()->json(['message' => 'Sumber ETL tidak valid.'], 422);
    }
}
