# 🍩 Mochi Mood Bakery (QueueBites) – Smart Queue Management System

Aplikasi web manajemen antrean restoran & bakery berbasis **PHP Native MVC** (arsitektur custom MVC tanpa framework eksternal) dengan dukungan **MySQL / SQLite Auto-Fallback**, **Autentikasi JWT (`firebase/php-jwt`)**, **File Upload (`multipart/form-data`)**, dan **File Storage** lokal multi-disk.

---

## 🛠️ Framework & Arsitektur Teknologi

- **Backend & Framework:** **PHP Native (8.1+) dengan Arsitektur MVC Custom** — memisahkan `Model`, `View`, dan `Controller` menggunakan Front Controller ([`public/index.php`](public/index.php)), Router custom ([`app/helpers/Router.php`](app/helpers/Router.php), [`routes/web.php`](routes/web.php)), serta induk [`BaseController.php`](app/controllers/BaseController.php) (tanpa framework eksternal seperti Laravel).
- **Dependency Management:** **Composer** ([`composer.json`](composer.json)) untuk mengelola library resmi **`firebase/php-jwt`** (`^7.2`).
- **Database Layer:** **PHP PDO** dengan **MySQL** sebagai database utama dan **SQLite Auto-Fallback** ([`config/database.php`](config/database.php)) sehingga aplikasi tetap berjalan meski MySQL belum aktif.
- **Filesystem / Storage Pattern:** Pengelolaan disk penyimpanan bergaya Laravel ([`config/filesystems.php`](config/filesystems.php) & [`app/helpers/Storage.php`](app/helpers/Storage.php)) yang memisahkan disk `local`, `public`, dan `private`.
- **Frontend:** HTML5, CSS3 custom theme ([`assets/css/mochi.css`](assets/css/mochi.css)), serta Vanilla JavaScript & Web Audio API ([`assets/js/mochi.js`](assets/js/mochi.js)).

---

## 📌 Ringkasan Fitur Utama

1. **Landing Page & Katalog Menu Donut** (`/`, `/menu`)
   - Menampilkan profil *Mochi Mood*, langkah penggunaan antrean, dan daftar varian donut beserta foto dan harga dari tabel `menu_items`.
2. **Pendaftaran & Pelacakan Antrean Real-Time** (`/queues/create`, `/queues/status`, `track.php`)
   - Pemilihan tipe kunjungan (**Dine-In** / **Takeaway**), jumlah tamu, **Pre-Order Menu** (`queue_items`), penomoran otomatis (`A023`), estimasi waktu tunggu, serta riwayat status (`queue_history`).
3. **Autentikasi Web (Session + CSRF) & API (JWT)** (`/login`, `/register`, `/api/auth/*`)
   - Mendukung 3 peran pengguna: `customer`, `staff`, dan `admin` dengan hashing password `bcrypt`.
4. **Dashboard Operasional Staff** (`/dashboard/staff`, `staff.php`)
   - Ringkasan KPI antrean harian dan aksi operasional (*Call*, *Start Serving*, *Complete*) melalui endpoint terlindungi.
5. **Dashboard Admin & Pengelolaan Foto Menu** (`/dashboard/admin`, `admin.php`)
   - Pengelolaan profil/status operasional toko, riwayat antrean, serta tambah/hapus menu donut lengkap dengan **upload foto menu** dan preview thumbnail.
6. **Master UI Showcase** (`showcase.php`)
   - Tampilan panorama seluruh 8 layar UI mockup dalam satu halaman.

---

## 🧩 Penerapan Topik Lanjutan

### 1. Autentikasi JWT (JSON Web Token)
- **Library:** `firebase/php-jwt` (`^7.2`) melalui Composer ([`composer.json`](composer.json)).
- **Komponen:**
  - [`config/jwt.php`](config/jwt.php): konfigurasi secret key, algoritma `HS256`, TTL token (`3600` detik), issuer, dan direktori blacklist.
  - [`app/helpers/JwtHelper.php`](app/helpers/JwtHelper.php): pembuatan token (`generateToken`), validasi signature & masa berlaku (`validateToken`), ekstraksi header `Authorization: Bearer <token>`, serta invalidasi token saat logout (`storage/jwt_blacklist/`).
  - [`app/helpers/JwtMiddleware.php`](app/helpers/JwtMiddleware.php): proteksi endpoint API dan pengecekan role (`authenticate(['admin'])`, `authenticateOrSession()`).
  - [`app/controllers/JwtAuthController.php`](app/controllers/JwtAuthController.php): endpoint login, register, cek profil token (`/api/auth/me`), refresh token, logout, serta API antrean & ringkasan admin.

