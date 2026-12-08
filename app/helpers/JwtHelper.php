<?php
/**
 * ============================================================================
 * Mochi Mood / QueueBites – JWT Helper (Real JWT via firebase/php-jwt)
 * File: app/helpers/JwtHelper.php
 * Deskripsi: Menghasilkan, memvalidasi, mengekstrak, dan menginvalidasi (blacklist)
 *            JSON Web Token menggunakan library firebase/php-jwt.
 * ============================================================================
 */

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\SignatureInvalidException;
use Firebase\JWT\BeforeValidException;

class JwtHelper
{
    private static ?array $config = null;

    /**
     * Memuat konfigurasi JWT dari config/jwt.php
     */
    public static function getConfig(): array
    {
        if (self::$config === null) {
            $configFile = dirname(__DIR__, 2) . '/config/jwt.php';
            self::$config = file_exists($configFile) ? require $configFile : [];
        }
        return self::$config;
    }

    /**
     * Membuat JWT baru untuk pengguna yang berhasil terautentikasi.
     *
     * @param array $user Data pengguna dari tabel `users`
     * @param int|null $ttl Masa berlaku opsional dalam detik
     * @return array Token beserta metadata masa berlaku
     */
    public static function generateToken(array $user, ?int $ttl = null): array
    {
        $cfg    = self::getConfig();
        $secret = (string)($cfg['secret'] ?? '');
        $algo   = (string)($cfg['algo'] ?? 'HS256');
        $ttl    = $ttl ?? (int)($cfg['ttl'] ?? 3600);
        $issuer = (string)($cfg['issuer'] ?? 'mochi-mood-queuebites');

        if ($secret === '') {
            throw new RuntimeException('JWT secret key belum dikonfigurasi.');
        }

        $now = time();
        $exp = $now + $ttl;
        $jti = bin2hex(random_bytes(16));

        $payload = [
            'iss'  => $issuer,
            'iat'  => $now,
            'nbf'  => $now,
            'exp'  => $exp,
            'jti'  => $jti,
            'sub'  => (string)$user['id'],
            'user' => [
                'id'    => (int)$user['id'],
                'name'  => (string)($user['name'] ?? ''),
                'email' => (string)($user['email'] ?? ''),
                'phone' => (string)($user['phone'] ?? ''),
                'role'  => (string)($user['role'] ?? 'customer'),
            ],
        ];

        $token = JWT::encode($payload, $secret, $algo);

        return [
            'access_token' => $token,
            'token_type'   => 'Bearer',
            'expires_in'   => $ttl,
            'expires_at'   => date('c', $exp),
            'jti'          => $jti,
        ];
    }

    /**
     * Memvalidasi JWT (signature, masa berlaku, dan daftar blacklist/logout).
     *
     * @param string $token String JWT mentah
     * @return array Klaim JWT terdekode dalam bentuk array asosiatif
     * @throws RuntimeException jika token tidak valid, kedaluwarsa, atau sudah diinvalidasi
     */
    public static function validateToken(string $token): array
    {
        $token = trim($token);
        if ($token === '') {
            throw new RuntimeException('Token JWT kosong atau tidak valid.');
        }

        $cfg    = self::getConfig();
        $secret = (string)($cfg['secret'] ?? '');
        $algo   = (string)($cfg['algo'] ?? 'HS256');

        try {
            $decoded = JWT::decode($token, new Key($secret, $algo));
            $claims  = json_decode(json_encode($decoded, JSON_THROW_ON_ERROR), true);
        } catch (ExpiredException $e) {
            throw new RuntimeException('Token JWT sudah kedaluwarsa. Silakan login kembali.');
        } catch (SignatureInvalidException $e) {
            throw new RuntimeException('Signature token JWT tidak valid.');
        } catch (BeforeValidException $e) {
            throw new RuntimeException('Token JWT belum aktif digunakan.');
        } catch (Throwable $e) {
            throw new RuntimeException('Token JWT tidak valid: ' . $e->getMessage());
        }

        $jti = (string)($claims['jti'] ?? '');
        if ($jti === '' || !isset($claims['sub'])) {
            throw new RuntimeException('Struktur payload token JWT tidak lengkap.');
        }

        if (self::isRevoked($jti)) {
            throw new RuntimeException('Token JWT telah diinvalidasi (sudah logout). Silakan login kembali.');
        }

        return $claims;
    }

