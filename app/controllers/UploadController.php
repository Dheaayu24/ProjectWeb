<?php
/**
 * ============================================================================
 * Mochi Mood / QueueBites – File Upload API Controller
 * File: app/controllers/UploadController.php
 * Deskripsi: Menangani API upload foto menu donut (multipart/form-data),
 *            validasi file, penyimpanan ke storage/uploads/menus, pencatatan
 *            metadata di tabel uploaded_files, serta integrasi JWT Middleware.
 * ============================================================================
 */

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../helpers/FileStorage.php';
require_once __DIR__ . '/../helpers/JwtMiddleware.php';
require_once __DIR__ . '/../models/UploadedFile.php';

class UploadController extends BaseController
{
    protected UploadedFile $uploadedFileModel;

    public function __construct()
    {
        $this->uploadedFileModel = new UploadedFile();
    }

    /**
     * POST /api/menus/upload (Dilindungi JWT Role: admin)
     * Menerima file foto menu (multipart/form-data) pada field `image` (atau `file`),
     * memvalidasi format/MIME/ukuran, menyimpan file ke storage/uploads/menus/,
     * dan menghubungkannya dengan tabel menu_items serta uploaded_files.
     */
    public function uploadMenuImage(): void
    {
        $auth = JwtMiddleware::authenticate(['admin']);
        $user = $auth['user'];

        $rawMenuId  = trim((string)($_POST['menu_item_id'] ?? ''));
        $menuItemId = $rawMenuId !== '' ? (int)$rawMenuId : 0;
        $isNewMenu  = false;
        $targetMenu = null;

        if ($rawMenuId !== '') {
            if ($menuItemId <= 0) {
                $this->json([
                    'success' => false,
                    'status'  => 422,
                    'message' => 'Parameter menu_item_id harus berupa angka bulat positif.',
                ], 422);
                return;
            }

            $targetMenu = $this->uploadedFileModel->findMenuItem($menuItemId);
            if (!$targetMenu) {
                $this->json([
                    'success' => false,
                    'status'  => 404,
                    'message' => "Menu donut dengan ID {$menuItemId} tidak ditemukan.",
                ], 404);
                return;
            }
        } else {
            $name         = trim((string)($_POST['name'] ?? ''));
            $price        = isset($_POST['price']) ? (int)$_POST['price'] : 0;
            $description  = trim((string)($_POST['description'] ?? ''));
            $restaurantId = isset($_POST['restaurant_id']) && (int)$_POST['restaurant_id'] > 0
                ? (int)$_POST['restaurant_id']
                : 1;

            if ($name === '' || $price <= 0) {
                $this->json([
                    'success' => false,
                    'status'  => 422,
                    'message' => 'Sertakan menu_item_id yang valid, atau kirimkan name dan price (> 0) untuk membuat menu baru.',
                ], 422);
                return;
            }
            $isNewMenu = true;
        }

        // Ambil file dari field utama `image` (atau fallback `file`)
        $fileInput = $_FILES['image'] ?? ($_FILES['file'] ?? null);

        try {
            $stored = FileStorage::storeImage(
                $fileInput,
                'menus',
                FileStorage::DEFAULT_MAX_SIZE,
                'menu'
            );
        } catch (FileStorageException $e) {
            $this->json([
                'success'            => false,
                'status'             => $e->getStatusCode(),
                'message'            => $e->getMessage(),
                'allowed_extensions' => FileStorage::getAllowedExtensions(),
                'max_size_bytes'     => FileStorage::DEFAULT_MAX_SIZE,
            ], $e->getStatusCode());
            return;
        }

        try {
            if ($isNewMenu) {
                $menuItemId = $this->uploadedFileModel->createMenuItem(
                    $restaurantId,
                    $name,
                    $description,
                    $price,
                    $stored['file_path']
                );
            } else {
                $this->uploadedFileModel->updateMenuItemImage($menuItemId, $stored['file_path']);
            }

            $fileId = $this->uploadedFileModel->create([
                'menu_item_id'  => $menuItemId,
                'uploaded_by'   => (int)$user['id'],
                'original_name' => $stored['original_name'],
                'stored_name'   => $stored['stored_name'],
                'file_path'     => $stored['file_path'],
                'mime_type'     => $stored['mime_type'],
                'file_size'     => $stored['file_size'],
            ]);

            $fileRecord = $this->uploadedFileModel->getById($fileId);
            $menuRecord = $this->uploadedFileModel->findMenuItem($menuItemId);

            if ($fileRecord) {
                $fileRecord['url'] = $this->buildPublicUrl($fileRecord['file_path']);
            }

            $this->json([
                'success'   => true,
                'status'    => 201,
                'message'   => $isNewMenu
                    ? 'Menu baru berhasil dibuat dan foto berhasil diunggah.'
                    : 'Foto menu berhasil diunggah dan ditautkan ke menu.',
                'file'      => $fileRecord,
                'menu_item' => $menuRecord,
            ], 201);
        } catch (Throwable $e) {
            // Hapus file fisik jika pencatatan database gagal agar storage tetap konsisten
            FileStorage::delete($stored['file_path']);
            $this->json([
                'success' => false,
                'status'  => 500,
                'message' => 'Gagal menyimpan metadata upload ke database: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * GET /api/menus/files (Dilindungi JWT Role: admin atau staff)
     * Mengembalikan daftar seluruh file foto menu yang telah diunggah.
     */
    public function listMenuFiles(): void
    {
        JwtMiddleware::authenticate(['admin', 'staff']);

        $menuItemId = isset($_GET['menu_item_id']) ? (int)$_GET['menu_item_id'] : null;
        $files = $this->uploadedFileModel->getAll($menuItemId);

        foreach ($files as &$f) {
            $f['url'] = $this->buildPublicUrl((string)$f['file_path']);
        }
        unset($f);

        $this->json([
            'success' => true,
            'total'   => count($files),
            'data'    => $files,
        ], 200);
    }

    /**
     * POST /api/menus/files/delete (Dilindungi JWT Role: admin)
     * Menghapus metadata file beserta file fisik di storage/uploads/menus/.
     */
    public function deleteMenuFile(): void
    {
        JwtMiddleware::authenticate(['admin']);

        $input  = $this->getJsonOrPostInput();
        $fileId = isset($input['id']) ? (int)$input['id'] : (isset($input['file_id']) ? (int)$input['file_id'] : 0);

        if ($fileId <= 0) {
            $this->json([
                'success' => false,
                'status'  => 422,
                'message' => 'Parameter id file wajib diisi dengan angka bulat positif.',
            ], 422);
            return;
        }

        $file = $this->uploadedFileModel->getById($fileId);
        if (!$file) {
            $this->json([
                'success' => false,
                'status'  => 404,
                'message' => "Metadata file dengan ID {$fileId} tidak ditemukan.",
            ], 404);
            return;
        }

        // Cek apakah file fisik masih digunakan oleh record lain sebelum menghapus dari disk
        $isUsedElsewhere = false;
        $allFiles = $this->uploadedFileModel->getAll();
        foreach ($allFiles as $other) {
            if ((int)$other['id'] !== $fileId && ($other['file_path'] ?? '') === $file['file_path']) {
                $isUsedElsewhere = true;
                break;
            }
        }

        $deletedFromDisk = $isUsedElsewhere ? false : FileStorage::delete((string)$file['file_path']);
        $this->uploadedFileModel->delete($fileId);

        // Jika menu masih menunjuk ke file yang baru dihapus, arahkan ke gambar default aman
        if (!empty($file['menu_item_id'])) {
            $menu = $this->uploadedFileModel->findMenuItem((int)$file['menu_item_id']);
            if ($menu && ($menu['image_url'] ?? '') === $file['file_path']) {
                $this->uploadedFileModel->updateMenuItemImage((int)$file['menu_item_id'], 'images/donuts/matcha-crunch.jpg');
            }
        }

        $this->json([
            'success'           => true,
            'message'           => 'File berhasil dihapus dari sistem.',
            'deleted_file_id'   => $fileId,
            'deleted_from_disk' => $deletedFromDisk,
        ], 200);
    }

    /**
     * GET /api/storage/file?id=1 atau ?disk=private&path=...
     * Mengakses atau menampilkan file dari Storage.
     * File pada disk 'private' wajib terautentikasi JWT.
     */
    public function serveFile(): void
    {
        $fileId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        $diskName = trim((string)($_GET['disk'] ?? 'public'));
        $relPath  = trim((string)($_GET['path'] ?? ''));
        $fileRecord = null;

        if ($fileId > 0) {
            $fileRecord = $this->uploadedFileModel->getById($fileId);
            if (!$fileRecord) {
                $this->json(['success' => false, 'status' => 404, 'message' => 'File tidak ditemukan.'], 404);
                return;
            }
            $fullRel = ltrim(str_replace('\\', '/', (string)$fileRecord['file_path']), '/');
            if (strpos($fullRel, 'storage/private/') === 0) {
                $diskName = 'private';
                $relPath  = substr($fullRel, strlen('storage/private/'));
            } elseif (strpos($fullRel, 'storage/uploads/') === 0) {
                $diskName = 'public';
                $relPath  = substr($fullRel, strlen('storage/uploads/'));
            }
        }

        if ($relPath === '') {
            $this->json(['success' => false, 'status' => 400, 'message' => 'Parameter path atau id file wajib diisi.'], 400);
            return;
        }

        try {
            $disk = Storage::disk($diskName);
        } catch (InvalidArgumentException $e) {
            $this->json(['success' => false, 'status' => 400, 'message' => $e->getMessage()], 400);
            return;
        }

        // Proteksi hak akses untuk disk private menggunakan JWT
        if ($disk->getVisibility() === 'private') {
            $auth = JwtMiddleware::authenticate(['admin', 'staff', 'customer']);
            $user = $auth['user'];
            if ($user['role'] === 'customer' && $fileRecord && (int)$fileRecord['uploaded_by'] !== (int)$user['id']) {
                $this->json(['success' => false, 'status' => 403, 'message' => 'Anda tidak memiliki hak akses ke file privat ini.'], 403);
                return;
            }
        }

        if (!$disk->exists($relPath)) {
            $this->json(['success' => false, 'status' => 404, 'message' => 'File fisik tidak ditemukan di storage.'], 404);
            return;
        }

        $mime = $disk->mimeType($relPath) ?? 'application/octet-stream';
        $size = $disk->size($relPath);

        if (!headers_sent()) {
            header('Content-Type: ' . $mime);
            header('Content-Length: ' . $size);
            header('Content-Disposition: inline; filename="' . basename($relPath) . '"');
        }
        echo $disk->get($relPath);
        if (!defined('TESTING_MODE')) {
            exit;
        }
    }

    /**
     * GET /api/storage/info?id=1 (Dilindungi JWT Role: admin atau staff)
     * Mengambil informasi lokasi file, disk, visibilitas, dan URL akses.
     */
    public function fileInfo(): void
    {
        JwtMiddleware::authenticate(['admin', 'staff']);

        $fileId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        if ($fileId <= 0) {
            $this->json(['success' => false, 'status' => 422, 'message' => 'Parameter id file wajib diisi.'], 422);
            return;
        }

        $file = $this->uploadedFileModel->getById($fileId);
        if (!$file) {
            $this->json(['success' => false, 'status' => 404, 'message' => 'Metadata file tidak ditemukan.'], 404);
            return;
        }

        $fullRel = ltrim(str_replace('\\', '/', (string)$file['file_path']), '/');
        $diskName = strpos($fullRel, 'storage/private/') === 0 ? 'private' : 'public';
        $relPath  = $diskName === 'private'
            ? substr($fullRel, strlen('storage/private/'))
            : substr($fullRel, strlen('storage/uploads/'));

        $disk = Storage::disk($diskName);

        $this->json([
            'success'    => true,
            'file_id'    => $fileId,
            'disk'       => $diskName,
            'visibility' => $disk->getVisibility(),
            'exists'     => $disk->exists($relPath),
            'full_path'  => $disk->path($relPath),
            'url'        => $this->buildPublicUrl((string)$file['file_path']),
            'size_bytes' => $disk->size($relPath),
            'mime_type'  => $disk->mimeType($relPath) ?? $file['mime_type'],
        ], 200);
    }

    private function buildPublicUrl(string $relativePath): string
    {
        $cleanPath = ltrim(str_replace('\\', '/', $relativePath), '/');
        if (!empty($_SERVER['HTTP_HOST'])) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
            $basePath = ($scriptDir !== '/' && $scriptDir !== '.') ? rtrim($scriptDir, '/') : '';
            $basePath = preg_replace('#/public$#', '', $basePath);
            return $scheme . '://' . $_SERVER['HTTP_HOST'] . $basePath . '/' . $cleanPath;
        }
        return $cleanPath;
    }

    private function getJsonOrPostInput(): array
    {
        $data = $_POST;
        $raw  = file_get_contents('php://input');
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $data = array_merge($data, $decoded);
            }
        }
        return $data;
    }
}