### 2. File Upload (`multipart/form-data`)
- **Fitur yang Diintegrasikan:** Upload foto varian menu donut pada `menu_items` (terhubung ke form Admin Dashboard di [`app/views/dashboard/admin.php`](app/views/dashboard/admin.php) dan API [`app/controllers/UploadController.php`](app/controllers/UploadController.php)).
- **Validasi Upload ([`app/helpers/FileStorage.php`](app/helpers/FileStorage.php)):**
  - Memastikan file benar-benar tersedia (`UPLOAD_ERR_OK` dan ukuran `> 0` byte).
  - Membatasi ekstensi yang diizinkan: `jpg`, `jpeg`, `png`, `webp`.
  - Memeriksa **MIME type asli** dengan `finfo_file()` / `getimagesize()` (`image/jpeg`, `image/png`, `image/webp`) serta mencocokkannya dengan ekstensi file.
  - Membatasi ukuran maksimal file sebesar **2 MB** (`2.097.152` byte).
- **Keamanan Endpoint:** Endpoint upload API (`POST /api/menus/upload`) dan hapus file (`POST /api/menus/files/delete`) dilindungi `JwtMiddleware::authenticate(['admin'])`.

### 3. File Storage & Pencatatan Metadata Database
- **Konfigurasi Multi-Disk ([`config/filesystems.php`](config/filesystems.php) & [`app/helpers/Storage.php`](app/helpers/Storage.php)):**
  - Disk `public` → `storage/uploads/` (file foto menu yang dapat diakses publik melalui URL).
  - Disk `private` → `storage/private/` (penyimpanan privat yang hanya dapat diakses lewat endpoint terproteksi JWT `/api/storage/file`).
  - Disk `local` → `storage/app/` (penyimpanan internal aplikasi).
- **Penyimpanan Fisik:** File disimpan pada direktori lokal `storage/uploads/menus/` dengan nama acak aman (`menu_YYYYMMDDHHIISS_<random>.<ext>`) untuk mencegah tabrakan nama file dan eksekusi skrip berbahaya.
- **Metadata Relasional:** Informasi file dicatat pada tabel `uploaded_files` melalui [`app/models/UploadedFile.php`](app/models/UploadedFile.php) (`menu_item_id`, `uploaded_by`, `original_name`, `stored_name`, `file_path`, `mime_type`, `file_size`, `created_at`) dan otomatis memperbarui `menu_items.image_url` agar langsung tampil di halaman pelanggan.
- **Pembersihan Aman:** Penghapusan menu di [`app/controllers/DashboardController.php`](app/controllers/DashboardController.php) maupun lewat API turut menghapus file fisik di `storage/uploads/`, sambil tetap melindungi gambar bawaan di `images/donuts/`.

---

## 🖼️ Tampilan Aplikasi (Screenshot)

### A. Tampilan Website (UI)

| Fitur / Halaman | Preview |
|---|---|
| **1. Landing Page** (`/`) | ![Landing Page](docs/screenshots/01-landing-page.jpg) |
| **2. Cafe & Menu Donut** (`/menu`) | ![Cafe & Menu Donut](docs/screenshots/02-menu-donut.jpg) |
| **3. Login Pengguna** (`/login`) | ![Login Pengguna](docs/screenshots/03-login.png) |
| **4. Ambil Antrean** (`/queues/create`) | ![Ambil Antrean](docs/screenshots/04-ambil-antrean.png) |
| **5. Pre-Order Menu Antrean** (`/queues/create`) | ![Pre-Order Menu](docs/screenshots/05-preorder-menu.png) |
| **6. Status & Tiket Antrean** (`/queues/status`) | ![Status Antrean](docs/screenshots/06-status-antrean.png) |

### B. Pengujian API (JWT, File Upload & File Storage di Postman)

