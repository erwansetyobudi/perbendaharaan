<?php
/*
 * File: laporan.inc.php
 * Created on Thu Aug 06 2026
 * Last Updated: Thu Aug 06 2026 8:36:18 AM
 * Author: Erwan Setyo Budi
 * Email: erwans818@gmail.com
 * License: The GNU General Public License, Version 3 (GPL-3.0) - Copyright (C) 2026 Erwan Setyo Budi. This program is free software.
 */

use SLiMS\DB;

defined('INDEX_AUTH') OR die('Direct access not allowed!');

require LIB . 'ip_based_access.inc.php';
do_checkIP('smc');
do_checkIP('smc-reporting');

require SB . 'admin/default/session.inc.php';
require SIMBIO . 'simbio_GUI/table/simbio_table.inc.php';
require SIMBIO . 'simbio_GUI/paging/simbio_paging.inc.php';
require SIMBIO . 'simbio_DB/datagrid/simbio_dbgrid.inc.php';
require_once __DIR__ . '/../helper.php';

$canRead = utility::havePrivilege('reporting', 'r');
if (!$canRead) {
    die('<div class="errorBox">' . __('You don\'t have enough privileges to access this area!') . '</div>');
}

$pluginId = $_GET['id'] ?? '';
$pluginMod = $_GET['mod'] ?? '';
$selfUrl = pluginUrl(reset: true);
$db = DB::getInstance();

$startDate = trim((string)($_GET['start_date'] ?? ''));
$endDate = trim((string)($_GET['end_date'] ?? ''));
$filterType = strtolower(trim((string)($_GET['transaction_type'] ?? '')));

if ($startDate !== '' && DateTime::createFromFormat('Y-m-d', $startDate) === false) {
    $startDate = '';
}
if ($endDate !== '' && DateTime::createFromFormat('Y-m-d', $endDate) === false) {
    $endDate = '';
}
if ($startDate !== '' && $endDate !== '' && $endDate < $startDate) {
    [$startDate, $endDate] = [$endDate, $startDate];
}
if (!array_key_exists($filterType, treasuryTransactionTypes())) {
    $filterType = '';
}

$where = [];
$params = [];
$criteria = [];

