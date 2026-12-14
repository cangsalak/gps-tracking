/**
 * Shared 2D Leaflet <-> 3D MapLibre GL Terrain Helper
 * Prevents 2D/3D z-index overlap and avoids MapLibre style errors (no glyphs dependency).
 */
window.Map3DHelper = {
    attach({ leafletMap, mapEl, containerEl, buttonEl, getGeoJson, on3DClick = null }) {
        if (!leafletMap || !mapEl || !containerEl || !buttonEl) return null;

        let is3D = false;
        let map3d = null;
        let popup3d = null;

        if (getComputedStyle(containerEl).position === 'static') {
            containerEl.style.position = 'relative';
        }

        const map3dEl = document.createElement('div');
        map3dEl.style.cssText = 'display:none;position:absolute;inset:0;width:100%;height:100%;z-index:950;background:#0f172a;';
        containerEl.appendChild(map3dEl);

        const barEl = document.createElement('div');
        barEl.className = 'position-absolute top-0 start-0 m-2 p-2 rounded bg-dark bg-opacity-75 text-white border border-warning border-opacity-50 align-items-center gap-2';
        barEl.style.cssText = 'display:none;z-index:1000;font-size:0.78rem;';
        barEl.innerHTML = `
            <span class="text-warning fw-semibold">🏔️ โหมด 3D</span>
            <label class="mb-0">ความสูงภูมิประเทศ:</label>
            <input type="range" class="m3d-exag" min="1" max="3" step="0.2" value="1.6" style="width:80px;">
            <span class="m3d-exag-val">1.6x</span>
            <span class="text-muted d-none d-md-inline">(คลิกขวา/Ctrl+ลาก เพื่อหมุน-เอียง)</span>
        `;
        containerEl.appendChild(barEl);

        const exagInput = barEl.querySelector('.m3d-exag');
        const exagLabel = barEl.querySelector('.m3d-exag-val');

        const sync = () => {
            if (!is3D || !map3d || !map3d.isStyleLoaded() || typeof getGeoJson !== 'function') return;
            const src = map3d.getSource('overlay-3d');
            if (src) {
                src.setData(getGeoJson() || { type: 'FeatureCollection', features: [] });
            }
        };

        const show3D = () => {
            if (!window.maplibregl) {
                if (window.showGpsToast) window.showGpsToast('ไม่สามารถโหลดแผนที่ 3D ได้', 'error');
                return false;
            }
            const c = leafletMap.getCenter();
            const z = Math.max(2, leafletMap.getZoom() - 1);

            mapEl.style.visibility = 'hidden';
            mapEl.style.pointerEvents = 'none';
            map3dEl.style.display = 'block';
            barEl.style.display = 'flex';

            if (!map3d) {
                map3d = new maplibregl.Map({
                    container: map3dEl,
                    center: [c.lng, c.lat],
                    zoom: z,
                    pitch: 60,
                    bearing: -15,
                    maxPitch: 85,
                    style: {
                        version: 8,
                        sources: {
                            'google-sat': {
                                type: 'raster',
                                tiles: [
                                    'https://mt0.google.com/vt/lyrs=y&x={x}&y={y}&z={z}',
                                    'https://mt1.google.com/vt/lyrs=y&x={x}&y={y}&z={z}'
                                ],
                                tileSize: 256,
                                attribution: '&copy; Google Maps'
                            },
                            'terrarium-dem': {
                                type: 'raster-dem',
                                tiles: ['https://s3.amazonaws.com/elevation-tiles-prod/terrarium/{z}/{x}/{y}.png'],
                                encoding: 'terrarium',
                                tileSize: 256,
                                maxzoom: 14
                            },
                            'overlay-3d': {
                                type: 'geojson',
                                data: (typeof getGeoJson === 'function' ? getGeoJson() : null) || { type: 'FeatureCollection', features: [] }
                            }
                        },
                        terrain: { source: 'terrarium-dem', exaggeration: parseFloat(exagInput?.value || '1.6') },
                        layers: [
                            { id: 'sat-layer', type: 'raster', source: 'google-sat' },
                            {
                                id: 'overlay-fill',
                                type: 'fill',
                                source: 'overlay-3d',
                                filter: ['==', ['geometry-type'], 'Polygon'],
                                paint: { 'fill-color': ['coalesce', ['get', 'color'], '#06b6d4'], 'fill-opacity': 0.25 }
                            },
                            {
                                id: 'overlay-line',
                                type: 'line',
                                source: 'overlay-3d',
                                filter: ['in', ['geometry-type'], ['literal', ['LineString', 'Polygon']]],
                                paint: { 'line-color': ['coalesce', ['get', 'color'], '#38bdf8'], 'line-width': 3.5 }
                            },
                            {
                                id: 'overlay-pts',
                                type: 'circle',
                                source: 'overlay-3d',
                                filter: ['==', ['geometry-type'], 'Point'],
                                paint: {
                                    'circle-radius': 7,
                                    'circle-color': ['coalesce', ['get', 'color'], '#3b82f6'],
                                    'circle-stroke-width': 2,
                                    'circle-stroke-color': '#ffffff'
                                }
                            }
                        ]
                    }
                });
                map3d.addControl(new maplibregl.NavigationControl({ visualizePitch: true }), 'top-right');
                map3d.on('error', (e) => console.warn('[MAP_3D]', e?.error?.message || e));
                map3d.on('load', () => {
                    map3d.resize();
                    sync();
                });

                popup3d = new maplibregl.Popup({ closeButton: false, closeOnClick: false });
                const showLabelPopup = (e) => {
                    const label = e.features?.[0]?.properties?.label;
                    if (!label) return;
                    map3d.getCanvas().style.cursor = 'pointer';
                    popup3d.setLngLat(e.lngLat).setText(label).addTo(map3d);
                };
                const hideLabelPopup = () => {
                    map3d.getCanvas().style.cursor = '';
                    popup3d.remove();
                };
                ['overlay-pts', 'overlay-fill', 'overlay-line'].forEach((layerId) => {
                    map3d.on('mouseenter', layerId, showLabelPopup);
                    map3d.on('mouseleave', layerId, hideLabelPopup);
                });

                if (typeof on3DClick === 'function') {
                    map3d.on('click', (e) => on3DClick(e.lngLat.lat, e.lngLat.lng));
                }
            } else {
                map3d.jumpTo({ center: [c.lng, c.lat], zoom: z, pitch: 60 });
                requestAnimationFrame(() => map3d.resize());
                sync();
            }
            setTimeout(() => map3d && map3d.resize(), 150);
            return true;
        };

        const show2D = () => {
            if (map3d) {
                const c = map3d.getCenter();
                leafletMap.setView([c.lat, c.lng], Math.round(map3d.getZoom() + 1));
            }
            map3dEl.style.display = 'none';
            barEl.style.display = 'none';
            mapEl.style.visibility = 'visible';
            mapEl.style.pointerEvents = 'auto';
            setTimeout(() => leafletMap.invalidateSize(), 60);
        };

        exagInput?.addEventListener('input', () => {
            const val = parseFloat(exagInput.value) || 1.6;
            if (exagLabel) exagLabel.textContent = val.toFixed(1) + 'x';
            if (map3d && map3d.isStyleLoaded()) {
                map3d.setTerrain({ source: 'terrarium-dem', exaggeration: val });
            }
        });

        buttonEl.addEventListener('click', () => {
            if (!is3D) {
                if (show3D()) {
                    is3D = true;
                    buttonEl.classList.remove('btn-outline-warning');
                    buttonEl.classList.add('btn-warning', 'text-dark');
                    buttonEl.textContent = '2D';
                }
            } else {
                is3D = false;
                show2D();
                buttonEl.classList.add('btn-outline-warning');
                buttonEl.classList.remove('btn-warning', 'text-dark');
                buttonEl.textContent = '3D';
            }
        });

        return {
            is3D: () => is3D,
            sync,
            resize: () => { if (is3D && map3d) map3d.resize(); }
        };
    }
};
