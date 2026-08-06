<?php
/**
 * Plugin Name: Perbendaharaan Perpustakaan
 * Plugin URI: http://github.com/erwansetyobudi/perbendaharaan
 * Description: Plugin administrasi untuk mencatat arus keuangan dan menyajikan laporan perbendaharaan perpustakaan.
 * Version: 1.0.1
 * Author: Erwan Setyo Budi
 * Author URI: https://github.com/erwansetyobudi/
 */

use SLiMS\Plugins;
use SLiMS\DB;

defined('INDEX_AUTH') OR die('Direct access not allowed!');

$plugins = Plugins::getInstance();

// Dua menu pada area admin, ditempatkan di modul Reporting.
$plugins->registerMenu('circulation', 'Input Transaksi', __DIR__ . '/admin/transaksi.inc.php');
$plugins->registerMenu('reporting', 'Laporan Perbendaharaan', __DIR__ . '/admin/laporan.inc.php');

// Menyiapkan tabel secara otomatis ketika sesi admin dimulai.
$plugins->register(Plugins::ADMIN_SESSION_AFTER_START, function () {
    try {
        $db = DB::getInstance();
        $tableExists = $db->query("SHOW TABLES LIKE 'treasury_transactions'");

        if ($tableExists->rowCount() === 0) {
            require_once __DIR__ . '/migration/1_CreateTreasuryTable.php';
            $migration = new CreateTreasuryTable();
            $migration->up();
        }
    } catch (Throwable $e) {
        if (function_exists('writeLog')) {
            writeLog('system', '0', 'plugins', 'Gagal menyiapkan tabel plugin Perbendaharaan: ' . $e->getMessage());
        }
    }
});
