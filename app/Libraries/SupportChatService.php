<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use DomainException;
use Throwable;

/** CODE-24 conversation storage and strictly read-only catalog grounding for AI. */
class SupportChatService
{
    private BaseConnection $db;
    private SupportAiClient $ai;

    public function __construct(?BaseConnection $db = null, ?SupportAiClient $ai = null)
    {
        helper('url');
        $this->db = $db ?? db_connect();
        $this->ai = $ai ?? self::defaultAiClient();
    }

    public static function defaultAiClient(): SupportAiClient
    {
        return strtolower(trim((string) getenv('SUPPORT_AI_PROVIDER'))) === 'gemini'
            ? new GeminiSupportClient() : new OpenAiSupportClient();
    }

    public function visitorHistory(): array
    {
        $thread = $this->visitorThread(false);
        return $thread === null ? ['status' => 'NEW', 'messages' => []] : $this->history((int) $thread['id']);
    }

    public function sendVisitorMessage(string $body, ?int $customerId): array
    {
        $body = trim($body);
        if ($body === '' || mb_strlen($body) > 800) {
            throw new DomainException('Tin nhắn phải có từ 1 đến 800 ký tự.');
        }
        $thread = $this->visitorThread(true, $customerId);
        $threadId = (int) $thread['id'];
        $recent = $this->db->table('support_messages')->where('thread_id', $threadId)
            ->where('sender', 'visitor')->where('created_at >=', date('Y-m-d H:i:s', time() - 60))
            ->countAllResults();
        if ($recent >= 8) {
            throw new DomainException('Bạn gửi quá nhanh. Vui lòng thử lại sau một phút.');
        }

        $this->insertMessage($threadId, 'visitor', $body);
        if ($thread['status'] === 'BOT') {
            $this->answerAutomatically($threadId, $body);
        }
        return $this->history($threadId);
    }

    public function requestHuman(?int $customerId): array
    {
        $thread = $this->visitorThread(true, $customerId);
        $threadId = (int) $thread['id'];
        if ($thread['status'] !== 'HUMAN') {
            $this->setStatus($threadId, 'HUMAN');
            $this->insertMessage($threadId, 'system', 'Đã chuyển cuộc trò chuyện cho nhân viên. Bạn có thể tiếp tục nhắn tại đây.');
        }
        return $this->history($threadId);
    }

    public function listThreads(): array
    {
        return $this->db->table('support_threads t')
            ->select('t.id, t.status, t.last_message_at, u.full_name AS customer_name')
            ->join('users u', 'u.id = t.customer_id', 'left')
            ->orderBy('t.last_message_at', 'DESC')->limit(100)->get()->getResultArray();
    }

    public function staffHistory(int $threadId): ?array
    {
        return $this->db->table('support_threads')->where('id', $threadId)->get()->getRowArray() === null
            ? null : $this->history($threadId);
    }

    public function staffReply(int $threadId, int $staffId, string $body): void
    {
        $body = trim($body);
        if ($body === '' || mb_strlen($body) > 2000) {
            throw new DomainException('Phản hồi phải có từ 1 đến 2.000 ký tự.');
        }
        if ($this->staffHistory($threadId) === null) {
            throw new DomainException('Không tìm thấy cuộc trò chuyện.');
        }
        $this->setStatus($threadId, 'HUMAN');
        $this->insertMessage($threadId, 'staff', $body, [], $staffId);
    }

    public function setStaffStatus(int $threadId, string $status): void
    {
        if (! in_array($status, ['BOT', 'HUMAN', 'CLOSED'], true)) {
            throw new DomainException('Trạng thái không hợp lệ.');
        }
        if ($this->staffHistory($threadId) === null) {
            throw new DomainException('Không tìm thấy cuộc trò chuyện.');
        }
        $this->setStatus($threadId, $status);
        $label = match ($status) {
            'BOT' => 'Nhân viên đã chuyển cuộc trò chuyện về chế độ tự động.',
            'HUMAN' => 'Nhân viên đã tiếp nhận cuộc trò chuyện.',
            default => 'Cuộc trò chuyện đã được đóng. Bạn có thể gửi tin nhắn mới để tiếp tục.',
        };
        $this->insertMessage($threadId, 'system', $label);
    }

