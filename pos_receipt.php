<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/domain.php';

require_login();

$orderId = filter_var($_GET['order'] ?? null, FILTER_VALIDATE_INT);
$order = $orderId
    ? db_one(
        "SELECT o.id, o.kode_pesanan, o.nama_pelanggan, o.jenis_pesanan,
                o.status_pesanan, o.status_pembayaran, o.subtotal, o.total,
                o.catatan, o.created_at, u.nama AS petugas
         FROM orders o
         LEFT JOIN users u ON u.id = o.user_id
         WHERE o.id = :id AND o.sumber = 'kasir'
         LIMIT 1",
        ['id' => $orderId]
    )
    : null;

if (!$order) {
    http_response_code(404);
    exit('Struk kasir tidak ditemukan.');
}

$items = db_all(
    'SELECT id, nama_produk, jumlah, harga, subtotal, catatan
     FROM order_items WHERE order_id = :id ORDER BY id',
    ['id' => $order['id']]
);
$paidRow = db_one(
    'SELECT COALESCE(SUM(jumlah_bayar), 0) AS dibayar,
            COALESCE(GROUP_CONCAT(DISTINCT metode SEPARATOR ", "), "") AS metode
     FROM payments WHERE order_id = :id',
    ['id' => $order['id']]
);
$paid = (float) ($paidRow['dibayar'] ?? 0);
$change = max(0, $paid - (float) $order['total']);
$isCashPayment = preg_match('/\b(?:tunai|cash)\b/i', (string) ($paidRow['metode'] ?? '')) === 1;
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Struk <?= e($order['kode_pesanan']) ?> | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(app_base_path() . '/assets/css/style.css?v=pos-receipt-20261129b') ?>">
    <link rel="stylesheet" href="<?= e(app_base_path() . '/assets/css/responsive.css?v=pos-receipt-20261129') ?>">
</head>
<body class="store-page receipt-page">
    <main class="receipt">
        <header class="receipt-header">
            <img class="brand-logo" src="<?= e(app_base_path() . '/assets/images/seblak-teh-lulu-logo.png') ?>" alt="<?= e(APP_NAME) ?>">
            <h1><?= e(APP_NAME) ?></h1>
            <p>Struk kasir</p>
        </header>
        <div class="receipt-meta">
            <strong><?= e($order['kode_pesanan']) ?></strong>
            <span><?= e($order['created_at']) ?></span>
            <span>Pelanggan: <?= e($order['nama_pelanggan'] ?? 'Pelanggan') ?></span>
            <span><?= e(order_type_label((string) $order['jenis_pesanan'])) ?></span>
            <span>Kasir: <?= e($order['petugas'] ?? '-') ?></span>
        </div>
        <div class="receipt-items">
            <?php foreach ($items as $item): ?>
                <article class="receipt-item">
                    <div class="receipt-item-total">
                        <strong><?= e($item['nama_produk']) ?> × <?= (int) $item['jumlah'] ?></strong>
                        <strong><?= e(rupiah($item['subtotal'])) ?></strong>
                    </div>
                    <small><?= e(rupiah($item['harga'])) ?> per item</small>
                    <?php foreach (db_all(
                        'SELECT nama_grup, nama_pilihan, harga_tambahan
                         FROM order_item_variants WHERE order_item_id = :id ORDER BY id',
                        ['id' => $item['id']]
                    ) as $variant): ?>
                        <small><?= e($variant['nama_grup']) ?>: <?= e($variant['nama_pilihan']) ?><?= (float) $variant['harga_tambahan'] > 0 ? ' (+' . e(rupiah($variant['harga_tambahan'])) . ')' : '' ?></small>
                    <?php endforeach; ?>
                    <?php foreach (db_all(
                        'SELECT nama_topping, jumlah, pcs_per_paket, subtotal
                         FROM order_item_toppings WHERE order_item_id = :id ORDER BY id',
                        ['id' => $item['id']]
                    ) as $topping): ?>
                        <small>Topping: <?= e($topping['nama_topping']) ?> × <?= (int) $topping['jumlah'] ?> (<?= (int) $topping['jumlah'] * (int) $topping['pcs_per_paket'] ?> pcs) — <?= e(rupiah($topping['subtotal'])) ?></small>
                    <?php endforeach; ?>
                    <?php if (!empty($item['catatan'])): ?><small>Catatan: <?= e($item['catatan']) ?></small><?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
        <div class="receipt-total">
            <div class="receipt-total-row"><span>Subtotal</span><strong><?= e(rupiah($order['subtotal'])) ?></strong></div>
            <div class="receipt-total-row receipt-grand-total"><span>Total</span><strong><?= e(rupiah($order['total'])) ?></strong></div>
            <div class="receipt-total-row"><span><?= $isCashPayment ? 'Uang diterima' : 'Dibayar' ?><?= $paidRow['metode'] ? ' (' . e($paidRow['metode']) . ')' : '' ?></span><strong><?= e(rupiah($paid)) ?></strong></div>
            <?php if ($isCashPayment): ?><div class="receipt-total-row receipt-change"><span>Kembalian</span><strong><?= e(rupiah($change)) ?></strong></div><?php endif; ?>
        </div>
        <?php if (!empty($order['catatan'])): ?><p class="receipt-note">Catatan pesanan: <?= nl2br(e($order['catatan'])) ?></p><?php endif; ?>
        <div class="receipt-meta">
            <span>Status pembayaran: <?= e(ucfirst(str_replace('_', ' ', $order['status_pembayaran']))) ?></span>
        </div>
        <div class="receipt-actions">
            <button class="button button-primary" type="button" onclick="window.print()">Cetak struk</button>
            <a class="button button-outline" href="<?= e(app_base_path() . '/index.php?page=pos') ?>">Transaksi baru</a>
        </div>
    </main>
    <?php if (isset($_GET['print'])): ?>
        <script>window.addEventListener('load', function () { window.print(); });</script>
    <?php endif; ?>
</body>
</html>