| Skenario Pengujian | Status | Preview |
|---|---|---|
| **1. Login Admin (Generate JWT)** | `200 OK` | ![Login Admin JWT](docs/screenshots/07-postman-login-admin.jpg) |
| **2. Login Customer** | `200 OK` | ![Login Customer JWT](docs/screenshots/08-postman-login-customer.jpg) |
| **3. Cek Profil Token (`/api/auth/me`)** | `200 OK` | ![Cek Profil JWT](docs/screenshots/09-postman-auth-me.jpg) |
| **4. Upload Foto ke Menu yang Ada** | `201 Created` | ![Upload Menu Existing](docs/screenshots/10-postman-upload-existing.jpg) |
| **5. Buat Menu Baru + Upload Foto** | `201 Created` | ![Upload Menu Baru](docs/screenshots/11-postman-upload-new-menu.jpg) |
| **6. Daftar Semua File Unggahan** | `200 OK` | ![List Uploaded Files](docs/screenshots/12-postman-list-files.jpg) |
| **7. Filter File per `menu_item_id`** | `200 OK` | ![Filter Uploaded Files](docs/screenshots/13-postman-filter-files.jpg) |
| **8. Hapus File Unggahan** | `200 OK` | ![Delete Uploaded File](docs/screenshots/14-postman-delete-file.jpg) |
| **9. Uji Negatif: Tanpa Token JWT** | `401 Unauthorized` | ![Tanpa Token 401](docs/screenshots/15-postman-no-token-401.jpg) |
| **10. Uji Negatif: Token Role Customer** | `403 Forbidden` | ![Role Customer 403](docs/screenshots/16-postman-customer-role-403.jpg) |
| **11. Uji Negatif: Tanpa File Gambar** | `400 Bad Request` | ![Tanpa File 400](docs/screenshots/17-postman-no-file-400.jpg) |

---

## 🔌 Daftar Endpoint API (JWT & File Upload)

| Method | Endpoint | Auth / Role | Deskripsi |
|---|---|---|---|
| `POST` | `/api/auth/login` | Publik | Login email & password, mengembalikan `access_token` JWT |
| `POST` | `/api/auth/register` | Publik | Registrasi akun customer baru & mengembalikan JWT |
| `GET` | `/api/auth/me` | JWT (Semua) | Memvalidasi token aktif & melihat profil pengguna |
| `POST` | `/api/auth/refresh` | JWT (Semua) | Memperbarui token JWT dan merevoke token lama |
| `POST` | `/api/auth/logout` | JWT (Semua) | Memasukkan token ke blacklist |
| `GET` | `/api/queues` | JWT (Semua) | Melihat antrean milik user / semua antrean (staff/admin) |
| `POST` | `/api/queues` | JWT (Semua) | Membuat antrean baru atas nama user JWT |
| `POST` | `/api/queues/cancel` | JWT (Pemilik/Staff/Admin) | Membatalkan antrean |
| `POST` | `/api/queue/action` | JWT / Session (`staff`, `admin`) | Memanggil, melayani, atau menyelesaikan antrean |
| `GET` | `/api/admin/dashboard` | JWT (`admin`, `staff`) | Ringkasan statistik antrean dashboard |
| `POST` | `/api/menus/upload` | JWT (`admin`) | Upload foto menu (`multipart/form-data`, field `image`) |
| `GET` | `/api/menus/files` | JWT (`admin`, `staff`) | Daftar metadata file unggahan (opsional `?menu_item_id=1`) |
| `POST` | `/api/menus/files/delete` | JWT (`admin`) | Menghapus metadata & file fisik di `storage/uploads/menus/` |
| `GET` | `/api/storage/file` | Publik / JWT (disk `private`) | Mengakses/menampilkan file dari disk storage (`public` / `private`) |
| `GET` | `/api/storage/info` | JWT (`admin`, `staff`) | Melihat informasi lokasi disk & detail file di storage |

---

## 🚀 Cara Menjalankan Aplikasi

### Prasyarat
- PHP 8.1+ (ekstensi `pdo_mysql` / `pdo_sqlite`, `fileinfo`, `gd`)
- Composer (untuk menginstal `firebase/php-jwt`)
- MySQL (opsional via XAMPP/Laragon; jika tidak aktif, aplikasi otomatis menggunakan SQLite lokal di `database/queuebites.sqlite`)

### Langkah Instalasi & Menjalankan (PHP Built-in Server)
1. **Install dependensi Composer:**
   ```powershell
   composer install
   ```
2. **Jalankan server dengan Front Controller Router:**
   ```powershell
   php -S localhost:8000 router.php
   ```
3. **Buka di browser:**
   - Landing Page: `http://localhost:8000/`
   - Cafe & Menu: `http://localhost:8000/menu`
   - Ambil Antrean: `http://localhost:8000/queues/create`
   - Staff Dashboard: `http://localhost:8000/dashboard/staff`
   - Admin Dashboard: `http://localhost:8000/dashboard/admin`
   - Master UI Showcase *(jalankan `php -S localhost:8000` tanpa `router.php`)*: `http://localhost:8000/showcase.php`