if ($startDate !== '') {
    $where[] = 'transaction_date >= ?';
    $params[] = $startDate;
    $criteria[] = "transaction_date >= '" . addslashes($startDate) . "'";
}
if ($endDate !== '') {
    $where[] = 'transaction_date <= ?';
    $params[] = $endDate;
    $criteria[] = "transaction_date <= '" . addslashes($endDate) . "'";
}
if ($filterType !== '') {
    $where[] = 'transaction_type = ?';
    $params[] = $filterType;
    $criteria[] = "transaction_type = '" . addslashes($filterType) . "'";
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$summarySql = "SELECT
    COALESCE(SUM(CASE WHEN transaction_type = 'pemasukan' THEN amount ELSE 0 END), 0) AS total_income,
    COALESCE(SUM(CASE WHEN transaction_type = 'pengeluaran' THEN amount ELSE 0 END), 0) AS total_expense,
    COALESCE(SUM(CASE WHEN transaction_type = 'hutang' THEN amount ELSE 0 END), 0) AS total_debt,
    COALESCE(SUM(CASE WHEN transaction_type = 'piutang' THEN amount ELSE 0 END), 0) AS total_receivable,
    COUNT(*) AS transaction_count
    FROM treasury_transactions" . $whereSql;

$stmt = $db->prepare($summarySql);
$stmt->execute($params);
$summary = $stmt->fetch(PDO::FETCH_ASSOC) ?: [
    'total_income' => 0,
    'total_expense' => 0,
    'total_debt' => 0,
    'total_receivable' => 0,
    'transaction_count' => 0
];

$balance = (float)$summary['total_income'] - (float)$summary['total_expense'];
?>
<div class="menuBox">
    <div class="menuBoxInner reportIcon">
        <div class="per_title"><h2><?php echo __('Laporan Perbendaharaan Perpustakaan'); ?></h2></div>
        <div class="sub_section">
            <form action="<?php echo htmlspecialchars($selfUrl); ?>" method="get" class="form-inline">
                <input type="hidden" name="id" value="<?php echo htmlspecialchars($pluginId); ?>">
                <input type="hidden" name="mod" value="<?php echo htmlspecialchars($pluginMod); ?>">
                <label><?php echo __('Tanggal Awal'); ?></label>
                <input type="date" name="start_date" class="form-control" value="<?php echo htmlspecialchars($startDate); ?>">
                <label><?php echo __('Tanggal Akhir'); ?></label>
                <input type="date" name="end_date" class="form-control" value="<?php echo htmlspecialchars($endDate); ?>">
                <label><?php echo __('Jenis'); ?></label>
                <select name="transaction_type" class="form-control">
                    <option value=""><?php echo __('Semua Jenis'); ?></option>
                    <?php foreach (treasuryTransactionTypes() as $value => $label): ?>
                        <option value="<?php echo htmlspecialchars($value); ?>" <?php echo $filterType === $value ? 'selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="s-btn btn btn-primary"><span class="glyphicon glyphicon-filter"></span> <?php echo __('Terapkan Filter'); ?></button>
                <a href="<?php echo htmlspecialchars($selfUrl); ?>" class="btn btn-default"><?php echo __('Reset'); ?></a>
            </form>
        </div>
    </div>
</div>

<style>
.treasury-summary { display:grid; grid-template-columns:repeat(5,minmax(150px,1fr)); gap:14px; margin:18px 0; }
.treasury-card { background:#fff; border:1px solid #e1e5ea; border-radius:8px; padding:17px 18px; box-shadow:0 2px 7px rgba(0,0,0,.05); }
.treasury-card .label { display:block; padding:0; margin-bottom:8px; color:#6c757d; font-size:12px; text-transform:uppercase; letter-spacing:.4px; background:transparent; text-align:left; }
.treasury-card .value { font-size:21px; font-weight:700; color:#212529; white-space:nowrap; }
.treasury-card.balance { border-top:4px solid #6f42c1; }
.treasury-card.income { border-top:4px solid #198754; }
.treasury-card.expense { border-top:4px solid #dc3545; }
.treasury-card.debt { border-top:4px solid #fd7e14; }
.treasury-card.receivable { border-top:4px solid #0d6efd; }
.treasury-note { margin:0 0 15px; color:#6c757d; font-size:12px; }
@media (max-width:1100px) { .treasury-summary { grid-template-columns:repeat(2,minmax(180px,1fr)); } }
@media (max-width:600px) { .treasury-summary { grid-template-columns:1fr; } }
</style>

<div class="treasury-summary">
    <div class="treasury-card balance">
        <span class="label"><?php echo __('Saldo'); ?></span>
        <div class="value"><?php echo treasuryFormatAmount($balance); ?></div>
    </div>
    <div class="treasury-card income">
        <span class="label"><?php echo __('Jumlah Pemasukan'); ?></span>
        <div class="value"><?php echo treasuryFormatAmount($summary['total_income']); ?></div>
    </div>
    <div class="treasury-card expense">
        <span class="label"><?php echo __('Jumlah Pengeluaran'); ?></span>
        <div class="value"><?php echo treasuryFormatAmount($summary['total_expense']); ?></div>
    </div>
    <div class="treasury-card debt">
        <span class="label"><?php echo __('Jumlah Hutang'); ?></span>
        <div class="value"><?php echo treasuryFormatAmount($summary['total_debt']); ?></div>
    </div>
    <div class="treasury-card receivable">
        <span class="label"><?php echo __('Jumlah Piutang'); ?></span>
        <div class="value"><?php echo treasuryFormatAmount($summary['total_receivable']); ?></div>
    </div>
</div>
<p class="treasury-note">
    <?php echo __('Saldo dihitung dari jumlah pemasukan dikurangi jumlah pengeluaran. Hutang dan piutang ditampilkan secara terpisah dan tidak mengubah saldo.'); ?>
    <?php echo ' ' . sprintf(__('Jumlah transaksi pada hasil filter: %d.'), (int)$summary['transaction_count']); ?>
</p>

<?php
$tableSpec = 'treasury_transactions';
$datagrid = new simbio_datagrid();
$datagrid->setSQLColumn(
    'transaction_id',
    'transaction_date AS \'' . __('Tanggal') . '\'',
    'transaction_time AS \'' . __('Waktu') . '\'',
    'transaction_type AS \'' . __('Jenis') . '\'',
    'amount AS \'' . __('Nominal') . '\'',
    'description AS \'' . __('Deskripsi') . '\'',
    'notes AS \'' . __('Catatan') . '\'',
    'proof_file AS \'' . __('Bukti') . '\''
);
$datagrid->setSQLorder('transaction_date DESC, transaction_time DESC, transaction_id DESC');

if ($criteria) {
    $datagrid->setSQLCriteria(implode(' AND ', $criteria));
}

$datagrid->table_attr = 'id="dataList" class="s-table table"';
$datagrid->table_header_attr = 'class="dataListHeader" style="font-weight:bold;"';
$datagrid->custom_columns = [
    __('Tanggal') => function ($row) {
        return !empty($row['Tanggal']) ? date('d-m-Y', strtotime($row['Tanggal'])) : '-';
    },
    __('Waktu') => function ($row) {
        return !empty($row['Waktu']) ? substr($row['Waktu'], 0, 5) : '-';
    },
    __('Jenis') => function ($row) {
        return treasuryTypeBadge((string)$row['Jenis']);
    },
    __('Nominal') => function ($row) {
        return '<strong>' . treasuryFormatAmount($row['Nominal']) . '</strong>';
    },
    __('Deskripsi') => function ($row) {
        return nl2br(htmlspecialchars((string)$row['Deskripsi'], ENT_QUOTES, 'UTF-8'));
    },
    __('Catatan') => function ($row) {
        $notes = trim((string)$row['Catatan']);
        return $notes !== '' ? nl2br(htmlspecialchars($notes, ENT_QUOTES, 'UTF-8')) : '<span class="text-muted">-</span>';
    },
    __('Bukti') => function ($row) {
        return treasuryProofLink([
            'proof_file' => $row['Bukti'] ?? '',
            'proof_original' => ''
        ]);
    }
];

echo $datagrid->createDataGrid($dbs, $tableSpec, 25, false);
