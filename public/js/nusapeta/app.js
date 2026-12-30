(() => {
    'use strict';

    const state = {
        role: window.NUSAPETA_AUTH?.role || 'publik',
        domain: 'disaster',
        disasterType: 'banjir',
        agriCommodity: 'PADI',
        agriMetric: 'nilai_lq',
        year: 2025,
        facilityType: 'Puskesmas',
        facilityMethod: '2sfca',
        classification: 'auto',
        colorblind: false,
        opacity: 0.68,
        showFacilities: true,
        showHazardZones: true,
        showInarisk: false,
        pickingSimCoord: false,
        regionsCache: [],
        charts: {},
    };

    const BASEMAPS = {
        osm: {
            tiles: ['https://tile.openstreetmap.org/{z}/{x}/{y}.png'],
            attribution: '&copy; OpenStreetMap contributors',
        },
        dark: {
            tiles: ['https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Dark_Gray_Base/MapServer/tile/{z}/{y}/{x}'],
            attribution: '&copy; Esri, HERE, Garmin, OpenStreetMap',
        },
        satellite: {
            tiles: ['https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}'],
            attribution: '&copy; Esri World Imagery',
        },
    };

    const PALETTES = {
        disaster: ['#22c55e', '#f59e0b', '#ef4444'],
        disasterCb: ['#2b83ba', '#fdae61', '#d7191c'],
        agriculture: ['#fef3c7', '#86efac', '#22c55e', '#15803d', '#064e3b'],
        agricultureCb: ['#f7f7f7', '#abd9e9', '#74add1', '#4575b4', '#313695'],
        facilities: ['#fee2e2', '#fdba74', '#38bdf8', '#0284c7', '#1e3a8a'],
        facilitiesCb: ['#fde725', '#5ec962', '#21918c', '#3b528b', '#440154'],
    };

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

    const map = new maplibregl.Map({
        container: 'map',
        preserveDrawingBuffer: true,
        style: {
            version: 8,
            sources: {
                basemap: {
                    type: 'raster',
                    tiles: BASEMAPS.osm.tiles,
                    tileSize: 256,
                    attribution: BASEMAPS.osm.attribution,
                },
            },
            layers: [{ id: 'basemap-layer', type: 'raster', source: 'basemap' }],
        },
        center: [112.30, -7.585], // [longitude, latitude] RFC 7946
        zoom: 10.6,
    });

    map.addControl(new maplibregl.NavigationControl(), 'bottom-right');
    map.addControl(new maplibregl.ScaleControl({ maxWidth: 120, unit: 'metric' }), 'bottom-right');

    const hoverPopup = new maplibregl.Popup({ closeButton: false, closeOnClick: false });

    function formatNumber(n) {
        return new Intl.NumberFormat('id-ID').format(Math.round(n || 0));
    }

    function formatRupiah(n) {
        const val = Number(n || 0);
        if (val >= 1e9) {
            return 'Rp ' + (val / 1e9).toFixed(2) + ' M';
        }
        if (val >= 1e6) {
            return 'Rp ' + (val / 1e6).toFixed(1) + ' Jt';
        }
        return 'Rp ' + formatNumber(val);
    }

    function getActivePalette() {
        if (state.domain === 'disaster') {
            return state.colorblind ? PALETTES.disasterCb : PALETTES.disaster;
        }
        if (state.domain === 'agriculture') {
            return state.colorblind ? PALETTES.agricultureCb : PALETTES.agriculture;
        }
        return state.colorblind ? PALETTES.facilitiesCb : PALETTES.facilities;
    }

    function buildFillExpression(breaks, palette) {
        const cleanBreaks = [...new Set((breaks || []).map((v) => Number(v)).filter((v) => Number.isFinite(v)))].sort((a, b) => a - b);
        if (cleanBreaks.length === 0) {
            return palette[0];
        }
        const expr = ['step', ['coalesce', ['get', 'metric_value'], 0], palette[0]];
        const count = Math.min(cleanBreaks.length, palette.length - 1);
        for (let i = 0; i < count; i++) {
            expr.push(cleanBreaks[i]);
            expr.push(palette[i + 1]);
        }
        return expr;
    }

    function renderLegend(metadata) {
        const breaks = metadata.breaks || [];
        const palette = getActivePalette();
        const titleEl = document.getElementById('legendTitle');
        const itemsEl = document.getElementById('legendItems');
        const metaEl = document.getElementById('legendMeta');

        const labels = {
            disaster_risk: `Risiko ${state.disasterType === 'banjir' ? 'Banjir' : 'Kekeringan'} (BNPB)`,
            agriculture: `${metadata.commodity || 'Pertanian'} — ${metadata.unit || ''}`,
            facilities: `Akses ${metadata.facility_type || ''} (${(metadata.method || '').toUpperCase()})`,
        };
        titleEl.textContent = labels[metadata.domain] || 'Legenda Choropleth';

        const rows = [];
        if (metadata.classification_used === 'manual_bnpb') {
            rows.push([palette[0], 'Rendah (0 – 0,333)']);
            rows.push([palette[1], 'Sedang (0,334 – 0,666)']);
            rows.push([palette[2], 'Tinggi (0,667 – 1,000)']);
        } else {
            let prev = 0;
            const steps = Math.min(breaks.length, palette.length);
            for (let i = 0; i < steps; i++) {
                const upper = Number(breaks[i]).toFixed(2);
                const label = i === 0 ? `≤ ${upper}` : `${Number(prev).toFixed(2)} – ${upper}`;
                rows.push([palette[Math.min(i, palette.length - 1)], label]);
                prev = breaks[i];
            }
            if (breaks.length < palette.length) {
                rows.push([palette[Math.min(breaks.length, palette.length - 1)], `> ${Number(prev).toFixed(2)}`]);
            }
        }

        itemsEl.innerHTML = rows.map(([color, text]) => `
            <div class="flex items-center gap-2">
                <span class="w-3.5 h-3.5 rounded-sm inline-block border border-white/20" style="background:${color}"></span>
                <span class="text-slate-200">${text}</span>
            </div>
        `).join('');

        metaEl.textContent = `Klasifikasi: ${metadata.classification_used} · CRS: ${metadata.crs}`;
    }

    async function loadChoropleth() {
        const params = new URLSearchParams({
            level: 'kecamatan',
            year: String(state.year),
            zoom: String(map.getZoom().toFixed(1)),
        });

        if (state.domain === 'disaster') {
            params.set('metric', state.disasterType);
            if (state.classification !== 'auto') {
                params.set('classification', state.classification);
            }
        } else if (state.domain === 'agriculture') {
            params.set('commodity', state.agriCommodity);
            params.set('metric', state.agriMetric);
            if (state.classification !== 'auto') {
                params.set('classification', state.classification);
            }
        } else if (state.domain === 'facilities') {
            params.set('facility_type', state.facilityType);
            params.set('method', state.facilityMethod);
            if (state.classification !== 'auto') {
                params.set('classification', state.classification);
            }
        }

        const res = await fetch(`/api/v1/layers/${state.domain}/choropleth?${params.toString()}`);
        const geojson = await res.json();

        state.regionsCache = geojson.features || [];

        const src = map.getSource('choropleth-src');
        if (src) {
            src.setData(geojson);
        }

        const palette = getActivePalette();
        const fillExpr = buildFillExpression(geojson.metadata.breaks || [0.333, 0.666], palette);
        if (map.getLayer('choropleth-fill')) {
            map.setPaintProperty('choropleth-fill', 'fill-color', fillExpr);
            map.setPaintProperty('choropleth-fill', 'fill-opacity', state.opacity);
        }

        renderLegend(geojson.metadata);

        if (state.domain === 'facilities' && geojson.metadata.summary) {
            const s = geojson.metadata.summary;
            const std = geojson.metadata.standard;
            document.getElementById('facilitySummaryBox').innerHTML = `
                <div class="flex justify-between"><span>Total Unit:</span><strong class="text-white">${s.total_facilities}</strong></div>
                <div class="flex justify-between"><span>Radius SNI:</span><strong class="text-sky-300">${formatNumber(std.radius_sni_m)} m</strong></div>
                <div class="flex justify-between"><span>Cakupan Penduduk:</span><strong class="text-emerald-400">${s.coverage_pct}%</strong></div>
                <div class="flex justify-between"><span>Rata-rata Skor:</span><strong class="text-white">${s.avg_accessibility_per_1000} / 1rb jiwa</strong></div>
            `;
        }
    }

    async function loadHazardZones() {
        const res = await fetch(`/api/v1/layers/hazard-zones?jenis_bencana=${state.disasterType}`);
        const geojson = await res.json();
        const src = map.getSource('hazard-zones-src');
        if (src) {
            src.setData(geojson);
        }
        const vis = (state.domain === 'disaster' && state.showHazardZones) ? 'visible' : 'none';
        if (map.getLayer('hazard-zones-line')) {
            map.setLayoutProperty('hazard-zones-line', 'visibility', vis);
        }
    }

    async function loadFacilities() {
        const res = await fetch('/api/v1/facilities');
        const geojson = await res.json();
        const src = map.getSource('facilities-src');
        if (src) {
            src.setData(geojson);
        }
        const vis = state.showFacilities ? 'visible' : 'none';
        if (map.getLayer('facilities-circle')) {
            map.setLayoutProperty('facilities-circle', 'visibility', vis);
        }
    }

    function toggleInariskOverlay() {
        if (!map.getLayer('inarisk-layer')) {
            return;
        }
        map.setLayoutProperty('inarisk-layer', 'visibility', state.showInarisk ? 'visible' : 'none');
    }

    async function openRegionProfile(kodeKemendagri, refreshWeather = false) {
        const panel = document.getElementById('profilePanel');
        const body = document.getElementById('profileBody');
        panel.classList.remove('hidden');
        body.innerHTML = '<div class="text-slate-400 py-6 text-center">Memuat profil lintas 3 domain &amp; cuaca BMKG...</div>';

        const res = await fetch(`/api/v1/regions/${encodeURIComponent(kodeKemendagri)}/profile?year=${state.year}&refresh_weather=${refreshWeather ? 1 : 0}`);
        const data = await res.json();
        const r = data.region;
        const d = data.demographics || {};
        const banjir = data.disasters?.banjir;
        const kering = data.disasters?.kekeringan;
        const weather = data.weather_bmkg;

        document.getElementById('profileTitle').textContent = r.nama_wilayah;
        document.getElementById('profileCodes').textContent = `Kemendagri: ${r.kode_kemendagri} · BPS: ${r.kode_bps} · UTM ${r.utm_srid}`;

        const badgeClass = (kelas) => kelas === 'Tinggi' ? 'badge-tinggi' : (kelas === 'Sedang' ? 'badge-sedang' : 'badge-rendah');

        const weatherDaysHtml = (weather?.forecast?.days || []).map((day) => `
            <div class="p-2 rounded-lg bg-slate-950/70 border border-slate-800 text-center">
                <div class="text-[10px] text-slate-400">${day.hari}</div>
                <div class="font-medium text-sky-300 text-[11px] mt-0.5">${day.cuaca}</div>
                <div class="text-[11px] text-white mt-0.5">${day.suhu_c}°C · ${day.kelembapan_pct}%</div>
                <div class="text-[10px] text-slate-400">Hujan: ${day.curah_hujan_mm} mm</div>
            </div>
        `).join('');

        const agriHtml = (data.agriculture || []).map((a) => `
            <div class="flex items-center justify-between py-1 border-b border-slate-800/70">
                <div>
                    <span class="font-medium text-slate-200">${a.nama_komoditas}</span>
                    <span class="text-[10px] text-slate-400 ml-1">${a.produktivitas_ton_ha} t/ha</span>
                </div>
                <div class="flex items-center gap-1.5">
                    <span class="font-mono text-[11px]">LQ ${Number(a.nilai_lq).toFixed(2)}</span>
                    <span class="text-[10px] px-1.5 py-0.5 rounded ${a.status_basis === 'Basis' ? 'bg-emerald-500/20 text-emerald-300' : 'bg-slate-800 text-slate-400'}">${a.status_basis}</span>
                </div>
            </div>
        `).join('');

        const envHtml = (banjir?.lingkungan_indicators || []).map((ind) => `
            <div class="flex justify-between text-[10px] text-slate-400">
                <span>${ind.name} (${ind.weight}%)</span>
                <span class="font-mono text-slate-200">${Number(ind.score).toFixed(2)}</span>
            </div>
        `).join('');

        const fac2sfca = data.facilities?.puskesmas_2sfca;

        body.innerHTML = `
            <div class="grid grid-cols-2 gap-2">
                <div class="p-2 rounded-lg bg-slate-900/80 border border-slate-800">
                    <div class="text-[10px] text-slate-400">Jumlah Penduduk (${state.year})</div>
                    <div class="text-sm font-semibold text-white">${formatNumber(d.jumlah_penduduk)} jiwa</div>
                </div>
                <div class="p-2 rounded-lg bg-slate-900/80 border border-slate-800">
                    <div class="text-[10px] text-slate-400">Luas Wilayah (UTM)</div>
                    <div class="text-sm font-semibold text-white">${formatNumber(r.luas_ha)} ha</div>
                </div>
            </div>

            <!-- Weather BMKG adm4 -->
            <div class="p-2.5 rounded-lg bg-slate-900/80 border border-sky-500/30 space-y-2">
                <div class="flex items-center justify-between">
                    <span class="font-semibold text-sky-300">🌦️ Cuaca Mikro 3 Hari BMKG</span>
                    <button id="btnRefreshWeather" class="text-[10px] text-sky-400 hover:underline">Segarkan</button>
                </div>
                <div class="grid grid-cols-3 gap-1.5">${weatherDaysHtml}</div>
                <div class="text-[10px] text-slate-400">Sumber: ${weather?.source || 'cache'} (adm4 ${r.kode_kemendagri})</div>
            </div>

            <!-- Disaster Risk Perka BNPB -->
            <div class="p-2.5 rounded-lg bg-slate-900/80 border border-slate-800 space-y-2">
                <div class="font-semibold text-slate-200">🌊 Kajian Risiko Bencana (2026–2030)</div>
                <div class="grid grid-cols-2 gap-2">
                    <div class="p-2 rounded bg-slate-950/70 border border-slate-800">
                        <div class="flex justify-between items-center">
                            <span class="text-[10px] text-slate-400">Banjir</span>
                            <span class="text-[10px] px-1.5 py-0.5 rounded ${badgeClass(banjir?.kelas_risiko)}">${banjir?.kelas_risiko || '-'}</span>
                        </div>
                        <div class="text-base font-bold font-mono mt-1">${Number(banjir?.indeks_risiko || 0).toFixed(3)}</div>
                    </div>
                    <div class="p-2 rounded bg-slate-950/70 border border-slate-800">
                        <div class="flex justify-between items-center">
                            <span class="text-[10px] text-slate-400">Kekeringan</span>
                            <span class="text-[10px] px-1.5 py-0.5 rounded ${badgeClass(kering?.kelas_risiko)}">${kering?.kelas_risiko || '-'}</span>
                        </div>
                        <div class="text-base font-bold font-mono mt-1">${Number(kering?.indeks_risiko || 0).toFixed(3)}</div>
                    </div>
                </div>
                <!-- Strictly separate Jiwa Terpapar from Rupiah per Perka BNPB -->
                <div class="grid grid-cols-2 gap-2 pt-1">
                    <div class="p-2 rounded bg-rose-950/40 border border-rose-500/30">
                        <div class="text-[10px] text-rose-300">Jiwa Terpapar Banjir</div>
                        <div class="font-semibold text-rose-100">${formatNumber(banjir?.jiwa_terpapar)} jiwa</div>
                    </div>
                    <div class="p-2 rounded bg-amber-950/40 border border-amber-500/30">
                        <div class="text-[10px] text-amber-300">Estimasi Rugi Fisik/Eko</div>
                        <div class="font-semibold text-amber-100">${formatRupiah(banjir?.estimasi_rugi_rp)}</div>
                    </div>
                </div>
                <div class="space-y-1 pt-1 text-[11px]">
                    <div class="flex justify-between"><span class="text-slate-400">V Sosial (40%) · V Ekonomi (25%)</span><span class="font-mono">${Number(banjir?.skor_v_sosial || 0).toFixed(2)} · ${Number(banjir?.skor_v_ekonomi || 0).toFixed(2)}</span></div>
                    <div class="flex justify-between"><span class="text-slate-400">V Fisik (25%) · V Lingkungan (10%)</span><span class="font-mono">${Number(banjir?.skor_v_fisik || 0).toFixed(2)} · ${Number(banjir?.skor_v_lingkungan || 0).toFixed(2)}</span></div>
                </div>
                <div class="pt-1 border-t border-slate-800 space-y-0.5">
                    <div class="text-[10px] text-slate-400 font-medium">Indikator Lingkungan Dinamis:</div>
                    ${envHtml}
                </div>
            </div>

            <!-- Agriculture LQ -->
            <div class="p-2.5 rounded-lg bg-slate-900/80 border border-slate-800 space-y-1.5">
                <div class="font-semibold text-emerald-300">🌾 Komoditas Pertanian &amp; LQ (${state.year})</div>
                ${agriHtml}
            </div>

            <!-- Public Facilities 2SFCA -->
            <div class="p-2.5 rounded-lg bg-slate-900/80 border border-slate-800 space-y-1.5">
                <div class="font-semibold text-sky-300">🏥 Aksesibilitas Puskesmas (2SFCA)</div>
                <div class="flex justify-between"><span>Skor 2SFCA:</span><strong class="font-mono">${fac2sfca?.accessibility_index ?? 0} / 1rb jiwa</strong></div>
                <div class="flex justify-between"><span>Fasilitas Terjangkau (3 km):</span><strong>${fac2sfca?.reachable_count ?? 0} unit</strong></div>
                <div class="flex justify-between"><span>Defisit SNI 03-1733:</span><strong class="${(fac2sfca?.deficit_units || 0) > 0 ? 'text-rose-400' : 'text-emerald-400'}">${fac2sfca?.deficit_units ?? 0} unit</strong></div>
                <div class="text-[10px] text-slate-400 pt-1">Fasilitas di dalam kecamatan: ${(data.facilities?.items || []).length} titik</div>
            </div>
        `;

        document.getElementById('btnRefreshWeather')?.addEventListener('click', () => openRegionProfile(kodeKemendagri, true));
    }

    async function loadSavedViews() {
        const res = await fetch('/api/v1/saved-views');
        const json = await res.json();
        const listEl = document.getElementById('savedViewsList');
        listEl.innerHTML = (json.data || []).slice(0, 4).map((v) => `
            <button data-config='${JSON.stringify(v.config_json)}' class="saved-view-item w-full text-left px-2 py-1 rounded bg-slate-950/70 hover:bg-slate-800 border border-slate-800 text-[11px] truncate">
                📌 ${v.name}
            </button>
        `).join('');

        listEl.querySelectorAll('.saved-view-item').forEach((btn) => {
            btn.addEventListener('click', () => {
                const cfg = JSON.parse(btn.dataset.config);
                if (cfg.domain) {
                    switchTab(cfg.domain);
                }
                if (cfg.metric && cfg.domain === 'disaster') {
                    state.disasterType = cfg.metric;
                }
                if (cfg.commodity) {
                    state.agriCommodity = cfg.commodity;
                    document.getElementById('agriCommoditySelect').value = cfg.commodity;
                }
                if (cfg.facility_type) {
                    state.facilityType = cfg.facility_type;
                    document.getElementById('facilityTypeSelect').value = cfg.facility_type;
                }
                if (cfg.classification) {
                    state.classification = cfg.classification;
                    document.getElementById('classificationSelect').value = cfg.classification;
                }
                loadChoropleth();
                loadHazardZones();
            });
        });
    }

    function applyRbacVisibility() {
        const isAnalis = state.role === 'analis' || state.role === 'admin';
        const isAdmin = state.role === 'admin';

        document.querySelectorAll('.role-analis').forEach((el) => {
            el.classList.toggle('hidden', !isAnalis);
        });
        document.getElementById('adminTabBar').classList.toggle('hidden', !isAdmin);

        if (!isAnalis && (state.domain === 'overlay' || state.domain === 'admin')) {
            switchTab('disaster');
        }
    }

    function switchTab(tabName) {
        document.querySelectorAll('.tab-btn').forEach((b) => b.classList.toggle('active', b.dataset.tab === tabName));
        document.querySelectorAll('.tab-panel').forEach((p) => p.classList.toggle('hidden', p.id !== `tab-${tabName}`));

        if (['disaster', 'agriculture', 'facilities'].includes(tabName)) {
            state.domain = tabName;
            loadChoropleth();
            loadHazardZones();
        }
    }

    map.on('load', () => {
        // InaRISK BNPB Raster Overlay (ArcGIS Server)
        map.addSource('inarisk-src', {
            type: 'raster',
            tiles: ['https://inarisk1.bnpb.go.id:6443/arcgis/rest/services/inaRISK/layer_bahaya_banjir/MapServer/export?bbox={bbox-epsg-3857}&bboxSR=3857&imageSR=3857&size=256,256&format=png32&transparent=true&f=image'],
            tileSize: 256,
        });
        map.addLayer({
            id: 'inarisk-layer',
            type: 'raster',
            source: 'inarisk-src',
            layout: { visibility: 'none' },
            paint: { 'raster-opacity': 0.55 },
        });

        // Choropleth Source & Layers
        map.addSource('choropleth-src', {
            type: 'geojson',
            data: { type: 'FeatureCollection', features: [] },
        });
        map.addLayer({
            id: 'choropleth-fill',
            type: 'fill',
            source: 'choropleth-src',
            paint: { 'fill-color': '#38bdf8', 'fill-opacity': state.opacity },
        });
        map.addLayer({
            id: 'choropleth-line',
            type: 'line',
            source: 'choropleth-src',
            paint: { 'line-color': '#e2e8f0', 'line-width': 1.2, 'line-opacity': 0.85 },
        });
        map.addLayer({
            id: 'choropleth-label',
            type: 'symbol',
            source: 'choropleth-src',
            layout: {
                'text-field': ['get', 'nama_wilayah'],
                'text-size': 11,
                'text-allow-overlap': false,
            },
            paint: {
                'text-color': '#ffffff',
                'text-halo-color': '#0f172a',
                'text-halo-width': 1.5,
            },
        });

        // Hazard Zones Overlay
        map.addSource('hazard-zones-src', {
            type: 'geojson',
            data: { type: 'FeatureCollection', features: [] },
        });
        map.addLayer({
            id: 'hazard-zones-line',
            type: 'line',
            source: 'hazard-zones-src',
            paint: {
                'line-color': '#f43f5e',
                'line-width': 2.5,
                'line-dasharray': [3, 2],
            },
        });

        // What-If Simulation Turf.js Catchment Buffer Layer
        map.addSource('sim-buffer-src', {
            type: 'geojson',
            data: { type: 'FeatureCollection', features: [] },
        });
        map.addLayer({
            id: 'sim-buffer-fill',
            type: 'fill',
            source: 'sim-buffer-src',
            paint: { 'fill-color': '#38bdf8', 'fill-opacity': 0.22 },
        });
        map.addLayer({
            id: 'sim-buffer-line',
            type: 'line',
            source: 'sim-buffer-src',
            paint: { 'line-color': '#38bdf8', 'line-width': 2.5, 'line-dasharray': [2, 2] },
        });

        // Public Facilities Points Layer
        map.addSource('facilities-src', {
            type: 'geojson',
            data: { type: 'FeatureCollection', features: [] },
        });
        map.addLayer({
            id: 'facilities-circle',
            type: 'circle',
            source: 'facilities-src',
            paint: {
                'circle-radius': 6,
                'circle-stroke-width': 1.5,
                'circle-stroke-color': '#0f172a',
                'circle-color': [
                    'match', ['get', 'sektor'],
                    'kesehatan', '#ef4444',
                    'pendidikan', '#3b82f6',
                    'rth', '#22c55e',
                    '#a855f7',
                ],
            },
        });

        // Hover & Click Interactions
        map.on('mousemove', 'choropleth-fill', (e) => {
            map.getCanvas().style.cursor = state.pickingSimCoord ? 'crosshair' : 'pointer';
            const p = e.features?.[0]?.properties;
            if (!p) {
                return;
            }
            const metricVal = Number(p.metric_value || 0).toFixed(3);
            hoverPopup
                .setLngLat(e.lngLat)
                .setHTML(`
                    <div class="font-semibold text-sky-300">${p.nama_wilayah}</div>
                    <div class="text-[11px] text-slate-300 mt-0.5">Nilai Indikator: <strong class="font-mono text-white">${metricVal}</strong></div>
                    ${p.kelas_risiko ? `<div class="text-[10px] text-slate-400">Kelas BNPB: ${p.kelas_risiko} · Terpapar: ${formatNumber(p.jiwa_terpapar)} jiwa</div>` : ''}
                    ${p.status_basis ? `<div class="text-[10px] text-emerald-300">Status: ${p.status_basis} (LQ ${Number(p.nilai_lq).toFixed(2)})</div>` : ''}
                    <div class="text-[10px] text-slate-400 mt-1">Klik untuk membuka profil lengkap</div>
                `)
                .addTo(map);
        });

        map.on('mouseleave', 'choropleth-fill', () => {
            map.getCanvas().style.cursor = '';
            hoverPopup.remove();
        });

        map.on('mousemove', (e) => {
            document.getElementById('coordDisplay').textContent = `Lon: ${e.lngLat.lng.toFixed(4)}, Lat: ${e.lngLat.lat.toFixed(4)}`;
        });

        map.on('click', (e) => {
            const lon = Number(e.lngLat.lng.toFixed(5));
            const lat = Number(e.lngLat.lat.toFixed(5));

            if (state.pickingSimCoord) {
                state.pickingSimCoord = false;
                document.body.classList.remove('cursor-crosshair');
                document.getElementById('simLon').value = lon;
                document.getElementById('simLat').value = lat;
                document.getElementById('newFacLon').value = lon;
                document.getElementById('newFacLat').value = lat;

                if (typeof turf !== 'undefined') {
                    const circle = turf.circle([lon, lat], 3, { steps: 48, units: 'kilometers' });
                    map.getSource('sim-buffer-src')?.setData({ type: 'FeatureCollection', features: [circle] });
                }
                return;
            }

            const features = map.queryRenderedFeatures(e.point, { layers: ['choropleth-fill'] });
            if (features.length > 0) {
                const kode = features[0].properties.kode_kemendagri;
                if (kode) {
                    openRegionProfile(kode);
                }
            }
        });

        loadChoropleth();
        loadHazardZones();
        loadFacilities();
        loadSavedViews();
        applyRbacVisibility();
    });

    // UI Event Listeners
    document.querySelectorAll('.tab-btn').forEach((btn) => {
        btn.addEventListener('click', () => switchTab(btn.dataset.tab));
    });

    document.getElementById('rbacRoleSelect')?.addEventListener('change', (e) => {
        state.role = e.target.value;
        applyRbacVisibility();
    });

    document.querySelectorAll('.disaster-type-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            state.disasterType = btn.dataset.disaster;
            document.querySelectorAll('.disaster-type-btn').forEach((b) => {
                b.className = b.dataset.disaster === state.disasterType
                    ? 'disaster-type-btn py-1.5 rounded-lg bg-sky-600 text-white font-medium'
                    : 'disaster-type-btn py-1.5 rounded-lg bg-slate-800 text-slate-300 hover:bg-slate-700 font-medium';
            });
            loadChoropleth();
            loadHazardZones();
        });
    });

    document.getElementById('toggleHazardZones').addEventListener('change', (e) => {
        state.showHazardZones = e.target.checked;
        loadHazardZones();
    });

    document.getElementById('toggleInarisk').addEventListener('change', (e) => {
        state.showInarisk = e.target.checked;
        toggleInariskOverlay();
    });

    document.getElementById('agriCommoditySelect').addEventListener('change', (e) => {
        state.agriCommodity = e.target.value;
        loadChoropleth();
    });
    document.getElementById('agriMetricSelect').addEventListener('change', (e) => {
        state.agriMetric = e.target.value;
        loadChoropleth();
    });
    document.getElementById('agriYearSelect').addEventListener('change', (e) => {
        state.year = Number(e.target.value);
        loadChoropleth();
    });

    // Dynamic SAW Weight Sliders
    ['wProd', 'wIrig', 'wHujan'].forEach((id) => {
        document.getElementById(id).addEventListener('input', () => {
            const p = Number(document.getElementById('wProd').value);
            const i = Number(document.getElementById('wIrig').value);
            const h = Number(document.getElementById('wHujan').value);
            const total = p + i + h;
            document.getElementById('wProdVal').textContent = `${p}%`;
            document.getElementById('wIrigVal').textContent = `${i}%`;
            document.getElementById('wHujanVal').textContent = `${h}%`;
            const badge = document.getElementById('sawTotalBadge');
            badge.textContent = `Total: ${total}%`;
            badge.className = total === 100
                ? 'text-[10px] px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-300'
                : 'text-[10px] px-1.5 py-0.5 rounded bg-rose-500/20 text-rose-300';
        });
    });

    document.getElementById('btnRecalcSaw').addEventListener('click', async () => {
        const payload = {
            year: state.year,
            produktivitas: Number(document.getElementById('wProd').value),
            irigasi: Number(document.getElementById('wIrig').value),
            curah_hujan: Number(document.getElementById('wHujan').value),
        };
        const res = await fetch('/api/v1/analysis/agriculture/saw', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
            body: JSON.stringify(payload),
        });
        const json = await res.json();
        if (!res.ok) {
            alert(json.message || 'Gagal menghitung SAW.');
            return;
        }
        state.agriMetric = 'skor_kesesuaian';
        document.getElementById('agriMetricSelect').value = 'skor_kesesuaian';
        loadChoropleth();
    });

    // Facilities Controls & What-If Simulator
    document.getElementById('facilityTypeSelect').addEventListener('change', (e) => {
        state.facilityType = e.target.value;
        loadChoropleth();
    });
    document.getElementById('facilityMethodSelect').addEventListener('change', (e) => {
        state.facilityMethod = e.target.value;
        loadChoropleth();
    });

    document.getElementById('btnPickSimCoord').addEventListener('click', () => {
        state.pickingSimCoord = true;
        document.body.classList.add('cursor-crosshair');
    });

    document.getElementById('btnRunSimulation').addEventListener('click', async () => {
        const lon = Number(document.getElementById('simLon').value || 112.345);
        const lat = Number(document.getElementById('simLat').value || -7.475);
        const capacity = Number(document.getElementById('simCapacity').value || 30);

        const res = await fetch('/api/v1/analysis/simulate-facility', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
            body: JSON.stringify({
                lon,
                lat,
                facility_type: state.facilityType,
                capacity,
                method: state.facilityMethod,
                year: state.year,
            }),
        });
        const data = await res.json();
        const box = document.getElementById('simResultBox');
        box.classList.remove('hidden');

        if (!res.ok) {
            box.innerHTML = `<div class="text-rose-300">${data.message || 'Input simulasi tidak valid.'}</div>`;
            return;
        }

        if (typeof turf !== 'undefined') {
            const radiusKm = state.facilityType === 'RS' ? 8 : (['Puskesmas', 'SMA', 'Masjid Kecamatan'].includes(state.facilityType) ? 3 : 1);
            const circle = turf.circle([lon, lat], radiusKm, { steps: 48, units: 'kilometers' });
            map.getSource('sim-buffer-src')?.setData({ type: 'FeatureCollection', features: [circle] });
        }

        const imp = data.impact_summary;
        const rows = (data.affected_regions || []).slice(0, 4).map((r) => `
            <div class="flex justify-between text-[10px] border-t border-sky-500/20 pt-1">
                <span>${r.nama_wilayah}</span>
                <span class="text-emerald-300 font-mono">+${r.delta_score.toFixed(3)}</span>
            </div>
        `).join('');

        box.innerHTML = `
            <div class="font-semibold text-sky-300">Hasil Simulasi 2SFCA:</div>
            <div class="flex justify-between"><span>Tambahan Penduduk Terlayani:</span><strong class="text-emerald-300">+${formatNumber(imp.newly_served_population)} jiwa</strong></div>
            <div class="flex justify-between"><span>Cakupan:</span><strong>${imp.coverage_pct_before}% → ${imp.coverage_pct_after}%</strong></div>
            <div class="flex justify-between"><span>Rata-rata Skor:</span><strong>${imp.avg_score_before} → ${imp.avg_score_after}</strong></div>
            ${rows}
        `;
    });

    // Cross-Domain Overlay
    document.getElementById('btnRunCrossOverlay').addEventListener('click', async () => {
        const hazard = document.getElementById('overlayHazardSelect').value;
        const minRisk = document.getElementById('overlayMinRiskSelect').value;
        const res = await fetch(`/api/v1/analysis/cross-overlay?hazard_type=${hazard}&target_domain=hotspots&min_risk=${minRisk}&year=${state.year}`);
        const data = await res.json();
        const s = data.summary;
        const container = document.getElementById('crossOverlayResults');

        const hotspotsHtml = (data.hotspots || []).map((h) => `
            <div data-kode="${h.kode_kemendagri}" class="hotspot-card p-2 rounded-lg bg-rose-950/40 border border-rose-500/35 cursor-pointer hover:bg-rose-950/70">
                <div class="flex justify-between font-semibold text-rose-200">
                    <span>${h.nama_wilayah}</span>
                    <span class="font-mono">${Number(h.indeks_risiko).toFixed(3)}</span>
                </div>
                <div class="text-[10px] text-slate-300 mt-0.5">${h.triggers.join(' · ')}</div>
            </div>
        `).join('');

        container.innerHTML = `
            <div class="grid grid-cols-2 gap-1.5">
                <div class="p-2 rounded bg-slate-950/70 border border-slate-800">
                    <div class="text-[10px] text-slate-400">Fasilitas Terpapar</div>
                    <div class="font-bold text-rose-400 text-sm">${s.exposed_facilities_count} unit</div>
                </div>
                <div class="p-2 rounded bg-slate-950/70 border border-slate-800">
                    <div class="text-[10px] text-slate-400">Lahan Basis Terdampak</div>
                    <div class="font-bold text-amber-300 text-sm">${formatNumber(s.affected_harvest_ha)} ha</div>
                </div>
            </div>
            <div class="font-medium text-slate-300 pt-1">Hotspot Multi-Risiko (${s.multi_risk_hotspots_count}):</div>
            ${hotspotsHtml || '<div class="text-slate-400">Tidak ada irisan hotspot pada ambang ini.</div>'}
        `;

        container.querySelectorAll('.hotspot-card').forEach((card) => {
            card.addEventListener('click', () => openRegionProfile(card.dataset.kode));
        });
    });

    // Basemap, Opacity, Facilities Toggle, Classification
    document.getElementById('basemapSelect').addEventListener('change', (e) => {
        const bm = BASEMAPS[e.target.value] || BASEMAPS.osm;
        const src = map.getSource('basemap');
        if (src && typeof src.setTiles === 'function') {
            src.setTiles(bm.tiles);
        }
    });

    document.getElementById('opacitySlider').addEventListener('input', (e) => {
        state.opacity = Number(e.target.value) / 100;
        if (map.getLayer('choropleth-fill')) {
            map.setPaintProperty('choropleth-fill', 'fill-opacity', state.opacity);
        }
    });

    document.getElementById('toggleFacilitiesLayer').addEventListener('change', (e) => {
        state.showFacilities = e.target.checked;
        if (map.getLayer('facilities-circle')) {
            map.setLayoutProperty('facilities-circle', 'visibility', state.showFacilities ? 'visible' : 'none');
        }
    });

    document.getElementById('classificationSelect').addEventListener('change', (e) => {
        state.classification = e.target.value;
        loadChoropleth();
    });

    document.getElementById('toggleColorblind').addEventListener('change', (e) => {
        state.colorblind = e.target.checked;
        loadChoropleth();
    });

    document.getElementById('btnSaveView').addEventListener('click', async () => {
        const name = prompt('Nama tampilan layer yang disimpan:');
        if (!name) {
            return;
        }
        const res = await fetch('/api/v1/saved-views', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
            body: JSON.stringify({
                name,
                config_json: {
                    domain: state.domain,
                    metric: state.domain === 'disaster' ? state.disasterType : state.agriMetric,
                    commodity: state.agriCommodity,
                    facility_type: state.facilityType,
                    classification: state.classification,
                    year: state.year,
                },
            }),
        });
        if (!res.ok) {
            const err = await res.json().catch(() => ({}));
            alert(err.message || 'Gagal menyimpan tampilan. Pastikan Anda masuk sebagai Analis/Admin.');
            return;
        }
        loadSavedViews();
    });

    // Admin ETL & Add Facility
    document.querySelectorAll('.btn-etl-sync').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const msgEl = document.getElementById('etlStatusMsg');
            msgEl.textContent = 'Menjalankan sinkronisasi...';
            const res = await fetch(`/api/v1/admin/sync/${btn.dataset.sync}`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
            });
            const data = await res.json();
            msgEl.textContent = data.message || (res.ok ? 'Selesai.' : 'Gagal sinkronisasi.');
            if (res.ok) {
                loadChoropleth();
            }
        });
    });

    document.getElementById('btnAddFacility').addEventListener('click', async () => {
        const payload = {
            nama_fasilitas: document.getElementById('newFacName').value,
            jenis_fasilitas: document.getElementById('newFacType').value,
            kapasitas_layanan: Number(document.getElementById('newFacCap').value),
            lon: Number(document.getElementById('newFacLon').value),
            lat: Number(document.getElementById('newFacLat').value),
        };
        const res = await fetch('/api/v1/facilities', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
            body: JSON.stringify(payload),
        });
        const data = await res.json();
        alert(data.message || 'Gagal menyimpan fasilitas.');
        if (res.ok) {
            document.getElementById('newFacName').value = '';
            loadFacilities();
            loadChoropleth();
        }
    });

    // Search Regions
    const searchInput = document.getElementById('searchRegionInput');
    const searchResults = document.getElementById('searchResults');
    searchInput.addEventListener('input', () => {
        const q = searchInput.value.trim().toLowerCase();
        if (!q) {
            searchResults.classList.add('hidden');
            return;
        }
        const matches = state.regionsCache.filter((f) => {
            const p = f.properties;
            return (p.nama_wilayah || '').toLowerCase().includes(q)
                || (p.kode_kemendagri || '').includes(q)
                || (p.kode_bps || '').includes(q);
        });
        searchResults.classList.remove('hidden');
        searchResults.innerHTML = matches.map((f) => `
            <button data-kode="${f.properties.kode_kemendagri}" class="w-full text-left px-3 py-2 hover:bg-slate-800 border-b border-slate-800/60">
                <div class="font-medium text-white">${f.properties.nama_wilayah}</div>
                <div class="text-[10px] text-slate-400 font-mono">${f.properties.kode_kemendagri}</div>
            </button>
        `).join('') || '<div class="px-3 py-2 text-slate-400">Tidak ditemukan.</div>';

        searchResults.querySelectorAll('button[data-kode]').forEach((b) => {
            b.addEventListener('click', () => {
                searchResults.classList.add('hidden');
                const matched = state.regionsCache.find((f) => f.properties.kode_kemendagri === b.dataset.kode);
                if (matched && typeof turf !== 'undefined') {
                    const center = turf.centroid(matched).geometry.coordinates;
                    map.flyTo({ center, zoom: 11.8 });
                }
                openRegionProfile(b.dataset.kode);
            });
        });
    });

    // GPS Nearest Location Check
    document.getElementById('btnMyLocation').addEventListener('click', async () => {
        const lookup = async (lon, lat) => {
            map.flyTo({ center: [lon, lat], zoom: 12 });
            const res = await fetch(`/api/v1/regions/nearest?lon=${lon}&lat=${lat}`);
            const data = await res.json();
            if (data.region?.kode_kemendagri) {
                openRegionProfile(data.region.kode_kemendagri);
            }
        };

        if (navigator.geolocation) {
            navigator.geolocation.getCurrentPosition(
                (pos) => lookup(pos.coords.longitude, pos.coords.latitude),
                () => lookup(112.2385, -7.5562) // Fallback to Jombang Kota center
            );
        } else {
            lookup(112.2385, -7.5562);
        }
    });

    // Export Static PNG
    document.getElementById('btnExportPng').addEventListener('click', () => {
        const link = document.createElement('a');
        link.download = `nusapeta-${state.domain}-${state.year}.png`;
        link.href = map.getCanvas().toDataURL('image/png');
        link.click();
    });

    document.getElementById('btnCloseProfile').addEventListener('click', () => {
        document.getElementById('profilePanel').classList.add('hidden');
    });

    // Dashboard Modal & Charts
    document.getElementById('btnOpenDashboard').addEventListener('click', async () => {
        document.getElementById('dashboardModal').classList.remove('hidden');
        const res = await fetch(`/api/v1/dashboard/summary?year=${state.year}`);
        const data = await res.json();
        const t = data.totals;

        document.getElementById('dashboardKpis').innerHTML = `
            <div class="p-3 rounded-xl bg-slate-900/90 border border-slate-800">
                <div class="text-[11px] text-slate-400">Total Penduduk (${data.year})</div>
                <div class="text-lg font-bold text-white mt-0.5">${formatNumber(t.total_population)}</div>
            </div>
            <div class="p-3 rounded-xl bg-slate-900/90 border border-rose-500/30">
                <div class="text-[11px] text-rose-300">Jiwa Terpapar Banjir</div>
                <div class="text-lg font-bold text-rose-200 mt-0.5">${formatNumber(t.total_jiwa_terpapar_banjir)} jiwa</div>
            </div>
            <div class="p-3 rounded-xl bg-slate-900/90 border border-amber-500/30">
                <div class="text-[11px] text-amber-300">Estimasi Rugi Banjir</div>
                <div class="text-lg font-bold text-amber-200 mt-0.5">${formatRupiah(t.total_estimasi_rugi_banjir_rp)}</div>
            </div>
            <div class="p-3 rounded-xl bg-slate-900/90 border border-sky-500/30">
                <div class="text-[11px] text-sky-300">Total Fasilitas Publik</div>
                <div class="text-lg font-bold text-sky-200 mt-0.5">${t.total_facilities} unit</div>
            </div>
        `;

        const comp = data.comparison || [];
        document.getElementById('priorityTableBody').innerHTML = comp.map((row) => `
            <tr class="hover:bg-slate-800/40">
                <td class="py-2 pr-3 font-medium text-white">${row.nama_wilayah}</td>
                <td class="py-2 pr-3 font-mono text-[10px] text-slate-400">${row.kode_kemendagri}<br>${row.kode_bps}</td>
                <td class="py-2 pr-3 font-mono ${row.kelas_banjir === 'Tinggi' ? 'text-rose-400 font-semibold' : 'text-amber-300'}">${Number(row.risiko_banjir).toFixed(3)} (${row.kelas_banjir})</td>
                <td class="py-2 pr-3">${formatNumber(row.jiwa_terpapar_banjir)}</td>
                <td class="py-2 pr-3">${formatRupiah(row.estimasi_rugi_banjir_rp)}</td>
                <td class="py-2 pr-3 font-mono ${row.lq_padi > 1 ? 'text-emerald-400' : 'text-slate-400'}">${Number(row.lq_padi).toFixed(2)}</td>
                <td class="py-2 font-mono text-sky-300">${Number(row.skor_2sfca_puskesmas).toFixed(3)}</td>
            </tr>
        `).join('');

        document.getElementById('etlLogsList').innerHTML = (data.etl_logs || []).map((log) => `
            <div class="flex items-center justify-between p-2 rounded bg-slate-950/70 border border-slate-800">
                <div><span class="px-1.5 py-0.5 rounded bg-sky-500/20 text-sky-300 font-mono text-[10px] mr-2">${log.source}</span>${log.message}</div>
                <span class="text-[10px] text-emerald-400 shrink-0 ml-2">${log.records_processed} rec</span>
            </div>
        `).join('');

        const labels = comp.map((c) => c.nama_wilayah.replace('Kec. ', ''));
        if (state.charts.disaster) {
            state.charts.disaster.destroy();
        }
        state.charts.disaster = new Chart(document.getElementById('chartDisaster'), {
            type: 'bar',
            data: {
                labels,
                datasets: [
                    { label: 'Risiko Banjir', data: comp.map((c) => c.risiko_banjir), backgroundColor: '#ef4444' },
                    { label: 'Risiko Kekeringan', data: comp.map((c) => c.risiko_kekeringan), backgroundColor: '#f59e0b' },
                ],
            },
            options: { responsive: true, scales: { y: { min: 0, max: 1 } } },
        });

        if (state.charts.agriFac) {
            state.charts.agriFac.destroy();
        }
        state.charts.agriFac = new Chart(document.getElementById('chartAgriFac'), {
            type: 'bar',
            data: {
                labels,
                datasets: [
                    { label: 'LQ Padi', data: comp.map((c) => c.lq_padi), backgroundColor: '#22c55e' },
                    { label: '2SFCA Puskesmas', data: comp.map((c) => c.skor_2sfca_puskesmas), backgroundColor: '#38bdf8' },
                ],
            },
            options: { responsive: true },
        });
    });

    document.getElementById('btnCloseDashboard').addEventListener('click', () => {
        document.getElementById('dashboardModal').classList.add('hidden');
    });
})();
