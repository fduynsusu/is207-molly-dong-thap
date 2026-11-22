<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

/** Immutable baseline from TD's reviewed MySQL SQL, supplied 2026-11-22. */
final class CreateReviewedTdSchema extends Migration
{
    public function up()
    {
        if ($this->db->DBDriver !== 'MySQLi' || $this->db->DBPrefix !== '') {
            throw new RuntimeException('TD baseline requires MySQLi with an empty DBPrefix.');
        }

        // MySQL DDL auto-commits: reject existing business tables before any DDL.
        foreach (self::TABLES as $table) {
            if ($this->db->tableExists($table)) {
                throw new RuntimeException('Baseline requires a clean database; table exists: ' . $table);
            }
        }

        foreach (self::STATEMENTS as $sql) {
            if ($this->db->query($sql) === false) {
                throw new RuntimeException('TD baseline DDL failed: ' . $this->db->error()['message']);
            }
        }
    }

    public function down()
    {
        // Child tables first; keep foreign-key enforcement enabled.
        foreach (self::TABLES as $table) {
            $this->forge->dropTable($table, true);
        }
    }

    private const TABLES = [
        'stock_movements', 'refunds', 'cancellations', 'payments',
        'order_allocations', 'allocation_changes', 'order_items', 'orders',
        'b2b_prices', 'b2b_profiles', 'farm_stocks', 'skus', 'product_images',
        'products', 'categories', 'users', 'farms',
    ];

