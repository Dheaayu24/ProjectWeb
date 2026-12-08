<?php
/**
 * ============================================================================
 * Mochi Mood / QueueBites – Konfigurasi JWT (JSON Web Token)
 * File: config/jwt.php
 * Deskripsi: Menyimpan konfigurasi secret key, algoritma signing, masa berlaku
 *            token (TTL), issuer, dan direktori blacklist token untuk logout.
 * ============================================================================
 */

return [
    // Secret key untuk signing HMAC-SHA256.
    // Prioritas: environment variable JWT_SECRET, lalu fallback default lokal.
    'secret' => getenv('JWT_SECRET') !== false && getenv('JWT_SECRET') !== ''
        ? getenv('JWT_SECRET')
        : 'mochi-mood-queuebites-jwt-secret-key-2026-change-in-production-9f8e7d6c5b4a',

    // Algoritma tanda tangan JWT standar
    'algo' => 'HS256',

    // Masa berlaku token dalam detik (default: 3600 detik = 1 jam)
    'ttl' => getenv('JWT_TTL') !== false && (int)getenv('JWT_TTL') > 0
        ? (int)getenv('JWT_TTL')
        : 3600,

    // Identitas penerbit token (claim `iss`)
    'issuer' => getenv('JWT_ISSUER') !== false && getenv('JWT_ISSUER') !== ''
        ? getenv('JWT_ISSUER')
        : 'mochi-mood-queuebites',

    // Direktori penyimpanan daftar token yang sudah di-logout / diinvalidasi
    // (Menggunakan storage lokal sehingga tidak mengubah struktur tabel database)
    'blacklist_dir' => dirname(__DIR__) . '/storage/jwt_blacklist',
];
