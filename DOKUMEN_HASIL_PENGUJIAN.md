# Dokumen Hasil Pengujian Black-Box Testing — WebGIS NusaPeta

## 1. Informasi Pengujian

| Parameter | Detail |
| :--- | :--- |
| **Aplikasi** | NusaPeta — WebGIS Interaktif Multi-Domain (Kabupaten Jombang, `EPSG:32749`) |
| **Tanggal Pengujian** | 30 Desember 2026 |
| **Teknik Pengujian** | Black-Box Testing (*Equivalence Partitioning* & *Boundary Value Analysis / BVA*) |
| **Lingkungan Uji** | Laravel 13, PHP 8.3.38, SQLite (PostGIS-Ready), PHPUnit 12.5.12 |
| **Suite Uji Otomatis** | `tests/Feature/BlackBoxTestingTest.php`, `tests/Feature/NusaPetaApiTest.php`, `tests/Unit/NusaPetaAnalyticsBvaTest.php` |
| **Ringkasan Eksekusi** | **23 test otomatis, 292 asersi — 100% LULUS (PASS)** |

---

## 2. Temuan Error Selama Pengujian & Perbaikan yang Dilakukan

Selama audit Black-Box lintas seluruh tipe fasilitas dan interaksi frontend, ditemukan dan diperbaiki tiga celah berikut sebelum pengujian ulang final:

1. **Duplikasi Nilai *Breaks* Choropleth pada Fasilitas Jarang (`SD`, `RTH`, `Masjid Kecamatan`, `TK`):** Metode Jenks/Quantile menghasilkan batas duplikat (misalnya `[0, 0, ...]`) ketika mayoritas kecamatan bernilai `0`, yang memicu galat *strictly ascending* pada ekspresi `step` MapLibre GL JS.
   - **Perbaikan:** Ditambahkan normalisasi `ensureStrictlyAscendingBreaks()` di `app/Services/SpatialEngine.php` dan deduplikasi defensif pada `buildFillExpression()` di `public/js/nusapeta/app.js`.
2. **Penanganan Respons Error & Sesi pada Aksi Mutasi Frontend (`Saved Views`, `SAW`, `ETL Sync`, `Input Fasilitas`):** Permintaan `fetch()` sebelumnya belum menyertakan header `Accept: application/json` dan `credentials: 'same-origin'`, serta tombol *Simpan Tampilan* belum menampilkan pesan jika ditolak oleh middleware RBAC (`401`/`403`).
   - **Perbaikan:** Diperbarui di `public/js/nusapeta/app.js` agar seluruh mutasi mengirim `credentials: 'same-origin'`, header `Accept: application/json`, dan menampilkan umpan balik error yang jelas.
3. **Navigasi Peta pada Fitur Pencarian Kecamatan:** Memilih hasil pencarian sebelumnya hanya membuka panel profil tanpa memfokuskan kamera peta ke kecamatan terpilih.
   - **Perbaikan:** Ditambahkan `map.flyTo()` menuju centroid poligon terpilih menggunakan `turf.centroid()` di `public/js/nusapeta/app.js`.

---

## 3. Tabel Hasil Pengujian Black-Box

