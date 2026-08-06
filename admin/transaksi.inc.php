<?php
/*
 * File: transaksi.inc.php
 * Created on Thu Aug 06 2026
 * Last Updated: Thu Aug 06 2026 8:36:25 AM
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
require SIMBIO . 'simbio_GUI/form_maker/simbio_form_table_AJAX.inc.php';
require SIMBIO . 'simbio_GUI/paging/simbio_paging.inc.php';
require SIMBIO . 'simbio_DB/datagrid/simbio_dbgrid.inc.php';
require SIMBIO . 'simbio_DB/simbio_dbop.inc.php';
require_once __DIR__ . '/../helper.php';

$canRead = utility::havePrivilege('reporting', 'r');
$canWrite = utility::havePrivilege('reporting', 'w');

if (!$canRead) {
    die('<div class="errorBox">' . __('You don\'t have enough privileges to access this area!') . '</div>');
}

$pluginId = $_GET['id'] ?? $_POST['id'] ?? '';
$pluginMod = $_GET['mod'] ?? $_POST['mod'] ?? '';
$selfUrl = pluginUrl(reset: true);
$db = DB::getInstance();
$uploadDirectory = treasuryUploadDirectory();

if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
    die('<div class="errorBox">' . __('Upload directory cannot be created.') . '</div>');
}

function saveTreasuryProof(array $file, string $uploadDirectory): array
{
    [$valid, $result] = treasuryValidateUpload($file);
    if (!$valid) {
        return [false, $result];
    }

    $storedName = treasuryGenerateStoredFileName($result['extension']);
    $targetPath = $uploadDirectory . $storedName;

    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        return [false, __('Failed to store the uploaded transaction proof.')];
    }

    return [true, [
        'proof_file' => $storedName,
        'proof_original' => $result['original_name'],
        'proof_extension' => $result['extension'],
        'proof_mime' => $result['mime'],
        'proof_size' => $result['size']
    ]];
}

/* ============================================================
 * SAVE / UPDATE
 * ============================================================ */
