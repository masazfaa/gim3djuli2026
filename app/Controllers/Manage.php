<?php

namespace App\Controllers;
use CodeIgniter\Controller;

class Manage extends BaseController
{
    protected $db;

    public function __construct()
    {
        $this->db = \Config\Database::connect();
    }

    // =====================================================================
    // READ (Tampilkan Data di Halaman Manage)
    // =====================================================================
    public function index()
    {
        // Penjelasan ke peserta: Ini query standar untuk menampilkan data di tabel Admin (Backend).
        // Semuanya diurutkan dari yang terbaru (ORDER BY id DESC).
        // Khusus models_3d kita lakukan trik ST_X dan ST_Y lagi agar kordinat bisa ditampilkan di tabel.
        $data = [
            'geoservers' => $this->db->table('geoserver_layers')->orderBy('id', 'DESC')->get()->getResult(),
            'terrains'   => $this->db->table('terrains')->orderBy('id', 'DESC')->get()->getResult(),
            'tiles_3d'   => $this->db->table('tiles_3d')->orderBy('id', 'DESC')->get()->getResult(),
            'models'     => $this->db->query("SELECT id, name, model_type, file_path, alt, attributes, is_active, ST_X(geom) as lon, ST_Y(geom) as lat FROM models_3d ORDER BY id DESC")->getResult()
        ];

        return view('manage', $data);
    }

    // =====================================================================
    // HELPER FUNCTIONS (Fungsi Bantuan)
    // =====================================================================
    
    // Fungsi ini mengubah inputan dinamis dari form HTML (Key & Value) 
    // menjadi format JSON agar bisa disimpan di kolom JSONB PostgreSQL.
    // Keuntungannya: Kita bebas tambah atribut tanpa harus alter table database.
    private function buildAttributes($postData)
    {
        $attributes = [];
        if (isset($postData['attr_key']) && isset($postData['attr_value'])) {
            for ($i = 0; $i < count($postData['attr_key']); $i++) {
                if (!empty($postData['attr_key'][$i])) {
                    $attributes[$postData['attr_key'][$i]] = $postData['attr_value'][$i];
                }
            }
        }
        return json_encode($attributes);
    }

