# Laporan Hasil Pengujian Black-Box Testing — Aplikasi WebGIS NusaPeta

## 1. Informasi Umum Pengujian

| Atribut | Keterangan |
| :--- | :--- |
| **Nama Aplikasi** | NusaPeta — WebGIS Interaktif Multi-Domain (Bencana, Pertanian, dan Fasilitas Publik) |
| **Tanggal Pengujian** | 30 Desember 2026 (Putaran 2 — Pasca Implementasi Login & RBAC Middleware) |
| **Metode Pengujian** | Black-Box Testing (*Equivalence Partitioning* & *Boundary Value Analysis / BVA*) |
| **Lingkungan Uji** | Laravel 13, PHP 8.3.38, SQLite (Skema PostGIS-Ready), PHPUnit 12.5 |
| **Berkas Pengujian Terkait** | `tests/Feature/BlackBoxTestingTest.php`, `tests/Feature/NusaPetaApiTest.php`, `tests/Unit/NusaPetaAnalyticsBvaTest.php` |
| **Ringkasan Hasil** | **26 Skenario Diuji** — **26 Lulus (PASS)**, **0 Gagal (FAIL)** (22 test otomatis, 172 asersi lulus) |

---

## 2. Tabel Hasil Pengujian Black-Box

| No | Fitur | Skenario Uji | Hasil yang Diharapkan | Hasil Aktual | Status |
| :---: | :--- | :--- | :--- | :--- | :---: |
| 1 | **Autentikasi — Halaman Login** | Mengakses halaman login melalui `GET /login`. | Menampilkan halaman formulir login (`HTTP 200`) beserta pilihan akun demo RBAC. | Mengembalikan `HTTP 200 OK` dan menampilkan form `Masuk ke NusaPeta WebGIS`. | **PASS** |
| 2 | **Autentikasi — Login Gagal** | Mengirim `POST /login` dengan email valid (`admin@nusapeta.id`) dan kata sandi salah. | Login ditolak, sesi tetap *guest*, dan menampilkan pesan error pada field `email`. | Sesi tetap *guest* dan mengembalikan session error pada `email`. | **PASS** |
| 3 | **Autentikasi — Login Berhasil** | Mengirim `POST /login` dengan kredensial valid (`admin@nusapeta.id` / `password`). | Pengguna terautentikasi dan diarahkan (*redirect*) ke halaman utama `/`. | Pengguna terautentikasi dan diarahkan ke `/` (`HTTP 302`). | **PASS** |
| 4 | **Autentikasi — Logout** | Mengirim `POST /logout` saat sesi aktif. | Sesi dihapus (*guest*) dan diarahkan kembali ke halaman utama `/`. | Sesi berhasil diakhiri (`guest`) dan diarahkan ke `/`. | **PASS** |
| 5 | **Proteksi RBAC — Guest (401)** | Mengakses endpoint mutasi (`POST /api/v1/facilities` dan `POST /api/v1/analysis/agriculture/saw`) tanpa login. | Sistem menolak akses dengan respons JSON `HTTP 401 Unauthorized`. | Mengembalikan `HTTP 401 Unauthorized` pada kedua endpoint. | **PASS** |
| 6 | **Proteksi RBAC — Peran Publik/Analis (403)** | Akun `publik` mengakses `POST /api/v1/analysis/agriculture/saw` & `POST /api/v1/admin/sync/agri_lq`; akun `analis` mengakses `POST /api/v1/admin/sync/agri_lq`. | Sistem menolak akses di luar wewenang peran dengan `HTTP 403 Forbidden`. | Seluruh percobaan akses lintas peran ditolak dengan `HTTP 403 Forbidden`. | **PASS** |
| 7 | **Tampilan Utama WebGIS** | Membuka `GET /` sebagai *guest* dan sebagai `admin`. | *Guest* melihat tombol `Masuk`, basemap `OpenStreetMap (Standar)`, dan rumus `R = (H × V) / C`; `admin` melihat nama pengguna dan tombol `Keluar`. | Seluruh elemen utama, basemap bebas API key, rumus `R = (H × V) / C`, dan status login tampil sesuai. | **PASS** |
| 8 | **Layer Choropleth Bencana** | Meminta data peta tematik banjir via `GET /api/v1/layers/disaster/choropleth?metric=banjir&year=2025`. | Mengembalikan GeoJSON `FeatureCollection` ber-CRS `EPSG:4326` berisi 12 poligon kecamatan dan *breaks* manual BNPB. | Mengembalikan `HTTP 200`, `FeatureCollection`, `EPSG:4326`, dan 12 fitur poligon lengkap. | **PASS** |
| 9 | **Layer Choropleth Pertanian** | Meminta data LQ komoditas Padi via `GET /api/v1/layers/agriculture/choropleth?commodity=PADI&metric=nilai_lq&year=2025`. | Mengembalikan GeoJSON 12 kecamatan berisi nilai LQ, produktivitas (ton/ha), dan status `Basis`/`Non-Basis`. | Mengembalikan `HTTP 200` dengan `domain: agriculture` dan 12 fitur lengkap. | **PASS** |
| 10 | **Layer Choropleth Fasilitas Publik** | Meminta peta aksesibilitas Puskesmas via `GET /api/v1/layers/facilities/choropleth?facility_type=Puskesmas&method=2sfca&year=2025`. | Mengembalikan GeoJSON 12 kecamatan berisi `accessibility_index`, `deficit_units`, dan ringkasan cakupan SNI 03-1733-2004. | Mengembalikan `HTTP 200` dengan `domain: facilities`, 12 fitur, dan skor 2SFCA. | **PASS** |
| 11 | **Validasi Domain Choropleth** | Meminta domain tidak dikenal `GET /api/v1/layers/unknown_domain/choropleth`. | Sistem menolak permintaan dengan `HTTP 422 Unprocessable Entity`. | Mengembalikan `HTTP 422` dengan pesan penolakan domain. | **PASS** |
| 12 | **BVA Klasifikasi Risiko BNPB** | Menguji ambang transisi skor risiko Perka BNPB No. 2/2012 pada `0.333`, `0.334`, `0.666`, dan `0.667`. | `0.333` = Rendah, `0.334` = Sedang, `0.666` = Sedang, `0.667` = Tinggi. | Seluruh nilai ambang diklasifikasikan tepat sesuai aturan InaRISK BNPB. | **PASS** |
| 13 | **BVA Bobot Kerentanan BNPB** | Menghitung kerentanan komposit dengan total bobot tidak sama dengan 100% (total 95%). | Sistem menolak perhitungan dan melempar pengecualian validasi. | Sistem melempar `InvalidArgumentException`. | **PASS** |
| 14 | **BVA Pembagian Nol Pertanian** | Menghitung produktivitas lahan ketika `luas_panen_ha = 0` dan `produksi_ton = 500`. | Tidak terjadi *division by zero*; mengembalikan `0.0`. | Mengembalikan `0.0` dengan aman tanpa error. | **PASS** |
| 15 | **Dynamic Weight Slider SAW (Invalid)** | Akun `analis` mengirim `POST /api/v1/analysis/agriculture/saw` dengan total bobot `90%`. | Sistem menolak dengan `HTTP 422` karena total bobot tidak tepat 100%. | Mengembalikan `HTTP 422` dengan pesan validasi bobot. | **PASS** |
| 16 | **Dynamic Weight Slider SAW (Valid)** | Akun `analis` mengirim `POST /api/v1/analysis/agriculture/saw` dengan total bobot `100%` (`45 + 30 + 25`). | Memperbarui skor SAW seluruh 60 data pertanian tahun 2025 (`HTTP 200`). | Mengembalikan `HTTP 200` dengan `records_updated: 60`. | **PASS** |
| 17 | **CRUD Fasilitas Publik — Read** | Mengambil daftar titik fasilitas via `GET /api/v1/facilities`. | Mengembalikan GeoJSON `FeatureCollection` berisi 32 titik fasilitas publik. | Mengembalikan `HTTP 200` berisi 32 fitur titik fasilitas. | **PASS** |
| 18 | **CRUD Fasilitas Publik — Create (BVA Invalid)** | Akun `admin` mengirim `POST /api/v1/facilities` dengan koordinat di luar batas (`lon: 185.0`, `lat: -95.0`). | Sistem menolak dengan `HTTP 422` dan error validasi pada `lon` dan `lat`. | Mengembalikan `HTTP 422` dengan error validasi tepat pada `lon` dan `lat`. | **PASS** |
| 19 | **CRUD Fasilitas Publik — Create (Valid)** | Akun `admin` menambahkan `Puskesmas Uji Kabuh` (`112.345, -7.475`, kapasitas `25`). | Data tersimpan di `public_facilities` dan mengembalikan `HTTP 201 Created`. | Mengembalikan `HTTP 201 Created` dan data terverifikasi di basis data. | **PASS** |
| 20 | **CRUD Fasilitas Publik — Delete** | Akun `admin` menghapus fasilitas uji melalui `DELETE /api/v1/facilities/{id}`. | Data terhapus dari basis data dan mengembalikan `HTTP 200 OK`. | Mengembalikan `HTTP 200 OK` dan data terhapus dari tabel `public_facilities`. | **PASS** |
| 21 | **CRUD Saved Map Views** | Membaca daftar (`GET /api/v1/saved-views`) lalu akun `analis` menyimpan tampilan baru (`POST /api/v1/saved-views`). | Jumlah awal 3, `POST` mengembalikan `HTTP 201`, lalu jumlah menjadi 4. | Jumlah awal 3, `POST` mengembalikan `HTTP 201`, dan pembacaan ulang menjadi 4. | **PASS** |
| 22 | **Simulator What-If 2SFCA (BVA Invalid)** | Mengirim `POST /api/v1/analysis/simulate-facility` dengan `lon: -181.0`, `lat: 91.0`, `capacity: 0`. | Sistem menolak dengan `HTTP 422` pada `lon`, `lat`, dan `capacity`. | Mengembalikan `HTTP 422` dengan error validasi pada ketiga field tersebut. | **PASS** |
| 23 | **Simulator What-If 2SFCA (Valid)** | Menempatkan calon Puskesmas kapasitas `30` di `112.345, -7.475`. | Mengembalikan `HTTP 200` dengan kenaikan skor rata-rata 2SFCA. | Mengembalikan `HTTP 200`; `avg_score_after` lebih tinggi dari `avg_score_before`. | **PASS** |
| 24 | **Cross-Domain Overlay & Hotspot** | Menjalankan `GET /api/v1/analysis/cross-overlay?hazard_type=banjir&target_domain=hotspots&min_risk=0.667`. | Mengembalikan ringkasan fasilitas terpapar, lahan basis terdampak, dan hotspot multi-risiko. | Mengembalikan `HTTP 200` dengan struktur `summary`, `exposed_facilities`, `exposed_agri`, dan `hotspots`. | **PASS** |
| 25 | **Profil Wilayah, BMKG & GPS Terdekat** | Menguji `GET /api/v1/regions/{kode}/profile` (valid & `99.99.99.9999`) serta `GET /api/v1/regions/nearest` (valid & `lon=200`). | Kode valid `200` (`kode_bps: 3517090001` + cuaca BMKG), invalid `404`; GPS valid `200`, invalid `422`. | Seluruh skenario valid & invalid mengembalikan status HTTP dan payload sesuai. | **PASS** |
| 26 | **Ekspor Data & Sinkronisasi ETL (Admin)** | Menguji `GET /api/v1/export/{csv|geojson|xlsx}` dan akun `admin` menjalankan `POST /api/v1/admin/sync/{agri_lq|2sfca_refresh|invalid_source}`. | `csv`/`geojson` `200`, `xlsx` `422`; sync valid `200`, sumber invalid `422`. | Seluruh skenario ekspor dan sinkronisasi ETL sesuai ekspektasi. | **PASS** |

---

## 3. Kesimpulan

Seluruh **26 skenario Black-Box Testing** (mencakup autentikasi Login/Logout, proteksi RBAC `401`/`403`, tampilan utama WebGIS, CRUD Fasilitas Publik & Saved Views, mesin analitik 3 domain, BVA koordinat & bobot, ekspor data, serta sinkronisasi ETL) **lulus 100% (26/26 PASS)**.