if (isset($_POST['saveData']) && $canWrite) {
    $transactionId = (int)($_POST['transaction_id'] ?? 0);
    $transactionType = strtolower(trim((string)($_POST['transaction_type'] ?? '')));
    $transactionDate = trim((string)($_POST['transaction_date'] ?? ''));
    $transactionTime = trim((string)($_POST['transaction_time'] ?? ''));
    $amount = treasuryNormalizeAmount((string)($_POST['amount'] ?? '0'));
    $description = trim(strip_tags((string)($_POST['description'] ?? '')));
    $notes = trim(strip_tags((string)($_POST['notes'] ?? '')));

    if (!array_key_exists($transactionType, treasuryTransactionTypes())) {
        utility::jsToastr(__('Perbendaharaan'), __('Invalid transaction type.'), 'error');
        exit;
    }

    if ($transactionDate === '' || DateTime::createFromFormat('Y-m-d', $transactionDate) === false) {
        utility::jsToastr(__('Perbendaharaan'), __('Transaction date is required and must be valid.'), 'error');
        exit;
    }

    if ($transactionTime === '' || !preg_match('/^([01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $transactionTime)) {
        utility::jsToastr(__('Perbendaharaan'), __('Transaction time is required and must be valid.'), 'error');
        exit;
    }

    if (strlen($transactionTime) === 5) {
        $transactionTime .= ':00';
    }

    if ($amount <= 0) {
        utility::jsToastr(__('Perbendaharaan'), __('Transaction amount must be greater than zero.'), 'error');
        exit;
    }

    if ($description === '') {
        utility::jsToastr(__('Perbendaharaan'), __('Description cannot be empty.'), 'error');
        exit;
    }

    $hasNewFile = isset($_FILES['proof_file'])
        && isset($_FILES['proof_file']['error'])
        && $_FILES['proof_file']['error'] !== UPLOAD_ERR_NO_FILE;

    $newFile = null;
    if ($hasNewFile) {
        [$stored, $storedResult] = saveTreasuryProof($_FILES['proof_file'], $uploadDirectory);
        if (!$stored) {
            utility::jsToastr(__('Perbendaharaan'), $storedResult, 'error');
            exit;
        }
        $newFile = $storedResult;
    }

    $now = date('Y-m-d H:i:s');
    $uid = (int)($_SESSION['uid'] ?? 0);

    try {
        if ($transactionId > 0) {
            $oldStmt = $db->prepare('SELECT proof_file FROM treasury_transactions WHERE transaction_id = ? LIMIT 1');
            $oldStmt->execute([$transactionId]);
            $oldRecord = $oldStmt->fetch(PDO::FETCH_ASSOC);

            if (!$oldRecord) {
                if ($newFile && is_file($uploadDirectory . $newFile['proof_file'])) {
                    unlink($uploadDirectory . $newFile['proof_file']);
                }
                utility::jsToastr(__('Perbendaharaan'), __('Transaction data was not found.'), 'error');
                exit;
            }

            if ($newFile) {
                $sql = 'UPDATE treasury_transactions SET
                    transaction_type = ?, transaction_date = ?, transaction_time = ?, amount = ?,
                    proof_file = ?, proof_original = ?, proof_extension = ?, proof_mime = ?, proof_size = ?,
                    description = ?, notes = ?, last_update = ?, uid = ?
                    WHERE transaction_id = ?';

                $params = [
                    $transactionType, $transactionDate, $transactionTime, $amount,
                    $newFile['proof_file'], $newFile['proof_original'], $newFile['proof_extension'],
                    $newFile['proof_mime'], $newFile['proof_size'],
                    $description, $notes, $now, $uid, $transactionId
                ];
            } else {
                $sql = 'UPDATE treasury_transactions SET
                    transaction_type = ?, transaction_date = ?, transaction_time = ?, amount = ?,
                    description = ?, notes = ?, last_update = ?, uid = ?
                    WHERE transaction_id = ?';

                $params = [
                    $transactionType, $transactionDate, $transactionTime, $amount,
                    $description, $notes, $now, $uid, $transactionId
                ];
            }

            $stmt = $db->prepare($sql);
            $success = $stmt->execute($params);

            if (!$success) {
                if ($newFile && is_file($uploadDirectory . $newFile['proof_file'])) {
                    unlink($uploadDirectory . $newFile['proof_file']);
                }
                utility::jsToastr(__('Perbendaharaan'), __('Transaction update failed.'), 'error');
                exit;
            }

            if ($newFile && !empty($oldRecord['proof_file'])) {
                $oldPath = $uploadDirectory . basename((string)$oldRecord['proof_file']);
                if (is_file($oldPath)) {
                    unlink($oldPath);
                }
            }

            utility::jsToastr(__('Perbendaharaan'), __('Transaction successfully updated.'), 'success');
        } else {
            $sql = 'INSERT INTO treasury_transactions (
                transaction_type, transaction_date, transaction_time, amount,
                proof_file, proof_original, proof_extension, proof_mime, proof_size,
                description, notes, input_date, last_update, uid
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';

            $stmt = $db->prepare($sql);
            $success = $stmt->execute([
                $transactionType, $transactionDate, $transactionTime, $amount,
                $newFile['proof_file'] ?? null,
                $newFile['proof_original'] ?? null,
                $newFile['proof_extension'] ?? null,
                $newFile['proof_mime'] ?? null,
                $newFile['proof_size'] ?? 0,
                $description, $notes, $now, $now, $uid
            ]);

            if (!$success) {
                if ($newFile && is_file($uploadDirectory . $newFile['proof_file'])) {
                    unlink($uploadDirectory . $newFile['proof_file']);
                }
                utility::jsToastr(__('Perbendaharaan'), __('Transaction could not be saved.'), 'error');
                exit;
            }

            utility::jsToastr(__('Perbendaharaan'), __('New transaction successfully saved.'), 'success');
        }
    } catch (Throwable $e) {
        if ($newFile && is_file($uploadDirectory . $newFile['proof_file'])) {
            unlink($uploadDirectory . $newFile['proof_file']);
        }
        utility::jsToastr(__('Perbendaharaan'), __('Database operation failed.'), 'error');
        if (function_exists('writeLog')) {
            writeLog('system', (string)$uid, 'plugins', 'Plugin Perbendaharaan: ' . $e->getMessage());
        }
        exit;
    }

    echo '<script>parent.$("#mainContent").simbioAJAX("' . $selfUrl . '");</script>';
    exit;
}

/* ============================================================
 * DELETE
 * ============================================================ */
if (isset($_POST['itemID'], $_POST['itemAction']) && $canWrite) {
    $ids = is_array($_POST['itemID']) ? $_POST['itemID'] : [$_POST['itemID']];
    $deleted = 0;

    foreach ($ids as $id) {
        $id = (int)$id;
        if ($id <= 0) {
            continue;
        }

        try {
            $select = $db->prepare('SELECT proof_file FROM treasury_transactions WHERE transaction_id = ? LIMIT 1');
            $select->execute([$id]);
            $record = $select->fetch(PDO::FETCH_ASSOC);

            $delete = $db->prepare('DELETE FROM treasury_transactions WHERE transaction_id = ?');
            if ($delete->execute([$id]) && $delete->rowCount() > 0) {
                $deleted++;
                if ($record && !empty($record['proof_file'])) {
                    $filePath = $uploadDirectory . basename((string)$record['proof_file']);
                    if (is_file($filePath)) {
                        unlink($filePath);
                    }
                }
            }
        } catch (Throwable $e) {
            if (function_exists('writeLog')) {
                writeLog('system', (string)($_SESSION['uid'] ?? 0), 'plugins', 'Gagal menghapus transaksi: ' . $e->getMessage());
            }
        }
    }

    if ($deleted > 0) {
        utility::jsToastr(__('Perbendaharaan'), sprintf(__('%d transaction(s) successfully deleted.'), $deleted), 'success');
    } else {
        utility::jsToastr(__('Perbendaharaan'), __('No transaction was deleted.'), 'error');
    }

    echo '<script>parent.$("#mainContent").simbioAJAX("' . $selfUrl . '");</script>';
    exit;
}

/* ============================================================
 * HEADER
 * ============================================================ */
?>
<div class="menuBox">
    <div class="menuBoxInner masterFileIcon">
        <div class="per_title"><h2><?php echo __('Input Transaksi Perbendaharaan'); ?></h2></div>
        <div class="sub_section">
            <div class="btn-group">
                <a href="<?php echo htmlspecialchars($selfUrl); ?>" class="btn btn-default"><?php echo __('Daftar Transaksi'); ?></a>
                <?php if ($canWrite): ?>
                    <a href="<?php echo htmlspecialchars($selfUrl . '&action=detail'); ?>" class="btn btn-default"><?php echo __('Tambah Transaksi'); ?></a>
                <?php endif; ?>
            </div>
            <form action="<?php echo htmlspecialchars($selfUrl); ?>" method="get" class="form-inline">
                <input type="hidden" name="id" value="<?php echo htmlspecialchars($pluginId); ?>">
                <input type="hidden" name="mod" value="<?php echo htmlspecialchars($pluginMod); ?>">
                <input type="text" name="keywords" class="form-control col-md-3" placeholder="<?php echo __('Cari deskripsi/catatan'); ?>" value="<?php echo htmlspecialchars($_GET['keywords'] ?? ''); ?>">
                <select name="transaction_type" class="form-control">
                    <option value=""><?php echo __('Semua Jenis'); ?></option>
                    <?php foreach (treasuryTransactionTypes() as $value => $label): ?>
                        <option value="<?php echo htmlspecialchars($value); ?>" <?php echo (($_GET['transaction_type'] ?? '') === $value) ? 'selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="s-btn btn btn-default"><?php echo __('Filter'); ?></button>
            </form>
        </div>
    </div>
</div>
<?php

/* ============================================================
 * DETAIL FORM
 * ============================================================ */
if ((isset($_GET['action']) && $_GET['action'] === 'detail') || isset($_POST['detail'])) {
    if (!$canWrite) {
        die('<div class="errorBox">' . __('No write access.') . '</div>');
    }

    $transactionId = (int)($_GET['transaction_id'] ?? $_POST['itemID'] ?? 0);
    $record = [];

    if ($transactionId > 0) {
        $stmt = $db->prepare('SELECT * FROM treasury_transactions WHERE transaction_id = ? LIMIT 1');
        $stmt->execute([$transactionId]);
        $record = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    $form = new simbio_form_table_AJAX('mainForm', $selfUrl, 'post', 'enctype="multipart/form-data"');
    $form->table_attr = 'id="dataList" class="s-table table"';
    $form->table_header_attr = 'class="alterCell font-weight-bold"';
    $form->table_content_attr = 'class="alterCell2"';

    $form->addHidden('id', $pluginId);
    $form->addHidden('mod', $pluginMod);
    $form->addHidden('transaction_id', (string)$transactionId);

    if ($transactionId > 0 && !empty($record)) {
        $form->edit_mode = true;
        $form->record_id = $transactionId;
        $form->record_title = $record['description'] ?? '';
        $form->submit_button_attr = 'name="saveData" value="' . __('Update') . '" class="s-btn btn btn-primary"';
    } else {
        $form->submit_button_attr = 'name="saveData" value="' . __('Save') . '" class="s-btn btn btn-default"';
    }

    $typeOptions = [];
    foreach (treasuryTransactionTypes() as $value => $label) {
        $typeOptions[] = [$value, $label];
    }

    $form->addSelectList('transaction_type', __('Jenis Transaksi') . '*', $typeOptions, $record['transaction_type'] ?? 'pemasukan', 'class="form-control"');
    $form->addTextField('date', 'transaction_date', __('Tanggal Transaksi') . '*', $record['transaction_date'] ?? date('Y-m-d'), 'class="form-control" style="width:100%;" required');
    $timeValue = !empty($record['transaction_time']) ? substr($record['transaction_time'], 0, 5) : date('H:i');

    // simbio_form_table_AJAX tidak mengenali tipe elemen "time" melalui addTextField().
    // Gunakan addAnything() agar tetap memakai layout tabel bawaan SLiMS.
    $timeInput = '<input type="time" name="transaction_time" id="transaction_time" '
        . 'value="' . htmlspecialchars($timeValue, ENT_QUOTES, 'UTF-8') . '" '
        . 'class="form-control" style="width:220px;" step="60" required>';
    $form->addAnything(__('Waktu Transaksi') . '*', $timeInput);

    $amountRaw = isset($record['amount']) ? (float)$record['amount'] : 0;
    $amountValue = $amountRaw > 0 ? treasuryFormatAmount($amountRaw) : '';
    $amountWords = $amountRaw > 0 ? treasuryAmountInWords($amountRaw) : '-';
    $amountInput = '<div class="treasury-amount-wrapper" style="max-width:520px;">'
        . '<input type="text" name="amount" id="amount" '
        . 'value="' . htmlspecialchars($amountValue, ENT_QUOTES, 'UTF-8') . '" '
        . 'class="form-control" style="width:100%;font-weight:600;" '
        . 'inputmode="numeric" autocomplete="off" placeholder="Contoh: 100000" required>'
        . '<div id="amount_in_words" class="alert alert-info" '
        . 'style="margin-top:8px;margin-bottom:0;padding:8px 12px;">'
        . '<strong>' . __('Terbilang') . ':</strong> '
        . '<span id="amount_in_words_text">' . htmlspecialchars($amountWords, ENT_QUOTES, 'UTF-8') . '</span>'
        . '</div></div>';
    $form->addAnything(__('Nominal Transaksi') . '*', $amountInput);

    $form->addTextField('file', 'proof_file', __('Unggah Bukti Transaksi'), '', 'class="form-control" style="width:60%;" accept=".pdf,.jpg,.jpeg,.png"');

    if (!empty($record['proof_file'])) {
        $proofInfo = '<div class="alert alert-info"><strong>' . __('Bukti saat ini') . ':</strong> '
            . treasuryProofLink($record)
            . ' <span class="text-muted">' . htmlspecialchars($record['proof_original'] ?? '') . '</span></div>';
        $form->addAnything('', $proofInfo);
    }

    $form->addTextField('textarea', 'description', __('Deskripsi') . '*', $record['description'] ?? '', 'class="form-control" style="width:70%;height:130px;" required');
    $form->addTextField('textarea', 'notes', __('Catatan'), $record['notes'] ?? '', 'class="form-control" style="width:70%;height:100px;"');

    echo $form->printOut();
    ?>
    <script type="text/javascript">
    (function () {
        'use strict';

        function onlyDigits(value) {
            return String(value || '').replace(/\D/g, '');
        }

        function formatRupiah(value) {
            var digits = onlyDigits(value).replace(/^0+(?=\d)/, '');
            if (digits === '') {
                return '';
            }
            return 'Rp. ' + digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        }

        function titleCase(value) {
            return value.replace(/\b\w/g, function (letter) {
                return letter.toUpperCase();
            });
        }

        function numberToWords(number) {
            number = BigInt(number);
            var basic = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

            if (number < 12n) {
                return basic[Number(number)];
            }
            if (number < 20n) {
                return numberToWords(number - 10n) + ' belas';
            }
            if (number < 100n) {
                return numberToWords(number / 10n) + ' puluh' + (number % 10n !== 0n ? ' ' + numberToWords(number % 10n) : '');
            }
            if (number < 200n) {
                return 'seratus' + (number > 100n ? ' ' + numberToWords(number - 100n) : '');
            }
            if (number < 1000n) {
                return numberToWords(number / 100n) + ' ratus' + (number % 100n !== 0n ? ' ' + numberToWords(number % 100n) : '');
            }
            if (number < 2000n) {
                return 'seribu' + (number > 1000n ? ' ' + numberToWords(number - 1000n) : '');
            }

            var units = [
                [1000000000000000n, 'kuadriliun'],
                [1000000000000n, 'triliun'],
                [1000000000n, 'miliar'],
                [1000000n, 'juta'],
                [1000n, 'ribu']
            ];

            for (var i = 0; i < units.length; i++) {
                var unit = units[i][0];
                var label = units[i][1];
                if (number >= unit) {
                    var major = number / unit;
                    var remainder = number % unit;
                    return numberToWords(major) + ' ' + label + (remainder !== 0n ? ' ' + numberToWords(remainder) : '');
                }
            }

            return '';
        }

        function updateAmountDisplay() {
            var input = document.getElementById('amount');
            var words = document.getElementById('amount_in_words_text');
            if (!input || !words) {
                return;
            }

            var digits = onlyDigits(input.value).replace(/^0+(?=\d)/, '');
            input.value = formatRupiah(digits);

            if (digits === '' || digits === '0') {
                words.textContent = '-';
                return;
            }

            try {
                words.textContent = titleCase(numberToWords(digits)) + ' Rupiah';
            } catch (error) {
                words.textContent = '-';
            }
        }

        function initializeTreasuryAmount() {
            var input = document.getElementById('amount');
            if (!input || input.getAttribute('data-treasury-ready') === '1') {
                return;
            }

            input.setAttribute('data-treasury-ready', '1');
            input.addEventListener('input', updateAmountDisplay);
            input.addEventListener('blur', updateAmountDisplay);
            updateAmountDisplay();
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initializeTreasuryAmount);
        } else {
            initializeTreasuryAmount();
        }

        // Form plugin SLiMS dapat dimuat melalui simbioAJAX.
        if (window.jQuery) {
            window.jQuery(initializeTreasuryAmount);
        }
    }());
    </script>
    <?php
    return;
}

/* ============================================================
 * TRANSACTION LIST
 * ============================================================ */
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

$criteria = [];
if (!empty($_GET['keywords'])) {
    $keywords = utility::filterData('keywords', 'get', true, true, true);
    $criteria[] = "(description LIKE '%{$keywords}%' OR notes LIKE '%{$keywords}%')";
}

$filterType = strtolower((string)($_GET['transaction_type'] ?? ''));
if (array_key_exists($filterType, treasuryTransactionTypes())) {
    $criteria[] = "transaction_type = '" . addslashes($filterType) . "'";
}

if ($criteria) {
    $datagrid->setSQLCriteria(implode(' AND ', $criteria));
}

$datagrid->table_attr = 'id="dataList" class="s-table table"';
$datagrid->table_header_attr = 'class="dataListHeader" style="font-weight:bold;"';
$datagrid->chbox_form_URL = $selfUrl;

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
    },
    __('Aksi') => function ($row) use ($selfUrl, $pluginId, $pluginMod, $canWrite) {
        if (!$canWrite) {
            return '-';
        }

        $transactionId = (int)$row['transaction_id'];
        $editUrl = $selfUrl . '&action=detail&transaction_id=' . $transactionId;

        return '<div class="btn-group btn-group-xs">'
            . '<a href="' . htmlspecialchars($editUrl, ENT_QUOTES, 'UTF-8') . '" class="btn btn-warning" title="' . __('Edit') . '">'
            . '<span class="glyphicon glyphicon-edit"></span></a>'
            . '<form action="' . htmlspecialchars($selfUrl, ENT_QUOTES, 'UTF-8') . '" method="post" style="display:inline;" '
            . 'onsubmit="return confirm(\'' . __('Are you sure want to delete this data?') . '\')">'
            . '<input type="hidden" name="id" value="' . htmlspecialchars($pluginId, ENT_QUOTES, 'UTF-8') . '">'
            . '<input type="hidden" name="mod" value="' . htmlspecialchars($pluginMod, ENT_QUOTES, 'UTF-8') . '">'
            . '<input type="hidden" name="itemAction" value="delete">'
            . '<input type="hidden" name="itemID[]" value="' . $transactionId . '">'
            . '<button type="submit" class="btn btn-danger" title="' . __('Delete') . '"><span class="glyphicon glyphicon-trash"></span></button>'
            . '</form></div>';
    }
];

echo $datagrid->createDataGrid($dbs, $tableSpec, 20, ($canRead && $canWrite));
