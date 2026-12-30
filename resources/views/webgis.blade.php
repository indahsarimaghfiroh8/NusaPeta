<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>NusaPeta — WebGIS Multi-Domain (Bencana, Pertanian & Fasilitas Publik)</title>

    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://unpkg.com/maplibre-gl@5.1.0/dist/maplibre-gl.css" rel="stylesheet">
    <script src="https://unpkg.com/maplibre-gl@5.1.0/dist/maplibre-gl.js"></script>
    <script src="https://unpkg.com/@turf/turf@7.1.0/turf.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
    <link href="{{ asset('css/nusapeta.css') }}" rel="stylesheet">
</head>
<body class="bg-slate-950 text-slate-100 select-none">

    <!-- Top Navigation Bar -->
    <header class="fixed top-0 inset-x-0 z-30 h-14 glass-panel border-b border-slate-700/60 px-3 flex items-center justify-between gap-3">
        <div class="flex items-center gap-2.5 min-w-0">
            <div class="w-9 h-9 rounded-lg bg-gradient-to-br from-sky-500 to-emerald-500 flex items-center justify-center font-bold text-slate-950 shadow-lg shrink-0">
                NP
            </div>
            <div class="leading-tight truncate">
                <div class="font-semibold text-sm tracking-tight flex items-center gap-2">
                    <span>NusaPeta WebGIS</span>
                    <span class="hidden sm:inline-block text-[10px] px-1.5 py-0.5 rounded bg-sky-500/20 text-sky-300 border border-sky-500/30 font-medium">EPSG:32749 · Kab. Jombang</span>
                </div>
                <div class="text-[11px] text-slate-400 truncate">Single Spatial Core · Bencana (BNPB), Pertanian (LQ/SAW) & Fasilitas Publik (SNI/2SFCA)</div>
            </div>
        </div>

        <!-- Search & Actions -->
        <div class="flex items-center gap-2">
            <div class="relative hidden md:block">
                <input id="searchRegionInput" type="text" placeholder="Cari kecamatan / kode..."
                    class="w-48 lg:w-56 bg-slate-900/90 border border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-100 placeholder-slate-400 focus:outline-none focus:border-sky-500">
                <div id="searchResults" class="hidden absolute top-full mt-1 w-full glass-panel rounded-lg shadow-xl max-h-56 overflow-y-auto z-50 text-xs"></div>
            </div>

            <button id="btnMyLocation" title="Deteksi Lokasi GPS & Fasilitas Terdekat"
                class="px-2.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-xs font-medium flex items-center gap-1.5">
                <span>📍</span><span class="hidden lg:inline">Lokasi Saya</span>
            </button>

            <button id="btnOpenDashboard"
                class="px-2.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-xs font-medium flex items-center gap-1.5">
                <span>📊</span><span class="hidden lg:inline">Dashboard</span>
            </button>

            <button id="btnExportPng" title="Unduh Peta Statis (PNG)"
                class="px-2.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-xs font-medium">
                🖼️ <span class="hidden xl:inline">PNG</span>
            </button>

            <!-- Auth & RBAC Status -->
            @auth
                <div class="flex items-center gap-2 bg-slate-900/90 border border-slate-700 rounded-lg px-2.5 py-1">
                    <div class="text-[11px] leading-tight hidden sm:block">
                        <div class="font-medium text-white">{{ auth()->user()->name }}</div>
                        <div class="text-[10px] uppercase tracking-wider text-sky-300">{{ auth()->user()->role }}</div>
                    </div>
                    <form method="POST" action="{{ route('logout') }}" class="m-0">
                        @csrf
                        <button type="submit" class="px-2 py-0.5 rounded bg-rose-600/80 hover:bg-rose-500 text-white text-[11px] font-medium">
                            Keluar
                        </button>
                    </form>
                </div>
            @else
                <a href="{{ route('login') }}" class="px-3 py-1.5 rounded-lg bg-sky-600 hover:bg-sky-500 text-white text-xs font-medium">
                    Masuk
                </a>
            @endauth
        </div>
    </header>

    <!-- Fullscreen Map Canvas -->
    <main class="fixed inset-0 top-14">
        <div id="map"></div>

        <!-- Left Modular Sidebar -->
        <aside id="leftSidebar" class="absolute top-3 left-3 bottom-3 w-80 sm:w-[340px] z-20 glass-panel rounded-xl flex flex-col shadow-2xl overflow-hidden">
            <!-- Domain Tabs -->
            <div class="p-2 border-b border-slate-700/60 grid grid-cols-4 gap-1 text-[11px] font-medium">
                <button data-tab="disaster" class="tab-btn active py-1.5 px-1 rounded-lg border border-transparent text-center">🌊 Bencana</button>
                <button data-tab="agriculture" class="tab-btn py-1.5 px-1 rounded-lg border border-transparent text-center">🌾 Tani</button>
                <button data-tab="facilities" class="tab-btn py-1.5 px-1 rounded-lg border border-transparent text-center">🏥 Fasum</button>
                <button data-tab="overlay" class="tab-btn py-1.5 px-1 rounded-lg border border-transparent text-center role-analis">🔥 Irisan</button>
            </div>

            <!-- Admin Tab Pill (visible only for Admin role) -->
            <div id="adminTabBar" class="hidden px-2 pt-2">
                <button data-tab="admin" class="tab-btn w-full py-1.5 px-2 rounded-lg border border-amber-500/40 bg-amber-500/10 text-amber-300 text-xs font-medium">
                    ⚙️ Panel Admin Data, Survei & ETL
                </button>
            </div>

            <!-- Tab Contents -->
            <div class="flex-1 overflow-y-auto custom-scroll p-3 space-y-3 text-xs">

                <!-- TAB 1: DISASTER -->
                <section id="tab-disaster" class="tab-panel space-y-3">
                    <div class="p-2.5 rounded-lg bg-slate-900/70 border border-slate-800 space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-slate-200">Kajian Risiko Bencana</span>
                            <span class="text-[10px] px-1.5 py-0.5 rounded bg-slate-800 text-slate-300">Perka BNPB 2/2012</span>
                        </div>
                        <p class="text-[11px] text-slate-400">Siklus Kajian 5 Tahunan: <strong class="text-slate-200">2026–2030</strong>. Rumus: <span class="font-mono text-slate-200">R = (H × V) / C</span>.</p>
                        <div class="grid grid-cols-2 gap-1.5">
                            <button data-disaster="banjir" class="disaster-type-btn py-1.5 rounded-lg bg-sky-600 text-white font-medium">Banjir</button>
                            <button data-disaster="kekeringan" class="disaster-type-btn py-1.5 rounded-lg bg-slate-800 text-slate-300 hover:bg-slate-700 font-medium">Kekeringan</button>
                        </div>
                        <label class="flex items-center gap-2 pt-1 cursor-pointer">
                            <input id="toggleHazardZones" type="checkbox" class="rounded accent-sky-500" checked>
                            <span>Tampilkan Poligon Zona Bahaya</span>
                        </label>
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input id="toggleInarisk" type="checkbox" class="rounded accent-amber-500">
                            <span>Overlay Raster InaRISK BNPB <span class="text-[10px] text-slate-400">(gis.bnpb.go.id)</span></span>
                        </label>
                    </div>
                </section>

                <!-- TAB 2: AGRICULTURE -->
                <section id="tab-agriculture" class="tab-panel hidden space-y-3">
                    <div class="p-2.5 rounded-lg bg-slate-900/70 border border-slate-800 space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-slate-200">Zonasi Pertanian (LQ & SAW)</span>
                            <select id="agriYearSelect" class="bg-slate-800 border border-slate-700 rounded px-1.5 py-0.5 text-[11px]">
                                <option value="2025" selected>2025</option>
                                <option value="2024">2024</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-[11px] text-slate-400 mb-1">Komoditas Unggulan</label>
                            <select id="agriCommoditySelect" class="w-full bg-slate-800 border border-slate-700 rounded-lg px-2.5 py-1.5 text-xs">
                                <option value="PADI">Padi Sawah (Pangan)</option>
                                <option value="JAGUNG">Jagung (Pangan)</option>
                                <option value="KEDELAI">Kedelai (Pangan)</option>
                                <option value="TEBU">Tebu Rakyat (Perkebunan)</option>
                                <option value="CABAI">Cabai Rawit (Hortikultura)</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-[11px] text-slate-400 mb-1">Indikator Peta</label>
                            <select id="agriMetricSelect" class="w-full bg-slate-800 border border-slate-700 rounded-lg px-2.5 py-1.5 text-xs">
                                <option value="nilai_lq">Location Quotient (LQ &gt; 1 = Basis)</option>
                                <option value="produktivitas_ton_ha">Produktivitas Lahan (Ton/Ha)</option>
                                <option value="skor_kesesuaian">Kesesuaian Lahan Multikriteria (SAW)</option>
                            </select>
                        </div>

                        <!-- Dynamic Weight Slider (Analis+) -->
                        <div class="role-analis pt-2 border-t border-slate-800 space-y-2">
                            <div class="flex items-center justify-between">
                                <span class="font-medium text-emerald-300">Dynamic Weight Slider (SAW)</span>
                                <span id="sawTotalBadge" class="text-[10px] px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-300">Total: 100%</span>
                            </div>
                            <div class="space-y-1.5 text-[11px]">
                                <div>
                                    <div class="flex justify-between"><span>Produktivitas</span><span id="wProdVal">45%</span></div>
                                    <input id="wProd" type="range" min="0" max="100" value="45" class="w-full accent-emerald-500">
                                </div>
                                <div>
                                    <div class="flex justify-between"><span>Akses Irigasi</span><span id="wIrigVal">30%</span></div>
                                    <input id="wIrig" type="range" min="0" max="100" value="30" class="w-full accent-emerald-500">
                                </div>
                                <div>
                                    <div class="flex justify-between"><span>Curah Hujan</span><span id="wHujanVal">25%</span></div>
                                    <input id="wHujan" type="range" min="0" max="100" value="25" class="w-full accent-emerald-500">
                                </div>
                            </div>
                            <button id="btnRecalcSaw" class="w-full py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-medium">
                                Hitung Ulang Skor SAW
                            </button>
                        </div>
                    </div>
                </section>

                <!-- TAB 3: PUBLIC FACILITIES & 2SFCA -->
                <section id="tab-facilities" class="tab-panel hidden space-y-3">
                    <div class="p-2.5 rounded-lg bg-slate-900/70 border border-slate-800 space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-slate-200">Pemerataan Fasilitas Publik</span>
                            <span class="text-[10px] px-1.5 py-0.5 rounded bg-slate-800 text-slate-300">SNI 03-1733</span>
                        </div>

                        <div>
                            <label class="block text-[11px] text-slate-400 mb-1">Jenis Fasilitas</label>
                            <select id="facilityTypeSelect" class="w-full bg-slate-800 border border-slate-700 rounded-lg px-2.5 py-1.5 text-xs">
                                <option value="Puskesmas">Puskesmas (Radius 3.000 m)</option>
                                <option value="RS">Rumah Sakit (Radius 8.000 m · Standar WHO/Jatim)</option>
                                <option value="SMA">SMA (Radius 3.000 m)</option>
                                <option value="SMP">SMP (Radius 1.000 m)</option>
                                <option value="SD">SD (Radius 1.000 m)</option>
                                <option value="RTH">Ruang Terbuka Hijau (0,30 m²/jiwa)</option>
                                <option value="Masjid Kecamatan">Masjid Kecamatan (Radius 3.000 m)</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-[11px] text-slate-400 mb-1">Metode Analisis Aksesibilitas</label>
                            <select id="facilityMethodSelect" class="w-full bg-slate-800 border border-slate-700 rounded-lg px-2.5 py-1.5 text-xs">
                                <option value="2sfca">2SFCA (Luo &amp; Wang, 2003)</option>
                                <option value="e2sfca">Enhanced 2SFCA (Distance Decay)</option>
                                <option value="sni_buffer">SNI Radius Buffer Konvensional</option>
                            </select>
                        </div>

                        <div id="facilitySummaryBox" class="p-2 rounded bg-slate-950/70 border border-slate-800 text-[11px] space-y-1 text-slate-300"></div>

                        <!-- What-If Simulator (Analis+) -->
                        <div class="role-analis pt-2 border-t border-slate-800 space-y-2">
                            <div class="font-medium text-sky-300">🎯 Simulator "What-If" Fasilitas Baru</div>
                            <p class="text-[11px] text-slate-400">Klik tombol di bawah lalu klik lokasi calon fasilitas di peta untuk melihat perubahan skor 2SFCA.</p>
                            <div class="grid grid-cols-2 gap-1.5">
                                <input id="simLon" type="number" step="0.0001" placeholder="Lon (112.xx)" class="bg-slate-800 border border-slate-700 rounded px-2 py-1 text-[11px]">
                                <input id="simLat" type="number" step="0.0001" placeholder="Lat (-7.xx)" class="bg-slate-800 border border-slate-700 rounded px-2 py-1 text-[11px]">
                            </div>
                            <div class="flex items-center gap-1.5">
                                <input id="simCapacity" type="number" min="1" value="30" class="w-24 bg-slate-800 border border-slate-700 rounded px-2 py-1 text-[11px]" placeholder="Kapasitas">
                                <button id="btnPickSimCoord" class="flex-1 py-1 rounded bg-slate-800 hover:bg-slate-700 border border-sky-500/40 text-sky-300 text-[11px]">
                                    🖱️ Pilih Titik di Peta
                                </button>
                            </div>
                            <button id="btnRunSimulation" class="w-full py-1.5 rounded-lg bg-sky-600 hover:bg-sky-500 text-white font-medium">
                                Jalankan Simulasi What-If
                            </button>
                            <div id="simResultBox" class="hidden p-2 rounded-lg bg-sky-950/60 border border-sky-500/40 text-[11px] space-y-1"></div>
                        </div>
                    </div>
                </section>

                <!-- TAB 4: CROSS-DOMAIN OVERLAY & HOTSPOTS -->
                <section id="tab-overlay" class="tab-panel hidden space-y-3">
                    <div class="p-2.5 rounded-lg bg-slate-900/70 border border-slate-800 space-y-2.5">
                        <div class="font-semibold text-rose-300">Detektor Irisan Multi-Risiko</div>
                        <p class="text-[11px] text-slate-400">Tumpangsusun lintas 3 domain untuk menemukan hotspot prioritas intervensi.</p>
                        <div class="grid grid-cols-2 gap-1.5">
                            <select id="overlayHazardSelect" class="bg-slate-800 border border-slate-700 rounded px-2 py-1 text-[11px]">
                                <option value="banjir">Bahaya Banjir</option>
                                <option value="kekeringan">Bahaya Kekeringan</option>
                            </select>
                            <select id="overlayMinRiskSelect" class="bg-slate-800 border border-slate-700 rounded px-2 py-1 text-[11px]">
                                <option value="0.667">Risiko Tinggi (&gt; 0.666)</option>
                                <option value="0.334">Sedang–Tinggi (&gt; 0.333)</option>
                            </select>
                        </div>
                        <button id="btnRunCrossOverlay" class="w-full py-1.5 rounded-lg bg-rose-600 hover:bg-rose-500 text-white font-medium">
                            Analisis Irisan 3 Domain
                        </button>
                        <div id="crossOverlayResults" class="space-y-2 text-[11px]"></div>
                    </div>
                </section>

                <!-- TAB 5: ADMIN DATA & ETL -->
                <section id="tab-admin" class="tab-panel hidden space-y-3">
                    <div class="p-2.5 rounded-lg bg-slate-900/70 border border-amber-500/30 space-y-2">
                        <div class="font-semibold text-amber-300">Sinkronisasi ETL & Cache</div>
                        <div class="grid grid-cols-1 gap-1.5">
                            <button data-sync="bmkg" class="btn-etl-sync py-1.5 px-2.5 rounded bg-slate-800 hover:bg-slate-700 border border-slate-700 text-left">🌦️ Segarkan Cache BMKG (adm4 · TTL 6j)</button>
                            <button data-sync="agri_lq" class="btn-etl-sync py-1.5 px-2.5 rounded bg-slate-800 hover:bg-slate-700 border border-slate-700 text-left">🌾 Rekalkulasi LQ &amp; SAW Pertanian</button>
                            <button data-sync="2sfca_refresh" class="btn-etl-sync py-1.5 px-2.5 rounded bg-slate-800 hover:bg-slate-700 border border-slate-700 text-left">🏥 Pra-Komputasi 2SFCA Fasilitas</button>
                        </div>
                        <div id="etlStatusMsg" class="text-[11px] text-emerald-300"></div>
                    </div>

                    <div class="p-2.5 rounded-lg bg-slate-900/70 border border-slate-800 space-y-2">
                        <div class="font-semibold text-slate-200">Input Survei Fasilitas Publik</div>
                        <input id="newFacName" type="text" placeholder="Nama Fasilitas (mis. Pustu Baru)" class="w-full bg-slate-800 border border-slate-700 rounded px-2 py-1 text-[11px]">
                        <div class="grid grid-cols-2 gap-1.5">
                            <select id="newFacType" class="bg-slate-800 border border-slate-700 rounded px-2 py-1 text-[11px]">
                                <option value="Puskesmas">Puskesmas</option>
                                <option value="RS">RS</option>
                                <option value="SMA">SMA</option>
                                <option value="SMP">SMP</option>
                                <option value="SD">SD</option>
                                <option value="RTH">RTH</option>
                            </select>
                            <input id="newFacCap" type="number" min="1" value="20" placeholder="Kapasitas" class="bg-slate-800 border border-slate-700 rounded px-2 py-1 text-[11px]">
                        </div>
                        <div class="grid grid-cols-2 gap-1.5">
                            <input id="newFacLon" type="number" step="0.0001" placeholder="Longitude" class="bg-slate-800 border border-slate-700 rounded px-2 py-1 text-[11px]">
                            <input id="newFacLat" type="number" step="0.0001" placeholder="Latitude" class="bg-slate-800 border border-slate-700 rounded px-2 py-1 text-[11px]">
                        </div>
                        <button id="btnAddFacility" class="w-full py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-slate-950 font-semibold">
                            Simpan Titik Fasilitas
                        </button>
                    </div>
                </section>

                <!-- SHARED LAYER & CLASSIFICATION CONTROLS -->
                <div class="p-2.5 rounded-lg bg-slate-900/70 border border-slate-800 space-y-2">
                    <div class="font-semibold text-slate-300">Kontrol Peta &amp; Simbologi</div>
                    <div class="grid grid-cols-2 gap-1.5">
                        <div>
                            <label class="block text-[10px] text-slate-400 mb-0.5">Basemap</label>
                            <select id="basemapSelect" class="w-full bg-slate-800 border border-slate-700 rounded px-2 py-1 text-[11px]">
                                <option value="osm" selected>OpenStreetMap (Standar)</option>
                                <option value="dark">Esri Dark Gray Canvas</option>
                                <option value="satellite">Satelit Esri World</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[10px] text-slate-400 mb-0.5">Opasitas Choropleth</label>
                            <input id="opacitySlider" type="range" min="15" max="95" value="68" class="w-full accent-sky-500 mt-1">
                        </div>
                    </div>

                    <label class="flex items-center gap-2 cursor-pointer">
                        <input id="toggleFacilitiesLayer" type="checkbox" class="rounded accent-sky-500" checked>
                        <span>Tampilkan Titik Fasilitas Publik</span>
                    </label>

                    <!-- Classification Switcher (Analis+) -->
                    <div class="role-analis pt-1.5 border-t border-slate-800 space-y-1.5">
                        <div class="flex items-center justify-between">
                            <label class="text-[10px] text-slate-400">Metode Klasifikasi Choropleth</label>
                            <label class="flex items-center gap-1 text-[10px] text-slate-400 cursor-pointer">
                                <input id="toggleColorblind" type="checkbox" class="accent-sky-500"> Ramah Buta Warna
                            </label>
                        </div>
                        <select id="classificationSelect" class="w-full bg-slate-800 border border-slate-700 rounded px-2 py-1 text-[11px]">
                            <option value="auto">Otomatis (Sesuai Rekomendasi Domain)</option>
                            <option value="manual_bnpb">Manual BNPB (0,333 / 0,666)</option>
                            <option value="manual_lq">Manual LQ (Basis &gt; 1,0)</option>
                            <option value="jenks">Jenks Natural Breaks</option>
                            <option value="quantile">Quantile</option>
                            <option value="equal_interval">Equal Interval</option>
                        </select>
                    </div>

                    <!-- Saved Views & Export (Analis+) -->
                    <div class="role-analis pt-1.5 border-t border-slate-800 space-y-1.5">
                        <div class="flex items-center justify-between">
                            <span class="text-[10px] text-slate-400">Saved Views &amp; Ekspor</span>
                            <div class="flex gap-1">
                                <a href="/api/v1/export/csv?year=2025" class="px-1.5 py-0.5 rounded bg-slate-800 hover:bg-slate-700 text-[10px] text-sky-300">CSV</a>
                                <a href="/api/v1/export/geojson?year=2025" class="px-1.5 py-0.5 rounded bg-slate-800 hover:bg-slate-700 text-[10px] text-emerald-300">GeoJSON</a>
                            </div>
                        </div>
                        <div id="savedViewsList" class="space-y-1"></div>
                        <button id="btnSaveView" class="w-full py-1 rounded bg-slate-800 hover:bg-slate-700 border border-slate-700 text-[11px]">
                            💾 Simpan Tampilan Layer Ini
                        </button>
                    </div>
                </div>
            </div>
        </aside>

        <!-- Right Region Profile Slide-Over Panel -->
        <aside id="profilePanel" class="hidden absolute top-3 right-3 bottom-3 w-80 sm:w-[370px] z-20 glass-panel rounded-xl flex flex-col shadow-2xl overflow-hidden">
            <div class="p-3 border-b border-slate-700/60 flex items-start justify-between gap-2">
                <div>
                    <h2 id="profileTitle" class="font-semibold text-sm text-white">Profil Wilayah</h2>
                    <div id="profileCodes" class="text-[10px] text-slate-400 mt-0.5 font-mono"></div>
                </div>
                <button id="btnCloseProfile" class="text-slate-400 hover:text-white text-lg leading-none px-1">&times;</button>
            </div>
            <div id="profileBody" class="flex-1 overflow-y-auto custom-scroll p-3 space-y-3 text-xs"></div>
        </aside>

        <!-- Floating Legend (Bottom Left beside sidebar) -->
        <div id="mapLegend" class="absolute bottom-4 left-[360px] z-10 glass-panel rounded-xl px-3 py-2.5 text-xs shadow-xl hidden sm:block max-w-xs">
            <div id="legendTitle" class="font-semibold text-slate-200 mb-1.5 text-[11px]">Legenda Peta</div>
            <div id="legendItems" class="space-y-1 text-[11px]"></div>
            <div id="legendMeta" class="mt-1.5 pt-1 border-t border-slate-700/60 text-[10px] text-slate-400"></div>
        </div>

        <!-- Coordinates & CRS Status Pill -->
        <div class="absolute bottom-4 right-4 z-10 glass-panel rounded-lg px-2.5 py-1 text-[10px] font-mono text-slate-300">
            <span id="coordDisplay">Lon: 112.2385, Lat: -7.5562</span> · <span class="text-sky-400">RFC 7946 [lon,lat]</span>
        </div>
    </main>

    <!-- Dashboard & Comparison Modal -->
    <div id="dashboardModal" class="hidden fixed inset-0 z-50 bg-slate-950/80 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="glass-panel rounded-2xl w-full max-w-5xl max-h-[88vh] flex flex-col overflow-hidden shadow-2xl">
            <div class="px-5 py-3.5 border-b border-slate-700/60 flex items-center justify-between">
                <div>
                    <h2 class="font-semibold text-base">Dashboard Analitik Multi-Domain — Kabupaten Jombang</h2>
                    <p class="text-xs text-slate-400">Ringkasan Risiko Bencana (BNPB), Produktivitas Padi (LQ), Aksesibilitas Puskesmas (2SFCA), &amp; Log ETL</p>
                </div>
                <button id="btnCloseDashboard" class="text-slate-400 hover:text-white text-2xl leading-none">&times;</button>
            </div>
            <div class="flex-1 overflow-y-auto custom-scroll p-5 space-y-5">
                <div id="dashboardKpis" class="grid grid-cols-2 md:grid-cols-4 gap-3"></div>
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    <div class="p-3.5 rounded-xl bg-slate-900/80 border border-slate-800">
                        <div class="text-xs font-semibold mb-2 text-slate-200">Komparasi Indeks Risiko Banjir vs Kekeringan</div>
                        <canvas id="chartDisaster" height="200"></canvas>
                    </div>
                    <div class="p-3.5 rounded-xl bg-slate-900/80 border border-slate-800">
                        <div class="text-xs font-semibold mb-2 text-slate-200">Location Quotient (LQ) Padi vs Akses 2SFCA Puskesmas</div>
                        <canvas id="chartAgriFac" height="200"></canvas>
                    </div>
                </div>
                <div class="p-3.5 rounded-xl bg-slate-900/80 border border-slate-800">
                    <div class="text-xs font-semibold mb-2 text-slate-200">Peringkat Prioritas Intervensi Kecamatan (2025)</div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="text-[11px] text-slate-400 border-b border-slate-800">
                                <tr>
                                    <th class="py-2 pr-3">Kecamatan</th>
                                    <th class="py-2 pr-3">Kemendagri / BPS</th>
                                    <th class="py-2 pr-3">Risiko Banjir</th>
                                    <th class="py-2 pr-3">Jiwa Terpapar</th>
                                    <th class="py-2 pr-3">Estimasi Rugi (Rp)</th>
                                    <th class="py-2 pr-3">LQ Padi</th>
                                    <th class="py-2">2SFCA Puskesmas</th>
                                </tr>
                            </thead>
                            <tbody id="priorityTableBody" class="divide-y divide-slate-800/70"></tbody>
                        </table>
                    </div>
                </div>
                <div class="p-3.5 rounded-xl bg-slate-900/80 border border-slate-800">
                    <div class="text-xs font-semibold mb-2 text-slate-200">Log Sinkronisasi ETL (BIG, BPS, BMKG, 2SFCA)</div>
                    <div id="etlLogsList" class="space-y-1.5 text-xs"></div>
                </div>
            </div>
        </div>
    </div>

    <script>
        window.NUSAPETA_AUTH = {!! json_encode([
            'authenticated' => auth()->check(),
            'role' => auth()->user()?->role ?? 'publik',
            'name' => auth()->user()?->name,
        ]) !!};
    </script>
    <script src="{{ asset('js/nusapeta/app.js') }}"></script>
</body>
</html>
