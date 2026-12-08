<?php
/**
 * ============================================================================
 * Mochi Mood / QueueBites – JWT Authentication Middleware
 * File: app/helpers/JwtMiddleware.php
 * Deskripsi: Middleware untuk memverifikasi JWT pada endpoint API yang
 *            dilindungi, memvalidasi status blacklist, dan memeriksa role user.
 * ============================================================================
 */

require_once __DIR__ . '/JwtHelper.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/../models/User.php';

class JwtAuthException extends RuntimeException
{
    private int $statusCode;

    public function __construct(string $message, int $statusCode = 401)
    {
        parent::__construct($message, $statusCode);
        $this->statusCode = $statusCode;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }
}

class JwtMiddleware
{
    /**
     * Mewajibkan autentikasi JWT murni (Authorization: Bearer <token>).
     *
     * @param array $allowedRoles Daftar role yang diizinkan (kosong = semua role terautentikasi)
     * @return array{user: array, claims: array, token: string}
     */
    public static function authenticate(array $allowedRoles = []): array
    {
        $token = JwtHelper::extractBearerToken();
        if ($token === null) {
            self::unauthorized('Token JWT tidak ditemukan. Sertakan header Authorization: Bearer <token>.');
        }

        try {
            $claims = JwtHelper::validateToken($token);
        } catch (Throwable $e) {
            self::unauthorized($e->getMessage());
        }

        $userId = (int)($claims['sub'] ?? 0);
        if ($userId <= 0) {
            self::unauthorized('Subject pengguna pada token JWT tidak valid.');
        }

        $userModel = new User();
        $user = $userModel->getById($userId);
        if (!$user) {
            self::unauthorized('Pengguna pemilik token tidak ditemukan di sistem.');
        }

        if (!empty($allowedRoles) && !in_array($user['role'] ?? '', $allowedRoles, true)) {
            self::forbidden('Akses ditolak. Role Anda (' . ($user['role'] ?? 'guest') . ') tidak memiliki izin untuk mengakses endpoint ini.');
        }

        return [
            'user'   => $user,
            'claims' => $claims,
            'token'  => $token,
        ];
    }

    /**
     * Mendukung JWT Bearer Token sekaligus mempertahankan sesi browser lama.
     * - Jika header Authorization dikirim -> wajib validasi JWT secara ketat.
     * - Jika tidak ada header Authorization -> cek PHP Session (untuk UI browser lama).
     *
     * @param array $allowedRoles Role yang diizinkan
     * @param bool $allowGuestActiveQueue Izinkan tamu browser yang punya active_queue_id di sesi
     * @return array{mode: string, user: ?array, claims?: array, token?: string, active_queue_id?: int}
     */
    public static function authenticateOrSession(array $allowedRoles = [], bool $allowGuestActiveQueue = false): array
    {
        if (self::hasAuthorizationHeader()) {
            $ctx = self::authenticate($allowedRoles);
            $ctx['mode'] = 'jwt';
            return $ctx;
        }

        Auth::start();
        if (Auth::check()) {
            $user = Auth::user();
            if (!empty($allowedRoles) && !in_array($user['role'] ?? '', $allowedRoles, true)) {
                self::forbidden('Akses ditolak. Role Anda tidak memiliki izin untuk aksi ini.');
            }
            return [
                'mode' => 'session',
                'user' => $user,
            ];
        }

        if ($allowGuestActiveQueue && !empty($_SESSION['active_queue_id'])) {
            return [
                'mode'            => 'guest_queue',
                'user'            => null,
                'active_queue_id' => (int)$_SESSION['active_queue_id'],
            ];
        }

        self::unauthorized('Autentikasi diperlukan. Login terlebih dahulu atau sertakan header Authorization: Bearer <token>.');
    }

    /**
     * Memeriksa apakah request membawa header Authorization (walaupun formatnya salah).
     */
    private static function hasAuthorizationHeader(): bool
    {
        if (!empty($_SERVER['HTTP_AUTHORIZATION']) || !empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            return true;
        }

        if (function_exists('getallheaders')) {
            foreach (getallheaders() as $name => $value) {
                if (strcasecmp((string)$name, 'Authorization') === 0 && trim((string)$value) !== '') {
                    return true;
                }
            }
        }

        return false;
    }

    private static function unauthorized(string $message): void
    {
        self::sendErrorResponse($message, 401);
    }

    private static function forbidden(string $message): void
    {
        self::sendErrorResponse($message, 403);
    }

    private static function sendErrorResponse(string $message, int $statusCode): void
    {
        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
        }

        echo json_encode([
            'success' => false,
            'status'  => $statusCode,
            'message' => $message,
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        if (defined('TESTING_MODE')) {
            throw new JwtAuthException($message, $statusCode);
        }

        exit;
    }
}
