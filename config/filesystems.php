<?php
/**
 * ============================================================================
 * QueueBites – Konfigurasi Filesystem / Storage (Laravel-style)
 * File: config/filesystems.php
 * Deskripsi: Mengatur disk penyimpanan file (local, public, private, uploads)
 *            yang digunakan oleh class Storage dan FileStorage.
 * ============================================================================
 */

$rootDir = dirname(__DIR__);

return [
    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    */
    'default' => 'public',

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    */
    'disks' => [
        'local' => [
            'driver'     => 'local',
            'root'       => $rootDir . '/storage/app',
            'visibility' => 'private',
        ],

        'public' => [
            'driver'     => 'local',
            'root'       => $rootDir . '/storage/uploads',
            'url'        => 'storage/uploads',
            'visibility' => 'public',
        ],

        'private' => [
            'driver'     => 'local',
            'root'       => $rootDir . '/storage/private',
            'url'        => 'index.php?url=api/storage/file',
            'visibility' => 'private',
        ],
    ],
];
