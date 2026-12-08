<?php
/**
 * ============================================================================
 * Mochi Mood / QueueBites – JWT Authentication & Protected API Controller
 * File: app/controllers/JwtAuthController.php
 * Deskripsi: Menangani login JWT, registrasi API, validasi token (me),
 *            refresh token, logout (invalidasi token), serta endpoint API
 *            antrean dan dashboard yang dilindungi oleh JwtMiddleware.
 * ============================================================================
 */

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/Queue.php';
require_once __DIR__ . '/../models/Restaurant.php';
require_once __DIR__ . '/../helpers/JwtHelper.php';
require_once __DIR__ . '/../helpers/JwtMiddleware.php';

class JwtAuthController extends BaseController
{
    protected User $userModel;
    protected Queue $queueModel;
    protected Restaurant $restaurantModel;

    public function __construct()
    {
        $this->userModel = new User();
        $this->queueModel = new Queue();
        $this->restaurantModel = new Restaurant();
    }

    /**
     * POST /api/auth/login
     * Memverifikasi email & password pada tabel `users` lalu menghasilkan JWT.
     */
    public function login(): void
    {
        $input    = $this->getJsonOrPostInput();
        $email    = trim((string)($input['email'] ?? ''));
        $password = (string)($input['password'] ?? '');

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->json([
                'success' => false,
                'status'  => 422,
                'message' => 'Format alamat email tidak valid atau kosong.',
            ], 422);
            return;
        }

        if ($password === '') {
            $this->json([
                'success' => false,
                'status'  => 422,
                'message' => 'Kata sandi wajib diisi.',
            ], 422);
            return;
        }

        $user = $this->userModel->getByEmail($email);
        if (!$user || !$this->userModel->verifyPassword($password, $user['password'])) {
            $this->json([
                'success' => false,
                'status'  => 401,
                'message' => 'Email atau kata sandi salah.',
            ], 401);
            return;
        }

        $tokenData = JwtHelper::generateToken($user);

