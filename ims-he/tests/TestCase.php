<?php

namespace Tests;

use App\Models\Invoice;
use App\Models\User;
use App\Services\OrderManagementService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Moves an online order along its tracking steps (Confirmed, Packed, Out for delivery / Ready for pickup)
     * so the next step is Delivered / Picked up, the one that completes it.
     */
    protected function readyToHandOver(Invoice $order): Invoice
    {
        $staff = User::firstOrCreate(
            ['email' => 'tracking-staff@example.com'],
            ['password' => 'secret123', 'role' => User::STORE_SUPERVISOR, 'status' => User::STATUS_ACTIVE],
        );

        $order = $order->fresh();
        while ($order->nextTrackingStep() !== null && ! $order->nextStepCompletes()) {
            $order = app(OrderManagementService::class)->advance($order, $staff)->fresh();
        }

        return $order;
    }
}
