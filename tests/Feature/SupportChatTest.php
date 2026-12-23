<?php

namespace Tests\Feature;

use App\Libraries\AuthService;
use App\Libraries\OpenAiSupportClient;
use App\Libraries\SupportChatService;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

final class SupportChatTest extends CIUnitTestCase
{
    private \CodeIgniter\Database\MigrationRunner $runner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = Database::connect('tests');
        $this->runner = service('migrations', null, $this->db, false);
        $this->runner->setNamespace('App')->setGroup('tests');
        $this->runner->latest();
        Database::seeder('tests')->call('DemoSeeder');
        Database::seeder('tests')->call('AuthDemoSeeder');
        session()->remove('support_chat_token');
    }

    protected function tearDown(): void
    {
        session()->remove('support_chat_token');
        $this->runner->regress(0);
        Database::forge('tests')->dropTable('migrations', true);
        parent::tearDown();
    }

    public function testWithoutKeyConversationMovesToStaffAndStaffReplyIsVisible(): void
    {
        $ai = new class extends OpenAiSupportClient {
            public function isConfigured(): bool { return false; }
        };
        $service = new SupportChatService($this->db, $ai);
        $chat = $service->sendVisitorMessage('Tôi muốn hỏi về cá Guppy', null);
        $this->assertSame('HUMAN', $chat['status']);
        $this->assertSame(['visitor', 'system'], array_column($chat['messages'], 'sender'));
        $service->staffReply($chat['id'], 1, 'Nhân viên sẽ hỗ trợ bạn.');
        $this->assertSame('Nhân viên sẽ hỗ trợ bạn.', $service->visitorHistory()['messages'][2]['body']);
    }

    public function testBotOnlyLinksActiveSkuAndCannotChangeBusinessData(): void
    {
        $ai = new class extends OpenAiSupportClient {
            public function isConfigured(): bool { return true; }
            public function answer(string $question, array $catalog, array $approvedCare, array $history = []): array
            {
                return ['answer' => 'Bạn có thể xem Guppy Full Red.', 'sku_codes' => ['GUPPY-FR-CAP', 'FAKE-SKU'], 'care_ids' => [], 'response_type' => 'answer'];
            }
        };
        $service = new SupportChatService($this->db, $ai);
        $before = $this->db->table('skus')->where('sku_code', 'GUPPY-FR-CAP')->get()->getRowArray();
        $chat = $service->sendVisitorMessage('Tôi thích Guppy đỏ', null);
        $this->assertSame('BOT', $chat['status']);
        $this->assertCount(1, $chat['messages'][1]['links']);
        $this->assertSame('GUPPY-FR-CAP', $chat['messages'][1]['links'][0]['label']);
        $this->assertStringContainsString('/san-pham/GUPPY-FR-CAP', $chat['messages'][1]['links'][0]['url']);
        $this->assertSame($before, $this->db->table('skus')->where('sku_code', 'GUPPY-FR-CAP')->get()->getRowArray());
    }

    public function testCareAdviceWaitsForApprovedKnowledge(): void
    {
        $ai = new class extends OpenAiSupportClient {
            public int $calls = 0;
            public function isConfigured(): bool { return true; }
            public function answer(string $question, array $catalog, array $approvedCare, array $history = []): array
            {
                $this->calls++;
                return ['answer' => 'Thông tin từ bài đã duyệt.', 'sku_codes' => [], 'care_ids' => [1], 'response_type' => 'answer'];
            }
        };
        $service = new SupportChatService($this->db, $ai);
        $first = $service->sendVisitorMessage('Cách chăm sóc cá Molly?', null);
        $this->assertSame(0, $ai->calls);
        $this->assertStringContainsString('chưa có tài liệu', $first['messages'][1]['body']);
        $service->addKnowledge('Molly', 'Bài chăm sóc do nhóm kiểm chứng.');
        $second = $service->sendVisitorMessage('Cách nuôi Molly?', null);
        $this->assertSame(0, $ai->calls);
        $this->assertStringContainsString('chưa có tài liệu', $second['messages'][3]['body']);
        $service->approveKnowledge(1, 1, true);
        $third = $service->sendVisitorMessage('Cách chăm Molly?', null);
        $this->assertSame(1, $ai->calls);
        $this->assertSame('Thông tin từ bài đã duyệt.', $third['messages'][5]['body']);
    }

    public function testOutsideApprovedDataGetsFixedInsufficientAnswer(): void
    {
        $ai = new class extends OpenAiSupportClient {
            public function isConfigured(): bool { return true; }
            public function answer(string $question, array $catalog, array $approvedCare, array $history = []): array
            {
                return ['answer' => 'Thông tin tưởng tượng.', 'sku_codes' => [], 'care_ids' => [], 'response_type' => 'insufficient'];
            }
        };
        $chat = (new SupportChatService($this->db, $ai))->sendVisitorMessage('Bảo hành máy giặt bao lâu?', null);
        $this->assertSame('BOT', $chat['status']);
        $this->assertStringContainsString('chưa có thông tin đã duyệt', $chat['messages'][1]['body']);
        $this->assertSame([], $chat['messages'][1]['links']);
    }

    public function testGuestCannotReadAnotherSessionConversation(): void
    {
        $ai = new class extends OpenAiSupportClient {
            public function isConfigured(): bool { return false; }
        };
        $service = new SupportChatService($this->db, $ai);
        $first = $service->sendVisitorMessage('Tin nhắn của khách thứ nhất', null);
        session()->remove('support_chat_token');
        $this->assertSame(['status' => 'NEW', 'messages' => []], $service->visitorHistory());
        $second = $service->sendVisitorMessage('Tin nhắn của khách thứ hai', null);
        $this->assertNotSame($first['id'], $second['id']);
        $this->assertCount(2, $second['messages']);
        $this->assertSame('Tin nhắn của khách thứ hai', $second['messages'][0]['body']);
    }

    public function testSwitchingAuthenticationClearsVisitorChatToken(): void
    {
        $user = $this->db->table('users')->where('email', 'customer1@aquafish.local')->get()->getRowArray();
        session()->set('support_chat_token', 'guest-chat-token');
        $auth = new AuthService();
        $auth->loginUser($user);
        $this->assertNull(session()->get('support_chat_token'));

        session()->set('support_chat_token', 'customer-chat-token');
        $auth->logout();
        $this->assertNull(session()->get('support_chat_token'));
    }
}