### Menggunakan XAMPP / Laragon
1. Jalankan **Apache** dan **MySQL**.
2. Buat database `queuebites` (atau impor [`database/queuebites.sql`](database/queuebites.sql) via phpMyAdmin / HeidiSQL).
3. Jalankan `composer install` di folder proyek.
4. Letakkan proyek di `C:\xampp\htdocs\ProjectWeb` atau `C:\laragon\www\ProjectWeb`, lalu akses `http://localhost/ProjectWeb/`.

---

## 🧪 Pengujian API dengan Postman

Koleksi Postman siap pakai tersedia di [`postman/MochiMood_FileUpload_JWT.postman_collection.json`](postman/MochiMood_FileUpload_JWT.postman_collection.json).

1. Import file koleksi tersebut ke **Postman**.
2. Jalankan **`Auth (JWT) → 1. Login Admin (Dapatkan JWT)`** (`admin@mochimood.com` / `admin123`) — `access_token` otomatis tersimpan ke variabel koleksi.
3. Buka **`File Upload & Storage (Menu Donut) → 1. Upload Foto untuk Menu yang Sudah Ada`**:
   - Pada tab **Body → form-data**, isi `menu_item_id = 1` dan pilih gambar (`.jpg`/`.png`/`.webp` ≤ 2 MB) pada field **`image`**.
   - Klik **Send** → status `201 Created`, lalu akses `file.url` di browser.
4. Uji juga folder **Uji Negatif** untuk memverifikasi penolakan tanpa token (`401`), role non-admin (`403`), dan upload tanpa file (`400`).

---

## 🔑 Akun Pengujian (Seed Data)
- **Admin:** `admin@mochimood.com` | Password: `admin123`
- **Staff:** `staff@mochimood.com` | Password: `staff123`
- **Customer:** `budi@gmail.com` | Password: `user123`

---

## 📁 Struktur Berkas Proyek

```text
ProjectWeb/
├── app/
│   ├── controllers/
│   │   ├── AuthController.php
│   │   ├── BaseController.php
│   │   ├── DashboardController.php
│   │   ├── HomeController.php
│   │   ├── JwtAuthController.php       # Endpoint login/register/refresh/logout JWT & API
│   │   ├── QueueController.php
│   │   ├── RestaurantController.php
│   │   └── UploadController.php        # Endpoint upload, list, dan hapus foto menu
│   ├── helpers/
│   │   ├── Auth.php
│   │   ├── Csrf.php
│   │   ├── FileStorage.php             # Validasi & penyimpanan file lokal aman
│   │   ├── JwtHelper.php               # Encode/decode & blacklist JWT (firebase/php-jwt)
│   │   ├── JwtMiddleware.php           # Proteksi Bearer token & role-based access
│   │   ├── Router.php
│   │   └── Storage.php                 # Helper multi-disk (local, public, private)
│   ├── models/
│   │   ├── Announcement.php
│   │   ├── Queue.php
│   │   ├── QueueHistory.php
│   │   ├── Restaurant.php
│   │   ├── UploadedFile.php            # Model metadata file di tabel uploaded_files
│   │   └── User.php
│   └── views/                          # Template tampilan MVC
├── config/
│   ├── database.php                    # Koneksi PDO (MySQL + SQLite auto-fallback)
│   ├── filesystems.php                 # Konfigurasi disk storage (local, public, private)
│   └── jwt.php                         # Konfigurasi secret, TTL, algoritma, blacklist
├── database/
│   ├── queuebites.sql                  # DDL MySQL (termasuk uploaded_files) & seed data
│   └── queuebites.sqlite               # Database SQLite fallback
├── docs/
│   └── screenshots/                    # Screenshot tampilan aplikasi untuk README
├── images/donuts/                      # Aset gambar bawaan menu donut
├── postman/
│   └── MochiMood_FileUpload_JWT.postman_collection.json
├── public/
│   └── index.php                       # Front controller MVC
├── routes/
│   └── web.php                         # Definisi rute web & API
├── storage/
│   ├── jwt_blacklist/                  # Penyimpanan token yang telah logout
│   ├── sessions/                       # Session runtime PHP
│   └── uploads/menus/                  # Penyimpanan fisik hasil upload foto menu
├── composer.json
├── index.php
├── router.php
└── README.md
```