    public function addKnowledge(string $title, string $content): void
    {
        $title = trim($title);
        $content = trim($content);
        if ($title === '' || mb_strlen($title) > 180 || $content === '' || mb_strlen($content) > 4000) {
            throw new DomainException('Tiêu đề hoặc nội dung kiến thức không hợp lệ.');
        }
        $now = date('Y-m-d H:i:s');
        $this->db->table('support_knowledge')->insert([
            'title' => $title, 'content' => $content, 'is_approved' => 0,
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function approveKnowledge(int $id, int $staffId, bool $approved): void
    {
        $changed = $this->db->table('support_knowledge')->where('id', $id)->update([
            'is_approved' => $approved ? 1 : 0,
            'approved_by' => $approved ? $staffId : null,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        if (! $changed || $this->db->affectedRows() === 0) {
            throw new DomainException('Không tìm thấy bài kiến thức.');
        }
    }

    public function knowledgeList(): array
    {
        return $this->db->table('support_knowledge')->orderBy('id', 'DESC')->get()->getResultArray();
    }

    private function answerAutomatically(int $threadId, string $question): void
    {
        if (! $this->ai->isConfigured()) {
            $this->setStatus($threadId, 'HUMAN');
            $this->insertMessage($threadId, 'system', 'Bot AI chưa được cấu hình. Tin nhắn đã chuyển cho nhân viên; vui lòng chờ phản hồi.');
            return;
        }

        $care = $this->approvedCare();
        if ($care === [] && preg_match('/chăm|nuôi|thức ăn|cho ăn|bệnh|nhiệt độ|nước|ph\b|sinh sản/iu', $question)) {
            $this->insertMessage($threadId, 'bot', 'Hiện chưa có tài liệu chăm sóc đã duyệt cho câu hỏi này. Bạn có thể chọn “Gặp nhân viên” để được hỗ trợ.');
            return;
        }

        $catalog = $this->activeCatalog();
        try {
            $result = $this->ai->answer($question, array_values($catalog), $care, $this->recentContext($threadId));
            $answer = trim($result['answer']);
            if ($answer === '' || mb_strlen($answer) > 2000) {
                throw new DomainException('AI returned an empty or oversized answer.');
            }
            $codes = array_values(array_unique(array_filter($result['sku_codes'],
                static fn ($code): bool => is_string($code) && isset($catalog[$code]))));
            $careIds = array_map('intval', array_column($care, 'id'));
            $validCare = array_values(array_filter($result['care_ids'],
                static fn ($id): bool => is_int($id) && in_array($id, $careIds, true)));
            if ($result['response_type'] === 'insufficient'
                || ($result['response_type'] === 'answer' && $codes === [] && $validCare === [])) {
                $answer = 'Mình chưa có thông tin đã duyệt để trả lời chắc chắn. Bạn có thể chọn “Gặp nhân viên” để được hỗ trợ.';
                $codes = [];
            }
            if ($result['response_type'] === 'clarification') {
                $codes = [];
            }
            $this->insertMessage($threadId, 'bot', $answer, array_slice($codes, 0, 3));
        } catch (Throwable $error) {
            log_message('warning', 'Support AI unavailable: {message}', ['message' => $error->getMessage()]);
            $this->setStatus($threadId, 'HUMAN');
            $this->insertMessage($threadId, 'system', 'Dịch vụ tư vấn tự động đang gián đoạn. Tin nhắn đã chuyển cho nhân viên.');
        }
    }

    private function activeCatalog(): array
    {
        $rows = $this->db->table('skus s')
            ->select('s.sku_code, s.sale_unit, s.grade, p.name AS product_name, p.description')
            ->join('products p', 'p.id = s.product_id')
            ->where('s.is_active', 1)->where('p.is_active', 1)
            ->orderBy('p.name')->orderBy('s.sku_code')->limit(100)->get()->getResultArray();
        $catalog = [];
        foreach ($rows as $row) {
            $catalog[$row['sku_code']] = $row;
        }
        return $catalog;
    }

    private function approvedCare(): array
    {
        return $this->db->table('support_knowledge')->select('id, title, content')
            ->where('is_approved', 1)->orderBy('id', 'DESC')->limit(20)->get()->getResultArray();
    }

    private function recentContext(int $threadId): array
    {
        $rows = $this->db->table('support_messages')->select('sender, body')
            ->where('thread_id', $threadId)->whereIn('sender', ['visitor', 'bot', 'staff'])
            ->orderBy('id', 'DESC')->limit(7)->get()->getResultArray();
        // The newest visitor message is already passed separately as the current question.
        array_shift($rows);
        return array_reverse($rows);
    }

    private function visitorThread(bool $create, ?int $customerId = null): ?array
    {
        $session = session();
        $token = $session->get('support_chat_token');
        if (! is_string($token) || $token === '') {
            if (! $create) {
                return null;
            }
            $token = bin2hex(random_bytes(24));
            $session->set('support_chat_token', $token);
        }
        $hash = hash('sha256', $token);
        $thread = $this->db->table('support_threads')->where('visitor_token_hash', $hash)->get()->getRowArray();
        if ($thread !== null) {
            if ($customerId !== null && $thread['customer_id'] === null) {
                $this->db->table('support_threads')->where('id', $thread['id'])->update(['customer_id' => $customerId]);
            }
            if ($create && $thread['status'] === 'CLOSED') {
                $this->setStatus((int) $thread['id'], 'BOT');
                $thread['status'] = 'BOT';
            }
            return $thread;
        }
        if (! $create) {
            return null;
        }
        $now = date('Y-m-d H:i:s');
        $this->db->table('support_threads')->insert([
            'visitor_token_hash' => $hash, 'customer_id' => $customerId,
            'status' => 'BOT', 'created_at' => $now, 'updated_at' => $now, 'last_message_at' => $now,
        ]);
        return ['id' => (int) $this->db->insertID(), 'status' => 'BOT'];
    }

    private function setStatus(int $threadId, string $status): void
    {
        $this->db->table('support_threads')->where('id', $threadId)
            ->update(['status' => $status, 'updated_at' => date('Y-m-d H:i:s')]);
    }

    private function insertMessage(int $threadId, string $sender, string $body, array $codes = [], ?int $senderUserId = null): void
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('support_messages')->insert([
            'thread_id' => $threadId, 'sender' => $sender, 'sender_user_id' => $senderUserId,
            'body' => $body, 'sku_links_json' => $codes === [] ? null : json_encode($codes, JSON_THROW_ON_ERROR),
            'created_at' => $now,
        ]);
        $this->db->table('support_threads')->where('id', $threadId)
            ->update(['last_message_at' => $now, 'updated_at' => $now]);
    }

    private function history(int $threadId): array
    {
        $thread = $this->db->table('support_threads')->select('id, status')->where('id', $threadId)->get()->getRowArray();
        $rows = $this->db->table('support_messages')->select('id, sender, body, sku_links_json, created_at')
            ->where('thread_id', $threadId)->orderBy('id', 'DESC')->limit(100)->get()->getResultArray();
        $messages = [];
        foreach (array_reverse($rows) as $row) {
            $codes = $row['sku_links_json'] === null ? [] : (json_decode($row['sku_links_json'], true) ?: []);
            unset($row['sku_links_json']);
            $row['links'] = array_map(static fn (string $code): array => [
                'label' => $code, 'url' => site_url('san-pham/' . rawurlencode($code)),
            ], $codes);
            $messages[] = $row;
        }
        return ['id' => (int) $thread['id'], 'status' => $thread['status'], 'messages' => $messages];
    }
}
