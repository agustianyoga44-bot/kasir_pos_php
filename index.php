<?php
require_once 'koneksi.php';
wajib_login();

if (!isset($_SESSION['keranjang']) || !is_array($_SESSION['keranjang'])) {
    $_SESSION['keranjang'] = [];
}

$flash_success = $_SESSION['flash_success'] ?? '';
$flash_error = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah') {
        $produk_id = (int) ($_POST['produk_id'] ?? 0);
        $qty_input = max(1, (int) ($_POST['qty'] ?? 1));

        $stmt = $conn->prepare('SELECT id, kode_produk, nama_produk, harga, stok, gambar_url FROM produk WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $produk_id);
        $stmt->execute();
        $item = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$item || (int) $item['stok'] <= 0) {
            $_SESSION['flash_error'] = 'Produk tidak tersedia atau stok habis.';
        } else {
            $qty_sekarang = $_SESSION['keranjang'][$produk_id]['qty'] ?? 0;
            $qty_total_baru = $qty_sekarang + $qty_input;

            if ($qty_total_baru > (int) $item['stok']) {
                $_SESSION['flash_error'] = 'Jumlah melebihi sisa stok (' . (int) $item['stok'] . ').';
            } else {
                $_SESSION['keranjang'][$produk_id] = [
                    'id'     => (int) $item['id'],
                    'kode'   => $item['kode_produk'],
                    'nama'   => $item['nama_produk'],
                    'harga'  => (int) $item['harga'],
                    'gambar' => $item['gambar_url'] ?? '',
                    'qty'    => $qty_total_baru,
                ];
                $_SESSION['flash_success'] = $qty_input . 'x ' . $item['nama_produk'] . ' ditambahkan ke pesanan.';
            }
        }
        header('Location: index.php');
        exit;
    }

    if ($aksi === 'update_qty') {
        $produk_id = (int) ($_POST['produk_id'] ?? 0);
        $qty_baru = (int) ($_POST['qty'] ?? 0);

        if ($qty_baru <= 0) {
            unset($_SESSION['keranjang'][$produk_id]);
        } elseif (isset($_SESSION['keranjang'][$produk_id])) {
            $stmt = $conn->prepare('SELECT stok FROM produk WHERE id = ? LIMIT 1');
            $stmt->bind_param('i', $produk_id);
            $stmt->execute();
            $stok_db = (int) ($stmt->get_result()->fetch_assoc()['stok'] ?? 0);
            $stmt->close();

            if ($qty_baru > $stok_db) {
                $_SESSION['flash_error'] = 'Qty melebihi stok tersedia (' . $stok_db . ').';
            } else {
                $_SESSION['keranjang'][$produk_id]['qty'] = $qty_baru;
            }
        }
        header('Location: index.php');
        exit;
    }

    if ($aksi === 'hapus_item') {
        $produk_id = (int) ($_POST['produk_id'] ?? 0);
        unset($_SESSION['keranjang'][$produk_id]);
        header('Location: index.php');
        exit;
    }

    if ($aksi === 'kosongkan') {
        $_SESSION['keranjang'] = [];
        header('Location: index.php');
        exit;
    }

    if ($aksi === 'checkout') {
        $uang_bayar = (int) ($_POST['uang_bayar'] ?? 0);

        if (empty($_SESSION['keranjang'])) {
            $_SESSION['flash_error'] = 'Keranjang masih kosong.';
            header('Location: index.php');
            exit;
        }

        $total_belanja = 0;
        foreach ($_SESSION['keranjang'] as $row) {
            $total_belanja += ((int) $row['harga']) * ((int) $row['qty']);
        }

        if ($uang_bayar < $total_belanja) {
            $_SESSION['flash_error'] = 'Uang bayar kurang dari total belanja (' . rupiah($total_belanja) . ').';
            header('Location: index.php');
            exit;
        }

        $conn->begin_transaction();
        try {
            $stmt_cek = $conn->prepare('SELECT nama_produk, harga, stok FROM produk WHERE id = ? FOR UPDATE');
            $stmt_potong = $conn->prepare('UPDATE produk SET stok = stok - ? WHERE id = ? AND stok >= ?');

            $item_valid = [];
            $total_valid = 0;

            foreach ($_SESSION['keranjang'] as $row) {
                $pid = (int) $row['id'];
                $qty = (int) $row['qty'];

                $stmt_cek->bind_param('i', $pid);
                $stmt_cek->execute();
                $p = $stmt_cek->get_result()->fetch_assoc();

                if (!$p || (int) $p['stok'] < $qty) {
                    throw new Exception('Stok tidak cukup untuk ' . ($row['nama'] ?? 'produk') . '.');
                }

                $stmt_potong->bind_param('iii', $qty, $pid, $qty);
                $stmt_potong->execute();
                if ($stmt_potong->affected_rows !== 1) {
                    throw new Exception('Gagal memotong stok ' . e($p['nama_produk']) . '.');
                }

                $harga_satuan = (int) $p['harga'];
                $subtotal = $harga_satuan * $qty;
                $total_valid += $subtotal;

                $item_valid[] = [
                    'produk_id' => $pid,
                    'nama'      => $p['nama_produk'],
                    'harga'     => $harga_satuan,
                    'qty'       => $qty,
                    'subtotal'  => $subtotal,
                ];
            }

            if ($uang_bayar < $total_valid) {
                throw new Exception('Uang bayar kurang dari total transaksi.');
            }

            $kembalian = $uang_bayar - $total_valid;
            $kode_trx = 'TRX-' . date('YmdHis') . '-' . random_int(100, 999);
            $user_id = (int) $_SESSION['user_id'];

            $stmt_trx = $conn->prepare(
                'INSERT INTO transaksi (kode_transaksi, user_id, total_belanja, uang_bayar, kembalian) VALUES (?, ?, ?, ?, ?)'
            );
            $stmt_trx->bind_param('siiii', $kode_trx, $user_id, $total_valid, $uang_bayar, $kembalian);
            $stmt_trx->execute();
            $transaksi_id = (int) $conn->insert_id;
            $stmt_trx->close();

            $stmt_detail = $conn->prepare(
                'INSERT INTO detail_transaksi (transaksi_id, produk_id, nama_produk_snapshot, harga_satuan, qty, subtotal) VALUES (?, ?, ?, ?, ?, ?)'
            );
            foreach ($item_valid as $det) {
                $stmt_detail->bind_param(
                    'iisiii',
                    $transaksi_id,
                    $det['produk_id'],
                    $det['nama'],
                    $det['harga'],
                    $det['qty'],
                    $det['subtotal']
                );
                $stmt_detail->execute();
            }
            $stmt_detail->close();
            $stmt_cek->close();
            $stmt_potong->close();

            $conn->commit();
            $_SESSION['keranjang'] = [];

            header('Location: struk.php?id=' . $transaksi_id);
            exit;
        } catch (Throwable $e) {
            $conn->rollback();
            $_SESSION['flash_error'] = 'Transaksi dibatalkan: ' . $e->getMessage();
            header('Location: index.php');
            exit;
        }
    }
}