| No | Fitur | Skenario Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
| :---: | :--- | :--- | :--- | :--- | :---: |
| 1 | **Pencarian Wilayah** | Mencari kecamatan berdasarkan nama (`Jombang`), `kode_kemendagri`, atau `kode_bps` pada `#searchRegionInput` lalu memilih hasil. | Daftar hasil tersaring otomatis; saat diklik, peta melakukan `flyTo` ke centroid kecamatan dan membuka panel Profil Wilayah. | Pencarian menyaring dari `regionsCache` secara akurat, memfokuskan peta ke centroid kecamatan, dan membuka panel profil `Kec. Jombang`. | **PASS** |
| 2 | **Tab Bencana (Banjir & Kekeringan)** | Memilih `Banjir` dan `Kekeringan` pada Tab Bencana (`GET /api/v1/layers/disaster/choropleth`), menguji overlay poligon Zona Bahaya (`GET /api/v1/layers/hazard-zones`), serta memeriksa teks rumus `R = (H × V) / C`. | Mengembalikan 12 poligon GeoJSON `EPSG:4326` untuk banjir & kekeringan, poligon zona bahaya valid, dan teks rumus tampil rapi tanpa sintaks mentah. | Kedua jenis bencana dan zona bahaya mengembalikan `HTTP 200` dengan GeoJSON valid; teks `R = (H × V) / C` dan basemap OSM tampil bersih. | **PASS** |
| 3 | **BVA Klasifikasi Risiko BNPB** | Menguji ambang batas kelas risiko Perka BNPB No. 2/2012 tepat di nilai `0.333`, `0.334`, `0.666`, dan `0.667`, serta total bobot kerentanan `95%`. | `0.333` = Rendah, `0.334` = Sedang, `0.666` = Sedang, `0.667` = Tinggi; bobot `!= 100%` ditolak. | Seluruh nilai batas diklasifikasikan tepat dan bobot `95%` melempar `InvalidArgumentException`. | **PASS** |
| 4 | **Tab Tani (Komoditas, LQ & Produktivitas)** | Memilih seluruh 5 komoditas (`PADI`, `JAGUNG`, `KEDELAI`, `TEBU`, `CABAI`) untuk tahun `2024` & `2025` dengan indikator `nilai_lq` dan `produktivitas_ton_ha`, serta uji `luas_panen_ha = 0`. | Semua kombinasi mengembalikan 12 fitur GeoJSON dengan *breaks* menaik unik; `luas_panen_ha = 0` menghasilkan `0.0` tanpa error pembagian nol. | Seluruh 10 kombinasi komoditas-tahun mengembalikan `HTTP 200` dengan *breaks* unik; pembagian nol aman (`0.0`). | **PASS** |
| 5 | **Tab Tani — Dynamic Weight Slider (SAW)** | Mengirim `POST /api/v1/analysis/agriculture/saw` dengan bobot `90%` (invalid) dan `100%` (`45/30/25`, valid) menggunakan akun `analis`. | Total bobot `90%` ditolak `HTTP 422`; total `100%` berhasil memperbarui 60 baris skor kesesuaian SAW (`HTTP 200`). | Bobot `90%` ditolak `HTTP 422`; bobot `100%` sukses (`HTTP 200`, `records_updated: 60`). | **PASS** |
| 6 | **Tab Fasum (SNI, 2SFCA & E2SFCA)** | Menguji seluruh 8 jenis fasilitas (`Puskesmas`, `RS`, `SMA`, `SMP`, `SD`, `RTH`, `Masjid Kecamatan`, `TK`) pada 3 metode (`2sfca`, `e2sfca`, `sni_buffer`) dengan klasifikasi `jenks`. | Seluruh 24 kombinasi mengembalikan `HTTP 200` beserta skor aksesibilitas, defisit SNI, dan *breaks* menaik unik (aman untuk MapLibre). | Seluruh 24 kombinasi mengembalikan `HTTP 200` dan seluruh *breaks* terverifikasi unik tanpa duplikasi. | **PASS** |
| 7 | **Tab Fasum — Simulator What-If 2SFCA** | Mengirim `POST /api/v1/analysis/simulate-facility` dengan koordinat di luar batas (`lon: -181`, `lat: 91`, `capacity: 0`) dan koordinat valid (`112.345, -7.475`, kapasitas `30`). | Input di luar batas ditolak `HTTP 422`; input valid mengembalikan `HTTP 200` dengan kenaikan skor rata-rata 2SFCA (`avg_score_after > avg_score_before`). | Input invalid ditolak `HTTP 422` pada `lon`, `lat`, `capacity`; input valid sukses dengan peningkatan skor 2SFCA. | **PASS** |
| 8 | **Tab Irisan (Cross-Domain Overlay)** | Menjalankan `GET /api/v1/analysis/cross-overlay?hazard_type=banjir&target_domain=hotspots&min_risk=0.667`. | Mengembalikan ringkasan fasilitas terpapar, luas lahan pertanian basis terdampak, dan daftar hotspot multi-risiko. | Mengembalikan `HTTP 200` lengkap dengan `summary`, `exposed_facilities`, `exposed_agri`, dan `hotspots`. | **PASS** |
| 9 | **Profil Wilayah & Cuaca Mikro BMKG** | Mengakses `GET /api/v1/regions/35.17.09.1001/profile?year=2025` (valid) dan `99.99.99.9999` (tidak ada). | Kode valid mengembalikan profil 3 domain dengan `kode_kemendagri` & `kode_bps` terpisah, `jiwa_terpapar` terpisah dari `estimasi_rugi_rp`, dan cuaca 3 hari BMKG; kode invalid mengembalikan `HTTP 404`. | Kode valid mengembalikan `HTTP 200` (`kode_bps: 3517090001`, cuaca 3 hari BMKG); kode invalid mengembalikan `HTTP 404`. | **PASS** |
| 10 | **Lokasi GPS Saya (Nearest Lookup)** | Mengakses `GET /api/v1/regions/nearest?lon=112.2385&lat=-7.5562` (valid) dan `lon=200&lat=100` (invalid). | Titik valid mendeteksi `Kec. Jombang` (`35.17.09.1001`) beserta fasilitas terdekat; titik invalid ditolak `HTTP 422`. | Titik valid mengembalikan `HTTP 200` (`35.17.09.1001`); titik invalid ditolak `HTTP 422`. | **PASS** |
| 11 | **Dashboard Analitik & Komparasi** | Mengakses `GET /api/v1/dashboard/summary?year=2025` untuk memuat KPI, grafik komparasi 12 kecamatan, tabel prioritas, standar SNI, dan log ETL. | Mengembalikan `HTTP 200` berisi `totals`, 12 baris `comparison`, `commodities`, `facility_standards`, `saved_views`, dan `etl_logs`. | Mengembalikan `HTTP 200` dengan seluruh struktur data KPI, 12 kecamatan pembanding, dan log ETL lengkap. | **PASS** |
| 12 | **Ekspor Data (CSV, GeoJSON & Validasi)** | Mengunduh `GET /api/v1/export/csv?year=2025`, `GET /api/v1/export/geojson?year=2025`, dan format tidak didukung `GET /api/v1/export/xlsx`. | `csv` mengembalikan berkas CSV ber-header `kode_kemendagri,kode_bps`; `geojson` mengembalikan `FeatureCollection` 12 fitur; `xlsx` ditolak `HTTP 422`. | `csv` & `geojson` mengembalikan `HTTP 200` dengan isi valid; `xlsx` ditolak `HTTP 422`. | **PASS** |
| 13 | **Autentikasi Login, Logout & RBAC** | Menguji `GET /login`, `POST /login` (salah & benar), `POST /logout`, serta akses *guest* (`401`), `publik`/`analis` lintas wewenang (`403`), dan CRUD/ETL oleh `admin` (`200`/`201`). | Login/logout berfungsi normal; *guest* mendapat `401`, peran tidak berwenang mendapat `403`, dan `admin` sukses menjalankan CRUD fasilitas serta ETL sync. | Seluruh skenario autentikasi, proteksi `401`/`403`, CRUD fasilitas, *Saved Views*, dan ETL sync lulus sesuai ekspektasi. | **PASS** |

---

## 4. Kesimpulan

Seluruh fitur utama aplikasi **WebGIS NusaPeta** (Pencarian, Tab Bencana, Tab Tani, Tab Fasum & What-If Simulator, Tab Irisan Multi-Risiko, Profil Wilayah & Cuaca BMKG, Dashboard Analitik, Ekspor Data, serta Login & RBAC) telah diuji dengan metode Black-Box Testing, diperbaiki pada kasus tepi yang ditemukan, dan terverifikasi **100% PASS (23/23 test otomatis, 292 asersi lulus)**.
