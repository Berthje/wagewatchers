<?php

declare(strict_types=1);

namespace App\Domain\Entries\Packs;

use App\Domain\Entries\Catalog;
use InvalidArgumentException;

/**
 * Frozen input vocabulary for the first BE and NL packs, also installed by
 * migration 010002. Publish a new version for a different valuation policy.
 */
final class LaunchPack
{
    public const string VERSION = '2026_12_28_1';

    public const string CURRENCY = 'EUR';

    public const string FROM = '1900-01-01';

    public const string REVIEWED = '2026-12-28';

    public const array COUNTRIES = ['BE', 'NL'];

    private const array STATUS = [
        'BE' => [
            'blue_collar' => ['Manual worker · Arbeider', 'Arbeider', 'Ouvrier', 'Arbeiter'],
            'white_collar' => ['White-collar employee · Bediende', 'Bediende', 'Employé', 'Angestellte'],
            'public_contract' => ['Contractual public employee', 'Contractueel overheidspersoneel', 'Agent public contractuel', 'Öffentlicher Dienst mit Arbeitsvertrag'],
            'public_statutory' => ['Statutory public employee', 'Statutair ambtenaar', 'Agent public statutaire', 'Verbeamteter öffentlicher Dienst'],
            'other' => ['Other employee status', 'Ander werknemersstatuut', 'Autre statut salarié', 'Anderer Beschäftigungsstatus'],
        ],
        'NL' => [
            'permanent' => ['Permanent contract', 'Vast contract', 'Contrat à durée indéterminée', 'Unbefristeter Vertrag'],
            'fixed_term' => ['Fixed-term contract', 'Tijdelijk contract', 'Contrat à durée déterminée', 'Befristeter Vertrag'],
            'agency' => ['Agency work', 'Uitzendkracht', 'Intérim', 'Zeitarbeit'],
            'on_call' => ['On-call contract', 'Oproepcontract', 'Contrat sur appel', 'Arbeit auf Abruf'],
            'public' => ['Public employee', 'Overheidspersoneel', 'Agent public', 'Öffentlicher Dienst'],
            'other' => ['Other employee status', 'Andere arbeidsvorm', 'Autre statut salarié', 'Anderer Beschäftigungsstatus'],
        ],
    ];

    private const array ENERGY = [
        'electric' => ['Electric', 'Elektrisch', 'Électrique', 'Elektro'],
        'hybrid' => ['Hybrid', 'Hybride', 'Hybride', 'Hybrid'],
        'petrol' => ['Petrol', 'Benzine', 'Essence', 'Benzin'],
        'diesel' => ['Diesel', 'Diesel', 'Diesel', 'Diesel'],
        'other' => ['Other', 'Andere', 'Autre', 'Sonstiges'],
    ];

    private const array CARD = [
        'none' => ['No card', 'Geen kaart', 'Sans carte', 'Keine Karte'],
        'domestic' => ['Domestic', 'Binnenland', 'Nationale', 'Inland'],
        'benelux' => ['Benelux', 'Benelux', 'Benelux', 'Benelux'],
        'europe' => ['Europe', 'Europa', 'Europe', 'Europa'],
    ];

    public static function options(string $country, int $locale): array
    {
        $benefits = [];
        foreach (self::definitions($country) as $code => [$labels, $category, $operation, $parameters]) {
            $fields = [];
            foreach ($parameters as $key => $field) {
                [$type, $names] = $field;
                $fields[$key] = ['type' => $type, 'label' => $names[$locale]];
                if ($type === 'choice') {
                    $fields[$key]['options'] = Catalog::labels($field[2], $locale);
                }
            }

            $benefits[$code] = [
                'label' => $labels[$locale],
                'category' => $category,
                'tracks' => ['employee'],
                'fields' => $fields,
            ];
        }

        $other = ['Other', 'Andere', 'Autre', 'Sonstige'][$locale];
        $forms = $country === 'BE'
            ? ['bv' => 'BV / SRL', 'commv' => 'CommV / SComm', 'nv' => 'NV / SA', 'vof' => 'VOF / SNC']
            : ['bv' => 'BV', 'nv' => 'NV', 'vof' => 'VOF', 'maatschap' => 'Maatschap'];

        return [
            'version' => self::VERSION,
            'currency' => self::CURRENCY,
            'status' => Catalog::labels(self::STATUS[$country], $locale),
            'legal_forms' => [
                'freelance_sole_trader' => [
                    'eenmanszaak' => $country === 'BE' ? 'Eenmanszaak / Entreprise individuelle' : 'Eenmanszaak',
                    'other' => $other,
                ],
                'freelance_company' => $forms + ['other' => $other],
            ],
            'benefits' => $benefits,
        ];
    }