$q = trim($_GET['q'] ?? '');
$kat = trim($_GET['kat'] ?? '');

$sql = 'SELECT id, kode_produk, nama_produk, kategori, gambar_url, harga, stok, stok_minimum FROM produk WHERE 1=1';
$params = [];
$types = '';

if ($q !== '') {
    $sql .= ' AND (nama_produk LIKE ? OR kode_produk LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $types .= 'ss';
}
if ($kat !== '') {
    $sql .= ' AND kategori = ?';
    $params[] = $kat;
    $types .= 's';
}
$sql .= ' ORDER BY nama_produk ASC';

$stmt_prod = $conn->prepare($sql);
if (!empty($params)) {
    $stmt_prod->bind_param($types, ...$params);
}
$stmt_prod->execute();
$produk_list = $stmt_prod->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_prod->close();

$kat_res = $conn->query('SELECT DISTINCT kategori FROM produk ORDER BY kategori ASC');
$kategori_list = $kat_res ? $kat_res->fetch_all(MYSQLI_ASSOC) : [];

$total_keranjang = 0;
$total_item = 0;
foreach ($_SESSION['keranjang'] as $item) {
    $total_keranjang += ((int) $item['harga']) * ((int) $item['qty']);
    $total_item += (int) $item['qty'];
}

