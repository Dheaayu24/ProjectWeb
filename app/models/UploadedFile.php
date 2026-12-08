<?php
/**
 * ============================================================================
 * Mochi Mood / QueueBites – UploadedFile Model
 * File: app/models/UploadedFile.php
 * Deskripsi: Model pencatatan metadata file yang diunggah ke storage lokal
 *            serta relasinya dengan tabel menu_items dan users.
 * ============================================================================
 */

require_once __DIR__ . '/../../config/database.php';

class UploadedFile
{
    protected PDO $db;
    protected string $table = 'uploaded_files';

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    /**
     * Menyimpan metadata file unggahan ke tabel uploaded_files.
     */
    public function create(array $data): int
    {
        $sql = "
            INSERT INTO {$this->table}
                (menu_item_id, uploaded_by, original_name, stored_name, file_path, mime_type, file_size, created_at)
            VALUES
                (:menu_item_id, :uploaded_by, :original_name, :stored_name, :file_path, :mime_type, :file_size, NOW())
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':menu_item_id'  => !empty($data['menu_item_id']) ? (int)$data['menu_item_id'] : null,
            ':uploaded_by'   => !empty($data['uploaded_by']) ? (int)$data['uploaded_by'] : null,
            ':original_name' => (string)$data['original_name'],
            ':stored_name'   => (string)$data['stored_name'],
            ':file_path'     => (string)$data['file_path'],
            ':mime_type'     => (string)$data['mime_type'],
            ':file_size'     => (int)$data['file_size'],
        ]);

        return (int)$this->db->lastInsertId();
    }

    /**
     * Mengambil satu metadata file berdasarkan ID.
     */
    public function getById(int $id): ?array
    {
        $sql = "
            SELECT
                f.*,
                m.name AS menu_name,
                u.name AS uploader_name,
                u.email AS uploader_email
            FROM {$this->table} f
            LEFT JOIN menu_items m ON f.menu_item_id = m.id
            LEFT JOIN users u ON f.uploaded_by = u.id
            WHERE f.id = :id
            LIMIT 1
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * Mengambil daftar file unggahan (opsional filter menu_item_id).
     */
    public function getAll(?int $menuItemId = null): array
    {
        $sql = "
            SELECT
                f.*,
                m.name AS menu_name,
                u.name AS uploader_name,
                u.email AS uploader_email
            FROM {$this->table} f
            LEFT JOIN menu_items m ON f.menu_item_id = m.id
            LEFT JOIN users u ON f.uploaded_by = u.id
            WHERE 1=1
        ";

        $params = [];
        if ($menuItemId !== null && $menuItemId > 0) {
            $sql .= " AND f.menu_item_id = :menu_item_id";
            $params[':menu_item_id'] = $menuItemId;
        }

        $sql .= " ORDER BY f.id DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * Mencari item menu berdasarkan ID untuk validasi relasi.
     */
    public function findMenuItem(int $menuItemId): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM menu_items WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $menuItemId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * Membuat item menu baru sekaligus menautkan path foto hasil upload.
     */
    public function createMenuItem(int $restaurantId, string $name, string $description, int $price, string $imageUrl): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO menu_items (restaurant_id, name, description, price, image_url)
            VALUES (:restaurant_id, :name, :description, :price, :image_url)
        ");
        $stmt->execute([
            ':restaurant_id' => $restaurantId,
            ':name'          => $name,
            ':description'   => $description,
            ':price'         => $price,
            ':image_url'     => $imageUrl,
        ]);

        return (int)$this->db->lastInsertId();
    }

    /**
     * Memperbarui kolom image_url pada tabel menu_items.
     */
    public function updateMenuItemImage(int $menuItemId, string $imageUrl): bool
    {
        $stmt = $this->db->prepare("UPDATE menu_items SET image_url = :image_url WHERE id = :id");
        return $stmt->execute([
            ':image_url' => $imageUrl,
            ':id'        => $menuItemId,
        ]);
    }

    /**
     * Menghapus metadata file dari database.
     */
    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare("DELETE FROM {$this->table} WHERE id = :id");
        return $stmt->execute([':id' => $id]);
    }
}