    /** @return array<string,array{array,string,string,array}> Labels, category, valuation rule, typed fields. */
    public static function definitions(string $country): array
    {
        if (! in_array($country, self::COUNTRIES, true)) {
            throw new InvalidArgumentException('Unsupported pack.');
        }

        $gross = ['Gross paid per year', 'Bruto uitbetaald per jaar', 'Brut versé par an', 'Gezahlter Bruttobetrag pro Jahr'];
        $funded = ['Employer share per year', 'Werkgeversbijdrage per jaar', 'Part patronale par an', 'Arbeitgeberanteil pro Jahr'];
        $monthly = ['Amount reimbursed per month', 'Vergoeding per maand', 'Remboursement par mois', 'Erstattung pro Monat'];
        $annual = static fn (array $label, string $category, array $field): array => [
            $label, $category, 'annual', ['annual_amount' => ['money', $field]],
        ];
        $expense = static fn (array $label): array => [
            $label, 'expenses', 'exclude', ['monthly_amount' => ['money', $monthly]],
        ];

        $car = [
            $country === 'BE'
                ? ['Bedrijfswagen · Company car', 'Bedrijfswagen', 'Voiture de société', 'Firmenwagen']
                : ['Leaseauto · Company car', 'Leaseauto van de zaak', 'Leaseauto · Voiture de société', 'Leaseauto · Firmenwagen'],
            'mobility', 'monthly_cost',
            [
                'monthly_cost' => ['money', ['Monthly private-use cost to employer after your share, card included', 'Maandelijkse werkgeverskosten voor privégebruik na eigen bijdrage, inclusief kaart', 'Coût mensuel privé pour l’employeur après votre part, carte comprise', 'Monatskosten des Arbeitgebers für Privatnutzung nach Eigenanteil, inklusive Karte']],
                'energy' => ['choice', ['Power source', 'Aandrijving', 'Motorisation', 'Antrieb'], self::ENERGY],
                'card_scope' => ['choice', ['Fuel or charging card', 'Tank- of laadpas', 'Carte de carburant ou de recharge', 'Tank- oder Ladekarte'], self::CARD],
            ],
        ];
        $holiday = $annual(
            $country === 'BE'
                ? ['Vakantiegeld · Extra holiday pay', 'Extra vakantiegeld', 'Pécule de vacances supplémentaire', 'Zusätzliches Urlaubsgeld']
                : ['Vakantiegeld · Holiday pay outside IKB', 'Vakantiegeld buiten IKB', 'Vakantiegeld · Pécule hors IKB', 'Vakantiegeld · Urlaubsgeld außerhalb des IKB'],
            'cash', $gross,
        );
        $yearEnd = $annual(
            $country === 'BE'
                ? ['Eindejaarspremie · Year-end pay', 'Eindejaarspremie', 'Prime de fin d’année', 'Jahresendprämie']
                : ['13e maand · Year-end pay outside IKB', 'Eindejaarsuitkering buiten IKB', '13e mois hors IKB', '13. Monatsgehalt außerhalb des IKB'],
            'cash', $gross,
        );
        $pension = $annual(
            $country === 'BE'
                ? ['Groepsverzekering · Employer pension', 'Groepsverzekering voor pensioen', 'Assurance groupe pension', 'Gruppenversicherung für die Rente']
                : ['Pensioen · Employer pension', 'Werkgeverspensioen', 'Pensioen · Pension employeur', 'Pensioen · Betriebsrente'],
            'benefits', $funded,
        );
        $homeOffice = $expense(['Thuiswerkvergoeding · Home working', 'Thuiswerkvergoeding', 'Indemnité de télétravail', 'Homeoffice-Erstattung']);
        $budget = ['money', ['Annual budget', 'Jaarbudget', 'Budget annuel', 'Jahresbudget']];
        $local = $country === 'BE' ? [
            'meal_vouchers' => [
                ['Maaltijdcheques · Meal vouchers', 'Maaltijdcheques', 'Titres-repas', 'Essensgutscheine'],
                'benefits', 'per_voucher',
                [
                    'face_value' => ['money', ['Face value per voucher', 'Waarde per cheque', 'Valeur par titre', 'Nennwert je Gutschein']],
                    'employee_share' => ['money', ['Your share per voucher', 'Eigen bijdrage per cheque', 'Votre part par titre', 'Eigenanteil je Gutschein']],
                    'employer_share' => ['money', ['Employer share per voucher', 'Werkgeversbijdrage per cheque', 'Part patronale par titre', 'Arbeitgeberanteil je Gutschein']],
                    'count' => ['integer', ['Vouchers awarded per year', 'Toegekende cheques per jaar', 'Titres reçus par an', 'Erhaltene Gutscheine pro Jahr']],
                ],
            ],
            'company_car' => $car,
            'mobility_budget' => [
                ['Mobiliteitsbudget · Federal mobility budget', 'Federaal mobiliteitsbudget', 'Budget mobilité fédéral', 'Föderales Mobilitätsbudget'],
                'mobility', 'pillars',
                [
                    'annual_budget' => $budget,
                    'pillar_1' => ['money', ['Pillar 1 · Car cost per year including card', 'Pijler 1 · Jaarlijkse autokosten met kaart', 'Pilier 1 · Coût annuel de la voiture avec carte', 'Säule 1 · Jährliche Autokosten mit Karte']],
                    'pillar_2' => ['money', ['Pillar 2 · Travel or housing used per year', 'Pijler 2 · Jaarlijks besteed aan vervoer of wonen', 'Pilier 2 · Transport ou logement utilisé par an', 'Säule 2 · Jährlich genutzte Fahrt- oder Wohnkosten']],
                    'pillar_3' => ['money', ['Pillar 3 · Gross balance paid per year', 'Pijler 3 · Bruto uitbetaald saldo per jaar', 'Pilier 3 · Solde brut versé par an', 'Säule 3 · Ausgezahlter Bruttosaldo pro Jahr']],
                ],
            ],
            'year_end' => $yearEnd,
            'holiday_pay' => $holiday,
            'pension' => $pension,
            'eco_vouchers' => $annual(['Ecocheques · Eco vouchers', 'Ecocheques', 'Écochèques', 'Ökoschecks'], 'benefits', $funded),
            'home_office' => $homeOffice,
        ] : [
            'holiday_pay' => $holiday,
            'ikb' => [
                ['IKB · Personal choice budget', 'Individueel keuzebudget (IKB)', 'IKB · Budget individuel', 'IKB · Individuelles Wahlbudget'],
                'benefits', 'ikb',
                [
                    'annual_budget' => $budget,
                    'cash' => ['money', ['Gross cash paid per year', 'Bruto uitbetaling per jaar', 'Montant brut versé par an', 'Bruttoauszahlung pro Jahr']],
                    'leave' => ['money', ['Budget spent on leave per year', 'Per jaar besteed aan verlof', 'Budget annuel consacré aux congés', 'Jährlich für Urlaub aufgewendet']],
                    'other' => ['money', ['Other benefits delivered per year, counted here only', 'Andere ontvangen voordelen per jaar, alleen hier geteld', 'Autres avantages annuels reçus, comptés ici uniquement', 'Weitere jährliche Leistungen, nur hier erfasst']],
                    'unspent' => ['money', ['Unused balance for the year', 'Ongebruikt jaarsaldo', 'Solde annuel non utilisé', 'Ungenutztes Jahresbudget']],
                    'separate_extras' => ['boolean', ['Separate holiday and year-end amounts exclude IKB', 'Apart vakantiegeld en eindejaarsuitkering vallen buiten IKB', 'Les montants de vacances et de fin d’année séparés excluent l’IKB', 'Separates Urlaubs- und Jahresendgeld ist nicht im IKB enthalten']],
                ],
            ],
            'company_car' => $car,
            'pension' => $pension,
            'home_office' => $homeOffice,
            'year_end' => $yearEnd,
            'expat_allowance' => $expense(['Expatregeling · Expense allowance', 'Vergoeding expatregeling', 'Expatregeling · Indemnité de frais', 'Expatregeling · Kostenerstattung']),
        ];

        return $local + [
            'bonus' => $annual(['Bonus paid', 'Uitbetaalde bonus', 'Prime versée', 'Ausgezahlter Bonus'], 'cash', $gross),
            'commission' => $annual(['Commission paid', 'Uitbetaalde commissie', 'Commission versée', 'Ausgezahlte Provision'], 'cash', $gross),
            'insurance' => $annual(['Additional insurance', 'Aanvullende verzekeringen', 'Assurances complémentaires', 'Zusätzliche Versicherungen'], 'benefits', $funded),
            'equity' => $annual(
                ['Vested equity', 'Verworven aandelen', 'Actions acquises', 'Erworbene Anteile'],
                'benefits', ['Annual value at vesting, outside cash bonuses', 'Jaarwaarde bij verwerving buiten geldbonussen', 'Valeur annuelle à l’acquisition hors primes en espèces', 'Jahreswert bei Erwerb außerhalb von Barprämien'],
            ),
            'employer_bike' => $annual(
                ['Employer bike', 'Bedrijfsfiets', 'Vélo de société', 'Dienstrad'],
                'mobility', ['Employer top-up outside budgets per year', 'Extra werkgeversbijdrage buiten budgetten per jaar', 'Complément annuel de l’employeur hors budgets', 'Jährlicher Arbeitgeberzuschuss außerhalb von Budgets'],
            ),
            'commute' => $expense(['Commuting costs', 'Woon-werkvergoeding', 'Frais de trajet domicile-travail', 'Erstattung für den Arbeitsweg']),
            'expenses' => $expense(['Other expenses', 'Overige onkosten', 'Autres frais', 'Sonstige Auslagen']),
        ];
    }
}