$fallback_svg = "data:image/svg+xml;utf8," . rawurlencode(
    '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="260" viewBox="0 0 400 260"><rect width="400" height="260" fill="#e2e8f0"/><text x="50%" y="50%" dominant-baseline="middle" text-anchor="middle" fill="#475569" font-family="sans-serif" font-size="18" font-weight="bold">MENU TOKO</text></svg>'
);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kasir POS - Workspace</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f1f5f9;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
        }
        .navbar-pos {
            background: #0f172a;
        }
        .menu-card {
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            overflow: hidden;
            background: #fff;
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }
        .menu-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 22px rgba(15, 23, 42, 0.08);
        }
        .menu-thumb-wrap {
            position: relative;
            aspect-ratio: 16 / 10;
            background: #e2e8f0;
            overflow: hidden;
        }
        .menu-thumb {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        .badge-kategori {
            position: absolute;
            top: 10px;
            left: 10px;
            background: rgba(15, 23, 42, 0.78);
            color: #fff;
            font-size: 0.72rem;
            padding: 4px 10px;
            border-radius: 999px;
            backdrop-filter: blur(4px);
        }
        .badge-stok {
            position: absolute;
            top: 10px;
            right: 10px;
            font-size: 0.72rem;
            padding: 4px 9px;
            border-radius: 999px;
        }
        .cart-panel {
            border-radius: 16px;
            position: sticky;
            top: 20px;
        }
        .cart-item-img {
            width: 44px;
            height: 44px;
            border-radius: 10px;
            object-fit: cover;
            background: #e2e8f0;
        }
        .qty-btn {
            width: 26px;
            height: 26px;
            padding: 0;
            line-height: 1;
            border-radius: 6px;
        }
        .pill-filter {
            border-radius: 999px;
            padding: 5px 14px;
            font-size: 0.84rem;
        }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark navbar-pos shadow-sm mb-4">
    <div class="container-fluid px-4">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="index.php">
            <span class="bg-primary text-white rounded-2 px-2 py-1"><i class="bi bi-shop"></i></span>
            <span>KasirPOS</span>
        </a>
        <div class="navbar-nav me-auto gap-1">
            <a class="nav-link active fw-semibold" href="index.php"><i class="bi bi-grid me-1"></i>Kasir</a>
            <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
                <a class="nav-link" href="produk.php"><i class="bi bi-box-seam me-1"></i>Produk &amp; Stok</a>
            <?php endif; ?>
            <a class="nav-link" href="riwayat.php"><i class="bi bi-receipt me-1"></i>Riwayat &amp; Omzet</a>
        </div>
        <div class="d-flex align-items-center gap-3">
            <span class="text-light small">
                <i class="bi bi-person-circle me-1"></i><?= e($_SESSION['nama_lengkap']) ?>
                <span class="badge bg-primary ms-1"><?= e(strtoupper($_SESSION['role'])) ?></span>
            </span>
            <a href="logout.php" class="btn btn-outline-light btn-sm rounded-pill px-3">Logout</a>
        </div>
    </div>
</nav>

<div class="container-fluid px-4 pb-5">
    <?php if ($flash_success !== ''): ?>
        <div class="alert alert-success alert-dismissible fade show rounded-3"><?= e($flash_success) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>
    <?php if ($flash_error !== ''): ?>
        <div class="alert alert-danger alert-dismissible fade show rounded-3"><?= e($flash_error) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>

    <div class="row g-4">
        <!-- Katalog Menu -->
        <div class="col-lg-8">
            <div class="bg-white p-3 p-md-4 rounded-4 shadow-sm">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                    <div>
                        <h5 class="fw-bold mb-0">Katalog Menu &amp; Produk</h5>
                        <small class="text-muted">Klik menu untuk menambahkan ke pesanan pelanggan</small>
                    </div>
                    <form method="get" class="d-flex gap-2">
                        <?php if ($kat !== ''): ?>
                            <input type="hidden" name="kat" value="<?= e($kat) ?>">
                        <?php endif; ?>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light border-end-0"><i class="bi bi-search"></i></span>
                            <input type="text" name="q" value="<?= e($q) ?>" class="form-control border-start-0" placeholder="Cari menu atau kode...">
                        </div>
                        <button type="submit" class="btn btn-dark btn-sm px-3">Cari</button>
                    </form>
                </div>

                <!-- Filter Kategori -->
                <div class="d-flex gap-2 flex-wrap mb-4">
                    <a href="index.php<?= $q !== '' ? '?q=' . urlencode($q) : '' ?>"
                       class="btn pill-filter <?= $kat === '' ? 'btn-dark' : 'btn-outline-secondary' ?>">
                        Semua Menu
                    </a>
                    <?php foreach ($kategori_list as $k): ?>
                        <?php $nama_kat = $k['kategori']; ?>
                        <a href="index.php?kat=<?= urlencode($nama_kat) ?><?= $q !== '' ? '&q=' . urlencode($q) : '' ?>"
                           class="btn pill-filter <?= $kat === $nama_kat ? 'btn-dark' : 'btn-outline-secondary' ?>">
                            <?= e($nama_kat) ?>
                        </a>
                    <?php endforeach; ?>
                </div>

                <!-- Grid Kartu Menu -->
                <div class="row g-3">
                    <?php foreach ($produk_list as $p): ?>
                        <?php
                        $stok_num = (int) $p['stok'];
                        $min_num = (int) $p['stok_minimum'];
                        $habis = $stok_num <= 0;
                        $menipis = !$habis && $stok_num <= $min_num;
                        $img_src = trim((string) ($p['gambar_url'] ?? '')) !== '' ? $p['gambar_url'] : $fallback_svg;
                        ?>
                        <div class="col-sm-6 col-md-4">
                            <div class="menu-card h-100 d-flex flex-column">
                                <div class="menu-thumb-wrap">
                                    <img src="<?= e($img_src) ?>"
                                         alt="<?= e($p['nama_produk']) ?>"
                                         class="menu-thumb"
                                         onerror="this.onerror=null;this.src='<?= e($fallback_svg) ?>';">
                                    <span class="badge-kategori"><?= e($p['kategori']) ?></span>
                                    <?php if ($habis): ?>
                                        <span class="badge bg-danger badge-stok">Habis</span>
                                    <?php elseif ($menipis): ?>
                                        <span class="badge bg-warning text-dark badge-stok">Sisa <?= $stok_num ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-success badge-stok">Stok <?= $stok_num ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="p-3 d-flex flex-column justify-content-between flex-grow-1">
                                    <div class="mb-2">
                                        <div class="text-muted" style="font-size: 0.75rem;"><?= e($p['kode_produk']) ?></div>
                                        <div class="fw-bold text-dark"><?= e($p['nama_produk']) ?></div>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                                        <span class="fw-bold text-primary"><?= rupiah((int) $p['harga']) ?></span>
                                        <button type="button"
                                                class="btn btn-sm btn-primary rounded-pill px-3 btn-pilih-qty"
                                                data-id="<?= (int) $p['id'] ?>"
                                                data-nama="<?= e($p['nama_produk']) ?>"
                                                data-harga="<?= (int) $p['harga'] ?>"
                                                data-stok="<?= $stok_num ?>"
                                                <?= $habis ? 'disabled' : '' ?>>
                                            <i class="bi bi-plus-lg"></i> Tambah
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <?php if (empty($produk_list)): ?>
                        <div class="col-12 text-center text-muted py-5">Menu tidak ditemukan.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Panel Keranjang & Pembayaran -->
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm cart-panel">
                <div class="card-body p-3 p-md-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div>
                            <h5 class="fw-bold mb-0">Pesanan Saat Ini</h5>
                            <small class="text-muted"><?= $total_item ?> item dipilih</small>
                        </div>
                        <?php if (!empty($_SESSION['keranjang'])): ?>
                            <form method="post" class="m-0">
                                <input type="hidden" name="aksi" value="kosongkan">
                                <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill px-3">Reset</button>
                            </form>
                        <?php endif; ?>
                    </div>

                    <div class="mb-3" style="max-height: 310px; overflow-y: auto;">
                        <?php foreach ($_SESSION['keranjang'] as $item): ?>
                            <?php
                            $sub = ((int) $item['harga']) * ((int) $item['qty']);
                            $thumb = trim((string) ($item['gambar'] ?? '')) !== '' ? $item['gambar'] : $fallback_svg;
                            ?>
                            <div class="d-flex align-items-center justify-content-between gap-2 py-2 border-bottom">
                                <div class="d-flex align-items-center gap-2">
                                    <img src="<?= e($thumb) ?>" alt="" class="cart-item-img" onerror="this.onerror=null;this.src='<?= e($fallback_svg) ?>';">
                                    <div>
                                        <div class="fw-semibold small lh-sm"><?= e($item['nama']) ?></div>
                                        <div class="text-muted" style="font-size: 0.78rem;"><?= rupiah((int) $item['harga']) ?></div>
                                    </div>
                                </div>
                                <div class="d-flex align-items-center gap-1">
                                    <form method="post" class="m-0">
                                        <input type="hidden" name="aksi" value="update_qty">
                                        <input type="hidden" name="produk_id" value="<?= (int) $item['id'] ?>">
                                        <input type="hidden" name="qty" value="<?= (int) $item['qty'] - 1 ?>">
                                        <button type="submit" class="btn btn-outline-secondary qty-btn">-</button>
                                    </form>
                                    <span class="px-2 fw-bold small"><?= (int) $item['qty'] ?></span>
                                    <form method="post" class="m-0">
                                        <input type="hidden" name="aksi" value="update_qty">
                                        <input type="hidden" name="produk_id" value="<?= (int) $item['id'] ?>">
                                        <input type="hidden" name="qty" value="<?= (int) $item['qty'] + 1 ?>">
                                        <button type="submit" class="btn btn-outline-secondary qty-btn">+</button>
                                    </form>
                                </div>
                                <div class="text-end" style="min-width: 78px;">
                                    <div class="fw-bold small"><?= rupiah($sub) ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <?php if (empty($_SESSION['keranjang'])): ?>
                            <div class="text-center text-muted py-5 border rounded-3 bg-light">
                                <i class="bi bi-cart3 fs-2 d-block mb-1"></i>
                                <span class="small">Keranjang masih kosong</span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <form method="post" id="formCheckout">
                        <input type="hidden" name="aksi" value="checkout">

                        <div class="bg-light rounded-3 p-3 mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="text-muted small">Total Tagihan</span>
                                <span class="fs-4 fw-bold text-dark" id="labelTotal" data-total="<?= $total_keranjang ?>"><?= rupiah($total_keranjang) ?></span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="text-muted small">Kembalian</span>
                                <span class="fw-bold text-success" id="labelKembalian">Rp 0</span>
                            </div>
                        </div>

                        <div class="mb-2">
                            <label class="form-label small fw-semibold">Tunai Diterima (Rp)</label>
                            <input type="number" name="uang_bayar" id="uangBayar" class="form-control form-control-lg" min="<?= $total_keranjang ?>" step="500" placeholder="0" <?= empty($_SESSION['keranjang']) ? 'disabled' : 'required' ?>>
                        </div>

                        <div class="d-flex gap-1 mb-3 flex-wrap">
                            <?php foreach ([20000, 50000, 100000] as $pecahan): ?>
                                <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill uang-cepat" data-nominal="<?= $pecahan ?>"><?= rupiah($pecahan) ?></button>
                            <?php endforeach; ?>
                            <button type="button" class="btn btn-outline-primary btn-sm rounded-pill" id="btnUangPas">Uang Pas</button>
                        </div>

                        <button type="submit" class="btn btn-success w-100 fw-bold py-2 rounded-3" <?= empty($_SESSION['keranjang']) ? 'disabled' : '' ?>>
                            <i class="bi bi-printer me-1"></i> Bayar &amp; Cetak Struk
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Input Jumlah Pesanan -->
<div class="modal fade" id="modalQtyProduk" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 rounded-4 shadow">
            <form method="post" id="formModalQty">
                <input type="hidden" name="aksi" value="tambah">
                <input type="hidden" name="produk_id" id="modalProdukId">

                <div class="modal-header border-0 pb-1">
                    <div>
                        <h6 class="modal-title fw-bold mb-0" id="modalNamaProduk">Nama Produk</h6>
                        <small class="text-primary fw-semibold" id="modalHargaProduk">Rp 0</small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>

                <div class="modal-body pt-2">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <label for="modalInputQty" class="form-label small fw-semibold mb-0">Jumlah Pesanan</label>
                        <span class="badge bg-light text-dark border" id="modalInfoStok">Stok: 0</span>
                    </div>

                    <input type="number"
                           name="qty"
                           id="modalInputQty"
                           class="form-control form-control-lg text-center fw-bold mb-2"
                           value="1"
                           min="1"
                           required>

                    <div class="d-flex gap-1 justify-content-center">
                        <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3 btn-set-qty" data-qty="1">1</button>
                        <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3 btn-set-qty" data-qty="2">2</button>
                        <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3 btn-set-qty" data-qty="3">3</button>
                        <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3 btn-set-qty" data-qty="5">5</button>
                    </div>
                </div>

                <div class="modal-footer border-0 pt-0">
                    <button type="submit" class="btn btn-primary w-100 fw-bold rounded-pill py-2">
                        <i class="bi bi-cart-plus me-1"></i> Masukkan Pesanan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const totalBelanja = Number(document.getElementById('labelTotal').dataset.total || 0);
const inputBayar = document.getElementById('uangBayar');
const labelKembalian = document.getElementById('labelKembalian');
const btnUangPas = document.getElementById('btnUangPas');

function formatRupiah(angka) {
    return 'Rp ' + Math.max(0, Math.floor(angka)).toLocaleString('id-ID');
}

function hitungKembalian() {
    if (!inputBayar) return;
    const bayar = Number(inputBayar.value || 0);
    const selisih = bayar - totalBelanja;
    labelKembalian.textContent = formatRupiah(selisih);
    labelKembalian.className = selisih < 0 ? 'fw-bold text-danger' : 'fw-bold text-success';
}

if (inputBayar) {
    inputBayar.addEventListener('input', hitungKembalian);
}

document.querySelectorAll('.uang-cepat').forEach(btn => {
    btn.addEventListener('click', () => {
        if (!inputBayar) return;
        inputBayar.value = btn.dataset.nominal;
        hitungKembalian();
    });
});

if (btnUangPas && inputBayar) {
    btnUangPas.addEventListener('click', () => {
        inputBayar.value = totalBelanja;
        hitungKembalian();
    });
}

// Modal jumlah pesanan
const modalEl = document.getElementById('modalQtyProduk');
const bsModal = new bootstrap.Modal(modalEl);
const modalProdukId = document.getElementById('modalProdukId');
const modalNamaProduk = document.getElementById('modalNamaProduk');
const modalHargaProduk = document.getElementById('modalHargaProduk');
const modalInfoStok = document.getElementById('modalInfoStok');
const modalInputQty = document.getElementById('modalInputQty');

document.querySelectorAll('.btn-pilih-qty').forEach(btn => {
    btn.addEventListener('click', () => {
        const stok = Number(btn.dataset.stok || 1);
        modalProdukId.value = btn.dataset.id;
        modalNamaProduk.textContent = btn.dataset.nama;
        modalHargaProduk.textContent = formatRupiah(btn.dataset.harga);
        modalInfoStok.textContent = 'Stok: ' + stok;
        modalInputQty.max = stok;
        modalInputQty.value = 1;
        bsModal.show();
    });
});

modalEl.addEventListener('shown.bs.modal', () => {
    modalInputQty.focus();
    modalInputQty.select();
});

document.querySelectorAll('.btn-set-qty').forEach(btn => {
    btn.addEventListener('click', () => {
        const maxStok = Number(modalInputQty.max || 999);
        const targetQty = Math.min(Number(btn.dataset.qty || 1), maxStok);
        modalInputQty.value = targetQty;
    });
});

// Jaga posisi scroll di HP saat form POST di-submit
document.querySelectorAll('form[method="post"]').forEach(form => {
    form.addEventListener('submit', () => {
        sessionStorage.setItem('kasir_scroll_y', String(window.scrollY));
    });
});

window.addEventListener('load', () => {
    const savedY = sessionStorage.getItem('kasir_scroll_y');
    if (savedY !== null) {
        sessionStorage.removeItem('kasir_scroll_y');
        requestAnimationFrame(() => {
            window.scrollTo({ top: Number(savedY), behavior: 'instant' });
        });
    }
});
</script>
</body>
</html>
