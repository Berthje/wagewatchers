<?php

declare(strict_types=1);

namespace App\Domain\Entries\Storage;

/** Typed input boundaries shared by the entry writer and the private history reader. */
final class EntryColumns
{
    public const array DIMENSIONS = [
        'region', 'city', 'role', 'experience', 'age', 'education', 'seniority',
        'sector', 'status', 'work_mode', 'company_size',
    ];

    public const array PROFILE = [
        ...self::DIMENSIONS, 'age_years', 'experience_years', 'study', 'province', 'leave_days', 'adv_days', 'commute_km', 'commute_minutes',
    ];

    public const array TABLES = [
        'employee' => 'employee_pay',
        'freelance_sole_trader' => 'business_pay',
        'freelance_company' => 'business_pay',
        'stipend_fellowship' => 'award_pay',
        'regulated_fee' => 'professional_pay',
        'student' => 'student_pay',
    ];

    public const array PAY = [
        'employee_pay' => ['period', 'gross', 'weekly_hours', 'full_time_hours', 'package_complete'],
        'business_pay' => ['rate', 'rate_unit', 'hours_per_day', 'billable_days', 'turnover', 'legal_form'],
        'award_pay' => ['award', 'basis'],
        'professional_pay' => ['rate', 'rate_unit'],
        'student_pay' => ['rate', 'basis'],
    ];

    public const array BREAKDOWN = ['known_tc_year', 'gross_cash_year', 'revenue_scenario'];

    public const array COMPONENT_VALUES = [
        'money' => 'decimal_value',
        'decimal' => 'decimal_value',
        'integer' => 'integer_value',
        'boolean' => 'boolean_value',
        'choice' => 'option_code',
    ];
}
