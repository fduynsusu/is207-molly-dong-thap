<?php

namespace App\Libraries;

use RuntimeException;

/** Server-only Gemini adapter. The API key never reaches a rendered page. */
final class GeminiSupportClient implements SupportAiClient
{
    public function isConfigured(): bool
    {
        return trim((string) getenv('GEMINI_API_KEY')) !== '';
    }

    public function answer(string $question, array $catalog, array $approvedCare, array $history = []): array
    {
        $key = trim((string) getenv('GEMINI_API_KEY'));
        if ($key === '') {
            throw new RuntimeException('Gemini service is not configured.');
        }
        $schema = [
            'type' => 'object',
            'properties' => [
                'answer' => ['type' => 'string'],
                'sku_codes' => ['type' => 'array', 'items' => ['type' => 'string']],
                'care_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
                'response_type' => ['type' => 'string', 'enum' => ['answer', 'clarification', 'insufficient']],
            ],
            'required' => ['answer', 'sku_codes', 'care_ids', 'response_type'],
        ];
        $instructions = 'Bạn là nhân viên tư vấn AquaFish. Chỉ trả lời bằng tiếng Việt dựa trên catalog và bài chăm sóc đã duyệt được cung cấp. Không suy đoán giá, tồn kho, chính sách, thông số chăm sóc hoặc đặc điểm không có trong nguồn. Chọn answer khi có căn cứ và liệt kê SKU hoặc ID bài chăm sóc đã dùng. Nếu thiếu nhu cầu để chọn cá, chọn clarification và hỏi ngắn gọn. Nếu không có căn cứ, chọn insufficient. Chỉ đề xuất SKU có trong catalog. Không thực hiện sửa giá, kho, đơn, thanh toán. Trả về JSON theo schema.';
        $input = "Hội thoại gần đây và câu hỏi mới (JSON):\n"
            . json_encode(['history' => $history, 'question' => $question], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            . "\n\nDữ liệu catalog và bài đã duyệt (JSON):\n"
            . json_encode(['catalog' => $catalog, 'approved_care' => $approvedCare], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $payload = [
            'model' => trim((string) getenv('GEMINI_MODEL')) ?: 'gemini-3.5-flash-lite',
            'system_instruction' => $instructions,
            'input' => $input,
            'response_format' => [
                'type' => 'text', 'mime_type' => 'application/json', 'schema' => $schema,
            ],
        ];
        $model = trim((string) getenv('GEMINI_MODEL')) ?: 'gemini-3.5-flash-lite';
        $curl = curl_init('https://generativelanguage.googleapis.com/v1beta/interactions');
        if ($curl === false) {
            throw new RuntimeException('Gemini request could not start.');
        }
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['x-goog-api-key: ' . $key, 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => 8,
        ]);
        try {
            $raw = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        } finally {
            curl_close($curl);
        }
        if (! is_string($raw) || $status < 200 || $status >= 300) {
            throw new RuntimeException('Gemini service did not return a usable response.');
        }
        $response = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $text = '';
        foreach ($response['steps'] ?? [] as $step) {
            if (($step['type'] ?? '') !== 'model_output') {
                continue;
            }
            foreach ($step['content'] ?? [] as $content) {
                if (($content['type'] ?? '') === 'text') {
                    $text .= (string) ($content['text'] ?? '');
                }
            }
        }
        $reply = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($reply) || ! is_string($reply['answer'] ?? null)
            || ! is_array($reply['sku_codes'] ?? null) || ! is_array($reply['care_ids'] ?? null)
            || ! in_array($reply['response_type'] ?? null, ['answer', 'clarification', 'insufficient'], true)) {
            throw new RuntimeException('Gemini service returned an invalid answer.');
        }
        return ['answer' => trim($reply['answer']), 'sku_codes' => $reply['sku_codes'], 'care_ids' => $reply['care_ids'], 'response_type' => $reply['response_type']];
    }
}
