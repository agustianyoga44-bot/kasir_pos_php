<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$host = 'localhost';
$user = 'root';
$pass = '';
$db   = 'db_kasir_pos';

$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) {
    die("Koneksi database gagal: " . htmlspecialchars($conn->connect_error));
}
$conn->set_charset('utf8mb4');

function rupiah(int $angka): string
{
    return 'Rp ' . number_format($angka, 0, ',', '.');
}

function wajib_login(): void
{
    if (empty($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }
}

function wajib_admin(): void
{
    wajib_login();
    if (($_SESSION['role'] ?? '') !== 'admin') {
        $_SESSION['flash_error'] = 'Akses khusus Admin untuk halaman tersebut.';
        header('Location: index.php');
        exit;
    }
}

function e(string $teks): string
{
    return htmlspecialchars($teks, ENT_QUOTES, 'UTF-8');
}