    // Embedded deliberately: future edits to database/schema.sql cannot alter this migration.
    private const STATEMENTS = [
        <<<'SQL'
CREATE TABLE `farms` (
  `id` BIGINT PRIMARY KEY AUTO_INCREMENT,
  `name` VARCHAR(150) NOT NULL,
  `address` VARCHAR(500) NOT NULL,
  `latitude` DECIMAL(10,7) NOT NULL,
  `longitude` DECIMAL(10,7) NOT NULL,
  `is_active` BOOLEAN NOT NULL DEFAULT 1
);
SQL,
        <<<'SQL'
CREATE TABLE `users` (
  `id` BIGINT PRIMARY KEY AUTO_INCREMENT,
  `full_name` VARCHAR(150) NOT NULL,
  `email` VARCHAR(254) UNIQUE NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` VARCHAR(20) NOT NULL,
  `farm_id` BIGINT,
  `phone` VARCHAR(20),
  `is_active` BOOLEAN NOT NULL DEFAULT 1
);
SQL,
        <<<'SQL'
CREATE TABLE `categories` (
  `id` BIGINT PRIMARY KEY AUTO_INCREMENT,
  `name` VARCHAR(100) UNIQUE NOT NULL
);
SQL,
        <<<'SQL'
CREATE TABLE `products` (
  `id` BIGINT PRIMARY KEY AUTO_INCREMENT,
  `category_id` BIGINT NOT NULL,
  `name` VARCHAR(180) NOT NULL,
  `description` TEXT,
  `is_active` BOOLEAN NOT NULL DEFAULT 1
);
SQL,
        <<<'SQL'
CREATE TABLE `product_images` (
  `id` BIGINT PRIMARY KEY AUTO_INCREMENT,
  `product_id` BIGINT NOT NULL,
  `image_url` VARCHAR(500) NOT NULL,
  `sort_order` INT NOT NULL DEFAULT 0
);
SQL,
        <<<'SQL'
CREATE TABLE `skus` (
  `id` BIGINT PRIMARY KEY AUTO_INCREMENT,
  `product_id` BIGINT NOT NULL,
  `sku_code` VARCHAR(60) UNIQUE NOT NULL,
  `sale_unit` VARCHAR(10) NOT NULL,
  `grade` VARCHAR(80),
  `unit_price` DECIMAL(15,2) NOT NULL,
  `is_active` BOOLEAN NOT NULL DEFAULT 1
);
SQL,
        <<<'SQL'
CREATE TABLE `farm_stocks` (
  `farm_id` BIGINT NOT NULL,
  `sku_id` BIGINT NOT NULL,
  `stock_quantity` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`farm_id`, `sku_id`)
);
SQL,
        <<<'SQL'
CREATE TABLE `b2b_profiles` (
  `id` BIGINT PRIMARY KEY AUTO_INCREMENT,
  `user_id` BIGINT COMMENT 'NULL neu Guest, lien ket users.id neu Customer',
  `business_name` VARCHAR(180) NOT NULL,
  `tax_code` VARCHAR(40) NOT NULL,
  `business_type` VARCHAR(80) NOT NULL,
  `business_address` VARCHAR(500) NOT NULL,
  `contact_name` VARCHAR(150) NOT NULL,
  `email` VARCHAR(254) NOT NULL,
  `phone` VARCHAR(20) NOT NULL,
  `document_url` VARCHAR(500) NOT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'PENDING' COMMENT 'PENDING: Cho xac minh; NEED_MORE_INFO: Can bo sung; APPROVED: Da duyet; REJECTED: Tu choi',
  `reviewed_by` BIGINT,
  `reviewed_at` DATETIME,
  `review_note` VARCHAR(500)
);
SQL,
        <<<'SQL'
CREATE TABLE `b2b_prices` (
  `sku_id` BIGINT PRIMARY KEY,
  `unit_price` DECIMAL(15,2) NOT NULL
);
SQL,
        <<<'SQL'
CREATE TABLE `orders` (
  `id` BIGINT PRIMARY KEY AUTO_INCREMENT,
  `order_code` VARCHAR(32) UNIQUE NOT NULL,
  `customer_id` BIGINT,
  `b2b_profile_id` BIGINT,
  `order_type` VARCHAR(3) NOT NULL,
  `buyer_email` VARCHAR(254) NOT NULL,
  `recipient_name` VARCHAR(150) NOT NULL,
  `recipient_phone` VARCHAR(20) NOT NULL,
  `shipping_address` VARCHAR(500) NOT NULL,
  `selected_payment_method` VARCHAR(15) NOT NULL,
  `shipping_latitude` DECIMAL(10,7),
  `shipping_longitude` DECIMAL(10,7),
  `subtotal` DECIMAL(15,2) NOT NULL,
  `discount_rate` DECIMAL(5,4) NOT NULL DEFAULT 0,
  `discount_amount` DECIMAL(15,2) NOT NULL DEFAULT 0,
  `goods_total` DECIMAL(15,2) NOT NULL,
  `shipping_fee` DECIMAL(15,2) NOT NULL DEFAULT 0,
  `shipping_fee_status` VARCHAR(16) NOT NULL DEFAULT 'ESTIMATED' COMMENT 'ESTIMATED: Phi giao du kien; CONFIRMED: Phi giao da chot',
  `deposit_amount` DECIMAL(15,2) NOT NULL,
  `deposit_deadline` DATETIME NOT NULL,
  `access_token_hash` CHAR(64) NOT NULL,
  `access_token_expires_at` DATETIME NOT NULL,
  `status` VARCHAR(32) NOT NULL,
  `payment_status` VARCHAR(20) NOT NULL,
  `allocation_type` VARCHAR(12),
  `hub_farm_id` BIGINT,
  `stock_deducted_at` DATETIME,
  `created_at` DATETIME NOT NULL,
  `handed_over_at` DATETIME,
  `idempotency_key` VARCHAR(120) UNIQUE COMMENT 'Khoa chong tao don hang trung lap'
);
SQL,
        <<<'SQL'
CREATE TABLE `order_items` (
  `id` BIGINT PRIMARY KEY AUTO_INCREMENT,
  `order_id` BIGINT NOT NULL,
  `sku_id` BIGINT NOT NULL,
  `sku_code_snapshot` VARCHAR(60) NOT NULL,
  `product_name_snapshot` VARCHAR(180) NOT NULL,
  `sale_unit_snapshot` VARCHAR(10) NOT NULL,
  `grade_snapshot` VARCHAR(80),
  `quantity` INT NOT NULL,
  `unit_price` DECIMAL(15,2) NOT NULL,
  `line_total` DECIMAL(15,2) NOT NULL
);
SQL,
        <<<'SQL'
CREATE TABLE `order_allocations` (
  `id` BIGINT PRIMARY KEY AUTO_INCREMENT,
  `order_item_id` BIGINT NOT NULL,
  `farm_id` BIGINT NOT NULL,
  `quantity` INT NOT NULL,
  `allocation_change_id` BIGINT NOT NULL,
  `source_status` VARCHAR(20) NOT NULL,
  `confirmed_at` DATETIME,
  `is_current` BOOLEAN NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL
);
SQL,
        <<<'SQL'
CREATE TABLE `allocation_changes` (
  `id` BIGINT PRIMARY KEY AUTO_INCREMENT,
  `order_id` BIGINT NOT NULL,
  `changed_by` BIGINT,
  `reason` VARCHAR(500) NOT NULL,
  `created_at` DATETIME NOT NULL
);
SQL,
        <<<'SQL'
CREATE TABLE `payments` (
  `id` BIGINT PRIMARY KEY AUTO_INCREMENT,
  `order_id` BIGINT NOT NULL,
  `payment_kind` VARCHAR(12) NOT NULL,
  `method` VARCHAR(15) NOT NULL,
  `amount` DECIMAL(15,2) NOT NULL,
  `reference_code` VARCHAR(120),
  `proof_url` VARCHAR(500),
  `status` VARCHAR(16) NOT NULL,
  `verified_by` BIGINT,
  `verified_at` DATETIME,
  `paid_at` DATETIME,
  `received_at` DATETIME,
  `created_at` DATETIME NOT NULL,
  `idempotency_key` VARCHAR(120) UNIQUE COMMENT 'Khoa chong ghi nhan thanh toan trung lap'
);
SQL,
        <<<'SQL'
CREATE TABLE `cancellations` (
  `id` BIGINT PRIMARY KEY AUTO_INCREMENT,
  `order_id` BIGINT UNIQUE NOT NULL,
  `cancelled_by` VARCHAR(16) NOT NULL,
  `performed_by` BIGINT,
  `reason` VARCHAR(500) NOT NULL,
  `cancelled_at` DATETIME NOT NULL,
  `before_handover` BOOLEAN NOT NULL,
  `deposit_forfeited` DECIMAL(15,2) NOT NULL DEFAULT 0
);
SQL,
        <<<'SQL'
CREATE TABLE `refunds` (
  `id` BIGINT PRIMARY KEY AUTO_INCREMENT,
  `cancellation_id` BIGINT UNIQUE NOT NULL,
  `amount` DECIMAL(15,2) NOT NULL,
  `status` VARCHAR(16) NOT NULL,
  `reference_code` VARCHAR(120),
  `processed_by` BIGINT,
  `processed_at` DATETIME
);
SQL,
        <<<'SQL'
CREATE TABLE `stock_movements` (
  `id` BIGINT PRIMARY KEY AUTO_INCREMENT,
  `farm_id` BIGINT NOT NULL,
  `sku_id` BIGINT NOT NULL,
  `order_allocation_id` BIGINT,
  `movement_type` VARCHAR(12) NOT NULL,
  `quantity_delta` INT NOT NULL,
  `performed_by` BIGINT,
  `inspection_note` VARCHAR(500),
  `idempotency_key` VARCHAR(120) UNIQUE NOT NULL,
  `created_at` DATETIME NOT NULL
);
SQL,
        <<<'SQL'
ALTER TABLE `users` ADD FOREIGN KEY (`farm_id`) REFERENCES `farms` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `products` ADD FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `product_images` ADD FOREIGN KEY (`product_id`) REFERENCES `products` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `skus` ADD FOREIGN KEY (`product_id`) REFERENCES `products` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `farm_stocks` ADD FOREIGN KEY (`farm_id`) REFERENCES `farms` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `farm_stocks` ADD FOREIGN KEY (`sku_id`) REFERENCES `skus` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `b2b_profiles` ADD FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `b2b_profiles` ADD FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `b2b_prices` ADD FOREIGN KEY (`sku_id`) REFERENCES `skus` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `orders` ADD FOREIGN KEY (`customer_id`) REFERENCES `users` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `orders` ADD FOREIGN KEY (`b2b_profile_id`) REFERENCES `b2b_profiles` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `orders` ADD FOREIGN KEY (`hub_farm_id`) REFERENCES `farms` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `order_items` ADD FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `order_items` ADD FOREIGN KEY (`sku_id`) REFERENCES `skus` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `order_allocations` ADD FOREIGN KEY (`order_item_id`) REFERENCES `order_items` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `order_allocations` ADD FOREIGN KEY (`farm_id`) REFERENCES `farms` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `allocation_changes` ADD FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `allocation_changes` ADD FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `payments` ADD FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `payments` ADD FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `cancellations` ADD FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `refunds` ADD FOREIGN KEY (`cancellation_id`) REFERENCES `cancellations` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `stock_movements` ADD FOREIGN KEY (`farm_id`) REFERENCES `farms` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `stock_movements` ADD FOREIGN KEY (`sku_id`) REFERENCES `skus` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `stock_movements` ADD FOREIGN KEY (`order_allocation_id`) REFERENCES `order_allocations` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `order_allocations` ADD FOREIGN KEY (`allocation_change_id`) REFERENCES `allocation_changes` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `cancellations` ADD FOREIGN KEY (`performed_by`) REFERENCES `users` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `refunds` ADD FOREIGN KEY (`processed_by`) REFERENCES `users` (`id`);
SQL,
        <<<'SQL'
ALTER TABLE `stock_movements` ADD FOREIGN KEY (`performed_by`) REFERENCES `users` (`id`);
SQL,
    ];
}
