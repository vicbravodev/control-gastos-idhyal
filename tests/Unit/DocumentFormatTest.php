<?php

namespace Tests\Unit;

use App\Enums\ExpenseRequestStatus;
use App\Enums\SettlementStatus;
use App\Support\DocumentFormat;
use PHPUnit\Framework\TestCase;

class DocumentFormatTest extends TestCase
{
    public function test_money_and_tones(): void
    {
        $this->assertSame('$1,750.00', DocumentFormat::money(175000));
        $this->assertSame('-$0.05', DocumentFormat::money(-5));
        $this->assertSame('$1,750<span class="cents">.00</span>', (string) DocumentFormat::moneyHtml(175000));

        $this->assertSame('pending', DocumentFormat::tone(ExpenseRequestStatus::PendingPayment));
        $this->assertSame('review', DocumentFormat::tone(ExpenseRequestStatus::ApprovalInProgress));
        $this->assertSame('done', DocumentFormat::tone(SettlementStatus::Closed));
        $this->assertSame('danger', DocumentFormat::tone(ExpenseRequestStatus::Rejected));
        $this->assertSame('neutral', DocumentFormat::tone(ExpenseRequestStatus::Cancelled));
    }
}
