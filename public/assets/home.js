/**
 * =====================================================================
 * WEBGIS 3D - SCRIPT UTAMA (VERSI DINAMIS DATABASE POSTGIS)
 * =====================================================================
 * PENJELASAN KE PESERTA:
 * File ini adalah inti dari tampilan peta 3D kita. Alih-alih menulis (hardcode)
 * nama layer satu per satu, script ini membaca variabel global `window.DB_DATA`
 * yang sebelumnya sudah disuntikkan oleh PHP (CodeIgniter) di file home.php.
 * =====================================================================
 */

document.addEventListener('DOMContentLoaded', function () {

    // =====================================================================
    // 1. KONFIGURASI DASAR & INISIALISASI VIEWER CESIUM
    // =====================================================================
    const baseUrl = window.appBaseUrl || '/';
    const geoServerUrl = 'http://localhost:8080/geoserver/'; // Beri tahu peserta untuk menyesuaikan port dengan PC masing-masing

    // PENJELASAN KE PESERTA: Cesium secara default butuh token dari Cesium Ion.
    // Karena kita pakai server lokal dan data mandiri, token ini dimatikan agar tidak error/muncul peringatan.
    Cesium.Ion.defaultAccessToken = undefined;

    // Menyiapkan Peta Dasar (Basemap)
    const baseLayers = {
        osm: new Cesium.UrlTemplateImageryProvider({
            url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
            maximumLevel: 19
        }),
        satellite: new Cesium.UrlTemplateImageryProvider({
            url: 'https://mt1.google.com/vt/lyrs=s&x={x}&y={y}&z={z}',
            maximumLevel: 20
        })
    };

    // Membangun Globe 3D Cesium
    // PENJELASAN KE PESERTA: Parameter 'false' di bawah ini tujuannya untuk 
    // menyembunyikan UI/tombol bawaan Cesium yang menuh-menuhin layar, 
    // karena kita akan buat UI custom sendiri pakai HTML/CSS.
    const viewer = new Cesium.Viewer('cesiumContainer', {
        animation: false,
        baseLayerPicker: false,
        fullscreenButton: true,
        geocoder: false,
        homeButton: false,
        infoBox: true,
        sceneModePicker: false,
        selectionIndicator: true,
        timeline: false,
        navigationHelpButton: false,
        scene3DOnly: true,
        baseLayer: new Cesium.ImageryLayer(baseLayers.satellite)
    });

    // Sembunyikan tulisan copyright Cesium di bawah
    viewer.cesiumWidget.creditContainer.style.display = 'none';
    
    // Wajib di-true-kan agar model 3D tidak tembus pandang atau melayang jika ada data Terrain/Elevasi
    viewer.scene.globe.depthTestAgainstTerrain = true;

    // Posisi awal kamera: Kamera terbang ke tengah wilayah Indonesia dengan ketinggian 4500 km
    viewer.camera.flyTo({
        destination: Cesium.Cartesian3.fromDegrees(113.9, -0.8, 4500000),
        duration: 2.0
    });

    // Event Listener: Mengganti Peta Dasar jika Radio Button di panel kiri diklik
    document.querySelectorAll('input[name="basemap"]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            viewer.imageryLayers.remove(viewer.imageryLayers.get(0));
            viewer.imageryLayers.addImageryProvider(baseLayers[this.value], 0);
        });
    });

    // Event Listener: Menangkap pergerakan Mouse untuk Panel Koordinat (Kanan Bawah)
    const coordHandler = new Cesium.ScreenSpaceEventHandler(viewer.scene.canvas);
    coordHandler.setInputAction(function (movement) {
        // Tembak sinar dari kamera ke titik mouse di bumi (ellipsoid)
        const cartesian = viewer.camera.pickEllipsoid(movement.endPosition, viewer.scene.globe.ellipsoid);
        if (!cartesian) return;
        
        // Ubah dari format Cartesian (X,Y,Z bumi) ke derajat (Lon, Lat)
        const carto = Cesium.Cartographic.fromCartesian(cartesian);
        document.getElementById('lat-val').innerText = Cesium.Math.toDegrees(carto.latitude).toFixed(5);
        document.getElementById('lng-val').innerText = Cesium.Math.toDegrees(carto.longitude).toFixed(5);
        document.getElementById('alt-val').innerText = (viewer.camera.positionCartographic.height / 1000).toFixed(1) + ' km';
    }, Cesium.ScreenSpaceEventType.MOUSE_MOVE);


    // =====================================================================
    // 2. HELPER UMUM (LOADER & TOAST)
    // =====================================================================
    // Fungsi sederhana untuk memunculkan/menyembunyikan logo loading dan popup notifikasi
    function showLoader() {
        const loader = document.getElementById('map-loader');
        if(loader) loader.style.display = 'block';
    }
    function hideLoader() {
        const loader = document.getElementById('map-loader');
        if(loader) loader.style.display = 'none';
    }
    function toast(icon, title) {
        if (typeof Swal !== 'undefined') {
            Swal.fire({ toast: true, position: 'top-end', icon: icon, title: title, showConfirmButton: false, timer: 2500 });
        } else {
            console.log(`[${icon}] ${title}`);
        }
    }


    // =====================================================================
    // 3. MAPPING EVENT LISTENER DARI DATABASE (DYNAMIC LAYERS)
    // =====================================================================
    // Tangkap data yang dilempar dari PHP. Jika kosong, sediakan array kosong sbg fallback.
    const db = window.DB_DATA || { rasters: [], vectors: [], terrains: [], mesh: [], pc: [], models: [] };

    // --- A. TERRAIN (CTB DOCKER) ---
    let activeTerrains = {};
    if (db.terrains) {
        db.terrains.forEach(item => {
            let el = document.getElementById('toggle-terrain-' + item.id);
            if (el) {
                el.addEventListener('change', async function () {
                    if (this.checked) {
                        showLoader();
                        try {
                            const terrainUrl = baseUrl + item.folder_path;
                            // PENJELASAN KE PESERTA: requestVertexNormals penting untuk bayangan terrain 3D
                            const provider = await Cesium.CesiumTerrainProvider.fromUrl(terrainUrl, {
                                requestVertexNormals: true
                            });
                            viewer.scene.setTerrain(new Cesium.Terrain(provider));
                            activeTerrains[item.id] = true;

                            // JURUS ZOOM PINTAR: Kita baca file layer.json dari hasil CTB untuk 
                            // mengetahui letak pasti kotak bounding-nya, lalu paksa kamera Cesium terbang ke sana.
                            const layerJson = await fetch(terrainUrl + 'layer.json').then(r => r.json());
                            if (layerJson.available && layerJson.available.length > 0) {
                                const z = layerJson.available.length - 1;
                                const tile = layerJson.available[z][0];
                                const cols = Math.pow(2, z + 1);
                                const rows = Math.pow(2, z);
                                const west = -180 + (tile.startX / cols) * 360;
                                const east = -180 + ((tile.endX + 1) / cols) * 360;
                                const south = -90 + (tile.startY / rows) * 180;
                                const north = -90 + ((tile.endY + 1) / rows) * 180;
                                viewer.camera.flyTo({
                                    destination: Cesium.Rectangle.fromDegrees(west, south, east, north),
                                    duration: 2.0
                                });
                            } else if (layerJson.bounds) {
                                const b = layerJson.bounds;
                                viewer.camera.flyTo({
                                    destination: Cesium.Rectangle.fromDegrees(b[0], b[1], b[2], b[3]),
                                    duration: 2.0
                                });
                            }
                        } catch (err) {
                            console.error('Gagal memuat terrain CTB:', err);
                            toast('error', 'Terrain gagal dimuat');
                            this.checked = false; // Kembalikan posisi toggle (sakelar) jika error
                        }
                        hideLoader();
                    } else {
                        // Reset bumi kembali bulat sempurna (tanpa elevasi)
                        viewer.scene.setTerrain(new Cesium.Terrain(new Cesium.EllipsoidTerrainProvider()));
                        delete activeTerrains[item.id];
                    }
                });
            }
        });
    }

    // --- B. RASTER GEOSERVER (WMS) ---
    let activeRasters = {};
    if (db.rasters) {
        db.rasters.forEach(item => {
            let el = document.getElementById('toggle-raster-' + item.id);
            if (el) {
                el.addEventListener('change', function () {
                    if (this.checked) {
                        showLoader();
                        const fullLayerName = item.workspace + ':' + item.layer_name;
                        // Tarik gambar berformat tile dari layanan WMS GeoServer
                        const provider = new Cesium.WebMapServiceImageryProvider({
                            url: geoServerUrl + 'wms',
                            layers: fullLayerName,
                            parameters: { transparent: 'true', format: 'image/png', tiled: true }
                        });
                        const layer = viewer.imageryLayers.addImageryProvider(provider);
                        activeRasters[item.id] = layer;

                        // JURUS ZOOM PINTAR WMS: Buka URL GetCapabilities milik GeoServer,
                        // Parse format XML-nya untuk mencari BoundingBox, lalu perintahkan kamera terbang ke BoundingBox tersebut.
                        const bboxUrl = geoServerUrl + 'wms?service=WMS&version=1.1.1&request=GetCapabilities';
                        fetch(bboxUrl)
                            .then(res => res.text())
                            .then(str => {
                                const xml = new DOMParser().parseFromString(str, 'text/xml');
                                const layers = xml.getElementsByTagName('Layer');
                                for (let i = 0; i < layers.length; i++) {
                                    const nameTag = layers[i].getElementsByTagName('Name')[0];
                                    if (nameTag && nameTag.textContent === fullLayerName) {
                                        const bbox = layers[i].getElementsByTagName('LatLonBoundingBox')[0];
                                        if (bbox) {
                                            viewer.camera.flyTo({
                                                destination: Cesium.Rectangle.fromDegrees(
                                                    parseFloat(bbox.getAttribute('minx')), parseFloat(bbox.getAttribute('miny')),
                                                    parseFloat(bbox.getAttribute('maxx')), parseFloat(bbox.getAttribute('maxy'))
                                                ),
                                                duration: 2.0
                                            });
                                        }
                                        break;
                                    }
                                }
                            }).finally(hideLoader);
                    } else {
                        if (activeRasters[item.id]) {
                            viewer.imageryLayers.remove(activeRasters[item.id]);
                            delete activeRasters[item.id];
                        }
                    }
                });
            }
        });
    }

    // --- C. VECTOR GEOSERVER (WFS / GeoJSON) ---
    let activeVectors = {};
    if (db.vectors) {
        db.vectors.forEach(item => {
            let el = document.getElementById('toggle-vector-' + item.id);
            if (el) {
                el.addEventListener('change', async function () {
                    if (this.checked) {
                        showLoader();
                        try {
                            const fullLayerName = item.workspace + ':' + item.layer_name;
                            // Susun parameter URL untuk meminta data mentah ke GeoServer via WFS
                            const params = new URLSearchParams({
                                service: 'WFS', version: '1.1.0', request: 'GetFeature',
                                typeName: fullLayerName, outputFormat: 'application/json'
                            });
                            const wfsUrl = geoServerUrl + 'wfs?' + params.toString();

                            // Load JSON dari GeoServer dan tempel/clamp ke tanah (supaya nempel kalau ada terrain)
                            const source = await Cesium.GeoJsonDataSource.load(wfsUrl, {
                                stroke: Cesium.Color.fromCssColorString('#0ea5e9'),
                                fill: Cesium.Color.fromCssColorString('#0ea5e9').withAlpha(0.4),
                                strokeWidth: 2,
                                clampToGround: true
                            });

                            viewer.dataSources.add(source);
                            // Cesium punya fitur terbang otomatis ke sumber data GeoJSON
                            viewer.flyTo(source, {
                                duration: 2.0,
                                offset: new Cesium.HeadingPitchRange(0, Cesium.Math.toRadians(-90), 0)
                            });
                            activeVectors[item.id] = source;
                        } catch (err) {
                            console.error('Gagal memuat vector WFS:', err);
                            toast('error', 'Layer vector gagal dimuat');
                            this.checked = false;
                        }
                        hideLoader();
                    } else {
                        if (activeVectors[item.id]) {
                            viewer.dataSources.remove(activeVectors[item.id], true);
                            delete activeVectors[item.id];
                        }
                    }
                });
            }
        });
    }

    // --- D. MODEL 3D (GLB / KMZ) ---
    let activeModels = {};
    if (db.models) {
        db.models.forEach(item => {
            let el = document.getElementById('toggle-model-' + item.id);
            if (el) {
                el.addEventListener('change', function () {
                    if (this.checked) {
                        // PENJELASAN KE PESERTA: 
                        // Di database, nilai lon dan lat ini adalah hasil ekstrak fungsi PostGIS ST_X dan ST_Y.
                        const position = Cesium.Cartesian3.fromDegrees(
                            parseFloat(item.lon), 
                            parseFloat(item.lat), 
                            parseFloat(item.alt)
                        );
                        
                        // Rotasi model (HeadingPitchRoll). 90 derajat supaya orientasinya benar.
                        const heading = Cesium.Math.toRadians(90);
                        const hpr = new Cesium.HeadingPitchRoll(heading, 0, 0);
                        const orientation = Cesium.Transforms.headingPitchRollQuaternion(position, hpr);

                        let cctvUrl = null;

                        // MENYUSUN INFOBOX (Tabel Atribut yang muncul saat diklik)
                        let htmlDeskripsi = '<table class="cesium-infoBox-defaultTable"><tbody>';
                        try {
                            // Parse JSONB dari database
                            let attrObj = JSON.parse(item.attributes);
                            if(attrObj && typeof attrObj === 'object') {
                                // Tangkap URL CCTV jika ada
                                if (attrObj.cctv_url) cctvUrl = attrObj.cctv_url;

                                // Looping isi JSON jadi tabel
                                for(const [key, val] of Object.entries(attrObj)) {
                                    if(key === 'cctv_url') continue; // Sembunyikan link mentah dari tampilan tabel
                                    // Bersihkan nama kunci (contoh: 'nama_pemilik' jadi 'Nama Pemilik')
                                    let cleanKey = key.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase());
                                    htmlDeskripsi += `<tr><th>${cleanKey}</th><td>${val}</td></tr>`;
                                }
                            }
                        } catch(e) {
                            console.error("Gagal parse JSONB attributes model", e);
                        }
                        htmlDeskripsi += '</tbody></table>';

                        // Kalau ada link CCTV, tambahkan pesan instruksi di bawah tabel InfoBox
                        if (cctvUrl) {
                            htmlDeskripsi += `<div style="text-align:center; padding:10px; border-top:1px solid #666;"><b style="color:#ef4444;"><i class="fas fa-video text-danger"></i> TONTON LIVE CCTV...</b></div>`;
                        }

                        // Menambah Model Entity ke Globe
                        const entity = viewer.entities.add({
                            name: item.name,
                            position: position,
                            orientation: orientation,
                            model: {
                                uri: baseUrl + item.file_path,
                                scale: 1.0,
                                heightReference: Cesium.HeightReference.CLAMP_TO_GROUND
                            },
                            description: htmlDeskripsi
                        });
                        
                        // SIMPAN PROPERTI KUSTOM: Untuk ditangkap oleh event onClick nanti
                        entity.custom_cctv_url = cctvUrl;

                        viewer.zoomTo(entity, new Cesium.HeadingPitchRange(0, Cesium.Math.toRadians(-30), 150));
                        activeModels[item.id] = entity;
                    } else {
                        if (activeModels[item.id]) {
                            viewer.entities.remove(activeModels[item.id]);
                            delete activeModels[item.id];
                        }
                    }
                });
            }
        });
    }

    // --- E. 3D TILES (MESH & POINT CLOUDS AGISOFT) ---
    let activeTiles = {};
    const bind3DTiles = (dataArray, prefix) => {
        if(!dataArray) return;
        dataArray.forEach(item => {
            let el = document.getElementById(`toggle-${prefix}-${item.id}`);
            if (el) {
                el.addEventListener('change', async function () {
                    if (this.checked) {
                        showLoader();
                        try {
                            const tilesetUrl = baseUrl + item.url_path;
                            // Load data berat (Mesh/Point Cloud) secara asinkron
                            const tileset = await Cesium.Cesium3DTileset.fromUrl(tilesetUrl, {
                                maximumScreenSpaceError: 16 // Optimasi FPS saat dirender
                            });
                            
                            // 1. Parsing JSONB Attributes (Sama seperti logika di Model GLB)
                            let htmlDeskripsi = '<table class="cesium-infoBox-defaultTable"><tbody>';
                            try {
                                let attrObj = JSON.parse(item.attributes);
                                if(attrObj && typeof attrObj === 'object') {
                                    for(const [key, val] of Object.entries(attrObj)) {
                                        let cleanKey = key.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase());
                                        htmlDeskripsi += `<tr><th>${cleanKey}</th><td>${val}</td></tr>`;
                                    }
                                }
                            } catch(e) {
                                console.error("Gagal parse JSONB attributes 3D Tiles", e);
                            }
                            htmlDeskripsi += '</tbody></table>';

                            // 2. Suntikkan variabel kustom (Trik rahasia karena Tileset tidak punya kolom bawaan ini)
                            tileset.custom_nama = item.name;
                            tileset.custom_deskripsi = htmlDeskripsi;

                            viewer.scene.primitives.add(tileset);
                            
                            // 3. Smart Zoom otomatis dengan membaca BoundingSphere milik 3D Tiles
                            let bs = tileset.boundingSphere;
                            let radius = bs ? bs.radius : 100;
                            viewer.zoomTo(tileset, new Cesium.HeadingPitchRange(0, Cesium.Math.toRadians(-40), radius * 2.5));
                            
                            activeTiles[item.id] = tileset;
                        } catch (err) {
                            console.error(`Gagal memuat 3D Tiles (${prefix}):`, err);
                            toast('error', `Data ${prefix.toUpperCase()} gagal dimuat`);
                            this.checked = false;
                        }
                        hideLoader();
                    } else {
                        if (activeTiles[item.id]) {
                            viewer.scene.primitives.remove(activeTiles[item.id]);
                            delete activeTiles[item.id];
                        }
                    }
                });
            }
        });
    };
    
    // Inisialisasi binding 3D Tiles
    bind3DTiles(db.mesh, 'mesh');
    bind3DTiles(db.pc, 'pc');

    // =====================================================================
    // 3.5. GLOBAL EVENT HANDLER UNTUK KLIK 3D TILES (MEMUNCULKAN INFOBOX)
    // =====================================================================
    // PENJELASAN KE PESERTA (PRO TIP!):
    // 3D Tiles (Mesh/PC) itu masuknya sebagai "Primitive" di Cesium, BUKAN "Entity".
    // Makanya, InfoBox tidak akan muncul otomatis kalau kita klik.
    // Kita harus buat alat penangkap (ScreenSpaceEventHandler) untuk membaca area klik,
    // lalu kita buatkan 'Entity Bohongan / Dummy' supaya InfoBox-nya terpancing keluar.

    const tilesClickHandler = new Cesium.ScreenSpaceEventHandler(viewer.scene.canvas);
    tilesClickHandler.setInputAction(function (click) {
        // Ambil objek apa saja yang ada di bawah kursor saat diklik
        const pickedObject = viewer.scene.pick(click.position);
        
        if (Cesium.defined(pickedObject)) {
            let targetPrimitive = null;

            // Jika yang diklik adalah struktur Mesh Feature (biasanya 3D Mesh)
            if (pickedObject instanceof Cesium.Cesium3DTileFeature) {
                targetPrimitive = pickedObject.tileset;
            } 
            // Jika yang diklik adalah Point Cloud (biasanya terbaca sebagai primitivenya langsung)
            else if (pickedObject.primitive instanceof Cesium.Cesium3DTileset) {
                targetPrimitive = pickedObject.primitive;
            }

            // Jika objek tersebut memiliki properti kustom 'custom_deskripsi' yang kita pasang di tahap sebelumnya
            if (targetPrimitive && targetPrimitive.custom_deskripsi) {
                // Tembak Entity Dummy ke dalam sistem seleksi Cesium agar InfoBox terbuka
                viewer.selectedEntity = new Cesium.Entity({
                    name: targetPrimitive.custom_nama,
                    description: targetPrimitive.custom_deskripsi
                });
            }
        }
    }, Cesium.ScreenSpaceEventType.LEFT_CLICK);


    // =====================================================================
    // 3.6. FUNGSI PEMUTAR CCTV (FLOATING PANEL DIGITAL TWIN)
    // =====================================================================
    // PENJELASAN KE PESERTA: Ini logic utama Digital Twin untuk sensor video.
    // Browser biasanya tidak mengerti file streaming .m3u8 secara default.
    // Kita gunakan library eksternal 'HLS.js' untuk memproses dan menempelkannya ke tag <video>.
    
    window.playCCTV = function(title, url) {
        const panel = document.getElementById('cctv-floating-panel');
        const video = document.getElementById('cctv-video-player');
        
        document.getElementById('cctv-title').innerText = 'LIVE: ' + title;
        panel.style.display = 'block';

        // Bersihkan memori video player yang lama sebelum memainkan yang baru
        if (window.hlsInstance) window.hlsInstance.destroy();
        
        if (typeof Hls !== 'undefined' && Hls.isSupported()) {
            window.hlsInstance = new Hls();
            window.hlsInstance.loadSource(url);
            window.hlsInstance.attachMedia(video);
            window.hlsInstance.on(Hls.Events.MANIFEST_PARSED, function() {
                video.play();
            });
            window.hlsInstance.on(Hls.Events.ERROR, function(event, data) {
                if (data.fatal) {
                    console.error('CCTV Error:', data);
                    toast('error', 'CCTV sedang offline / error jaringan.');
                }
            });
        } 
        // Fallback untuk browser Apple (Safari) yang sudah dukung m3u8 secara native
        else if (video.canPlayType('application/vnd.apple.mpegurl')) {
            video.src = url;
            video.addEventListener('loadedmetadata', function() { video.play(); });
        }
    };

    // Fungsi tombol X (Tutup) di panel CCTV
    window.closeCCTV = function() {
        const panel = document.getElementById('cctv-floating-panel');
        const video = document.getElementById('cctv-video-player');
        
        panel.style.display = 'none';
        
        if (window.hlsInstance) window.hlsInstance.destroy();
        if (video) {
            video.pause();
            video.removeAttribute('src');
            video.load();
        }
        // Lepas fokus dari model 3D agar InfoBox juga tertutup
        viewer.selectedEntity = undefined; 
    };

    // Menangkap Event: Saat InfoBox/Entity sebuah GLB Model terpilih (diklik)
    viewer.selectedEntityChanged.addEventListener(function(selectedEntity) {
        // Jika entity itu punya link CCTV, jalankan fungsi pemutar di atas!
        if (Cesium.defined(selectedEntity) && selectedEntity.custom_cctv_url) {
            window.playCCTV(selectedEntity.name, selectedEntity.custom_cctv_url);
        }
    });


    // =====================================================================
    // 4. FITUR PENCARIAN DI LAYER PANEL KANAN
    // =====================================================================
    
    document.querySelectorAll('.layer-search-input').forEach(function (input) {
        input.addEventListener('input', function () {
            const keyword = this.value.toLowerCase();
            const container = document.querySelector(this.dataset.target);
            
            // Loop semua kotak layer dan hide/show berdasarkan kecocokan kata
            container.querySelectorAll('.layer-card').forEach(function (card) {
                const title = card.querySelector('.layer-card-title').innerText.toLowerCase();
                if (title.includes(keyword)) {
                    card.style.display = 'flex';
                } else {
                    card.style.display = 'none';
                }
            });

            // Trik UI: Kalau satu blok kategori (misal kategori Vector) kosong melompong 
            // karena filter pencarian, sembunyikan juga judul bloknya biar rapi.
            container.querySelectorAll('.layer-section').forEach(function (section) {
                const visibleCards = section.querySelectorAll('.layer-card[style="display: flex;"]');
                const hasCards = section.querySelectorAll('.layer-card').length > 0;
                
                if(hasCards && visibleCards.length === 0) {
                    section.style.display = 'none';
                } else {
                    section.style.display = 'block';
                }
            });
        });
    });

});