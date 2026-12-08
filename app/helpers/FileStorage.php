<?php
/**
 * ============================================================================
 * Mochi Mood / QueueBites – File Storage & Upload Helper
 * File: app/helpers/FileStorage.php
 * Deskripsi: Menangani validasi, penyimpanan, dan penghapusan file unggahan
 *            secara aman pada direktori storage lokal tanpa mengubah fitur lama.
 * ============================================================================
 */

class FileStorageException extends RuntimeException
{
    private int $statusCode;

    public function __construct(string $message, int $statusCode = 422)
    {
        parent::__construct($message, $statusCode);
        $this->statusCode = $statusCode;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }
}

class FileStorage
{
    public const DEFAULT_MAX_SIZE = 2097152; // 2 MB dalam byte

    public const ALLOWED_IMAGE_MIME_MAP = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png'  => ['png'],
        'image/webp' => ['webp'],
    ];

    /**
     * Memvalidasi dan menyimpan file gambar dari array $_FILES ke storage/uploads/<subDir>.
     *
     * @param array|null $file Data item dari $_FILES['field']
     * @param string $subDir Subdirektori di dalam storage/uploads (contoh: 'menus')
     * @param int $maxBytes Batas ukuran maksimal file dalam byte
     * @param string $prefix Awalan nama file tersimpan
     * @return array{
     *     original_name: string,
     *     stored_name: string,
     *     file_path: string,
     *     mime_type: string,
     *     file_size: int
     * }
     */
    public static function storeImage(
        ?array $file,
        string $subDir = 'menus',
        int $maxBytes = self::DEFAULT_MAX_SIZE,
        string $prefix = 'menu'
    ): array {
        if ($file === null || !isset($file['error'])) {
            throw new FileStorageException('File gambar wajib dikirimkan pada field multipart/form-data.', 400);
        }

        $uploadError = (int)$file['error'];
        if ($uploadError !== UPLOAD_ERR_OK) {
            throw new FileStorageException(self::mapUploadError($uploadError, $maxBytes), self::mapUploadErrorStatus($uploadError));
        }

        $tmpPath = (string)($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !file_exists($tmpPath) || (!is_uploaded_file($tmpPath) && !defined('TESTING_MODE'))) {
            throw new FileStorageException('File sementara hasil unggahan tidak valid atau tidak ditemukan.', 400);
        }

        $fileSize = (int)($file['size'] ?? 0);
        if ($fileSize <= 0) {
            throw new FileStorageException('Ukuran file tidak boleh kosong (0 byte).', 422);
        }

        if ($fileSize > $maxBytes) {
            $maxMb = round($maxBytes / 1048576, 2);
            throw new FileStorageException("Ukuran file melebihi batas maksimal {$maxMb} MB.", 422);
        }

        $originalName = basename((string)($file['name'] ?? ''));
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $allowedExtensions = self::getAllowedExtensions();

        if ($ext === '' || !in_array($ext, $allowedExtensions, true)) {
            throw new FileStorageException(
                'Format ekstensi file tidak diizinkan. Gunakan: ' . implode(', ', $allowedExtensions) . '.',
                422
            );
        }

        $mimeType = self::detectMimeType($tmpPath);
        if ($mimeType === null || !isset(self::ALLOWED_IMAGE_MIME_MAP[$mimeType])) {
            throw new FileStorageException(
                'Tipe MIME file tidak valid. Hanya gambar JPG, JPEG, PNG, dan WEBP yang diperbolehkan.',
                422
            );
        }

        // Pastikan ekstensi file cocok dengan konten MIME asli untuk mencegah spoofing ekstensi
        if (!in_array($ext, self::ALLOWED_IMAGE_MIME_MAP[$mimeType], true)) {
            throw new FileStorageException(
                "Ekstensi file (.{$ext}) tidak sesuai dengan isi file sebenarnya ({$mimeType}).",
                422
            );
        }

        $cleanSubDir = trim(str_replace(['..', '\\'], ['', '/'], $subDir), '/');
        if ($cleanSubDir === '') {
            $cleanSubDir = 'menus';
        }

        $rootDir   = dirname(__DIR__, 2);
        $targetDir = $rootDir . '/storage/uploads/' . $cleanSubDir;
        if (!is_dir($targetDir) && !@mkdir($targetDir, 0775, true)) {
            throw new FileStorageException('Gagal membuat direktori penyimpanan file di server.', 500);
        }

        $safeExt    = self::ALLOWED_IMAGE_MIME_MAP[$mimeType][0];
        $storedName = $prefix . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(6)) . '.' . $safeExt;
        $targetPath = $targetDir . '/' . $storedName;

        $moved = defined('TESTING_MODE')
            ? @copy($tmpPath, $targetPath)
            : @move_uploaded_file($tmpPath, $targetPath);

        if (!$moved || !file_exists($targetPath)) {
            throw new FileStorageException('Gagal menyimpan file unggahan ke direktori storage.', 500);
        }

        return [
            'original_name' => $originalName,
            'stored_name'   => $storedName,
            'file_path'     => 'storage/uploads/' . $cleanSubDir . '/' . $storedName,
            'mime_type'     => $mimeType,
            'file_size'     => $fileSize,
        ];
    }

    /**
     * Menghapus file secara aman apabila berada di dalam folder storage/uploads/.
     * Tidak akan menghapus aset bawaan (images/donuts/) atau URL eksternal.
     */
    public static function delete(string $relativePath): bool
    {
        $normalized = str_replace('\\', '/', ltrim(trim($relativePath), '/'));
        if ($normalized === '' || strpos($normalized, 'storage/uploads/') !== 0) {
            return false;
        }

        if (strpos($normalized, '..') !== false) {
            return false;
        }

        $fullPath = dirname(__DIR__, 2) . '/' . $normalized;
        if (is_file($fullPath)) {
            return @unlink($fullPath);
        }

        return false;
    }

    /**
     * Mengembalikan daftar ekstensi yang diizinkan.
     */
    public static function getAllowedExtensions(): array
    {
        return ['jpg', 'jpeg', 'png', 'webp'];
    }

    /**
     * Mendeteksi MIME type asli file menggunakan finfo atau getimagesize.
     */
    private static function detectMimeType(string $filePath): ?string
    {
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $mime = @finfo_file($finfo, $filePath);
                @finfo_close($finfo);
                if (is_string($mime) && $mime !== '') {
                    return strtolower($mime);
                }
            }
        }

        if (function_exists('getimagesize')) {
            $info = @getimagesize($filePath);
            if (is_array($info) && !empty($info['mime'])) {
                return strtolower((string)$info['mime']);
            }
        }

        return null;
    }

    private static function mapUploadError(int $errorCode, int $maxBytes): string
    {
        $maxMb = round($maxBytes / 1048576, 2);
        switch ($errorCode) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                return "Ukuran file melebihi batas unggahan maksimal ({$maxMb} MB).";
            case UPLOAD_ERR_PARTIAL:
                return 'File hanya terunggah sebagian. Silakan coba lagi.';
            case UPLOAD_ERR_NO_FILE:
                return 'Tidak ada file yang dipilih untuk diunggah.';
            case UPLOAD_ERR_NO_TMP_DIR:
            case UPLOAD_ERR_CANT_WRITE:
            case UPLOAD_ERR_EXTENSION:
                return 'Terjadi kesalahan konfigurasi penyimpanan sementara di server.';
            default:
                return 'Gagal mengunggah file.';
        }
    }

    private static function mapUploadErrorStatus(int $errorCode): int
    {
        if ($errorCode === UPLOAD_ERR_NO_FILE) {
            return 400;
        }
        if (in_array($errorCode, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE, UPLOAD_ERR_PARTIAL], true)) {
            return 422;
        }
        return 500;
    }
}
