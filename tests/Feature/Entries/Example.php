<?php

declare(strict_types=1);

namespace Tests\Feature\Entries;

/** Entirely synthetic, explicit examples without ownership or consent material. */
final class Example
{
    public const array PROFILE = [
        'country' => 'BE',
        'role' => 'process_operator',
        'experience' => '6_10',
        'age' => '25_34',
        'education' => 'vocational',
        'region' => 'flanders',
        'city' => 'antwerp',
        'effective_month' => '2026-03',
    ];

    public const array EMPLOYEE = self::PROFILE + [
        'track' => 'employee',
        'gross' => '4000',
        'period' => 'month',
        'weekly_hours' => '38',
        'full_time_hours' => '38',
    ];

    public const array DEPOSIT = [
        'net_basis' => 'deposit',
        'net_amount' => '3100',
        'included_expenses' => '100',
        'included_mobility' => '300',
        'included_other' => '0',
    ];

    public const array PACKAGE = self::EMPLOYEE + self::DEPOSIT + [
        'seniority' => 'senior',
        'sector' => 'manufacturing',
        'status' => 'blue_collar',
        'work_mode' => 'onsite',
        'company_size' => '250_999',
        'raw_title' => 'Illustrative title',
        'company_name' => 'Fictional employer',
        'notes' => 'Private note, for testing',
        'leave_days' => '24.5',
        'adv_days' => '12',
        'commute_km' => '4.75',
        'commute_minutes' => 12,
        'package_complete' => true,
        'benefits' => [
            'company_car' => ['present' => true, 'monthly_cost' => '600', 'energy' => 'electric', 'card_scope' => 'benelux'],
            'meal_vouchers' => ['present' => true, 'face_value' => '10', 'employee_share' => '1.09', 'count' => 200],
            'holiday_pay' => ['present' => true, 'annual_amount' => '3680'],
            'year_end' => ['present' => true, 'annual_amount' => '4000'],
            'bonus' => ['present' => true, 'annual_amount' => '2000'],
            'pension' => ['present' => true, 'annual_amount' => '1200'],
            'expenses' => ['present' => true, 'monthly_amount' => '100'],
            'insurance' => ['present' => false],
        ],
    ];
}
