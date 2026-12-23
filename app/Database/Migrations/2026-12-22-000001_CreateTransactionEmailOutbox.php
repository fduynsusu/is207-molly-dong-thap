<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

/** CODE-19: technical delivery ledger, independent of TD's business tables. */
final class CreateTransactionEmailOutbox extends Migration
{
    public function up()
    {
        $created = $this->db->query(<<<'SQL'
CREATE TABLE transaction_email_outbox (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    order_id BIGINT NOT NULL,
    event_key VARCHAR(100) NOT NULL UNIQUE,
    event_type VARCHAR(32) NOT NULL,
    recipient VARCHAR(254) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    body TEXT NOT NULL,
    state VARCHAR(12) NOT NULL DEFAULT 'PENDING',
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    next_attempt_at DATETIME NOT NULL,
    claim_token CHAR(32) NULL,
    claimed_until DATETIME NULL,
    sent_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_mail_due (state, next_attempt_at),
    INDEX idx_mail_order (order_id),
    CONSTRAINT fk_mail_order FOREIGN KEY (order_id) REFERENCES orders(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL);
        if ($created === false) {
            throw new RuntimeException('CODE-19 outbox migration failed.');
        }
    }

    public function down()
    {
        $this->forge->dropTable('transaction_email_outbox', true);
    }
}
