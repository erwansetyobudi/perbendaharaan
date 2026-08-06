<?php
/*
 * File: helper.php
 * Created on Thu Aug 06 2026
 * Last Updated: Thu Aug 06 2026 8:35:58 AM
 * Author: Erwan Setyo Budi
 * Email: erwans818@gmail.com
 * License: The GNU General Public License, Version 3 (GPL-3.0) - Copyright (C) 2026 Erwan Setyo Budi. This program is free software.
 */


/**
 * Helper functions for Perbendaharaan Perpustakaan plugin.
 */

if (!function_exists('treasuryUploadDirectory')) {
    function treasuryUploadDirectory(): string
    {
        return SB . 'files/perbendaharaan/';
    }
}

if (!function_exists('treasuryUploadBaseUrl')) {
    function treasuryUploadBaseUrl(): string
    {
        return SWB . 'files/perbendaharaan/';
    }
}

if (!function_exists('treasuryTransactionTypes')) {
    function treasuryTransactionTypes(): array
    {
        return [
            'pemasukan' => __('Pemasukan'),
            'pengeluaran' => __('Pengeluaran'),
            'hutang' => __('Hutang'),
            'piutang' => __('Piutang')
        ];
    }
}

if (!function_exists('treasuryTypeLabel')) {
    function treasuryTypeLabel(string $type): string
    {
        $types = treasuryTransactionTypes();
        return $types[$type] ?? ucfirst($type);
    }
}

if (!function_exists('treasuryTypeBadge')) {
    function treasuryTypeBadge(string $type): string
    {
        $styles = [
            'pemasukan' => 'background:#198754;color:#fff;',
            'pengeluaran' => 'background:#dc3545;color:#fff;',
            'hutang' => 'background:#fd7e14;color:#fff;',
            'piutang' => 'background:#0d6efd;color:#fff;'
        ];

        $style = $styles[$type] ?? 'background:#6c757d;color:#fff;';
        return '<span class="badge" style="' . $style . 'padding:4px 9px;border-radius:12px;">'
            . htmlspecialchars(treasuryTypeLabel($type), ENT_QUOTES, 'UTF-8')
            . '</span>';
    }
}

if (!function_exists('treasuryFormatAmount')) {
    function treasuryFormatAmount($amount): string
    {
        return 'Rp. ' . number_format((float)$amount, 0, ',', '.');
    }
}

if (!function_exists('treasuryNormalizeAmount')) {
    function treasuryNormalizeAmount(string $value): float
    {
        $value = trim($value);
        $value = str_replace(['Rp', 'rp', ' ', '.'], '', $value);
        $value = str_replace(',', '.', $value);
        return is_numeric($value) ? (float)$value : 0.0;
    }
}


if (!function_exists('treasuryNumberToWords')) {
    /**
     * Convert a whole number into Indonesian words.
     * The transaction form currently records whole rupiah values.
     */
    function treasuryNumberToWords($number): string
    {
        $number = (int)round((float)$number);

        if ($number < 0) {
            return 'minus ' . treasuryNumberToWords(abs($number));
        }

        $words = [
            '', 'satu', 'dua', 'tiga', 'empat', 'lima',
            'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'
        ];

        if ($number < 12) {
            return $words[$number];
        }
        if ($number < 20) {
            return treasuryNumberToWords($number - 10) . ' belas';
        }
        if ($number < 100) {
            return treasuryNumberToWords(intdiv($number, 10)) . ' puluh'
                . ($number % 10 !== 0 ? ' ' . treasuryNumberToWords($number % 10) : '');
        }
        if ($number < 200) {
            return 'seratus' . ($number > 100 ? ' ' . treasuryNumberToWords($number - 100) : '');
        }
        if ($number < 1000) {
            return treasuryNumberToWords(intdiv($number, 100)) . ' ratus'
                . ($number % 100 !== 0 ? ' ' . treasuryNumberToWords($number % 100) : '');
        }
        if ($number < 2000) {
            return 'seribu' . ($number > 1000 ? ' ' . treasuryNumberToWords($number - 1000) : '');
        }

        $units = [
            1000000000000000 => 'kuadriliun',
            1000000000000 => 'triliun',
            1000000000 => 'miliar',
            1000000 => 'juta',
            1000 => 'ribu'
        ];

        foreach ($units as $value => $label) {
            if ($number >= $value) {
                $major = intdiv($number, $value);
                $remainder = $number % $value;
                return treasuryNumberToWords($major) . ' ' . $label
                    . ($remainder !== 0 ? ' ' . treasuryNumberToWords($remainder) : '');
            }
        }

        return '';
    }
}

if (!function_exists('treasuryAmountInWords')) {
    function treasuryAmountInWords($amount): string
    {
        $amount = (int)round((float)$amount);
        if ($amount <= 0) {
            return '';
        }

        return ucwords(trim(treasuryNumberToWords($amount))) . ' Rupiah';
    }
}

if (!function_exists('treasuryValidateUpload')) {
    function treasuryValidateUpload(array $file): array
    {
        if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return [false, __('No file was uploaded.')];
        }

        if ($file['error'] !== UPLOAD_ERR_OK) {
            return [false, __('The transaction proof upload failed.')];
        }

        $maxSize = 10 * 1024 * 1024;
        if ((int)$file['size'] <= 0 || (int)$file['size'] > $maxSize) {
            return [false, __('Maximum transaction proof size is 10 MB.')];
        }

        $originalName = basename((string)$file['name']);
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $allowedExtensions = ['pdf', 'jpg', 'jpeg', 'png'];

        if (!in_array($extension, $allowedExtensions, true)) {
            return [false, __('Only PDF, JPG, JPEG, and PNG files are allowed.')];
        }

        $mime = '';
        if (class_exists('finfo')) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = (string)$finfo->file($file['tmp_name']);
        } elseif (function_exists('mime_content_type')) {
            $mime = (string)mime_content_type($file['tmp_name']);
        }

        $allowedMimes = [
            'pdf' => ['application/pdf', 'application/x-pdf'],
            'jpg' => ['image/jpeg', 'image/pjpeg'],
            'jpeg' => ['image/jpeg', 'image/pjpeg'],
            'png' => ['image/png', 'image/x-png']
        ];

        if ($mime !== '' && !in_array($mime, $allowedMimes[$extension], true)) {
            return [false, __('The uploaded file content does not match its extension.')];
        }

        return [true, [
            'original_name' => $originalName,
            'extension' => $extension,
            'mime' => $mime,
            'size' => (int)$file['size']
        ]];
    }
}

if (!function_exists('treasuryGenerateStoredFileName')) {
    function treasuryGenerateStoredFileName(string $extension): string
    {
        try {
            $random = bin2hex(random_bytes(8));
        } catch (Throwable $e) {
            $random = md5(uniqid((string)mt_rand(), true));
        }

        return 'bukti_' . date('Ymd_His') . '_' . $random . '.' . $extension;
    }
}

if (!function_exists('treasuryProofLink')) {
    function treasuryProofLink(array $row): string
    {
        if (empty($row['proof_file'])) {
            return '<span class="text-muted">-</span>';
        }

        $fileName = basename((string)$row['proof_file']);
        $label = !empty($row['proof_original']) ? $row['proof_original'] : $fileName;
        $url = treasuryUploadBaseUrl() . rawurlencode($fileName);

        return '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" '
            . 'target="_blank" rel="noopener" class="btn btn-xs btn-success" '
            . 'title="' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '">'
            . '<span class="glyphicon glyphicon-paperclip"></span> ' . __('Bukti') . '</a>';
    }
}
