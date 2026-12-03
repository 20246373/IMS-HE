<?php

namespace App\Support;

use Illuminate\Http\Request;

// Single place that knows where we deliver (config/delivery.php) and how an address is validated and written out.
class DeliveryArea
{
    public static function tree(): array
    {
        return config('delivery.areas');
    }

    public static function contains(?string $region, ?string $province, ?string $city, ?string $barangay): bool
    {
        return in_array($barangay, self::tree()[$region][$province][$city] ?? [], true);
    }

    /** Validation rules for the address picker. The barangay rule checks the whole chain against the allowed list. */
    public static function rules(Request $request): array
    {
        return [
            'street' => ['required', 'string', 'max:100'],
            'region' => ['required', 'string'],
            'province' => ['required', 'string'],
            'city' => ['required', 'string'],
            'barangay' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                if (! self::contains($request->input('region'), $request->input('province'), $request->input('city'), (string) $value)) {
                    $fail(config('delivery.message'));
                }
            }],
        ];
    }

    /** The structured parts plus the one-line text that the rest of the system (orders, receipts) already uses. */
    public static function fields(array $data): array
    {
        $street = trim($data['street']);

        return [
            'street' => $street,
            'barangay' => $data['barangay'],
            'city' => $data['city'],
            'province' => $data['province'],
            'region' => $data['region'],
            'address' => "{$street}, Brgy. {$data['barangay']}, {$data['city']}, {$data['province']}",
        ];
    }
}
