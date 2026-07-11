<?php

namespace App\Controllers;

class Home extends BaseController
{
    public function index()
    {
        // 1. Konek ke Database CodeIgniter 4
        // Kita panggil instance database agar bisa melakukan query.
        $db = \Config\Database::connect();
        
        // 2. Tarik Data Aktif Saja
        // Kita gunakan Query Builder CI4 untuk mengambil data yang 'is_active' = true.
        // Data ini nanti akan dikirim ke view untuk dirender oleh Leaflet / CesiumJS.
        $data = [
            // Ambil layer GeoServer berupa Raster (Citra Udara/Satelit)
            'raster_layers' => $db->table('geoserver_layers')->where('layer_type', 'raster')->where('is_active', true)->get()->getResult(),
            
            // Ambil layer GeoServer berupa Vector (SHP Polygon/Line/Point)
            'vector_layers' => $db->table('geoserver_layers')->where('layer_type', 'vector')->where('is_active', true)->get()->getResult(),
            
            // Ambil data elevasi / Terrain (CTB Docker)
            'terrains'      => $db->table('terrains')->where('is_active', true)->get()->getResult(),
            
            // Ambil data 3D Tiles format Mesh (Biasanya hasil render Agisoft)
            'tiles_mesh'    => $db->table('tiles_3d')->where('tile_type', 'mesh')->where('is_active', true)->get()->getResult(),
            
            // Ambil data 3D Tiles format Point Cloud
            'tiles_pc'      => $db->table('tiles_3d')->where('tile_type', 'pointcloud')->where('is_active', true)->get()->getResult(),
            
            // 3. JURUS SPASIAL POSTGIS (Penting dijelaskan ke peserta!)
            // Di sini kita TIDAK pakai Query Builder, tapi pakai RAW QUERY. Kenapa?
            // Karena tipe data di kolom 'geom' adalah Geometry Point asli milik PostGIS.
            // JavaScript (Frontend) tidak paham format Geometry, jadi kita harus "ekstrak" 
            // nilainya menjadi angka desimal biasa menggunakan fungsi ST_X (untuk Longitude) 
            // dan ST_Y (untuk Latitude).
            'models_3d'     => $db->query("SELECT id, name, model_type, file_path, alt, attributes, ST_X(geom) as lon, ST_Y(geom) as lat FROM models_3d WHERE is_active = true")->getResult(),
        ];

        // Lempar semua data array di atas ke view 'home.php'
        return view('home', $data);
    }
}