<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

/** CODE-24: support conversations, separate from TD's business schema. */
final class CreateSupportChat extends Migration
{
    public function up()
    {
        $threads = $this->db->query(<<<'SQL'
CREATE TABLE support_threads (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    visitor_token_hash CHAR(64) NOT NULL UNIQUE,
    customer_id BIGINT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'BOT',
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    last_message_at DATETIME NOT NULL,
    INDEX idx_support_status_recent (status, last_message_at),
    CONSTRAINT fk_support_customer FOREIGN KEY (customer_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL);
        if ($threads === false) {
            throw new RuntimeException('CODE-24 support thread migration failed.');
        }

        $messages = $this->db->query(<<<'SQL'
CREATE TABLE support_messages (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    thread_id BIGINT NOT NULL,
    sender VARCHAR(16) NOT NULL,
    sender_user_id BIGINT NULL,
    body TEXT NOT NULL,
    sku_links_json JSON NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_support_messages_thread (thread_id, id),
    CONSTRAINT fk_support_message_thread FOREIGN KEY (thread_id) REFERENCES support_threads(id) ON DELETE CASCADE,
    CONSTRAINT fk_support_message_user FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL);
        if ($messages === false) {
            throw new RuntimeException('CODE-24 support message migration failed.');
        }

        $knowledge = $this->db->query(<<<'SQL'
CREATE TABLE support_knowledge (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    title VARCHAR(180) NOT NULL,
    content TEXT NOT NULL,
    is_approved BOOLEAN NOT NULL DEFAULT 0,
    approved_by BIGINT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_support_knowledge_approved (is_approved, id),
    CONSTRAINT fk_support_knowledge_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL);
        if ($knowledge === false) {
            throw new RuntimeException('CODE-24 support knowledge migration failed.');
        }
    }

    public function down()
    {
        $this->forge->dropTable('support_knowledge', true);
        $this->forge->dropTable('support_messages', true);
        $this->forge->dropTable('support_threads', true);
    }
}
