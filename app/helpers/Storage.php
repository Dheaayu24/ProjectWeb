<?php
/**
 * ============================================================================
 * QueueBites – Laravel-style Storage & Filesystem Manager
 * File: app/helpers/Storage.php
 * Deskripsi: Abstraksi pengelolaan penyimpanan file berbasis disk
 *            (local, public, private) yang terintegrasi dengan config/filesystems.php.
 * ============================================================================
 */

class StorageDisk
{
    private string $name;
    private array $config;

    public function __construct(string $name, array $config)
    {
        $this->name   = $name;
        $this->config = $config;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getVisibility(): string
    {
        return (string)($this->config['visibility'] ?? 'private');
    }

    public function getRoot(): string
    {
        return rtrim(str_replace('\\', '/', (string)$this->config['root']), '/');
    }

    /**
     * Mengembalikan path fisik lengkap di server.
     */
    public function path(string $relativePath = ''): string
    {
        $clean = $this->sanitizeRelativePath($relativePath);
        return $clean === '' ? $this->getRoot() : $this->getRoot() . '/' . $clean;
    }

    /**
     * Menyimpan konten mentah ke disk.
     */
    public function put(string $relativePath, string $contents): bool
    {
        $fullPath = $this->path($relativePath);
        $dir = dirname($fullPath);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return false;
        }
        return file_put_contents($fullPath, $contents) !== false;
    }

    /**
     * Menyimpan file hasil upload ($_FILES item) ke direktori tertentu pada disk.
     *
     * @return string|false Relative path pada disk jika berhasil, false jika gagal.
     */
    public function putFile(string $directory, array $uploadedFile, ?string $customFileName = null)
    {
        $tmpPath = (string)($uploadedFile['tmp_name'] ?? '');
        if ($tmpPath === '' || !file_exists($tmpPath)) {
            return false;
        }

        $cleanDir = $this->sanitizeRelativePath($directory);
        $ext = strtolower(pathinfo((string)($uploadedFile['name'] ?? ''), PATHINFO_EXTENSION));
        $fileName = $customFileName ?? ('file_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . ($ext !== '' ? '.' . $ext : ''));
        $relativePath = $cleanDir === '' ? $fileName : $cleanDir . '/' . $fileName;

        $fullPath = $this->path($relativePath);
        $targetDir = dirname($fullPath);
        if (!is_dir($targetDir) && !@mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
            return false;
        }

        $moved = @move_uploaded_file($tmpPath, $fullPath);
        if (!$moved && defined('TESTING_MODE')) {
            $moved = @copy($tmpPath, $fullPath);
        }

        if (!$moved) {
            return false;
        }

        @chmod($fullPath, 0644);
        return $relativePath;
    }

    /**
     * Membaca isi file dari disk.
     */
    public function get(string $relativePath): ?string
    {
        $fullPath = $this->path($relativePath);
        if (!is_file($fullPath)) {
            return null;
        }
        $content = file_get_contents($fullPath);
        return $content === false ? null : $content;
    }

    /**
     * Mengecek apakah file tersedia pada disk.
     */
    public function exists(string $relativePath): bool
    {
        return is_file($this->path($relativePath));
    }

    /**
     * Menghapus file dari disk.
     */
    public function delete(string $relativePath): bool
    {
        $fullPath = $this->path($relativePath);
        if (!is_file($fullPath)) {
            return false;
        }
        return @unlink($fullPath);
    }

    /**
     * Mengembalikan ukuran file dalam byte.
     */
    public function size(string $relativePath): int
    {
        $fullPath = $this->path($relativePath);
        return is_file($fullPath) ? (int)filesize($fullPath) : 0;
    }

    /**
     * Mendeteksi tipe MIME file.
     */
    public function mimeType(string $relativePath): ?string
    {
        $fullPath = $this->path($relativePath);
        if (!is_file($fullPath)) {
            return null;
        }
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $mime = @finfo_file($finfo, $fullPath);
                @finfo_close($finfo);
                if (is_string($mime) && $mime !== '') {
                    return $mime;
                }
            }
        }
        return null;
    }

    /**
     * Mengembalikan daftar file di dalam direktori pada disk.
     */
    public function files(string $directory = ''): array
    {
        $dirPath = $this->path($directory);
        if (!is_dir($dirPath)) {
            return [];
        }

        $items = @scandir($dirPath);
        if (!is_array($items)) {
            return [];
        }

        $cleanDir = $this->sanitizeRelativePath($directory);
        $result = [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $rel = $cleanDir === '' ? $item : $cleanDir . '/' . $item;
            if (is_file($this->path($rel))) {
                $result[] = $rel;
            }
        }
        return $result;
    }

    /**
     * Menghasilkan URL akses file sesuai konfigurasi disk (publik atau terproteksi).
     */
    public function url(string $relativePath): string
    {
        $clean = $this->sanitizeRelativePath($relativePath);
        $baseUrl = (string)($this->config['url'] ?? '');

        if ($this->getVisibility() === 'private') {
            return 'index.php?url=api/storage/file&disk=' . urlencode($this->name) . '&path=' . urlencode($clean);
        }

        if ($baseUrl !== '') {
            return rtrim($baseUrl, '/') . '/' . $clean;
        }

        return $clean;
    }

    private function sanitizeRelativePath(string $path): string
    {
        $normalized = str_replace(['\\', "\0"], ['/', ''], trim($path));
        $normalized = ltrim($normalized, '/');
        $parts = array_filter(explode('/', $normalized), static function (string $part): bool {
            return $part !== '' && $part !== '.' && $part !== '..';
        });
        return implode('/', $parts);
    }
}

class Storage
{
    private static ?array $config = null;
    private static array $disks = [];

    private static function loadConfig(): array
    {
        if (self::$config === null) {
            $configPath = dirname(__DIR__, 2) . '/config/filesystems.php';
            self::$config = file_exists($configPath) ? require $configPath : [
                'default' => 'public',
                'disks'   => [
                    'public' => [
                        'driver'     => 'local',
                        'root'       => dirname(__DIR__, 2) . '/storage/uploads',
                        'url'        => 'storage/uploads',
                        'visibility' => 'public',
                    ],
                ],
            ];
        }
        return self::$config;
    }

    public static function disk(?string $name = null): StorageDisk
    {
        $config = self::loadConfig();
        $diskName = $name ?? (string)($config['default'] ?? 'public');

        if (!isset($config['disks'][$diskName])) {
            throw new InvalidArgumentException("Storage disk '{$diskName}' tidak ditemukan di config/filesystems.php.");
        }

        if (!isset(self::$disks[$diskName])) {
            self::$disks[$diskName] = new StorageDisk($diskName, $config['disks'][$diskName]);
        }

        return self::$disks[$diskName];
    }

    public static function __callStatic(string $method, array $arguments)
    {
        return self::disk()->$method(...$arguments);
    }
}
