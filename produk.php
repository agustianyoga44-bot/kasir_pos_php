<?php
require_once 'koneksi.php';
wajib_admin();

$flash_success = $_SESSION['flash_success'] ?? '';
$flash_error = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'simpan') {
        $id = (int) ($_POST['id'] ?? 0);
        $kode = strtoupper(trim($_POST['kode_produk'] ?? ''));
        $nama = trim($_POST['nama_produk'] ?? '');
        $kategori = trim($_POST['kategori'] ?? 'Umum');
        $harga = (int) ($_POST['harga'] ?? 0);
        $stok = (int) ($_POST['stok'] ?? 0);
        $stok_min = max(0, (int) ($_POST['stok_minimum'] ?? 5));

        if ($kode === '' || $nama === '' || $harga <= 0 || $stok < 0) {
            $_SESSION['flash_error'] = 'Kode, nama produk, harga (>0), dan stok (>=0) wajib valid.';
        } else {
            if ($id > 0) {
                $stmt = $conn->prepare(
                    'UPDATE produk SET kode_produk = ?, nama_produk = ?, kategori = ?, harga = ?, stok = ?, stok_minimum = ? WHERE id = ?'
                );
                $stmt->bind_param('sssiiii', $kode, $nama, $kategori, $harga, $stok, $stok_min, $id);
                if ($stmt->execute()) {
                    $_SESSION['flash_success'] = 'Data produk berhasil diperbarui.';
                } else {
                    $_SESSION['flash_error'] = 'Gagal memperbarui produk (cek kode duplikat).';
                }
                $stmt->close();
            } else {
                $stmt = $conn->prepare(
                    'INSERT INTO produk (kode_produk, nama_produk, kategori, harga, stok, stok_minimum) VALUES (?, ?, ?, ?, ?, ?)'
                );
                $stmt->bind_param('sssiii', $kode, $nama, $kategori, $harga, $stok, $stok_min);
                if ($stmt->execute()) {
                    $_SESSION['flash_success'] = 'Produk baru berhasil ditambahkan.';
                } else {
                    $_SESSION['flash_error'] = 'Gagal menambah produk (kode mungkin sudah dipakai).';
                }
                $stmt->close();
            }
        }
        header('Location: produk.php');
        exit;
    }

    if ($aksi === 'hapus') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt_cek = $conn->prepare('SELECT COUNT(*) AS jml FROM detail_transaksi WHERE produk_id = ?');
        $stmt_cek->bind_param('i', $id);
        $stmt_cek->execute();
        $terpakai = (int) ($stmt_cek->get_result()->fetch_assoc()['jml'] ?? 0);
        $stmt_cek->close();

        if ($terpakai > 0) {
            $_SESSION['flash_error'] = 'Produk tidak bisa dihapus karena sudah tercatat pada riwayat transaksi.';
        } else {
            $stmt_del = $conn->prepare('DELETE FROM produk WHERE id = ?');
            $stmt_del->bind_param('i', $id);
            $stmt_del->execute();
            $stmt_del->close();
            $_SESSION['flash_success'] = 'Produk berhasil dihapus.';
        }
        header('Location: produk.php');
        exit;
    }
}

$edit_data = null;
if (!empty($_GET['edit'])) {
    $edit_id = (int) $_GET['edit'];
    $stmt_e = $conn->prepare('SELECT * FROM produk WHERE id = ? LIMIT 1');
    $stmt_e->bind_param('i', $edit_id);
    $stmt_e->execute();
    $edit_data = $stmt_e->get_result()->fetch_assoc();
    $stmt_e->close();
}

$res_produk = $conn->query('SELECT * FROM produk ORDER BY stok ASC, nama_produk ASC');
$produk_rows = $res_produk->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Produk &amp; Stok</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold" href="index.php">Kasir POS</a>
        <div class="navbar-nav me-auto">
            <a class="nav-link" href="index.php">Transaksi</a>
            <a class="nav-link active" href="produk.php">Produk &amp; Stok</a>
            <a class="nav-link" href="riwayat.php">Riwayat &amp; Omzet</a>
        </div>
        <span class="navbar-text text-light me-3 small"><?= e($_SESSION['nama_lengkap']) ?> (ADMIN)</span>
        <a href="logout.php" class="btn btn-outline-light btn-sm">Logout</a>
    </div>
</nav>

<div class="container px-4">
    <?php if ($flash_success !== ''): ?>
        <div class="alert alert-success alert-dismissible fade show"><?= e($flash_success) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>
    <?php if ($flash_error !== ''): ?>
        <div class="alert alert-danger alert-dismissible fade show"><?= e($flash_error) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-md-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <h5 class="fw-bold mb-3"><?= $edit_data ? 'Edit Produk' : 'Tambah Produk' ?></h5>
                    <form method="post">
                        <input type="hidden" name="aksi" value="simpan">
                        <input type="hidden" name="id" value="<?= (int) ($edit_data['id'] ?? 0) ?>">

                        <div class="mb-2">
                            <label class="form-label small fw-semibold">Kode Produk</label>
                            <input type="text" name="kode_produk" class="form-control" value="<?= e($edit_data['kode_produk'] ?? '') ?>" placeholder="BRG-007" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold">Nama Produk</label>
                            <input type="text" name="nama_produk" class="form-control" value="<?= e($edit_data['nama_produk'] ?? '') ?>" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold">Kategori</label>
                            <input type="text" name="kategori" class="form-control" value="<?= e($edit_data['kategori'] ?? 'Umum') ?>" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold">Harga (Rp)</label>
                            <input type="number" name="harga" class="form-control" min="100" step="100" value="<?= (int) ($edit_data['harga'] ?? 0) ?>" required>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small fw-semibold">Stok</label>
                                <input type="number" name="stok" class="form-control" min="0" value="<?= (int) ($edit_data['stok'] ?? 0) ?>" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold">Batas Menipis</label>
                                <input type="number" name="stok_minimum" class="form-control" min="0" value="<?= (int) ($edit_data['stok_minimum'] ?? 5) ?>" required>
                            </div>
                        </div>

                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-primary fw-semibold">Simpan Produk</button>
                            <?php if ($edit_data): ?>
                                <a href="produk.php" class="btn btn-outline-secondary btn-sm">Batal Edit</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-md-8">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <h5 class="fw-bold mb-3">Data Stok Produk</h5>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead class="table-light">
                            <tr>
                                <th>Kode</th>
                                <th>Produk</th>
                                <th>Harga</th>
                                <th>Stok</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($produk_rows as $p): ?>
                                <?php
                                $s = (int) $p['stok'];
                                $m = (int) $p['stok_minimum'];
                                ?>
                                <tr class="<?= $s <= $m ? 'table-warning' : '' ?>">
                                    <td><code><?= e($p['kode_produk']) ?></code></td>
                                    <td>
                                        <div class="fw-semibold"><?= e($p['nama_produk']) ?></div>
                                        <small class="text-muted"><?= e($p['kategori']) ?></small>
                                    </td>
                                    <td><?= rupiah((int) $p['harga']) ?></td>
                                    <td>
                                        <span class="fw-bold"><?= $s ?></span>
                                        <?php if ($s <= 0): ?>
                                            <span class="badge bg-danger ms-1">Habis</span>
                                        <?php elseif ($s <= $m): ?>
                                            <span class="badge bg-warning text-dark ms-1">Menipis</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <a href="produk.php?edit=<?= (int) $p['id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                                        <form method="post" class="d-inline" onsubmit="return confirm('Hapus produk ini?');">
                                            <input type="hidden" name="aksi" value="hapus">
                                            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>