<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no" />

    <title>WebGIS 3D Sederhana - Training</title>
    <link rel="icon" href="<?= base_url('favicon.ico') ?>" type="image/x-icon">

    <script src="https://cesium.com/downloads/cesiumjs/releases/1.114/Build/Cesium/Cesium.js"></script>
    <link href="https://cesium.com/downloads/cesiumjs/releases/1.114/Build/Cesium/Widgets/widgets.css" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script src="https://cdn.jsdelivr.net/npm/hls.js@latest"></script>

    <link rel="stylesheet" href="<?= base_url('assets/home.css') ?>">
    <script src="<?= base_url('assets/home.js') ?>"></script>
</head>

<body>
    <script>
        // Memastikan ada trailing slash di akhir URL dasar aplikasi
        window.appBaseUrl = "<?= rtrim(base_url(), '/') . '/' ?>";
        
        // =========================================================================
        // JURUS INJECT DATA (Sangat Penting!)
        // PENJELASAN KE PESERTA: Di sinilah jembatan antara Backend (PHP) dan Frontend (JS).
        // Data dari CodeIgniter di-encode jadi JSON, lalu dilempar ke variabel global window.DB_DATA.
        // Nanti file home.js tinggal baca variabel ini untuk nge-load layer ke Cesium.
        // =========================================================================
        window.DB_DATA = <?= json_encode([
            'rasters'  => $raster_layers ?? [],
            'vectors'  => $vector_layers ?? [],
            'terrains' => $terrains ?? [],
            'mesh'     => $tiles_mesh ?? [],
            'pc'       => $tiles_pc ?? [],
            'models'   => $models_3d ?? []
        ]) ?>;
    </script>

    <div id="map-loader">
        <i class="fas fa-spinner fa-spin"></i> Memuat layer...
    </div>

    <div id="cesiumContainer"></div>

    <div id="header-box">
        <img src="<?= base_url('GAS.png') ?>" alt="Logo GAS" class="header-logo">
        <div>
            <div class="app-title">WebGIS 3D Sederhana</div>
            <span class="app-subtitle">Training Frontend 3D GIS</span>
        </div>
        
        <div class="manage-dropdown-container">
            <button class="btn-manage" onclick="document.getElementById('manage-dropdown').classList.toggle('show')">
                <i class="fas fa-cog"></i>
            </button>
            <div id="manage-dropdown" class="dropdown-menu">
                <a href="<?= base_url('manage') ?>"><i class="fas fa-database"></i> Manajemen Data</a>
            </div>
        </div>
    </div>

    <div id="coord-box">
        <div class="coord-item">
            <span class="coord-label">LAT</span>
            <span id="lat-val" class="coord-num">-</span>
        </div>
        <div class="coord-item">
            <span class="coord-label">LON</span>
            <span id="lng-val" class="coord-num">-</span>
        </div>
        <div class="coord-item">
            <span class="coord-label">TINGGI KAMERA</span>
            <span id="alt-val" class="coord-num">-</span>
        </div>
    </div>

    <button id="toggle-panel-btn" onclick="document.getElementById('layer-panel').classList.toggle('panel-hidden')">
        <i class="fa-solid fa-layer-group"></i>
    </button>

    <div id="layer-panel">
        <div class="panel-header">
            <h6><i class="fas fa-database"></i> Data Layer</h6>
            <button class="btn-close-panel" onclick="document.getElementById('layer-panel').classList.add('panel-hidden')">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <div style="padding: 10px 16px; border-bottom: 1px solid var(--border-soft);">
            <input type="text" class="layer-search-input" data-target=".panel-body" placeholder="Cari layer..." style="width: 100%; padding: 8px; border: 1px solid var(--border-soft); border-radius: 6px; font-size: 0.8rem; outline: none;">
        </div>

        <div class="panel-body">

            <div class="layer-section">
                <div class="layer-section-title" style="color:#10b981;">
                    <i class="fas fa-map"></i> Peta Dasar
                </div>
                <div class="basemap-options">
                    <label class="basemap-option">
                        <input type="radio" name="basemap" value="satellite" checked>
                        <span>Satelit</span>
                    </label>
                    <label class="basemap-option">
                        <input type="radio" name="basemap" value="osm">
                        <span>OSM</span>
                    </label>
                </div>
            </div>

            <?php if (!empty($terrains)): ?>
            <div class="layer-section">
                <div class="layer-section-title" style="color:#10b981;">
                    <i class="fas fa-mountain"></i> Terrain (CTB Docker)
                </div>
                <?php foreach ($terrains as $terrain): ?>
                <div class="layer-card">
                    <span class="layer-card-title"><?= esc($terrain->name) ?></span>
                    <label class="custom-toggle">
                        <input type="checkbox" id="toggle-terrain-<?= $terrain->id ?>">
                        <span class="toggle-slider"></span>
                    </label>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php if (!empty($raster_layers)): ?>
            <div class="layer-section">
                <div class="layer-section-title" style="color:#f59e0b;">
                    <i class="fas fa-images"></i> Raster GeoServer (WMS)
                </div>
                <?php foreach ($raster_layers as $raster): ?>
                <div class="layer-card">
                    <span class="layer-card-title"><?= esc($raster->name) ?></span>
                    <label class="custom-toggle">
                        <input type="checkbox" id="toggle-raster-<?= $raster->id ?>">
                        <span class="toggle-slider"></span>
                    </label>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php if (!empty($vector_layers)): ?>
            <div class="layer-section">
                <div class="layer-section-title" style="color:#0ea5e9;">
                    <i class="fas fa-draw-polygon"></i> Vector GeoServer (WFS)
                </div>
                <?php foreach ($vector_layers as $vector): ?>
                <div class="layer-card">
                    <span class="layer-card-title"><?= esc($vector->name) ?></span>
                    <label class="custom-toggle">
                        <input type="checkbox" id="toggle-vector-<?= $vector->id ?>">
                        <span class="toggle-slider"></span>
                    </label>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <div class="layer-section">
                <div class="layer-section-title" style="color:#8b5cf6;">
                    <i class="fas fa-cube"></i> Model 3D & 3D Tiles Lokal
                </div>
                
                <?php if (!empty($models_3d)): ?>
                    <?php foreach ($models_3d as $model): ?>
                    <?php 
                        // Cek apakah di atribut JSONB-nya ada cctv_url
                        $attrs = json_decode($model->attributes, true) ?: [];
                        $cctvUrl = isset($attrs['cctv_url']) ? $attrs['cctv_url'] : null;
                    ?>
                    <div class="layer-card">
                        <span class="layer-card-title">
                            <?= esc($model->name) ?> (GLB)
                            <?php if($cctvUrl): ?>
                                <button type="button" onclick="window.playCCTV('<?= esc($model->name) ?>', '<?= esc($cctvUrl) ?>')" style="background:#ef4444; color:#fff; border:none; padding:2px 6px; border-radius:4px; font-size:0.7rem; margin-left:6px; cursor:pointer;" title="Tonton Live CCTV">
                                    <i class="fas fa-video"></i> Live
                                </button>
                            <?php endif; ?>
                        </span>
                        <label class="custom-toggle">
                            <input type="checkbox" id="toggle-model-<?= $model->id ?>">
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <?php if (!empty($tiles_mesh)): ?>
                    <?php foreach ($tiles_mesh as $mesh): ?>
                    <div class="layer-card">
                        <span class="layer-card-title"><?= esc($mesh->name) ?></span>
                        <label class="custom-toggle">
                            <input type="checkbox" id="toggle-mesh-<?= $mesh->id ?>">
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <?php if (!empty($tiles_pc)): ?>
                    <?php foreach ($tiles_pc as $pc): ?>
                    <div class="layer-card">
                        <span class="layer-card-title"><?= esc($pc->name) ?></span>
                        <label class="custom-toggle">
                            <input type="checkbox" id="toggle-pc-<?= $pc->id ?>">
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

        </div>
    </div>

    <div id="cctv-floating-panel" style="display:none; position:absolute; top:80px; left:20px; width:320px; background:var(--bg-glass); backdrop-filter:blur(8px); border:1px solid rgba(255,255,255,0.6); border-radius:12px; box-shadow:var(--shadow-lg); z-index:9999; overflow:hidden;">
        <div id="cctv-header" style="background:#1e293b; color:#fff; padding:8px 12px; font-size:0.8rem; font-weight:bold; display:flex; justify-content:space-between; align-items:center;">
            <span><i class="fas fa-video text-danger"></i> <span id="cctv-title">CCTV</span></span>
            <button onclick="window.closeCCTV()" style="background:none; border:none; color:#fff; cursor:pointer;"><i class="fas fa-times"></i></button>
        </div>
        <div style="width:100%; aspect-ratio:16/9; background:#000;">
            <video id="cctv-video-player" style="width:100%; height:100%;" controls autoplay playsinline></video>
        </div>
    </div>

    <script>
        // Event global untuk menutup dropdown menu management jika pengguna melakukan klik di luar area komponen
        window.addEventListener('click', function(e) {
            const container = document.querySelector('.manage-dropdown-container');
            if (container && !container.contains(e.target)) {
                const dropdown = document.getElementById('manage-dropdown');
                if (dropdown && dropdown.classList.contains('show')) {
                    dropdown.classList.remove('show');
                }
            }
        });
    </script>
</body>
</html>