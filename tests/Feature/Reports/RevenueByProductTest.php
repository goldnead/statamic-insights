<?php

namespace Goldnead\StatamicInsights\Tests\Feature\Reports;

use Goldnead\StatamicInsights\Reports\RevenueByProduct;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;

class RevenueByProductTest extends ReportsTestCase
{
    #[Test]
    public function it_is_unavailable_when_payments_is_missing(): void
    {
        $this->assertFalse((new RevenueByProduct)->available());
    }

    /** Line items, not the payment's product column: a bump is credited to itself. */
    #[Test]
    public function it_credits_each_line_item_to_its_own_product(): void
    {
        $this->createPaymentsTables();
        Carbon::setTestNow('2026-08-20 12:00:00');

        $one = $this->payment(['amount_cent' => 5800, 'product' => 'kurs']);
        $this->item($one, ['product' => 'kurs', 'name' => 'Kurs', 'amount_cent' => 4900]);
        $this->item($one, ['product' => 'workbook', 'name' => 'Workbook', 'amount_cent' => 900, 'kind' => 'bump']);

        $two = $this->payment(['amount_cent' => 4900, 'product' => 'kurs']);
        $this->item($two, ['product' => 'kurs', 'name' => 'Kurs (neu)', 'amount_cent' => 4900]);

        // Unpaid: its items do not count.
        $offen = $this->payment(['status' => 'open']);
        $this->item($offen, ['product' => 'kurs', 'amount_cent' => 4900]);

        $rows = (new RevenueByProduct)->rows($this->frage('30d'));

        $kurs = $this->row($rows, 'product', 'kurs');
        $this->assertSame(9800, $kurs['revenue_cent']);
        $this->assertSame(2, $kurs['orders']);
        $this->assertSame(2, $kurs['quantity']);

        $workbook = $this->row($rows, 'product', 'workbook');
        $this->assertSame(900, $workbook['revenue_cent']);
        $this->assertSame('Workbook', $workbook['name']);

        // Largest first.
        $this->assertSame('kurs', $rows[0]['product']);
    }

    #[Test]
    public function two_currencies_are_two_rows(): void
    {
        $this->createPaymentsTables();

        $eur = $this->payment(['currency' => 'EUR']);
        $this->item($eur, ['product' => 'kurs']);
        $chf = $this->payment(['currency' => 'CHF']);
        $this->item($chf, ['product' => 'kurs']);

        $rows = (new RevenueByProduct)->rows($this->frage('30d'));

        $this->assertCount(2, $rows);
        $this->assertEqualsCanonicalizing(['EUR', 'CHF'], array_column($rows, 'currency'));
    }

    #[Test]
    public function it_leaves_out_delivery_and_counts_quantity_and_discount(): void
    {
        $this->createPaymentsTables();

        // 3 shirts at 20 €, 6 € voucher, 4.90 € delivery.
        $id = $this->payment(['amount_cent' => 5890, 'product' => 'shirt']);
        $this->item($id, ['product' => 'shirt', 'amount_cent' => 2000, 'quantity' => 3, 'discount_cent' => 600]);
        $this->item($id, ['product' => 'shipping:dhl', 'name' => 'DHL', 'amount_cent' => 490, 'kind' => 'shipping']);

        $rows = (new RevenueByProduct)->rows($this->frage('30d'));

        $this->assertSame(['shirt'], array_column($rows, 'product'));
        $this->assertSame(5400, $rows[0]['revenue_cent']);
        $this->assertSame(3, $rows[0]['quantity']);
    }
}
