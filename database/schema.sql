/*M!999999\- enable the sandbox mode */ 

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `accounts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `account_type` enum('cash','bank','mpesa','other') NOT NULL DEFAULT 'cash',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `audit_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `action` varchar(70) NOT NULL,
  `entity_type` varchar(70) NOT NULL,
  `entity_id` bigint(20) unsigned DEFAULT NULL,
  `details` mediumtext DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `created_at` (`created_at`),
  KEY `entity_type` (`entity_type`,`entity_id`),
  CONSTRAINT `audit_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `auth_attempts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `attempt_key` char(64) NOT NULL,
  `attempted_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_attempts_key_time` (`attempt_key`,`attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `categories` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cypy_daily_expense_submissions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `expense_date` date NOT NULL,
  `site_id` bigint(20) unsigned DEFAULT NULL,
  `category_id` bigint(20) unsigned NOT NULL,
  `description` varchar(255) NOT NULL,
  `partner_id` bigint(20) unsigned DEFAULT NULL,
  `amount` decimal(14,2) NOT NULL,
  `vendor` varchar(190) DEFAULT NULL,
  `reference_no` varchar(130) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `submitted_by` bigint(20) unsigned NOT NULL,
  `submitted_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `reviewed_by` bigint(20) unsigned DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `review_reason` varchar(700) DEFAULT NULL,
  `expense_id` bigint(20) unsigned DEFAULT NULL,
  `approved_snapshot` longtext DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_daily_submissions_date` (`expense_date`,`status`),
  KEY `idx_daily_submissions_queue` (`status`,`submitted_at`),
  KEY `idx_daily_submissions_owner` (`submitted_by`,`expense_date`),
  KEY `idx_daily_submissions_expense` (`expense_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cypy_expense_funding_allocations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `expense_id` bigint(20) unsigned NOT NULL,
  `fund_source_id` bigint(20) unsigned NOT NULL,
  `funder_partner_id` bigint(20) unsigned NOT NULL,
  `amount` decimal(14,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cypy_alloc_expense_source` (`expense_id`,`fund_source_id`),
  KEY `idx_cypy_alloc_source` (`fund_source_id`),
  KEY `idx_cypy_alloc_funder` (`funder_partner_id`),
  CONSTRAINT `fk_cypy_alloc_expense` FOREIGN KEY (`expense_id`) REFERENCES `expenses` (`id`),
  CONSTRAINT `fk_cypy_alloc_funder` FOREIGN KEY (`funder_partner_id`) REFERENCES `partners` (`id`),
  CONSTRAINT `fk_cypy_alloc_source` FOREIGN KEY (`fund_source_id`) REFERENCES `cypy_fund_sources` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cypy_fund_commitments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `partner_id` bigint(20) unsigned NOT NULL,
  `site_id` bigint(20) unsigned DEFAULT NULL,
  `committed_on` date NOT NULL,
  `amount` decimal(14,2) NOT NULL,
  `notes` text DEFAULT NULL,
  `status` enum('active','void') NOT NULL DEFAULT 'active',
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_commitment_partner` (`partner_id`,`status`,`committed_on`),
  KEY `fk_cypy_commit_site` (`site_id`),
  KEY `fk_cypy_commit_user` (`created_by`),
  CONSTRAINT `fk_cypy_commit_partner` FOREIGN KEY (`partner_id`) REFERENCES `partners` (`id`),
  CONSTRAINT `fk_cypy_commit_site` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`),
  CONSTRAINT `fk_cypy_commit_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cypy_fund_sources` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `funded_on` date NOT NULL,
  `source_kind` enum('advance','available','direct_topup') NOT NULL,
  `funder_partner_id` bigint(20) unsigned NOT NULL,
  `custodian_partner_id` bigint(20) unsigned NOT NULL,
  `site_id` bigint(20) unsigned DEFAULT NULL,
  `commitment_id` bigint(20) unsigned DEFAULT NULL,
  `legacy_advance_id` bigint(20) unsigned DEFAULT NULL,
  `amount` decimal(14,2) NOT NULL,
  `reference_no` varchar(130) NOT NULL,
  `notes` text DEFAULT NULL,
  `status` enum('posted','void') NOT NULL DEFAULT 'posted',
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cypy_source_ref` (`reference_no`),
  UNIQUE KEY `uq_cypy_source_legacy` (`legacy_advance_id`),
  KEY `idx_cypy_source_fifo` (`custodian_partner_id`,`status`,`source_kind`,`funded_on`,`id`),
  KEY `idx_cypy_source_funder` (`funder_partner_id`,`status`),
  KEY `idx_cypy_source_commitment` (`commitment_id`),
  KEY `fk_cypy_source_site` (`site_id`),
  KEY `fk_cypy_source_user` (`created_by`),
  CONSTRAINT `fk_cypy_source_commit` FOREIGN KEY (`commitment_id`) REFERENCES `cypy_fund_commitments` (`id`),
  CONSTRAINT `fk_cypy_source_custodian` FOREIGN KEY (`custodian_partner_id`) REFERENCES `partners` (`id`),
  CONSTRAINT `fk_cypy_source_funder` FOREIGN KEY (`funder_partner_id`) REFERENCES `partners` (`id`),
  CONSTRAINT `fk_cypy_source_legacy` FOREIGN KEY (`legacy_advance_id`) REFERENCES `partner_advances` (`id`),
  CONSTRAINT `fk_cypy_source_site` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`),
  CONSTRAINT `fk_cypy_source_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cypy_pool_injections` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `partner_id` bigint(20) unsigned NOT NULL,
  `injected_on` date NOT NULL,
  `amount` decimal(16,2) NOT NULL,
  `reference_no` varchar(130) NOT NULL,
  `method` varchar(60) DEFAULT NULL,
  `source_type` enum('deposit','direct_expense','historical','opening') NOT NULL DEFAULT 'deposit',
  `linked_expense_id` bigint(20) unsigned DEFAULT NULL,
  `notes` varchar(2000) DEFAULT NULL,
  `status` enum('pending','posted','void') NOT NULL DEFAULT 'posted',
  `void_reason` varchar(255) DEFAULT NULL,
  `created_by` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `verified_by` bigint(20) unsigned DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `voided_by` bigint(20) unsigned DEFAULT NULL,
  `voided_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pool_reference` (`reference_no`),
  KEY `idx_partner_date` (`partner_id`,`injected_on`,`status`),
  KEY `idx_pool_date` (`injected_on`,`status`),
  KEY `idx_inj_expense` (`linked_expense_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cypy_pool_partner_openings` (
  `partner_id` bigint(20) unsigned NOT NULL,
  `historical_injections` decimal(16,2) NOT NULL DEFAULT 0.00,
  `notes` varchar(1000) DEFAULT NULL,
  `updated_by` bigint(20) unsigned DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`partner_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cypy_pool_settings` (
  `id` tinyint(3) unsigned NOT NULL,
  `activated` tinyint(1) NOT NULL DEFAULT 0,
  `cutover_date` date DEFAULT NULL,
  `opening_balance` decimal(16,2) NOT NULL DEFAULT 0.00,
  `account_id` bigint(20) unsigned DEFAULT NULL,
  `activated_by` bigint(20) unsigned DEFAULT NULL,
  `activated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cypy_settings` (
  `k` varchar(60) NOT NULL,
  `v` text DEFAULT NULL,
  `updated_by` bigint(20) unsigned DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`k`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cypy_store_dispatches` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `requisition_id` bigint(20) unsigned NOT NULL,
  `dispatched_by` bigint(20) unsigned NOT NULL,
  `dispatched_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `delivery_notes` varchar(1500) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_req_dispatch` (`requisition_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cypy_store_receipt_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `receipt_id` bigint(20) unsigned NOT NULL,
  `requisition_item_id` bigint(20) unsigned NOT NULL,
  `received_quantity` decimal(13,3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_item` (`requisition_item_id`),
  KEY `idx_receipt` (`receipt_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cypy_store_receipts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `dispatch_id` bigint(20) unsigned NOT NULL,
  `received_by` bigint(20) unsigned NOT NULL,
  `received_on` date NOT NULL,
  `delivery_reference` varchar(130) DEFAULT NULL,
  `remarks` varchar(2000) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_dispatch` (`dispatch_id`),
  KEY `idx_received` (`received_on`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `daily_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `work_date` date NOT NULL,
  `site_id` bigint(20) unsigned DEFAULT NULL,
  `supervisor` varchar(120) DEFAULT NULL,
  `workers_count` int(10) unsigned DEFAULT NULL,
  `work_done` mediumtext NOT NULL,
  `issues` mediumtext DEFAULT NULL,
  `next_steps` mediumtext DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `site_id` (`site_id`),
  KEY `created_by` (`created_by`),
  KEY `work_date` (`work_date`),
  CONSTRAINT `daily_logs_ibfk_1` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`),
  CONSTRAINT `daily_logs_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `expenses` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `spent_on` date DEFAULT NULL,
  `description` varchar(255) NOT NULL,
  `category_id` bigint(20) unsigned NOT NULL,
  `account_id` bigint(20) unsigned NOT NULL,
  `site_id` bigint(20) unsigned DEFAULT NULL,
  `partner_id` bigint(20) unsigned DEFAULT NULL,
  `paid_by_partner_id` bigint(20) unsigned DEFAULT NULL,
  `funding_advance_id` bigint(20) unsigned DEFAULT NULL,
  `vendor` varchar(190) DEFAULT NULL,
  `quantity` decimal(13,3) DEFAULT NULL,
  `unit` varchar(40) DEFAULT NULL,
  `unit_price` decimal(14,2) DEFAULT NULL,
  `amount` decimal(14,2) NOT NULL,
  `reference_no` varchar(130) DEFAULT NULL,
  `receipt_path` varchar(180) DEFAULT NULL,
  `receipt_mime` varchar(70) DEFAULT NULL,
  `notes` mediumtext DEFAULT NULL,
  `legacy_ref` varchar(90) DEFAULT NULL,
  `status` enum('posted','void') NOT NULL DEFAULT 'posted',
  `void_reason` varchar(255) DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  `entry_source` enum('legacy','manual','requisition','direct_spend') NOT NULL DEFAULT 'legacy',
  `requisition_id` bigint(20) unsigned DEFAULT NULL,
  `voided_by` bigint(20) unsigned DEFAULT NULL,
  `voided_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `legacy_ref` (`legacy_ref`),
  KEY `fk_exp_account` (`account_id`),
  KEY `fk_exp_user` (`created_by`),
  KEY `idx_exp_date` (`spent_on`),
  KEY `idx_exp_cat` (`category_id`,`spent_on`),
  KEY `idx_exp_site` (`site_id`,`spent_on`),
  KEY `idx_exp_partner` (`partner_id`,`status`),
  KEY `idx_exp_paid_by_partner` (`paid_by_partner_id`,`status`),
  KEY `idx_exp_funding_advance` (`funding_advance_id`,`status`),
  KEY `idx_exp_requisition` (`requisition_id`),
  CONSTRAINT `fk_exp_account` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`),
  CONSTRAINT `fk_exp_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`),
  CONSTRAINT `fk_exp_partner` FOREIGN KEY (`partner_id`) REFERENCES `partners` (`id`),
  CONSTRAINT `fk_exp_site` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`),
  CONSTRAINT `fk_exp_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `foreman_daily_material_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `report_id` bigint(20) unsigned NOT NULL,
  `line_no` smallint(5) unsigned NOT NULL,
  `material_name` varchar(160) NOT NULL,
  `used_qty` decimal(14,3) NOT NULL,
  `unit` varchar(24) NOT NULL,
  `notes` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_foreman_material_line` (`report_id`,`line_no`),
  CONSTRAINT `fk_foreman_material_report` FOREIGN KEY (`report_id`) REFERENCES `foreman_daily_reports` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `foreman_daily_reports` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `report_date` date NOT NULL,
  `site_id` bigint(20) unsigned NOT NULL,
  `created_by` bigint(20) unsigned NOT NULL,
  `shift_label` varchar(40) DEFAULT NULL,
  `weather` varchar(90) DEFAULT NULL,
  `work_location` varchar(220) DEFAULT NULL,
  `supervisor_name` varchar(120) DEFAULT NULL,
  `skilled_workers` smallint(5) unsigned NOT NULL DEFAULT 0,
  `general_workers` smallint(5) unsigned NOT NULL DEFAULT 0,
  `plant_equipment` text DEFAULT NULL,
  `work_summary` text DEFAULT NULL,
  `delays_issues` text DEFAULT NULL,
  `safety_quality` text DEFAULT NULL,
  `instructions_next_day` text DEFAULT NULL,
  `status` enum('draft','submitted') NOT NULL DEFAULT 'draft',
  `submitted_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_foreman_site_date` (`site_id`,`report_date`,`created_by`),
  KEY `ix_foreman_date_site` (`report_date`,`site_id`,`status`),
  KEY `ix_foreman_author` (`created_by`,`report_date`),
  CONSTRAINT `fk_foreman_daily_site` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`),
  CONSTRAINT `fk_foreman_daily_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `foreman_daily_work_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `report_id` bigint(20) unsigned NOT NULL,
  `line_no` smallint(5) unsigned NOT NULL,
  `work_type` varchar(90) NOT NULL,
  `description` varchar(240) DEFAULT NULL,
  `location_ref` varchar(160) DEFAULT NULL,
  `achieved_qty` decimal(14,3) NOT NULL,
  `unit` varchar(16) NOT NULL,
  `notes` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_foreman_work_line` (`report_id`,`line_no`),
  KEY `ix_foreman_work_type` (`work_type`),
  CONSTRAINT `fk_foreman_work_report` FOREIGN KEY (`report_id`) REFERENCES `foreman_daily_reports` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `funding` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `received_on` date DEFAULT NULL,
  `source_name` varchar(255) NOT NULL,
  `partner_id` bigint(20) unsigned DEFAULT NULL,
  `account_id` bigint(20) unsigned NOT NULL,
  `site_id` bigint(20) unsigned DEFAULT NULL,
  `amount` decimal(14,2) NOT NULL,
  `reference_no` varchar(130) DEFAULT NULL,
  `notes` mediumtext DEFAULT NULL,
  `legacy_ref` varchar(90) DEFAULT NULL,
  `linked_expense_id` bigint(20) unsigned DEFAULT NULL,
  `status` enum('posted','void') NOT NULL DEFAULT 'posted',
  `void_reason` varchar(255) DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `legacy_ref` (`legacy_ref`),
  UNIQUE KEY `uq_funding_expense_mirror` (`linked_expense_id`),
  KEY `fk_funding_account` (`account_id`),
  KEY `fk_funding_site` (`site_id`),
  KEY `fk_funding_user` (`created_by`),
  KEY `idx_funding_date` (`received_on`),
  KEY `idx_funding_partner` (`partner_id`,`status`),
  CONSTRAINT `fk_funding_account` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`),
  CONSTRAINT `fk_funding_partner` FOREIGN KEY (`partner_id`) REFERENCES `partners` (`id`),
  CONSTRAINT `fk_funding_site` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`),
  CONSTRAINT `fk_funding_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `partner_advances` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `advance_date` date NOT NULL,
  `source_partner_id` bigint(20) unsigned NOT NULL,
  `custodian_partner_id` bigint(20) unsigned NOT NULL,
  `site_id` bigint(20) unsigned DEFAULT NULL,
  `beneficiary` varchar(190) NOT NULL,
  `amount` decimal(14,2) NOT NULL,
  `reference_no` varchar(130) NOT NULL,
  `notes` text DEFAULT NULL,
  `status` enum('posted','void') NOT NULL DEFAULT 'posted',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cypy_advance_ref` (`reference_no`),
  KEY `idx_cypy_advance_source` (`source_partner_id`),
  KEY `idx_cypy_advance_custodian` (`custodian_partner_id`),
  KEY `fk_cypy_adv_site` (`site_id`),
  CONSTRAINT `fk_cypy_adv_custodian` FOREIGN KEY (`custodian_partner_id`) REFERENCES `partners` (`id`),
  CONSTRAINT `fk_cypy_adv_site` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`),
  CONSTRAINT `fk_cypy_adv_source` FOREIGN KEY (`source_partner_id`) REFERENCES `partners` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `partners` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `contact` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payroll` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `work_date` date NOT NULL,
  `worker_id` bigint(20) unsigned NOT NULL,
  `site_id` bigint(20) unsigned DEFAULT NULL,
  `days` decimal(6,2) NOT NULL DEFAULT 1.00,
  `daily_rate` decimal(12,2) NOT NULL,
  `gross_amount` decimal(14,2) NOT NULL,
  `notes` mediumtext DEFAULT NULL,
  `linked_expense_id` bigint(20) unsigned DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `worker_id` (`worker_id`),
  KEY `site_id` (`site_id`),
  KEY `linked_expense_id` (`linked_expense_id`),
  KEY `created_by` (`created_by`),
  KEY `work_date` (`work_date`),
  CONSTRAINT `payroll_ibfk_1` FOREIGN KEY (`worker_id`) REFERENCES `workers` (`id`),
  CONSTRAINT `payroll_ibfk_2` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`),
  CONSTRAINT `payroll_ibfk_3` FOREIGN KEY (`linked_expense_id`) REFERENCES `expenses` (`id`),
  CONSTRAINT `payroll_ibfk_4` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `requisition_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `requisition_id` bigint(20) unsigned NOT NULL,
  `description` varchar(255) NOT NULL,
  `quantity` decimal(13,3) NOT NULL DEFAULT 1.000,
  `unit` varchar(40) DEFAULT NULL,
  `estimated_unit_price` decimal(14,2) DEFAULT NULL,
  `approved_quantity` decimal(13,3) DEFAULT NULL,
  `approved_unit_price` decimal(14,2) DEFAULT NULL,
  `category_id` bigint(20) unsigned DEFAULT NULL,
  `linked_expense_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_req_item_expense` (`linked_expense_id`),
  KEY `idx_req_items_req` (`requisition_id`),
  KEY `fk_cypy_req_item_category` (`category_id`),
  CONSTRAINT `fk_cypy_req_item_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`),
  CONSTRAINT `fk_cypy_req_item_exp` FOREIGN KEY (`linked_expense_id`) REFERENCES `expenses` (`id`),
  CONSTRAINT `fk_cypy_req_item_req` FOREIGN KEY (`requisition_id`) REFERENCES `requisitions` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `requisition_payment_allocations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `payment_id` bigint(20) unsigned NOT NULL,
  `requisition_item_id` bigint(20) unsigned NOT NULL,
  `expense_id` bigint(20) unsigned NOT NULL,
  `allocated_amount` decimal(14,2) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rpa_expense` (`expense_id`),
  UNIQUE KEY `uq_rpa_payment_item` (`payment_id`,`requisition_item_id`),
  KEY `idx_rpa_item` (`requisition_item_id`),
  CONSTRAINT `fk_rpa_expense` FOREIGN KEY (`expense_id`) REFERENCES `expenses` (`id`),
  CONSTRAINT `fk_rpa_item` FOREIGN KEY (`requisition_item_id`) REFERENCES `requisition_items` (`id`),
  CONSTRAINT `fk_rpa_payment` FOREIGN KEY (`payment_id`) REFERENCES `requisition_payments` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `requisition_payments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `requisition_id` bigint(20) unsigned NOT NULL,
  `paid_on` date NOT NULL,
  `amount` decimal(14,2) NOT NULL,
  `executed_by_partner_id` bigint(20) unsigned NOT NULL,
  `funding_partner_id` bigint(20) unsigned NOT NULL,
  `funding_advance_id` bigint(20) unsigned DEFAULT NULL,
  `payment_reference` varchar(130) DEFAULT NULL,
  `submission_token` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `notes` text DEFAULT NULL,
  `receipt_path` varchar(180) DEFAULT NULL,
  `receipt_mime` varchar(70) DEFAULT NULL,
  `paid_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `status` enum('posted','void') NOT NULL DEFAULT 'posted',
  `void_reason` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rp_submission_token` (`submission_token`),
  UNIQUE KEY `uq_rp_reference` (`payment_reference`),
  KEY `idx_rp_req_status` (`requisition_id`,`status`),
  KEY `idx_rp_paid_on` (`paid_on`),
  KEY `fk_rp_exec` (`executed_by_partner_id`),
  KEY `fk_rp_funder` (`funding_partner_id`),
  KEY `fk_rp_advance` (`funding_advance_id`),
  KEY `fk_rp_user` (`paid_by_user_id`),
  CONSTRAINT `fk_rp_advance` FOREIGN KEY (`funding_advance_id`) REFERENCES `partner_advances` (`id`),
  CONSTRAINT `fk_rp_exec` FOREIGN KEY (`executed_by_partner_id`) REFERENCES `partners` (`id`),
  CONSTRAINT `fk_rp_funder` FOREIGN KEY (`funding_partner_id`) REFERENCES `partners` (`id`),
  CONSTRAINT `fk_rp_req` FOREIGN KEY (`requisition_id`) REFERENCES `requisitions` (`id`),
  CONSTRAINT `fk_rp_user` FOREIGN KEY (`paid_by_user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `requisitions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `request_date` date NOT NULL,
  `site_id` bigint(20) unsigned DEFAULT NULL,
  `item` varchar(255) NOT NULL,
  `quantity` decimal(13,3) DEFAULT NULL,
  `unit` varchar(40) DEFAULT NULL,
  `estimated_amount` decimal(14,2) DEFAULT NULL,
  `approved_amount` decimal(14,2) DEFAULT NULL,
  `approved_vendor` varchar(190) DEFAULT NULL,
  `decision_notes` mediumtext DEFAULT NULL,
  `reason` mediumtext DEFAULT NULL,
  `status` enum('pending','approved','partially_paid','rejected','purchased') NOT NULL DEFAULT 'pending',
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `decided_by` bigint(20) unsigned DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `paid_on` date DEFAULT NULL,
  `paid_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `paid_by_partner_id` bigint(20) unsigned DEFAULT NULL,
  `payment_reference` varchar(130) DEFAULT NULL,
  `payment_notes` mediumtext DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `decision_reason` varchar(1000) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_req_payment_reference` (`payment_reference`),
  KEY `site_id` (`site_id`),
  KEY `created_by` (`created_by`),
  KEY `decided_by` (`decided_by`),
  KEY `request_date` (`request_date`,`status`),
  KEY `idx_req_status_date` (`status`,`request_date`),
  KEY `idx_req_paid_on` (`paid_on`),
  CONSTRAINT `requisitions_ibfk_1` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`),
  CONSTRAINT `requisitions_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  CONSTRAINT `requisitions_ibfk_3` FOREIGN KEY (`decided_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `sites` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(140) NOT NULL,
  `location` varchar(180) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(190) NOT NULL,
  `unit` varchar(35) NOT NULL DEFAULT 'pcs',
  `min_quantity` decimal(14,3) NOT NULL DEFAULT 0.000,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_movements` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `item_id` bigint(20) unsigned NOT NULL,
  `movement_date` date NOT NULL,
  `movement_type` enum('in','out') NOT NULL,
  `quantity` decimal(14,3) NOT NULL,
  `site_id` bigint(20) unsigned DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `site_id` (`site_id`),
  KEY `created_by` (`created_by`),
  KEY `item_id` (`item_id`,`movement_date`),
  CONSTRAINT `stock_movements_ibfk_1` FOREIGN KEY (`item_id`) REFERENCES `stock_items` (`id`),
  CONSTRAINT `stock_movements_ibfk_2` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`),
  CONSTRAINT `stock_movements_ibfk_3` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `trips` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `trip_date` date NOT NULL,
  `site_id` bigint(20) unsigned DEFAULT NULL,
  `truck` varchar(120) NOT NULL,
  `driver` varchar(120) DEFAULT NULL,
  `source_location` varchar(150) DEFAULT NULL,
  `destination` varchar(150) DEFAULT NULL,
  `trips_count` int(10) unsigned NOT NULL DEFAULT 1,
  `material` varchar(150) DEFAULT NULL,
  `notes` mediumtext DEFAULT NULL,
  `evidence_source` enum('manual','dumping_fee') NOT NULL DEFAULT 'manual',
  `verification_status` enum('logged','verified','payment_derived','reconciled','disputed') NOT NULL DEFAULT 'logged',
  `source_expense_id` bigint(20) unsigned DEFAULT NULL,
  `origin_reference` varchar(130) DEFAULT NULL,
  `linked_dumping_fee` decimal(14,2) DEFAULT NULL,
  `review_notes` mediumtext DEFAULT NULL,
  `reviewed_by` bigint(20) unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `evidence_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cypy_trips_origin_reference` (`origin_reference`),
  UNIQUE KEY `uq_cypy_trips_source_expense` (`source_expense_id`),
  KEY `site_id` (`site_id`),
  KEY `created_by` (`created_by`),
  KEY `trip_date` (`trip_date`),
  KEY `idx_cypy_trips_evidence_date` (`evidence_source`,`verification_status`,`trip_date`),
  CONSTRAINT `trips_ibfk_1` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`),
  CONSTRAINT `trips_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `display_name` varchar(120) NOT NULL,
  `email` varchar(190) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('admin','staff','viewer','partner','site_agent','storeman') NOT NULL DEFAULT 'staff',
  `partner_id` bigint(20) unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `last_login_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `workers` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `full_name` varchar(180) NOT NULL,
  `phone` varchar(32) DEFAULT NULL,
  `work_type` varchar(120) DEFAULT NULL,
  `site_id` bigint(20) unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `site_id` (`site_id`),
  CONSTRAINT `workers_ibfk_1` FOREIGN KEY (`site_id`) REFERENCES `sites` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;


-- Starter data for a brand-new install. Existing databases do not need this file:
-- sign in as administrator and the workspace upgrades itself.
INSERT INTO accounts (id, name, account_type, is_active) VALUES (1, 'Pooled project account', 'other', 1);
INSERT INTO partners (name) VALUES ('Banice'), ('Jacob');
INSERT INTO sites (name, location, is_active) VALUES ('Project-wide / Unallocated', NULL, 1), ('Embakasi Village', 'Nairobi', 1), ('Umoja', 'Nairobi', 1);
INSERT INTO categories (name) VALUES ('Materials & Tools'), ('Fuel'), ('Plant & Machinery'), ('Transport & Lorries'), ('Dumping Fees'),
  ('Wages & Payroll'), ('Security & Facilitation'), ('Meals & Water'), ('Administration'), ('General Expenses');
INSERT INTO cypy_settings (k, v) VALUES ('pool_lock', '0'), ('block_overdraft', '1'), ('schema_version', '3.0.0'), ('history_imported', '1'), ('history_cutover', CURRENT_DATE);