    /**
     * Mengambil token Bearer dari header Authorization HTTP.
     */
    public static function extractBearerToken(): ?string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
            ?? null;

        if ($header === null && function_exists('getallheaders')) {
            $headers = getallheaders();
            if (is_array($headers)) {
                foreach ($headers as $name => $value) {
                    if (strcasecmp((string)$name, 'Authorization') === 0) {
                        $header = $value;
                        break;
                    }
                }
            }
        }

        if ($header === null && function_exists('apache_request_headers')) {
            $headers = apache_request_headers();
            if (is_array($headers)) {
                foreach ($headers as $name => $value) {
                    if (strcasecmp((string)$name, 'Authorization') === 0) {
                        $header = $value;
                        break;
                    }
                }
            }
        }

        if (!is_string($header) || trim($header) === '') {
            return null;
        }

        if (preg_match('/^\s*Bearer\s+(.+)\s*$/i', $header, $matches)) {
            $token = trim($matches[1]);
            return $token !== '' ? $token : null;
        }

        return null;
    }

    /**
     * Menginvalidasi token JWT (digunakan saat logout atau refresh token).
     */
    public static function revokeToken(string $token): array
    {
        $claims = self::validateToken($token);
        self::revokeClaims($claims);
        return $claims;
    }

    /**
     * Menyimpan JTI token ke blacklist hingga masa exp-nya berakhir.
     */
    public static function revokeClaims(array $claims): void
    {
        $jti = (string)($claims['jti'] ?? '');
        if ($jti === '') {
            return;
        }

        $dir = self::ensureBlacklistDir();
        $exp = (int)($claims['exp'] ?? (time() + 3600));
        $file = self::getBlacklistFilePath($dir, $jti);

        $data = [
            'jti'        => $jti,
            'sub'        => (string)($claims['sub'] ?? ''),
            'revoked_at' => time(),
            'exp'        => $exp,
        ];

        file_put_contents($file, json_encode($data), LOCK_EX);
        self::purgeExpiredBlacklist($dir);
    }

    /**
     * Memeriksa apakah token dengan JTI tertentu sudah di-logout / di-blacklist.
     */
    public static function isRevoked(string $jti): bool
    {
        $cfg = self::getConfig();
        $dir = (string)($cfg['blacklist_dir'] ?? dirname(__DIR__, 2) . '/storage/jwt_blacklist');

        if (!is_dir($dir)) {
            return false;
        }

        $file = self::getBlacklistFilePath($dir, $jti);
        if (!is_file($file)) {
            return false;
        }

        $raw = @file_get_contents($file);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            return true;
        }

        $exp = (int)($data['exp'] ?? 0);
        if ($exp > 0 && $exp < time()) {
            @unlink($file);
            return false;
        }

        return true;
    }

    private static function ensureBlacklistDir(): string
    {
        $cfg = self::getConfig();
        $dir = (string)($cfg['blacklist_dir'] ?? dirname(__DIR__, 2) . '/storage/jwt_blacklist');
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        return $dir;
    }

    private static function getBlacklistFilePath(string $dir, string $jti): string
    {
        return rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . hash('sha256', $jti) . '.json';
    }

    /**
     * Membersihkan entri blacklist yang sudah kedaluwarsa agar storage tetap bersih.
     */
    private static function purgeExpiredBlacklist(string $dir): void
    {
        $files = @glob(rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . '*.json');
        if (!is_array($files)) {
            return;
        }

        $now = time();
        foreach ($files as $file) {
            $raw = @file_get_contents($file);
            $data = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($data) && isset($data['exp']) && (int)$data['exp'] < $now) {
                @unlink($file);
            }
        }
    }
}
