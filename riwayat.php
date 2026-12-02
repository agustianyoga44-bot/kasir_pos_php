<?php
require_once 'koneksi.php';
wajib_login();

$tanggal = $_GET['tanggal'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
    $tanggal = date('Y-m-d');
}

$stmt_ringkasan = $conn->prepare(
    'SELECT COUNT(*) AS jumlah_trx, COALESCE(SUM(total_belanja), 0) AS total_omzet FROM transaksi WHERE DATE(created_at) = ?'
);
$stmt_ringkasan->bind_param('s', $tanggal);
$stmt_ringkasan->execute();
$ringkasan = $stmt_ringkasan->get_result()->fetch_assoc();
$stmt_ringkasan->close();

$stmt_list = $conn->prepare(
    'SELECT t.id, t.kode_transaksi, t.total_belanja, t.uang_bayar, t.kembalian, t.created_at, u.nama_lengkap AS kasir
     FROM transaksi t
     JOIN users u ON u.id = t.user_id
     WHERE DATE(t.created_at) = ?
     ORDER BY t.id DESC'
);
$stmt_list->bind_param('s', $tanggal);
$stmt_list->execute();
$transaksi_list = $stmt_list->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_list->close();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat &amp; Omzet Harian</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold" href="index.php">Kasir POS</a>
        <div class="navbar-nav me-auto">
            <a class="nav-link" href="index.php">Transaksi</a>
            <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
                <a class="nav-link" href="produk.php">Produk &amp; Stok</a>
            <?php endif; ?>
            <a class="nav-link active" href="riwayat.php">Riwayat &amp; Omzet</a>
        </div>
        <span class="navbar-text text-light me-3 small"><?= e($_SESSION['nama_lengkap']) ?></span>
        <a href="logout.php" class="btn btn-outline-light btn-sm">Logout</a>
    </div>
</nav>

<div class="container px-4">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h4 class="fw-bold mb-0">Laporan Penjualan Harian</h4>
        <form method="get" class="d-flex gap-2 align-items-center">
            <input type="date" name="tanggal" value="<?= e($tanggal) ?>" class="form-control form-control-sm">
            <button type="submit" class="btn btn-dark btn-sm">Filter</button>
        </form>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted small">Total Omzet (<?= e($tanggal) ?>)</div>
                    <div class="fs-3 fw-bold text-success"><?= rupiah((int) ($ringkasan['total_omzet'] ?? 0)) ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="text-muted small">Jumlah Transaksi</div>
                    <div class="fs-3 fw-bold text-primary"><?= (int) ($ringkasan['jumlah_trx'] ?? 0) ?> Transaksi</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead class="table-light">
                    <tr>
                        <th>Kode</th>
                        <th>Waktu</th>
                        <th>Kasir</th>
                        <th class="text-end">Total</th>
                        <th class="text-end">Bayar</th>
                        <th class="text-end">Kembali</th>
                        <th class="text-end">Struk</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($transaksi_list as $trx): ?>
                        <tr>
                            <td><code><?= e($trx['kode_transaksi']) ?></code></td>
                            <td class="small"><?= e($trx['created_at']) ?></td>
                            <td class="small"><?= e($trx['kasir']) ?></td>
                            <td class="text-end fw-semibold"><?= rupiah((int) $trx['total_belanja']) ?></td>
                            <td class="text-end small"><?= rupiah((int) $trx['uang_bayar']) ?></td>
                            <td class="text-end small"><?= rupiah((int) $trx['kembalian']) ?></td>
                            <td class="text-end">
                                <a href="struk.php?id=<?= (int) $trx['id'] ?>" target="_blank" class="btn btn-sm btn-outline-secondary">Cetak</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($transaksi_list)): ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">Belum ada transaksi pada tanggal ini.</td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
</body>
</html>