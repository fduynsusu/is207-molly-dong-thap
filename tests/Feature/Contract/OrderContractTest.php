<?php

namespace Tests\Feature\Contract;

use Tests\Support\ContractTestCase;

/** CODE-04 · Nhóm Đơn hàng (docs/code-04-contract.md §4, §5.1 O1–O3). */
final class OrderContractTest extends ContractTestCase
{
    public function testGuestOrderKeepsPriceSnapshotAndDoesNotTouchStock(): void
    {
        $stockBefore = $this->db->query('SELECT SUM(stock_quantity) AS n FROM farm_stocks')->getRow()->n;

        $orderId = $this->createOrder(['customer_id' => null]);
        $this->addItem($orderId, 'MOLLY-DEN-CAP', 4);

        // Catalog price changes after checkout must not rewrite the order (R12).
        $this->db->table('skus')->where('sku_code', 'MOLLY-DEN-CAP')->update(['unit_price' => '99000.00']);

        $item = $this->db->table('order_items')->where('order_id', $orderId)->get()->getRowArray();
        $this->assertSame('45000.00', $item['unit_price']);
        $this->assertSame('180000.00', $item['line_total']);
        $this->assertSame('MOLLY-DEN-CAP', $item['sku_code_snapshot']);
        $this->assertNull($this->db->table('orders')->where('id', $orderId)->get()->getRow()->customer_id);

        // O1: a pending order neither reserves nor deducts stock.
        $this->assertSame($stockBefore, $this->db->query('SELECT SUM(stock_quantity) AS n FROM farm_stocks')->getRow()->n);
        $this->assertSame(0, $this->rows('stock_movements'));
    }

    public function testResubmittingSameIdempotencyKeyCreatesOnlyOneOrder(): void
    {
        $this->createOrder(['idempotency_key' => 'checkout-form-uuid-1']);

        $code = $this->insertErrorCode('orders', $this->orderRow(['idempotency_key' => 'checkout-form-uuid-1']));

        $this->assertSame(1062, $code);
        $this->assertSame(1, $this->rows('orders'));
    }

    /** Documents decision L3: the schema accepts NULL keys, so the app must always assign one. */
    public function testNullIdempotencyKeysAreNotDeduplicatedBySchema(): void
    {
        $this->assertSame(0, $this->insertErrorCode('orders', $this->orderRow(['idempotency_key' => null])));
        $this->assertSame(0, $this->insertErrorCode('orders', $this->orderRow(['idempotency_key' => null])));

        $this->assertSame(2, $this->rows('orders'));
    }

    public function testGuestLookupTokenIsStoredOnlyAsHashWithExpiry(): void
    {
        $secret = bin2hex(random_bytes(16));
        $orderId = $this->createOrder([
            'access_token_hash'       => hash('sha256', $secret),
            'access_token_expires_at' => '2026-11-29 09:00:00', // created_at + 72h
        ]);

        $order = $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
        $this->assertNotContains($secret, $order);
        $this->assertTrue(hash_equals($order['access_token_hash'], hash('sha256', $secret)));
        $this->assertSame(72 * 3600, strtotime($order['access_token_expires_at']) - strtotime($order['created_at']));

        // O3: re-issuing replaces the hash, so the old secret no longer matches.
        $this->db->table('orders')->where('id', $orderId)->update(['access_token_hash' => hash('sha256', 'new-secret')]);
        $reissued = $this->db->table('orders')->where('id', $orderId)->get()->getRow()->access_token_hash;
        $this->assertFalse(hash_equals($reissued, hash('sha256', $secret)));
    }
}
