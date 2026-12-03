<?php

return [
    // Philippine VAT. Shelf prices already include it, so receipts show how much of the total is VAT.
    'vat_rate' => (float) env('CHECKOUT_VAT_RATE', 0.12),

    // Delivery fee tiers (pesos). The higher of the item-count fee and the package-weight fee is charged.
    // A tier applies while the value is <= max; max null means "anything above the previous tier".
    'delivery_fee_by_items' => [
        ['max' => 5, 'fee' => 50],
        ['max' => 20, 'fee' => 100],
        ['max' => null, 'fee' => 200],
    ],
    'delivery_fee_by_weight' => [      // total package weight in kg, from each product's weight_kg
        ['max' => 3, 'fee' => 50],
        ['max' => 10, 'fee' => 100],
        ['max' => 30, 'fee' => 200],
        ['max' => null, 'fee' => 350],
    ],

    // Store pickup: how many days ahead a customer can book, the hourly slots, and the minimum notice.
    'pickup' => [
        'days_ahead' => 7,
        'lead_hours' => 2,
        'slots' => ['08:00', '09:00', '10:00', '11:00', '12:00', '13:00', '14:00', '15:00', '16:00'],
    ],
];