    // JURUS SUPER CEPAT: Ekstrak ZIP dan cari file JSON otomatis
    private function extractAndFindJSON($zipFilePath, $targetDir, $targetFileName)
    {
        $zip = new \ZipArchive;
        if ($zip->open($zipFilePath) === TRUE) {
            // 1. Ekstrak langsung menggunakan engine native C++ PHP. Sangat cepat!
            $zip->extractTo($targetDir);
            $zip->close();

            // 2. Gunakan metode rekursif layaknya 'anjing pelacak'
            // Sistem akan menelusuri folder dan sub-folder berapapun dalamnya 
            // untuk mencari file target (tileset.json / layer.json).
            // Jadi user tidak perlu repot menyusun hierarki folder ZIP-nya.
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($targetDir));
            foreach ($iterator as $fileInfo) {
                if (strtolower($fileInfo->getFilename()) === strtolower($targetFileName)) {
                    // Normalisasi slash directory agar aman dijalankan di server Windows maupun Linux
                    $fullPath = str_replace('\\', '/', $fileInfo->getPathname());
                    $fcpathNormalized = str_replace('\\', '/', FCPATH);
                    
                    // Ambil path relatifnya saja untuk disimpan ke database
                    $relativePath = str_replace($fcpathNormalized, '', $fullPath);
                    return ltrim($relativePath, '/');
                }
            }
        }
        return false;
    }

    // Fungsi pembersih sampah server (Recursive Delete)
    // Jika data 3D dihapus dari database, folder fisiknya yang bergiga-giga 
    // juga harus ikut hangus agar hardisk server tidak penuh.
    private function deleteDirectory($dir) {
        if (empty($dir) || $dir === FCPATH) return false;
        if (!file_exists($dir)) return true;
        if (!is_dir($dir)) return unlink($dir);
        foreach (scandir($dir) as $item) {
            if ($item == '.' || $item == '..') continue;
            if (!$this->deleteDirectory($dir . DIRECTORY_SEPARATOR . $item)) return false;
        }
        return rmdir($dir);
    }

    // =====================================================================
    // CREATE (Simpan Data Baru)
    // =====================================================================

    public function saveGeoserver()
    {
        $data = [
            'name'       => $this->request->getPost('name'),
            'layer_type' => $this->request->getPost('layer_type'),
            'workspace'  => $this->request->getPost('workspace'),
            'layer_name' => $this->request->getPost('layer_name'),
            'attributes' => $this->buildAttributes($this->request->getPost())
        ];
        $this->db->table('geoserver_layers')->insert($data);
        return redirect()->to('/manage')->with('success', 'Data GeoServer berhasil disimpan!');
    }

    public function saveTerrain()
    {
        // Penjelasan ke peserta: File 3D itu ukurannya raksasa. 
        // Kita harus matikan batasan memory dan waktu eksekusi PHP sementara
        // agar proses ekstrak ZIP tidak time-out (Gagal di tengah jalan).
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '3600');

        $name = $this->request->getPost('name');
        // Buat nama folder unik dengan menambahkan timestamp
        $folderName = url_title($name, '-', true) . '_' . time();
        $targetDir = FCPATH . 'uploads/terrain/' . $folderName;
        if (!is_dir($targetDir)) mkdir($targetDir, 0777, true);
        
        $folderPath = 'uploads/terrain/' . $folderName . '/'; // Default path
        
        $file = $this->request->getFile('zip_file');
        if ($file->isValid() && !$file->hasMoved()) {
            // Jalankan jurus anjing pelacak khusus mencari 'layer.json'
            $foundPath = $this->extractAndFindJSON($file->getTempName(), $targetDir, 'layer.json');
            if ($foundPath) {
                // Untuk terrain, kita hanya butuh path foldernya, jadi tulisan 'layer.json' dibuang
                $folderPath = str_replace('layer.json', '', $foundPath);
            }
        }

        $data = [
            'name' => $name,
            'folder_path' => $folderPath
        ];
        $this->db->table('terrains')->insert($data);
        return redirect()->to('/manage')->with('success', 'Terrain CTB berhasil disimpan!');
    }

    public function save3DTiles()
    {
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '3600');

        $name = $this->request->getPost('name');
        $type = $this->request->getPost('tile_type');
        $folderName = url_title($name, '-', true) . '_' . time();
        
        // Pisahkan lokasi upload antara mesh bangunan dan point cloud
        $baseFolder = ($type == 'mesh') ? 'uploads/3d/' : 'uploads/pointclouds/';
        $targetDir = FCPATH . ltrim($baseFolder, '/') . $folderName;
        if (!is_dir($targetDir)) mkdir($targetDir, 0777, true);
        
        $urlPath = $baseFolder . $folderName . '/tileset.json';
        
        $file = $this->request->getFile('zip_file');
        if ($file->isValid() && !$file->hasMoved()) {
            // Jalankan jurus anjing pelacak khusus mencari 'tileset.json'
            $foundPath = $this->extractAndFindJSON($file->getTempName(), $targetDir, 'tileset.json');
            if ($foundPath) $urlPath = $foundPath;
        }

        $data = [
            'name' => $name,
            'tile_type' => $type,
            'url_path' => $urlPath,
            'attributes' => $this->buildAttributes($this->request->getPost())
        ];
        $this->db->table('tiles_3d')->insert($data);
        return redirect()->to('/manage')->with('success', '3D Tiles berhasil disimpan!');
    }

    public function saveModel()
    {
        $name = $this->request->getPost('name');
        
        $lon = floatval($this->request->getPost('lon'));
        $lat = floatval($this->request->getPost('lat'));
        $alt = floatval($this->request->getPost('alt'));

        $file = $this->request->getFile('model_file');
        $filePath = '';
        if ($file->isValid() && !$file->hasMoved()) {
            $newName = $file->getRandomName();
            $file->move(FCPATH . 'uploads/3d/', $newName);
            $filePath = 'uploads/3d/' . $newName;
        }

        // Tangkap URL CCTV jika diinput user, lalu gabungkan dengan atribut JSON lainnya
        $attrArr = json_decode($this->buildAttributes($this->request->getPost()), true) ?: [];
        if ($this->request->getPost('cctv_url')) {
            $attrArr['cctv_url'] = $this->request->getPost('cctv_url');
        }
        $finalAttributes = json_encode($attrArr);

        // INSERT SPASIAL POSTGIS (Penting!)
        // Data Longitude dan Latitude dibungkus menjadi titik Point geometri.
        // Fungsi ST_MakePoint membungkus lon & lat.
        // Fungsi ST_SetSRID mengatur kordinat tersebut ke sistem WGS84 (Kode EPSG: 4326).
        $sql = "INSERT INTO models_3d (name, model_type, file_path, alt, geom, attributes) 
                VALUES (?, 'glb', ?, ?, ST_SetSRID(ST_MakePoint(?, ?), 4326), ?::jsonb)";
        
        $this->db->query($sql, [
            $name, $filePath, $alt, $lon, $lat, 
            $finalAttributes
        ]);
        
        return redirect()->to('/manage')->with('success', 'Model GLB berhasil disimpan!');
    }

    // =====================================================================
    // UPDATE (Edit Data & Re-Upload File)
    // =====================================================================
    // Logic UPDATE hampir sama persis dengan CREATE, bedanya hanya di:
    // 1. Pengecekan apakah user upload file baru.
    // 2. Menghapus file/folder lama sebelum menggantinya dengan yang baru.

    public function updateGeoserver($id)
    {
        $data = [
            'name'       => $this->request->getPost('name'),
            'layer_type' => $this->request->getPost('layer_type'),
            'workspace'  => $this->request->getPost('workspace'),
            'layer_name' => $this->request->getPost('layer_name'),
            'is_active'  => $this->request->getPost('is_active') ? true : false,
            'attributes' => $this->request->getPost('attributes_json') 
        ];
        $this->db->table('geoserver_layers')->where('id', $id)->update($data);
        return redirect()->to('/manage')->with('success', 'Data GeoServer berhasil diupdate!');
    }

    public function updateTerrain($id)
    {
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '3600');

        $terrain = $this->db->table('terrains')->where('id', $id)->get()->getRow();
        
        $data = [
            'name'       => $this->request->getPost('name'),
            'is_active'  => $this->request->getPost('is_active') ? true : false
        ];

        $file = $this->request->getFile('zip_file');
        // Jika user upload file terrain baru...
        if ($file && $file->isValid() && !$file->hasMoved()) {
            // Hapus folder terrain yang lama sampai ke akarnya
            $parts = explode('/', trim($terrain->folder_path, '/'));
            if(count($parts) >= 3) {
                $this->deleteDirectory(FCPATH . $parts[0] . '/' . $parts[1] . '/' . $parts[2]);
            }

            // Proses ekstrak dan lacak json seperti di fungsi Create
            $folderName = url_title($data['name'], '-', true) . '_' . time();
            $targetDir = FCPATH . 'uploads/terrain/' . $folderName;
            if (!is_dir($targetDir)) mkdir($targetDir, 0777, true);
            
            $folderPath = 'uploads/terrain/' . $folderName . '/';
            $foundPath = $this->extractAndFindJSON($file->getTempName(), $targetDir, 'layer.json');
            if ($foundPath) $folderPath = str_replace('layer.json', '', $foundPath);

            $data['folder_path'] = $folderPath;
        }

        $this->db->table('terrains')->where('id', $id)->update($data);
        return redirect()->to('/manage')->with('success', 'Informasi Terrain berhasil diupdate!');
    }

    public function update3DTiles($id)
    {
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '3600');

        $tile = $this->db->table('tiles_3d')->where('id', $id)->get()->getRow();
        
        $data = [
            'name'       => $this->request->getPost('name'),
            'is_active'  => $this->request->getPost('is_active') ? true : false,
            'attributes' => $this->buildAttributes($this->request->getPost())
        ];

        $file = $this->request->getFile('zip_file');
        if ($file && $file->isValid() && !$file->hasMoved()) {
            // Hapus folder 3D tiles yang lama 
            $parts = explode('/', trim($tile->url_path, '/'));
            if(count($parts) >= 3) {
                $this->deleteDirectory(FCPATH . $parts[0] . '/' . $parts[1] . '/' . $parts[2]);
            }

            $folderName = url_title($data['name'], '-', true) . '_' . time();
            $baseFolder = ($tile->tile_type == 'mesh') ? 'uploads/3d/' : 'uploads/pointclouds/';
            $targetDir = FCPATH . ltrim($baseFolder, '/') . $folderName;
            if (!is_dir($targetDir)) mkdir($targetDir, 0777, true);
            
            $urlPath = ltrim($baseFolder, '/') . $folderName . '/tileset.json';
            $foundPath = $this->extractAndFindJSON($file->getTempName(), $targetDir, 'tileset.json');
            if ($foundPath) $urlPath = $foundPath;

            $data['url_path'] = $urlPath;
        }

        $this->db->table('tiles_3d')->where('id', $id)->update($data);
        return redirect()->to('/manage')->with('success', 'Informasi 3D Tiles berhasil diupdate!');
    }

    public function updateModel($id)
    {
        $model = $this->db->table('models_3d')->where('id', $id)->get()->getRow();
        
        $name = $this->request->getPost('name');
        $isActive = $this->request->getPost('is_active') ? 'true' : 'false';
        
        $attrArr = json_decode($this->buildAttributes($this->request->getPost()), true) ?: [];
        if ($this->request->getPost('cctv_url')) {
            $attrArr['cctv_url'] = $this->request->getPost('cctv_url');
        }
        $attributes = json_encode($attrArr);

        $lon = floatval($this->request->getPost('lon'));
        $lat = floatval($this->request->getPost('lat'));
        $alt = floatval($this->request->getPost('alt'));

        $filePath = $model->file_path;
        $file = $this->request->getFile('model_file');
        if ($file && $file->isValid() && !$file->hasMoved()) {
            // Hapus file GLB lama sebelum ditimpa file baru
            if (file_exists(FCPATH . $filePath)) unlink(FCPATH . $filePath);
            $newName = $file->getRandomName();
            $file->move(FCPATH . 'uploads/3d/', $newName);
            $filePath = 'uploads/3d/' . $newName;
        }

        // UPDATE SPASIAL POSTGIS
        // Sama seperti insert, update titik koordinat juga wajib menggunakan 
        // ST_SetSRID dan ST_MakePoint.
        $sql = "UPDATE models_3d 
                SET name = ?, alt = ?, is_active = $isActive, file_path = ?,
                geom = ST_SetSRID(ST_MakePoint(?, ?), 4326), 
                attributes = ?::jsonb 
                WHERE id = ?";
        
        $this->db->query($sql, [$name, $alt, $filePath, $lon, $lat, $attributes, $id]);
        return redirect()->to('/manage')->with('success', 'Model 3D berhasil diupdate!');
    }

    // =====================================================================
    // DELETE (Hapus Data DB + File Fisik)
    // =====================================================================

    public function deleteGeoserver($id)
    {
        // GeoServer datanya cuma teks/URL, jadi langsung delete dari DB saja.
        $this->db->table('geoserver_layers')->where('id', $id)->delete();
        return redirect()->to('/manage')->with('success', 'Data GeoServer dihapus!');
    }

    public function deleteTerrain($id)
    {
        $terrain = $this->db->table('terrains')->where('id', $id)->get()->getRow();
        if ($terrain) {
            // Hapus root foldernya menggunakan fungsi deleteDirectory() yang kita buat di atas
            $parts = explode('/', trim($terrain->folder_path, '/'));
            if(count($parts) >= 3) {
                $this->deleteDirectory(FCPATH . $parts[0] . '/' . $parts[1] . '/' . $parts[2]);
            }
            $this->db->table('terrains')->where('id', $id)->delete();
        }
        return redirect()->to('/manage')->with('success', 'Terrain dan foldernya berhasil dihapus!');
    }

    public function delete3DTiles($id)
    {
        $tile = $this->db->table('tiles_3d')->where('id', $id)->get()->getRow();
        if ($tile) {
            // Sama, hapus juga folder fisik 3D Tiles-nya
            $parts = explode('/', trim($tile->url_path, '/'));
            if(count($parts) >= 3) {
                $this->deleteDirectory(FCPATH . $parts[0] . '/' . $parts[1] . '/' . $parts[2]);
            }
            $this->db->table('tiles_3d')->where('id', $id)->delete();
        }
        return redirect()->to('/manage')->with('success', '3D Tiles dan foldernya berhasil dihapus!');
    }

    public function deleteModel($id)
    {
        $model = $this->db->table('models_3d')->where('id', $id)->get()->getRow();
        if ($model) {
            // Kalau ini file tunggal (GLB), cukup gunakan fungsi PHP native 'unlink'
            if (file_exists(FCPATH . $model->file_path)) unlink(FCPATH . $model->file_path);
            $this->db->table('models_3d')->where('id', $id)->delete();
        }
        return redirect()->to('/manage')->with('success', 'Model 3D dan filenya berhasil dihapus!');
    }
}