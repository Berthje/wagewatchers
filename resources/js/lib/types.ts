export const languages = { en: 'English', nl: 'Nederlands', fr: 'Français', de: 'Deutsch' } as const
export type Locale = keyof typeof languages
export type Labels = Record<string, string>
export type Track = 'employee' | 'freelance_sole_trader' | 'freelance_company' | 'stipend_fellowship' | 'regulated_fee' | 'student'
export type Option = { label: string, aliases?: string[] }
export type Country = {
    label: string, aliases: string[], currency: string, regions: Labels, provinces: Labels, parents: Labels,
    regionAliases?: Record<string, string[]>, provinceAliases?: Record<string, string[]>,
    centre?: [number, number], centres?: Record<string, [number, number]>,
    cities: Record<string, Option & { region: string, province?: string | null, centre?: [number, number] }>
}
export type BenefitField = { type: 'money' | 'decimal' | 'integer' | 'boolean' | 'choice', label: string, options?: Labels }
export type Benefit = { label: string, category: string, tracks: Track[], fields: Record<string, BenefitField>, local?: string, help?: string, excluded?: boolean }
export type Pack = {
    currency: string, version: string, scale: number, status: Labels, period: 'month' | 'year', hint: string, from: string, legal_forms: Record<string, Labels>, benefits: Record<string, Benefit>
}
export type Facet = 'family' | 'role' | 'experience' | 'hours_band' | 'weekly_hours' | 'region' | 'age' | 'education' | 'seniority' | 'sector' | 'status' | 'work_mode' | 'telework_days' | 'company_size' | 'benefit' | 'age_years' | 'experience_years' | 'province' | 'city' | 'study'
export type Catalog = {
    countries: Record<string, Country>, tracks: Record<Track, string>, packs: Record<string, Pack>,
    roles: Record<string, Option & { family: string }>, families: Labels, metrics: Labels, warnings: Labels,
    period: Labels, net_basis: Labels, basis: Labels, rate_unit: Labels
} & Record<Exclude<Facet, 'family' | 'role' | 'region' | 'benefit' | 'city' | 'province'>, Labels>
export type Filters = {
    country: string, track: Track, metric: string, include_outliers: boolean,
} & Partial<Record<Facet, string>>
export type Summary = {
    median_band?: [number, number],
    benefit_ranges?: Record<string, [number, number]>,
    typical?: Partial<Record<'experience'|'weekly_hours'|'age'|'telework_days', string>>,
    sample: string | null, p10: number | null, p25: number | null, p50: number | null,
    p75: number | null, p90: number | null, benefits: Record<string, number>, benefit_samples: Labels,
}
export type Report = Summary & {
    available: boolean, filters: Filters, release: string | null, period: { from: string, to: string } | null,
    track_metrics?: Partial<Record<Track, string>>,
    by_experience: Record<string, Summary>, options: Partial<Record<keyof Filters, (string | boolean)[]>>, alternatives: Filters[],
}
export type Groups = Record<string, Summary & { filters: Filters }>
export type PageData = {
    locale: Locale, catalog: Catalog, preview: boolean, site: string, primary: string, currentMonth: string,
    post_benefits?: string[],
    edition: number | null, editionEndsAt: number | null, trackMetrics: Record<Track, string[]>,
}
export type Value = string | number | boolean
export type BenefitAnswer = { present: boolean } & Record<string, Value>
export type Degree = { education: string, study?: string }
export type Input = {
    country: string, track: Track, effective_month: string, benefits: Record<string, BenefitAnswer>
} & Partial<Record<'role' | 'experience' | 'age' | 'education' | 'seniority' | 'status' | 'sector' | 'company_size' |
    'age_years' | 'experience_years' | 'study' | 'region' | 'province' | 'city' | 'work_mode' | 'raw_title' | 'company_name' | 'notes' | 'legal_form' | 'period' |
    'gross' | 'net_basis' | 'net_amount' | 'included_expenses' | 'included_mobility' | 'included_other' |
    'rate' | 'rate_unit' | 'turnover' | 'award' | 'basis' | 'weekly_hours' | 'full_time_hours' |
    'hours_per_day' | 'billable_days' | 'leave_days' | 'adv_days' | 'commute_km' | 'commute_minutes' |
    'agreement' | 'pay_scale' | 'working_days' | 'remote_days' | 'telework_days' | 'director_gross_month' | 'work_life', string>> &
    { package_complete?: boolean, additional_degrees?: Degree[], [k: string]: Value | Record<string, BenefitAnswer> | Degree[] | undefined }
export type Preview = {
    input: Input, warnings: string[], metrics: Labels,
    receipt?: { basis: string, amount: string | null, deductions: Labels, net: string | null } | null,
    breakdown: { components: Labels, unpriced: string[], excluded: string[], known_tc_year?: string,
        gross_cash_year?: string, revenue_scenario?: string },
}
export type Entry = Preview & {
    series_id: string, observation_id: string, revision: number, outside_metrics?: string[],
    access: { mode: 'owner' | 'temporary', fresh_until: string | null, expires_at: string | null, remembered_until: string | null }
}
