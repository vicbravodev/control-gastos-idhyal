<?php

namespace Tests\Unit;

use App\Services\Notifications\InAppNotificationPresenter;
use Tests\TestCase;

class InAppNotificationPresenterTest extends TestCase
{
    public function test_presents_known_type_with_expense_request_link(): void
    {
        $presented = InAppNotificationPresenter::present([
            'type' => 'expense_request.paid',
            'expense_request_id' => 12,
            'folio' => 'F-99',
            'amount_cents' => 50_000,
        ]);

        $this->assertSame(12, $presented['expense_request_id']);
        $this->assertNotSame('', $presented['title']);
        $this->assertNotEmpty($presented['body_lines']);
    }

    public function test_presents_every_type_the_app_sends(): void
    {
        foreach ([
            'expense_request.pending_payment',
            'expense_request.sat_alert',
            'expense_request.cancelled',
            'expense_request.over_cap_extension_requested',
            'expense_request.over_cap_extension_approved',
            'expense_request.over_cap_extension_rejected',
        ] as $type) {
            $presented = InAppNotificationPresenter::present(['type' => $type, 'folio' => 'F-1']);

            $this->assertNotSame('Notificación', $presented['title'], $type);
        }
    }

    public function test_presents_unknown_type_without_crashing(): void
    {
        $presented = InAppNotificationPresenter::present([
            'type' => 'custom.unknown',
            'expense_request_id' => 3,
        ]);

        $this->assertSame(3, $presented['expense_request_id']);
        $this->assertIsArray($presented['body_lines']);
    }
}
