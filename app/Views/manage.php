<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Manajemen Data GIS</title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
    
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
    <style>
        body { background-color: #f8fafc; }
        /* Styling untuk form atribut dinamis agar sejajar menyamping */
        .dynamic-attr-row { display: flex; gap: 10px; margin-bottom: 10px; }
        .table-responsive { margin-top: 30px; }
        .table th { background-color: #f1f5f9; font-size: 0.85rem; }
        .table td { vertical-align: middle; font-size: 0.9rem; }
        /* Styling textarea untuk edit JSON agar font-nya seperti di code editor */
        textarea.json-editor { font-family: monospace; font-size: 0.85rem; height: 120px; }
    </style>
</head>
<body>

<nav class="navbar navbar-dark bg-dark mb-4">
    <div class="container">
        <a class="navbar-brand" href="<?= base_url('/') ?>"><i class="fas fa-arrow-left"></i> Kembali ke WebGIS</a>
        <span class="navbar-text text-white fw-bold">Data Management Panel</span>
    </div>
</nav>

<div class="container bg-white p-4 rounded shadow-sm mb-5">
    
    <?php if(session()->getFlashdata('success')): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <?= session()->getFlashdata('success') ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <ul class="nav nav-tabs" id="myTab" role="tablist">
        <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#geoserver" type="button">GeoServer</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#terrain" type="button">Terrain (CTB)</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tiles3d" type="button">3D Tiles</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#models" type="button">Model 3D (GLB)</button></li>
    </ul>

    <div class="tab-content pt-4" id="myTabContent">
        
        <div class="tab-pane fade show active" id="geoserver" role="tabpanel">
            <h5 class="mb-3"><i class="fas fa-plus-circle text-primary"></i> Tambah Layer GeoServer</h5>
            <form action="<?= base_url('manage/save_geoserver') ?>" method="POST" class="mb-4">
                <div class="row">
                    <div class="col-md-6 mb-3"><label>Nama Alias Layer</label><input type="text" name="name" class="form-control" required></div>
                    <div class="col-md-6 mb-3">
                        <label>Tipe Layer</label>
                        <select name="layer_type" class="form-select">
                            <option value="vector">Vector (WFS)</option>
                            <option value="raster">Raster (WMS)</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3"><label>Workspace GeoServer</label><input type="text" name="workspace" class="form-control" required></div>
                    <div class="col-md-6 mb-3"><label>Nama Layer GeoServer</label><input type="text" name="layer_name" class="form-control" required></div>
                </div>
                <div class="mb-3">
                    <label class="fw-bold">Atribut Dinamis</label>
                    <div id="attr-geoserver"></div>
                    <button type="button" class="btn btn-sm btn-outline-secondary mt-2" onclick="addAttr('attr-geoserver')">+ Tambah Atribut</button>
                </div>
                <button type="submit" class="btn btn-primary">Simpan GeoServer</button>
            </form>

            <hr>
            
            <h5 class="mt-4 mb-3"><i class="fas fa-list text-primary"></i> Daftar Layer GeoServer</h5>
            <div class="table-responsive">
                <table class="table table-bordered table-hover">
                    <thead><tr><th>ID</th><th>Nama Layer</th><th>Tipe</th><th>Workspace</th><th>Status</th><th>Aksi</th></tr></thead>
                    <tbody>
                        <?php foreach($geoservers as $row): ?>
                        <tr>
                            <td><?= $row->id ?></td>
                            <td><?= esc($row->name) ?></td>
                            <td><span class="badge bg-secondary"><?= strtoupper($row->layer_type) ?></span></td>
                            <td><?= esc($row->workspace) ?>:<?= esc($row->layer_name) ?></td>
                            <td><?= $row->is_active === 't' || $row->is_active == 1 ? '<span class="badge bg-success">Aktif</span>' : '<span class="badge bg-danger">Nonaktif</span>' ?></td>
                            <td>
                                <button class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#editGeoModal<?= $row->id ?>"><i class="fas fa-edit"></i></button>
                                <a href="<?= base_url('manage/delete_geoserver/'.$row->id) ?>" class="btn btn-sm btn-danger" onclick="return confirm('Yakin hapus data ini?')"><i class="fas fa-trash"></i></a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <?php foreach($geoservers as $row): ?>
            <div class="modal fade" id="editGeoModal<?= $row->id ?>" tabindex="-1">
                <div class="modal-dialog">
                    <form action="<?= base_url('manage/update_geoserver/'.$row->id) ?>" method="POST" class="modal-content">
                        <div class="modal-header"><h5 class="modal-title">Edit GeoServer</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                        <div class="modal-body">
                            <div class="mb-2"><label>Nama Alias</label><input type="text" name="name" class="form-control" value="<?= esc($row->name) ?>" required></div>
                            <div class="row">
                                <div class="col-6 mb-2"><label>Workspace</label><input type="text" name="workspace" class="form-control" value="<?= esc($row->workspace) ?>" required></div>
                                <div class="col-6 mb-2"><label>Layer Name</label><input type="text" name="layer_name" class="form-control" value="<?= esc($row->layer_name) ?>" required></div>
                            </div>
                            <div class="mb-2">
                                <label>Tipe Layer</label>
                                <select name="layer_type" class="form-select">
                                    <option value="vector" <?= $row->layer_type == 'vector' ? 'selected' : '' ?>>Vector (WFS)</option>
                                    <option value="raster" <?= $row->layer_type == 'raster' ? 'selected' : '' ?>>Raster (WMS)</option>
                                </select>
                            </div>
                            <div class="mb-2">
                                <label>JSON Attributes</label>
                                <textarea name="attributes_json" class="form-control json-editor"><?= esc($row->attributes) ?></textarea>
                            </div>
                            <div class="form-check form-switch mt-3">
                                <input class="form-check-input" type="checkbox" name="is_active" <?= ($row->is_active === 't' || $row->is_active == 1) ? 'checked' : '' ?>>
                                <label class="form-check-label">Layer Aktif</label>
                            </div>
                        </div>
                        <div class="modal-footer"><button type="submit" class="btn btn-primary">Update</button></div>
                    </form>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <div class="tab-pane fade" id="terrain" role="tabpanel">
            <h5 class="mb-3"><i class="fas fa-plus-circle text-primary"></i> Upload Terrain Baru (CTB)</h5>
            <form action="<?= base_url('manage/save_terrain') ?>" method="POST" enctype="multipart/form-data" class="mb-4">
                <div class="row">
                    <div class="col-md-6 mb-3"><label>Nama Terrain</label><input type="text" name="name" class="form-control" required></div>
                    <div class="col-md-6 mb-3"><label>File ZIP (Hasil CTB Docker)</label><input type="file" name="zip_file" class="form-control" accept=".zip" required></div>
                </div>
                <button type="submit" class="btn btn-primary">Simpan Terrain</button>
            </form>

            <hr>
            
            <h5 class="mt-4 mb-3"><i class="fas fa-list text-primary"></i> Daftar Terrain</h5>
            <div class="table-responsive">
                <table class="table table-bordered table-hover">
                    <thead><tr><th>ID</th><th>Nama Terrain</th><th>Folder Path</th><th>Status</th><th>Aksi</th></tr></thead>
                    <tbody>
                        <?php foreach($terrains as $row): ?>
                        <tr>
                            <td><?= $row->id ?></td>
                            <td><?= esc($row->name) ?></td>
                            <td><code><?= esc($row->folder_path) ?></code></td>
                            <td><?= $row->is_active === 't' || $row->is_active == 1 ? '<span class="badge bg-success">Aktif</span>' : '<span class="badge bg-danger">Nonaktif</span>' ?></td>
                            <td>
                                <button class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#editTerrainModal<?= $row->id ?>"><i class="fas fa-edit"></i></button>
                                <a href="<?= base_url('manage/delete_terrain/'.$row->id) ?>" class="btn btn-sm btn-danger" onclick="return confirm('Hapus Terrain ini beserta file fisiknya?')"><i class="fas fa-trash"></i></a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php foreach($terrains as $row): ?>
            <div class="modal fade" id="editTerrainModal<?= $row->id ?>" tabindex="-1">
                <div class="modal-dialog">
                    <form action="<?= base_url('manage/update_terrain/'.$row->id) ?>" method="POST" enctype="multipart/form-data" class="modal-content">
                        <div class="modal-header"><h5 class="modal-title">Edit Info Terrain</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                        <div class="modal-body">
                            <div class="mb-3"><label>Nama Terrain</label><input type="text" name="name" class="form-control" value="<?= esc($row->name) ?>" required></div>
                            
                            <div class="mb-3 p-3 bg-light rounded border">
                                <label class="fw-bold">Ganti File ZIP (Opsional)</label>
                                <input type="file" name="zip_file" class="form-control form-control-sm mt-1" accept=".zip">
                                <small class="text-muted">Biarkan kosong jika tidak ingin mengubah file terrain.</small>
                            </div>

                            <div class="form-check form-switch mt-3">
                                <input class="form-check-input" type="checkbox" name="is_active" <?= ($row->is_active === 't' || $row->is_active == 1) ? 'checked' : '' ?>>
                                <label class="form-check-label">Terrain Aktif</label>
                            </div>
                        </div>
                        <div class="modal-footer"><button type="submit" class="btn btn-primary">Update</button></div>
                    </form>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <div class="tab-pane fade" id="tiles3d" role="tabpanel">
            <h5 class="mb-3"><i class="fas fa-plus-circle text-primary"></i> Upload 3D Tiles Baru</h5>
            <form action="<?= base_url('manage/save_3dtiles') ?>" method="POST" enctype="multipart/form-data" class="mb-4">
                <div class="row">
                    <div class="col-md-4 mb-3"><label>Nama 3D Tiles</label><input type="text" name="name" class="form-control" required></div>
                    <div class="col-md-4 mb-3">
                        <label>Tipe Data (Agisoft)</label>
                        <select name="tile_type" class="form-select">
                            <option value="mesh">3D Mesh</option>
                            <option value="pointcloud">Point Clouds</option>
                        </select>
                    </div>
                    <div class="col-md-4 mb-3"><label>File ZIP</label><input type="file" name="zip_file" class="form-control" accept=".zip" required></div>
                </div>
                <div class="mb-3">
                    <label class="fw-bold">Atribut Dinamis</label>
                    <div id="attr-tiles"></div>
                    <button type="button" class="btn btn-sm btn-outline-secondary mt-2" onclick="addAttr('attr-tiles')">+ Tambah Atribut</button>
                </div>
                <button type="submit" class="btn btn-primary">Simpan 3D Tiles</button>
            </form>

            <hr>
            
            <h5 class="mt-4 mb-3"><i class="fas fa-list text-primary"></i> Daftar 3D Tiles</h5>
            <div class="table-responsive">
                <table class="table table-bordered table-hover">
                    <thead><tr><th>ID</th><th>Nama Data</th><th>Tipe</th><th>URL Path</th><th>Status</th><th>Aksi</th></tr></thead>
                    <tbody>
                        <?php foreach($tiles_3d as $row): ?>
                        <tr>
                            <td><?= $row->id ?></td>
                            <td><?= esc($row->name) ?></td>
                            <td><span class="badge bg-secondary"><?= strtoupper($row->tile_type) ?></span></td>
                            <td><code style="font-size:0.75rem;"><?= esc($row->url_path) ?></code></td>
                            <td><?= $row->is_active === 't' || $row->is_active == 1 ? '<span class="badge bg-success">Aktif</span>' : '<span class="badge bg-danger">Nonaktif</span>' ?></td>
                            <td>
                                <button class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#editTilesModal<?= $row->id ?>"><i class="fas fa-edit"></i></button>
                                <a href="<?= base_url('manage/delete_3dtiles/'.$row->id) ?>" class="btn btn-sm btn-danger" onclick="return confirm('Hapus 3D Tiles ini beserta file fisiknya?')"><i class="fas fa-trash"></i></a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php foreach($tiles_3d as $row): ?>
            <?php 
                // Decode atribut JSON untuk dirender ulang menjadi form input key-value di dalam Modal Edit
                $attrs = json_decode($row->attributes, true); 
                $modalAttrId = 'edit-attr-tiles-' . $row->id;
            ?>
            <div class="modal fade" id="editTilesModal<?= $row->id ?>" tabindex="-1">
                <div class="modal-dialog">
                    <form action="<?= base_url('manage/update_3dtiles/'.$row->id) ?>" method="POST" enctype="multipart/form-data" class="modal-content">
                        <div class="modal-header"><h5 class="modal-title">Edit Info 3D Tiles</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                        <div class="modal-body">
                            <div class="mb-3"><label>Nama 3D Tiles</label><input type="text" name="name" class="form-control" value="<?= esc($row->name) ?>" required></div>
                            
                            <div class="mb-3 p-3 bg-light rounded border">
                                <label class="fw-bold">Ganti File ZIP (Opsional)</label>
                                <input type="file" name="zip_file" class="form-control form-control-sm mt-1" accept=".zip">
                                <small class="text-muted">Biarkan kosong jika tidak ingin mengubah data tileset.</small>
                            </div>

                            <div class="mb-2">
                                <label class="fw-bold">Atribut Dinamis</label>
                                <div id="<?= $modalAttrId ?>">
                                    <?php if($attrs): foreach($attrs as $k => $v): ?>
                                        <div class="dynamic-attr-row">
                                            <input type="text" name="attr_key[]" class="form-control form-control-sm" value="<?= esc($k) ?>" required placeholder="Kunci">
                                            <input type="text" name="attr_value[]" class="form-control form-control-sm" value="<?= esc($v) ?>" required placeholder="Nilai">
                                            <button type="button" class="btn btn-sm btn-danger" onclick="this.parentElement.remove()"><i class="fas fa-trash"></i></button>
                                        </div>
                                    <?php endforeach; endif; ?>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-secondary mt-2" onclick="addAttr('<?= $modalAttrId ?>')">+ Tambah Atribut</button>
                            </div>
                            <div class="form-check form-switch mt-3">
                                <input class="form-check-input" type="checkbox" name="is_active" <?= ($row->is_active === 't' || $row->is_active == 1) ? 'checked' : '' ?>>
                                <label class="form-check-label">Layer Aktif</label>
                            </div>
                        </div>
                        <div class="modal-footer"><button type="submit" class="btn btn-primary">Update</button></div>
                    </form>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <div class="tab-pane fade" id="models" role="tabpanel">
            <h5 class="mb-3"><i class="fas fa-plus-circle text-primary"></i> Upload Model GLB Baru</h5>
            <form action="<?= base_url('manage/save_model') ?>" method="POST" enctype="multipart/form-data" class="mb-4">
                
                <div class="row">
                    <div class="col-md-6 mb-3"><label>Nama Model</label><input type="text" name="name" class="form-control" required></div>
                    <div class="col-md-6 mb-3"><label>File Model 3D (.glb)</label><input type="file" name="model_file" class="form-control" accept=".glb" required></div>
                </div>

                <div class="p-3 bg-light border rounded mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h6 class="fw-bold mb-0">Posisi Model (Lon/Lat/Alt)</h6>
                        <div>
                            <button type="button" class="btn btn-sm btn-info text-white fw-bold shadow-sm" onclick="this.nextElementSibling.click()">
                                <i class="fas fa-map-marker-alt"></i> Sedot dari KMZ/KML
                            </button>
                            <input type="file" style="display:none;" accept=".kml,.kmz" onchange="window.extractCoordsFromKML(this)">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4"><label>Longitude</label><input type="text" name="lon" class="form-control" required></div>
                        <div class="col-md-4"><label>Latitude</label><input type="text" name="lat" class="form-control" required></div>
                        <div class="col-md-4"><label>Altitude (Z)</label><input type="number" step="any" name="alt" class="form-control" value="0" required></div>
                    </div>
                </div>

                <div class="p-3 mb-3 bg-danger bg-opacity-10 border border-danger rounded">
                    <h6 class="fw-bold text-danger mb-2"><i class="fas fa-video"></i> Integrasi CCTV (Digital Twin Sensor)</h6>
                    <label>URL Streaming (.m3u8)</label>
                    <input type="text" name="cctv_url" class="form-control" placeholder="Contoh: https://cctvjss.jogjakota.go.id/.../chunklist.m3u8">
                    <small class="text-muted d-block mt-1">Opsional: Isi jika model 3D ini berfungsi sebagai representasi visual kamera CCTV.</small>
                </div>

                <div class="mb-3">
                    <label class="fw-bold">Atribut Dinamis</label>
                    <div id="attr-model"></div>
                    <button type="button" class="btn btn-sm btn-outline-secondary mt-2" onclick="addAttr('attr-model')">+ Tambah Atribut</button>
                </div>
                <button type="submit" class="btn btn-primary">Simpan Model 3D</button>
            </form>

            <hr>
            
            <h5 class="mt-4 mb-3"><i class="fas fa-list text-primary"></i> Daftar Model 3D</h5>
            <div class="table-responsive">
                <table class="table table-bordered table-hover">
                    <thead><tr><th>ID</th><th>Nama Model</th><th>File</th><th>Lon, Lat, Alt</th><th>Status</th><th>Aksi</th></tr></thead>
                    <tbody>
                        <?php foreach($models as $row): ?>
                        <tr>
                            <td><?= $row->id ?></td>
                            <td><?= esc($row->name) ?></td>
                            <td><code style="font-size:0.75rem;"><?= esc($row->file_path) ?></code></td>
                            <td style="font-size:0.8rem;"><?= $row->lon ?>, <br><?= $row->lat ?>, <br><?= $row->alt ?></td>
                            <td><?= $row->is_active === 't' || $row->is_active == 1 ? '<span class="badge bg-success">Aktif</span>' : '<span class="badge bg-danger">Nonaktif</span>' ?></td>
                            <td>
                                <button class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#editModelModal<?= $row->id ?>"><i class="fas fa-edit"></i></button>
                                <a href="<?= base_url('manage/delete_model/'.$row->id) ?>" class="btn btn-sm btn-danger" onclick="return confirm('Hapus Model 3D ini beserta file fisiknya?')"><i class="fas fa-trash"></i></a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php foreach($models as $row): ?>
            <?php 
                $attrs = json_decode($row->attributes, true) ?: []; 
                // Cek dan pisahkan atribut 'cctv_url' agar tidak dirender di kotak atribut dinamis biasa
                $cctvUrl = isset($attrs['cctv_url']) ? $attrs['cctv_url'] : '';
                unset($attrs['cctv_url']); 
                
                $modalAttrId = 'edit-attr-model-' . $row->id;
            ?>
            <div class="modal fade" id="editModelModal<?= $row->id ?>" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <form action="<?= base_url('manage/update_model/'.$row->id) ?>" method="POST" enctype="multipart/form-data" class="modal-content">
                        <div class="modal-header"><h5 class="modal-title">Edit Parameter Model</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                        <div class="modal-body">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label>Nama Model</label>
                                    <input type="text" name="name" class="form-control" value="<?= esc($row->name) ?>" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="fw-bold text-primary">Ganti File .GLB (Opsional)</label>
                                    <input type="file" name="model_file" class="form-control form-control-sm mt-1" accept=".glb">
                                </div>
                            </div>
                            
                            <div class="p-3 bg-light border rounded mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <h6 class="fw-bold mb-0">Update Koordinat</h6>
                                    <div>
                                        <button type="button" class="btn btn-sm btn-info text-white fw-bold shadow-sm" onclick="this.nextElementSibling.click()">
                                            <i class="fas fa-map-marker-alt"></i> Sedot dari KMZ/KML
                                        </button>
                                        <input type="file" style="display:none;" accept=".kml,.kmz" onchange="window.extractCoordsFromKML(this)">
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-4"><label>Longitude</label><input type="text" name="lon" class="form-control" value="<?= $row->lon ?>" required></div>
                                    <div class="col-md-4"><label>Latitude</label><input type="text" name="lat" class="form-control" value="<?= $row->lat ?>" required></div>
                                    <div class="col-md-4"><label>Altitude (Z)</label><input type="number" step="any" name="alt" class="form-control" value="<?= $row->alt ?>" required></div>
                                </div>
                            </div>

                            <div class="p-3 mb-3 bg-danger bg-opacity-10 border border-danger rounded">
                                <h6 class="fw-bold text-danger mb-2"><i class="fas fa-video"></i> Integrasi CCTV (Digital Twin Sensor)</h6>
                                <label>URL Streaming (.m3u8)</label>
                                <input type="text" name="cctv_url" class="form-control" value="<?= esc($cctvUrl) ?>" placeholder="Contoh: https://cctvjss.jogjakota.go.id/.../chunklist.m3u8">
                            </div>

                            <div class="mb-2">
                                <label class="fw-bold">Atribut Dinamis</label>
                                <div id="<?= $modalAttrId ?>">
                                    <?php if($attrs): foreach($attrs as $k => $v): ?>
                                        <div class="dynamic-attr-row">
                                            <input type="text" name="attr_key[]" class="form-control form-control-sm" value="<?= esc($k) ?>" required placeholder="Kunci">
                                            <input type="text" name="attr_value[]" class="form-control form-control-sm" value="<?= esc($v) ?>" required placeholder="Nilai">
                                            <button type="button" class="btn btn-sm btn-danger" onclick="this.parentElement.remove()"><i class="fas fa-trash"></i></button>
                                        </div>
                                    <?php endforeach; endif; ?>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-secondary mt-2" onclick="addAttr('<?= $modalAttrId ?>')">+ Tambah Atribut</button>
                            </div>
                            
                            <div class="form-check form-switch mt-3">
                                <input class="form-check-input" type="checkbox" name="is_active" <?= ($row->is_active === 't' || $row->is_active == 1) ? 'checked' : '' ?>>
                                <label class="form-check-label">Model Aktif</label>
                            </div>
                        </div>
                        <div class="modal-footer"><button type="submit" class="btn btn-primary">Update Data</button></div>
                    </form>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // =========================================================================
    // JS: DOM MANIPULATION UNTUK ATRIBUT
    // =========================================================================
    // Fungsi ini membuat div elemen baru setiap kali tombol "Tambah Atribut" diklik,
    // lalu disisipkan ke dalam kontainer ber-ID yang dilempar sebagai parameter.
    function addAttr(containerId) {
        const div = document.createElement('div');
        div.className = 'dynamic-attr-row';
        div.innerHTML = `
            <input type="text" name="attr_key[]" class="form-control form-control-sm" placeholder="Nama Atribut (Kunci)">
            <input type="text" name="attr_value[]" class="form-control form-control-sm" placeholder="Nilai">
            <button type="button" class="btn btn-sm btn-danger" onclick="this.parentElement.remove()"><i class="fas fa-trash"></i></button>
        `;
        document.getElementById(containerId).appendChild(div);
    }

    // =========================================================================
    // JS: PENYEDOT KOORDINAT KMZ / KML (CLIENT-SIDE EXTRACTION)
    // =========================================================================
    // PENJELASAN KE PESERTA:
    // Fungsi ini dirancang dinamis. Dia akan mencari elemen form tempat tombol dipencet,
    // sehingga saat digunakan di dalam Modal Edit (yang formnya banyak), script ini tidak salah sasaran form.
    window.extractCoordsFromKML = async function(fileInput) {
        let file = fileInput.files[0];
        if (!file) return;

        let fileName = file.name.toLowerCase();
        let btn = fileInput.previousElementSibling;
        let oldHtml = btn.innerHTML;

        // Ubah tampilan tombol jadi loading
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Mengekstrak...';

        try {
            let kmlText = "";
            
            // LOGIKA PEMISAH TIPE FILE
            // 1. Jika KML, dia cuma teks biasa. Gunakan fitur await file.text() bawaan browser.
            if (fileName.endsWith('.kml')) {
                kmlText = await file.text();
            
            // 2. Jika KMZ, ini file ZIP! Gunakan JSZip untuk mengekstrak memorinya.
            } else if (fileName.endsWith('.kmz')) {
                if (typeof JSZip === 'undefined') throw new Error("Library JSZip belum termuat.");
                
                let zip = new JSZip();
                let contents = await zip.loadAsync(file);
                
                // Cari file di dalam arsip yang akhirannya .kml
                let kmlFile = Object.keys(contents.files).find(name => name.toLowerCase().endsWith('.kml'));
                if (!kmlFile) throw new Error("File KML tidak ditemukan di dalam KMZ.");
                
                // Konversi isi KML tersebut jadi text (string)
                kmlText = await contents.files[kmlFile].async("string");
            } else {
                throw new Error("Format file harus .kml atau .kmz");
            }

            // Ubah string teks tadi menjadi struktur XML agar bisa ditelusuri tag-tagnya (seperti DOM HTML)
            let parser = new DOMParser();
            let xmlDoc = parser.parseFromString(kmlText, "text/xml");
            let lat = null, lng = null, alt = 0;

            // CARI TAG 1: <Location>
            let locationNode = xmlDoc.getElementsByTagName("Location")[0];
            if (locationNode) {
                lng = parseFloat(locationNode.getElementsByTagName("longitude")[0]?.textContent);
                lat = parseFloat(locationNode.getElementsByTagName("latitude")[0]?.textContent);
                alt = parseFloat(locationNode.getElementsByTagName("altitude")[0]?.textContent) || 0;
            }

            // CARI TAG 2: <coordinates> (Bila Location tidak ada)
            if (lat === null || isNaN(lat)) {
                let coordsNode = xmlDoc.getElementsByTagName("coordinates")[0];
                if (coordsNode) {
                    let coordsText = coordsNode.textContent.trim().split(/\s+/)[0];
                    let parts = coordsText.split(','); // Pecah koma
                    if(parts.length >= 2) {
                        lng = parseFloat(parts[0]);
                        lat = parseFloat(parts[1]);
                        alt = parseFloat(parts[2]) || 0;
                    }
                }
            }

            // CARI TAG 3: <LookAt> atau <Camera> (Bila semua tidak ada)
            if (lat === null || isNaN(lat)) {
                let lookAt = xmlDoc.getElementsByTagName("LookAt")[0] || xmlDoc.getElementsByTagName("Camera")[0];
                if (lookAt) {
                    lng = parseFloat(lookAt.getElementsByTagName("longitude")[0]?.textContent);
                    lat = parseFloat(lookAt.getElementsByTagName("latitude")[0]?.textContent);
                    alt = parseFloat(lookAt.getElementsByTagName("altitude")[0]?.textContent) || 0;
                }
            }

            // VALIDASI & SUNTIK KE FORM
            if (lat !== null && lng !== null && !isNaN(lat) && !isNaN(lng)) {
                // Temukan form terdekat pembungkus tombol yang dipencet
                let form = btn.closest('form');
                
                // Tembak nilainya langsung ke kotak input
                form.querySelector('input[name="lat"]').value = lat;
                form.querySelector('input[name="lon"]').value = lng;
                
                let altInput = form.querySelector('input[name="alt"]');
                if (alt !== 0 || altInput.value === '' || altInput.value == '0') {
                    altInput.value = alt;
                }
                
                // Munculkan popup notif berhasil pakai SweetAlert
                if (typeof Swal !== 'undefined') {
                    Swal.fire({ icon: 'success', title: 'Koordinat berhasil disedot!', showConfirmButton: false, timer: 2000 });
                } else {
                    alert('Koordinat berhasil disedot!');
                }
            } else {
                console.warn("Isi XML KML:", xmlDoc);
                throw new Error("Data koordinat tidak ditemukan. Pastikan KMZ diexport dengan info lokasi.");
            }
        } catch (e) {
            console.error(e);
            if (typeof Swal !== 'undefined') {
                Swal.fire('Gagal Ekstrak', e.message, 'error');
            } else {
                alert('Gagal Ekstrak: ' + e.message);
            }
        }

        // Kembalikan status tombol ke bentuk semula (bisa diklik lagi)
        btn.disabled = false;
        btn.innerHTML = oldHtml;
        fileInput.value = "";
    };
</script>
</body>
</html>