<?php

namespace Tests\Feature\Payment;

use App\Libraries\PaymentException;
use App\Libraries\ShippingFeeService;
use App\Libraries\SourceAllocationService;
use Tests\Support\ContractTestCase;

/**
 * CODE-13 · Phí giao (contract mục 3, P1). Tọa độ giao mặc định của ContractTestCase: (10.4550, 105.6400).
 * Trại 1 Cao Lãnh cách 0,97 km → 30.000 đ. Trại 2 Sa Đéc cách 22,26 km → 30.000 + 13 × 3.000 = 69.000 đ.
 */
final class ShippingFeeServiceTest extends ContractTestCase
{
    public function testFormulaChargesBaseFeeThenRoundsExtraKilometresUp(): void
    {
        $allocation = new SourceAllocationService($this->db);

        $this->assertSame(30000, $allocation->calculateEstimatedShippingFee(10.0));
        $this->assertSame(33000, $allocation->calculateEstimatedShippingFee(10.01));
        $this->assertSame(42000, $allocation->calculateEstimatedShippingFee(14.0)); // ví dụ trong contract
    }

    public function testSingleOrderUsesSupplierFarmAndConfirmsOnce(): void
    {
        $orderId = $this->singleOrder(2);
        $service = new ShippingFeeService($this->db);

        $quote = $service->quote($this->order($orderId));
        $this->assertTrue($quote['ok']);
        $this->assertSame(2, (int) $quote['origin']['id']);
        $this->assertEqualsWithDelta(22.26, $quote['distance_km'], 0.01);
        $this->assertSame(69000, $quote['fee']);

        $first = $service->confirm($orderId);
        $this->assertFalse($first['replayed']);
        $this->assertSame(69000, $first['fee']);
        $this->assertSame('CONFIRMED', $this->order($orderId)['shipping_fee_status']);
        $this->assertSame('69000.00', $this->order($orderId)['shipping_fee']);

        $again = $service->confirm($orderId);
        $this->assertTrue($again['replayed']);
        $this->assertSame(69000, $again['fee']);
    }

    public function testMultiOrderUsesHubFarmAsOrigin(): void
    {
        $orderId = $this->createOrder(['allocation_type' => 'MULTI', 'hub_farm_id' => 1]);
        $molly   = $this->addItem($orderId, 'MOLLY-DEN-CAP', 10);
        $guppy   = $this->addItem($orderId, 'GUPPY-FR-CAP', 2);
        $this->allocate($orderId, [[$molly, 2, 10], [$guppy, 2, 2]]);

        $quote = (new ShippingFeeService($this->db))->quote($this->order($orderId));

        // Hàng đều ở trại 2 nhưng đơn gom xuất phát từ trại đầu mối 1.
        $this->assertSame(1, (int) $quote['origin']['id']);
        $this->assertSame(30000, $quote['fee']);
    }

    public function testFeeMatchingTheEstimateShownToCustomerIsConfirmed(): void
    {
        $orderId = $this->singleOrder(2, ['shipping_fee' => '69000.00']);

        $result = (new ShippingFeeService($this->db))->confirm($orderId);

        $this->assertSame(69000, $result['fee']);
        $this->assertSame('CONFIRMED', $this->order($orderId)['shipping_fee_status']);
    }

    public function testDifferentFeeIsNotConfirmedWithoutCustomerAgreement(): void
    {
        // Khách đã thấy phí dự kiến 30.000 (trại 1); sau đó nguồn đổi sang trại 2 → phí 69.000.
        $orderId = $this->singleOrder(2, ['shipping_fee' => '30000.00']);

        try {
            (new ShippingFeeService($this->db))->confirm($orderId);
            $this->fail('Phí khác dự kiến phải chờ khách đồng ý.');
        } catch (PaymentException $e) {
            $this->assertStringContainsString('khác phí dự kiến', $e->getMessage());
        }

        $order = $this->order($orderId);
        $this->assertSame('ESTIMATED', $order['shipping_fee_status']);
        $this->assertSame('30000.00', $order['shipping_fee']);
    }

    public function testFeeNeedsCoordinatesAndAnOriginFarm(): void
    {
        $service = new ShippingFeeService($this->db);

        $noCoords = $this->singleOrder(1, ['shipping_latitude' => null, 'shipping_longitude' => null]);
        $this->assertSame('NO_COORDINATES', $service->quote($this->order($noCoords))['reason']);

        $noOrigin = $this->createOrder(['status' => 'NEEDS_COORDINATION']);
        $this->addItem($noOrigin, 'MOLLY-DEN-CAP', 1);
        $this->assertSame('NO_ORIGIN', $service->quote($this->order($noOrigin))['reason']);

        $this->expectException(PaymentException::class);
        $service->confirm($noOrigin);
    }

    public function testAdminCanSetCoordinatesOnlyBeforeFeeIsConfirmed(): void
    {
        $orderId = $this->singleOrder(1, ['shipping_latitude' => null, 'shipping_longitude' => null]);
        $service = new ShippingFeeService($this->db);

        $order = $service->updateCoordinates($orderId, ' 10.455 ', '105.64');
        $this->assertSame('10.4550000', $order['shipping_latitude']);
        $this->assertSame(30000, $service->quote($order)['fee']);

        foreach ([['abc', '105'], ['91', '105'], ['10', '181']] as [$lat, $lng]) {
            try {
                $service->updateCoordinates($orderId, $lat, $lng);
                $this->fail('Tọa độ sai phải bị từ chối: ' . $lat . ', ' . $lng);
            } catch (PaymentException $e) {
                $this->assertArrayHasKey('coordinates', $e->getFieldErrors());
            }
        }

        $service->confirm($orderId);
        $this->expectException(PaymentException::class);
        $service->updateCoordinates($orderId, '10.29', '105.75');
    }

    public function testClosedOrdersAreNotChanged(): void
    {
        $orderId = $this->singleOrder(1, ['status' => 'CANCELLED']);

        $this->expectException(PaymentException::class);
        (new ShippingFeeService($this->db))->confirm($orderId);
    }

    /**
     * Đơn SINGLE có phương án hiện hành tại một trại.
     */
    private function singleOrder(int $farmId, array $override = []): int
    {
        $orderId = $this->createOrder(['allocation_type' => 'SINGLE'] + $override);
        $itemId  = $this->addItem($orderId, 'MOLLY-DEN-CAP', 2);
        $this->allocate($orderId, [[$itemId, $farmId, 2]]);

        return $orderId;
    }

    /**
     * @return array<string, mixed>
     */
    private function order(int $orderId): array
    {
        return $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
    }
}
