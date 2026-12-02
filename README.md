# KasirPOS — Aplikasi Kasir & Stok (PHP & MySQL)

Aplikasi Point of Sale (POS) berbasis web untuk manajemen transaksi kasir, stok menu, laporan omzet, dan cetak struk menggunakan **PHP**, **MySQL/MariaDB**, dan **Bootstrap 5**.

## Fitur Utama
- **Login Multi-Role** (`admin` dan `kasir`) dengan proteksi sesi.
- **Katalog Menu Bergambar & Filter Kategori** serta pencarian cepat.
- **Keranjang Belanja & Kasir**, hitung kembalian otomatis, dan potongan stok transaksional.
- **Manajemen Produk & Stok** (`produk.php`) dengan penanda stok menipis.
- **Riwayat Transaksi & Omzet** (`riwayat.php`) serta **Struk Cetak** (`struk.php`).

## Cara Menjalankan di XAMPP
1. Salin folder proyek ke `C:\xampp_baru\htdocs\kasir_pos`.
2. Jalankan **Apache** dan **MySQL** di XAMPP Control Panel.
3. Buat database `db_kasir_pos` dan impor file SQL (`database.sql` / `db_kasir_pos.sql`).
4. Buka `http://localhost/kasir_pos/login.php`.

## Akun Uji Coba
- **Username:** `admin` atau `kasir1`
- **Password:** `admin123`