        $this->json([
            'success'      => true,
            'message'      => 'Login berhasil.',
            'access_token' => $tokenData['access_token'],
            'token_type'   => $tokenData['token_type'],
            'expires_in'   => $tokenData['expires_in'],
            'expires_at'   => $tokenData['expires_at'],
            'user'         => $this->formatSafeUser($user),
        ], 200);
    }

    /**
     * POST /api/auth/register
     * Mendaftarkan akun customer baru ke tabel `users` dan langsung menerbitkan JWT.
     */
    public function register(): void
    {
        $input    = $this->getJsonOrPostInput();
        $name     = trim((string)($input['name'] ?? ''));
        $email    = trim((string)($input['email'] ?? ''));
        $phone    = trim((string)($input['phone'] ?? ''));
        $password = (string)($input['password'] ?? '');

        if (strlen($name) < 2) {
            $this->json(['success' => false, 'status' => 422, 'message' => 'Nama minimal 2 karakter.'], 422);
            return;
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->json(['success' => false, 'status' => 422, 'message' => 'Format email tidak valid.'], 422);
            return;
        }
        if ($this->userModel->getByEmail($email) !== null) {
            $this->json(['success' => false, 'status' => 409, 'message' => 'Email sudah terdaftar.'], 409);
            return;
        }
        if (strlen($password) < 6) {
            $this->json(['success' => false, 'status' => 422, 'message' => 'Password minimal 6 karakter.'], 422);
            return;
        }

        try {
            $newId = $this->userModel->create([
                'name'     => $name,
                'email'    => $email,
                'phone'    => $phone !== '' ? $phone : null,
                'password' => $password,
                'role'     => 'customer',
            ]);
            $user = $this->userModel->getById($newId);
            $tokenData = JwtHelper::generateToken($user);

            $this->json([
                'success'      => true,
                'message'      => 'Registrasi berhasil.',
                'access_token' => $tokenData['access_token'],
                'token_type'   => $tokenData['token_type'],
                'expires_in'   => $tokenData['expires_in'],
                'expires_at'   => $tokenData['expires_at'],
                'user'         => $this->formatSafeUser($user),
            ], 201);
        } catch (Throwable $e) {
            $this->json(['success' => false, 'status' => 500, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * GET /api/auth/me & GET /api/auth/validate
     * Memvalidasi JWT dan mengembalikan profil pengguna yang sedang login.
     */
    public function me(): void
    {
        $auth = JwtMiddleware::authenticate();
        $user = $auth['user'];
        $claims = $auth['claims'];

        $this->json([
            'success' => true,
            'message' => 'Token JWT valid.',
            'user'    => $this->formatSafeUser($user),
            'token_info' => [
                'jti'        => $claims['jti'] ?? null,
                'iss'        => $claims['iss'] ?? null,
                'iat'        => isset($claims['iat']) ? date('c', (int)$claims['iat']) : null,
                'exp'        => isset($claims['exp']) ? date('c', (int)$claims['exp']) : null,
                'expires_in' => isset($claims['exp']) ? max(0, (int)$claims['exp'] - time()) : null,
            ],
        ], 200);
    }

    /**
     * POST /api/auth/logout
     * Menginvalidasi token JWT aktif dengan memasukkannya ke blacklist.
     */
    public function logout(): void
    {
        $auth = JwtMiddleware::authenticate();
        JwtHelper::revokeClaims($auth['claims']);

        $this->json([
            'success' => true,
            'message' => 'Logout berhasil. Token JWT telah diinvalidasi dan tidak dapat digunakan lagi.',
        ], 200);
    }

    /**
     * POST /api/auth/refresh
     * Memvalidasi token saat ini, menginvalidasi token lama, dan menerbitkan JWT baru.
     */
    public function refresh(): void
    {
        $auth = JwtMiddleware::authenticate();
        JwtHelper::revokeClaims($auth['claims']);
        $tokenData = JwtHelper::generateToken($auth['user']);

        $this->json([
            'success'      => true,
            'message'      => 'Token JWT berhasil diperbarui.',
            'access_token' => $tokenData['access_token'],
            'token_type'   => $tokenData['token_type'],
            'expires_in'   => $tokenData['expires_in'],
            'expires_at'   => $tokenData['expires_at'],
            'user'         => $this->formatSafeUser($auth['user']),
        ], 200);
    }

    /**
     * GET /api/queues (Dilindungi JWT)
     * - Customer: melihat daftar antreannya sendiri.
     * - Staff / Admin: melihat semua antrean restoran hari ini.
     */
    public function myQueues(): void
    {
        $auth = JwtMiddleware::authenticate();
        $user = $auth['user'];

        if (in_array($user['role'], ['admin', 'staff'], true)) {
            $restaurantId = isset($_GET['restaurant_id']) ? (int)$_GET['restaurant_id'] : 1;
            $queues = $this->queueModel->getByRestaurant($restaurantId);
        } else {
            $queues = $this->queueModel->getByUser((int)$user['id']);
        }

        $this->json([
            'success' => true,
            'role'    => $user['role'],
            'total'   => count($queues),
            'data'    => $queues,
        ], 200);
    }

    /**
     * POST /api/queues (Dilindungi JWT)
     * Membuat antrean baru atas nama pengguna JWT yang login.
     */
    public function createQueue(): void
    {
        $auth = JwtMiddleware::authenticate();
        $user = $auth['user'];

        $input         = $this->getJsonOrPostInput();
        $restaurantId  = isset($input['restaurant_id']) ? (int)$input['restaurant_id'] : 1;
        $peopleCount   = isset($input['people_count']) ? (int)$input['people_count'] : 1;
        $type          = trim((string)($input['type'] ?? Queue::TYPE_DINE_IN));
        $customerName  = trim((string)($input['customer_name'] ?? $user['name']));
        $customerPhone = trim((string)($input['customer_phone'] ?? ($user['phone'] ?? '')));

        if ($type === Queue::TYPE_TAKEAWAY) {
            $peopleCount = 1;
        }

        $errors = [];
        if (strlen($customerName) < 2) {
            $errors[] = 'Nama pemesan wajib diisi minimal 2 karakter.';
        }
        if (strlen($customerPhone) < 8) {
            $errors[] = 'Nomor telepon wajib diisi minimal 8 digit.';
        }
        if (!in_array($type, [Queue::TYPE_DINE_IN, Queue::TYPE_TAKEAWAY], true)) {
            $errors[] = 'Tipe kunjungan harus dine_in atau takeaway.';
        }
        if ($type === Queue::TYPE_DINE_IN && $peopleCount < 1) {
            $errors[] = 'Jumlah pengunjung minimal 1 orang.';
        }

        $restaurant = $this->restaurantModel->getById($restaurantId);
        if (!$restaurant) {
            $errors[] = 'Restoran tidak ditemukan.';
        } elseif (($restaurant['status'] ?? '') === 'closed') {
            $errors[] = 'Restoran sedang tutup.';
        }

        if (!empty($errors)) {
            $this->json(['success' => false, 'status' => 422, 'errors' => $errors], 422);
            return;
        }

        try {
            $queueId = $this->queueModel->create([
                'user_id'        => (int)$user['id'],
                'restaurant_id'  => $restaurantId,
                'customer_name'  => $customerName,
                'customer_phone' => $customerPhone,
                'people_count'   => $peopleCount,
                'type'           => $type,
                'status'         => Queue::STATUS_WAITING,
                'queue_date'     => date('Y-m-d'),
            ]);

            $queue = $this->queueModel->getById($queueId);
            $this->json([
                'success'     => true,
                'message'     => 'Antrean berhasil dibuat.',
                'data'        => $queue,
                'position'    => $this->queueModel->getUserQueuePosition($queueId),
                'est_minutes' => $this->queueModel->getEstimatedWaitMinutes($queueId),
            ], 201);
        } catch (Throwable $e) {
            $this->json(['success' => false, 'status' => 500, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * POST /api/queues/cancel (Dilindungi JWT)
     * Membatalkan antrean (customer hanya milik sendiri, staff/admin boleh semua).
     */
    public function cancelQueue(): void
    {
        $auth = JwtMiddleware::authenticate();
        $user = $auth['user'];

        $input   = $this->getJsonOrPostInput();
        $queueId = isset($input['queue_id']) ? (int)$input['queue_id'] : 0;

        if ($queueId <= 0) {
            $this->json(['success' => false, 'status' => 400, 'message' => 'queue_id tidak valid.'], 400);
            return;
        }

        $queue = $this->queueModel->getById($queueId);
        if (!$queue) {
            $this->json(['success' => false, 'status' => 404, 'message' => 'Antrean tidak ditemukan.'], 404);
            return;
        }

        if (!in_array($user['role'], ['admin', 'staff'], true) && (int)$queue['user_id'] !== (int)$user['id']) {
            $this->json(['success' => false, 'status' => 403, 'message' => 'Anda tidak berhak membatalkan antrean milik pengguna lain.'], 403);
            return;
        }

        try {
            $this->queueModel->cancelQueue($queueId);
            $this->json(['success' => true, 'message' => 'Antrean berhasil dibatalkan.'], 200);
        } catch (Throwable $e) {
            $this->json(['success' => false, 'status' => 500, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * GET /api/admin/dashboard (Dilindungi JWT + Role: admin atau staff)
     * Mengembalikan statistik ringkasan antrean untuk staff/admin.
     */
    public function adminSummary(): void
    {
        $auth = JwtMiddleware::authenticate(['admin', 'staff']);
        $restaurantId = isset($_GET['restaurant_id']) ? (int)$_GET['restaurant_id'] : 1;

        $summary = $this->queueModel->getDashboardCounts($restaurantId);
        $queues  = $this->queueModel->getByRestaurant($restaurantId);

        $this->json([
            'success' => true,
            'user'    => $this->formatSafeUser($auth['user']),
            'summary' => $summary,
            'queues'  => $queues,
        ], 200);
    }

    private function formatSafeUser(array $user): array
    {
        return [
            'id'         => (int)$user['id'],
            'name'       => $user['name'],
            'email'      => $user['email'],
            'phone'      => $user['phone'] ?? null,
            'role'       => $user['role'],
            'created_at' => $user['created_at'] ?? null,
        ];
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
