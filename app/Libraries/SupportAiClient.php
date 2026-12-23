<?php

namespace App\Libraries;

interface SupportAiClient
{
    public function isConfigured(): bool;

    /** @return array{answer:string, sku_codes:list<string>, care_ids:list<int>, response_type:string} */
    public function answer(string $question, array $catalog, array $approvedCare, array $history = []): array;
}
