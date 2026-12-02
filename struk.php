<?php
require_once 'koneksi.php';
wajib_login();

$id = (int) ($_GET['id'] ?? 0);
$stmt = $conn->prepare(
    'SELECT t.*, u.nama_lengkap AS kasir
     FROM transaksi t
     JOIN users u ON u.id = t.user_id
     WHERE t.id = ? LIMIT 1'
);
$stmt->bind_param('i', $id);
$stmt->execute();
$trx = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$trx) {
    die('Transaksi tidak ditemukan.');
}

$stmt_d = $conn->prepare('SELECT * FROM detail_transaksi WHERE transaksi_id = ? ORDER BY id ASC');
$stmt_d->bind_param('i', $id);
$stmt_d->execute();
$items = $stmt_d->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_d->close();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Struk <?= e($trx['kode_transaksi']) ?></title>
    <style>
        body { font-family: monospace; max-width: 340px; margin: 24px auto; color: #111; }
        .center { text-align: center; }
        .line { border-top: 1px dashed #333; margin: 10px 0; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        td { padding: 3px 0; vertical-align: top; }
        .right { text-align: right; }
        .bold { font-weight: bold; }
        .actions { margin-top: 18px; display: flex; gap: 8px; }
        @media print { .no-print { display: none; } body { margin: 0; max-width: 100%; } }
    </style>
</head>
<body>
<div class="center">
    <div class="bold" style="font-size: 16px;">KASIR POS TOKO</div>
    <div style="font-size: 12px;">Semarang</div>
</div>
<div class="line"></div>
<div style="font-size: 12px;">
    No: <?= e($trx['kode_transaksi']) ?><br>
    Tgl: <?= e($trx['created_at']) ?><br>
    Kasir: <?= e($trx['kasir']) ?>
</div>
<div class="line"></div>
<table>
    <?php foreach ($items as $it): ?>
        <tr>
            <td colspan="2" class="bold"><?= e($it['nama_produk_snapshot']) ?></td>
        </tr>
        <tr>
            <td><?= (int) $it['qty'] ?> x <?= rupiah((int) $it['harga_satuan']) ?></td>
            <td class="right"><?= rupiah((int) $it['subtotal']) ?></td>
        </tr>
    <?php endforeach; ?>
</table>
<div class="line"></div>
<table>
    <tr>
        <td class="bold">Total</td>
        <td class="right bold"><?= rupiah((int) $trx['total_belanja']) ?></td>
    </tr>
    <tr>
        <td>Tunai</td>
        <td class="right"><?= rupiah((int) $trx['uang_bayar']) ?></td>
    </tr>
    <tr>
        <td>Kembali</td>
        <td class="right"><?= rupiah((int) $trx['kembalian']) ?></td>
    </tr>
</table>
<div class="line"></div>
<div class="center" style="font-size: 12px;">Terima kasih atas kunjungan Anda</div>

<div class="actions no-print">
    <button onclick="window.print()">Cetak Struk</button>
    <a href="index.php">Kembali ke Kasir</a>
</div>
</body>
</html>