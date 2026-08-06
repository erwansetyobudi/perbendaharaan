<?php
/*
 * File: 1_CreateTreasuryTable.php
 * Created on Thu Aug 06 2026
 * Last Updated: Thu Aug 06 2026 8:36:08 AM
 * Author: Erwan Setyo Budi
 * Email: erwans818@gmail.com
 * License: The GNU General Public License, Version 3 (GPL-3.0) - Copyright (C) 2026 Erwan Setyo Budi. This program is free software.
 */

use SLiMS\Migration\Migration;
use SLiMS\DB;

class CreateTreasuryTable extends Migration
{
    public function up()
    {
        DB::getInstance()->query(<<<SQL
            CREATE TABLE IF NOT EXISTS `treasury_transactions` (
                `transaction_id` int NOT NULL AUTO_INCREMENT,
                `transaction_type` enum('pemasukan','pengeluaran','hutang','piutang') NOT NULL,
                `transaction_date` date NOT NULL,
                `transaction_time` time NOT NULL,
                `amount` decimal(18,2) NOT NULL DEFAULT 0.00,
                `proof_file` varchar(255) DEFAULT NULL,
                `proof_original` varchar(255) DEFAULT NULL,
                `proof_extension` varchar(10) DEFAULT NULL,
                `proof_mime` varchar(150) DEFAULT NULL,
                `proof_size` int NOT NULL DEFAULT 0,
                `description` text NOT NULL,
                `notes` text,
                `input_date` datetime NOT NULL,
                `last_update` datetime DEFAULT NULL,
                `uid` int DEFAULT NULL,
                PRIMARY KEY (`transaction_id`),
                KEY `transaction_type_idx` (`transaction_type`),
                KEY `transaction_date_idx` (`transaction_date`),
                KEY `transaction_datetime_idx` (`transaction_date`,`transaction_time`),
                KEY `uid_idx` (`uid`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);
    }

    public function down()
    {
        DB::getInstance()->query("DROP TABLE IF EXISTS `treasury_transactions`");
    }
}
