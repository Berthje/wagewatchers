import type { Catalog, Entry, Labels } from './types'
import { formatMoney, shortBenefit } from './ui'

const headings = {
    en: ['Personal background', 'Employer', 'Role and hours', 'Pay and benefits', 'Journey to work', 'What I’d like to know'],
    nl: ['Persoonlijke gegevens', 'Werkgever', 'Functie en uren', 'Loon en voordelen', 'Woon-werkverkeer', 'Mijn vraag'],
}
const language = {
    en: {
        unknown: 'Withheld', level: 'Experience', size: 'Staff', work: 'hours a week', other: 'Other work arrangement',
        separate: 'Paid separately from ordinary net salary in the same transfer',
        included_expenses: 'Expenses and allowances', included_other: 'One-off and other extras', included_mobility: 'Mobility payment',
        side: 'This is a non-employee arrangement. The standard salary template only partly applies.',
        ask: 'How does this compare with similar work and experience?', approx: 'about',
    },
    nl: {
        unknown: 'Niet gedeeld', level: 'Ervaring', size: 'Medewerkers', work: 'uur per week', other: 'Andere werkvorm',
        separate: 'Bovenop het gewone nettoloon in dezelfde storting',
        included_expenses: 'Kosten en vergoedingen', included_other: 'Eenmalige en andere extra’s', included_mobility: 'Uitbetaling mobiliteit',
        side: 'Dit is geen gewone werknemersregeling. Het loonsjabloon is maar deels van toepassing.',
        ask: 'Hoe verhoudt dit zich tot vergelijkbaar werk met evenveel ervaring?', approx: 'ongeveer',
    },
}
function safe(text: string) {
    return text.replace(/[\n\r]+/g,' ').replace(/([\\`*_[\]()#>~|])/g,'\\$1')
}

/** Use controlled labels only. Private free text and precise locations never enter the export. */
export function markdown(entry: Entry, c: Catalog, locale: 'nl'|'en', demographics: boolean) {
    const { input, receipt, metrics } = entry
    const l = language[locale]
    const section = (number: number, rows: (string|undefined|false)[]) => {
        const list = rows.filter((s): s is string => Boolean(s))
        return '**'+number+'. '+headings[locale][number-1]+'**\n\n'+(list.length ? list : [l.unknown]).map(text => '- '+safe(text)).join('\n')
    }
    const estimate = (raw: number, step: number) => {
        const rounded = Math.round(raw / step) * step
        return rounded ? l.approx+' '+formatMoney(rounded,locale) : '< '+formatMoney(step,locale)
    }
    const role = c.roles[input.role || '']?.label || l.other
    const country = c.countries[input.country]
    const title = '# ' + safe(role) + ' · ' + safe(country.label)
    const pay = Object.entries(metrics).flatMap(([k, v]) => {
        if (!c.metrics[k] || ['gross_fte_month','tc_without_mobility_year'].includes(k) ||
            (k === 'gross_year' && metrics.gross_month) || (k === 'net_year' && metrics.net_month)) return []
        const step = k.endsWith('year') || k === 'annual_revenue' ? 1000 : k.includes('hour') ? 1 : k === 'day_rate' || k === 'fee_case' ? 25 : 50
        return [c.metrics[k]+' · '+estimate(Number(v),step)]
    })
    for (const k of ['included_expenses','included_mobility','included_other'] as const) {
        const amount = Number(receipt?.deductions[k])
        if (receipt?.basis === 'deposit' && amount > 0) {
            pay.push(l[k] + ' · ' + estimate(amount,25) + ' (' + l.separate + ')')
        }
    }
    const employer = [input.sector && c.sector[input.sector], input.company_size && l.size+' · '+c.company_size[input.company_size]]
    const benefits = Object.entries(input.benefits || {}).flatMap(([code, answer]) => {
        const benefit = c.packs[input.country].benefits[code]
        return benefit && answer.present ? [shortBenefit(benefit.label)] : []
    })
    if (benefits.length) pay.push(benefits.join(', '))
    return [
        title,
        section(1, [
            demographics && input.age && input.age !== 'withheld' && c.age[input.age],
            demographics && input.education && input.education !== 'withheld' && c.education[input.education],
            input.experience && l.level+' · '+c.experience[input.experience],
        ]),
        section(2, employer),
        section(3,[role+' · '+c.tracks[input.track],
            input.weekly_hours && Math.round(Number(input.weekly_hours))+' '+l.work,
            input.track !== 'employee' && l.side]),
        section(4, pay),
        section(5,[input.region && input.region !== 'country_only' && country.regions[input.region],
            input.work_mode && c.work_mode[input.work_mode]]),
        section(6,[l.ask]),
    ].join('\n\n')
}
