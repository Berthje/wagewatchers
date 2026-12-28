<?php

declare(strict_types=1);

namespace App\Domain\Entries\Packs;

use App\Domain\Entries\Catalog;
use App\Domain\Entries\Catalog\Locations;
use InvalidArgumentException;
use LogicException;

/** Dated input and pricing definitions. Never edit a deployed version in place. */
final class MarketPack
{
    public const string VERSION = '2026_12_28_2';

    public const string REVIEWED = '2026-12-28';

    public static function countries(): array
    {
        return array_keys(Locations::markets());
    }

    public static function currency(string $iso): string
    {
        return Locations::markets()[$iso]['currency'] ?? throw new InvalidArgumentException('Unknown country.');
    }

    public static function from(string $iso): string
    {
        return $iso === 'BG' ? '2026-01-01' : LaunchPack::FROM;
    }

    /** Denomination steps for rounding and unusual-unit prompts only. Never exchange rates. */
    public static function scale(string $iso): int
    {
        return match (self::currency($iso)) {
            'AZN', 'BAM', 'BYN', 'GEL' => 2,
            'PLN', 'RON' => 5,
            'DKK', 'NOK', 'SEK' => 10,
            'CZK', 'MDL' => 20,
            'MKD', 'TRY', 'UAH' => 50,
            'ALL', 'ISK', 'RSD', 'RUB' => 100,
            'AMD', 'HUF', 'KZT' => 500,
            default => 1,
        };
    }

    public static function source(string $country): ?array
    {
        static $cache = [];
        if (in_array($country, LaunchPack::COUNTRIES, true)) {
            return null;
        }
        if (! isset($cache[$country])) {
            $currency = self::currency($country);
            $market = json_decode(file_get_contents(dirname(__DIR__, 4).'/resources/markets/'.$country.'.json'), true, flags: JSON_THROW_ON_ERROR);
            if ($market['country'] !== $country || $market['currency'] !== $currency
                || ! in_array($market['period'], ['month', 'year'], true)) {
                throw new LogicException('Invalid country or pay convention in '.$country);
            }
            $market['benefits'] = array_column($market['benefits'], null, 'key');
            $cache[$country] = $market;
        }

        return $cache[$country];
    }

    public static function definitions(string $country): array
    {
        $market = self::source($country);
        if ($market === null) {
            $benefits = LaunchPack::definitions($country);
        } else {
            $common = LaunchPack::definitions('NL');
            $car = $common['company_car'];
            $car[0] = ['Company car', 'Bedrijfswagen', 'Voiture de société', 'Firmenwagen'];
            unset($car[3]['card_scope'][2]['benelux']);
            $pension = $common['pension'];
            $pension[0] = ['Employer pension top-up', 'Aanvullend werkgeverspensioen', 'Retraite complémentaire employeur', 'Zusätzliche Betriebsrente'];
            $benefits = [];
            foreach ($market['benefits'] as $key => $line) {
                $benefits[$key] = match ($line['kind']) {
                    'cash' => [$line['labels'], 'cash', 'annual', $common['bonus'][3]],
                    'funded' => [$line['labels'], 'benefits', 'annual', $pension[3]],
                    'mobility' => [$line['labels'], 'mobility', 'annual', $pension[3]],
                    'expense' => [$line['labels'], 'expenses', 'exclude', $common['expenses'][3]],
                    'context' => [$line['labels'], 'benefits', 'exclude', []],
                };
            }
            $benefits += [
                'bonus' => $common['bonus'], 'commission' => $common['commission'],
                'pension' => $pension, 'insurance' => $common['insurance'], 'company_car' => $car,
                'employer_bike' => $common['employer_bike'], 'commute' => $common['commute'],
                'expenses' => $common['expenses'],
            ];
        }
        $benefits['equity'] = [
            ['Shares and RSUs', 'Aandelen en RSU’s', 'Actions et RSU', 'Aktien und RSUs'],
            'benefits', 'annual', [
                'annual_amount' => ['money', ['Value at vesting this year', 'Waarde bij verwerving dit jaar', 'Valeur à l’acquisition cette année', 'Wert bei Zuteilung in diesem Jahr']],
                'units' => ['decimal', ['Shares vested', 'Verworven aandelen', 'Actions acquises', 'Erworbene Aktien']],
            ],
        ];

        return $benefits + [
            'stock_options' => [
                ['Stock options', 'Aandelenopties', 'Options sur actions', 'Aktienoptionen'],
                'benefits', 'annual', [
                    'annual_amount' => ['money', ['Gain at exercise this year', 'Voordeel bij uitoefening dit jaar', 'Gain à la levée cette année', 'Vorteil bei Ausübung in diesem Jahr']],
                    'units' => ['decimal', ['Options exercised', 'Uitgeoefende opties', 'Options exercées', 'Ausgeübte Optionen']],
                ],
            ],
            'share_purchase' => [
                ['Employee share purchase plan (ESPP)', 'Aandelenkoopplan (ESPP)', 'Plan d’achat d’actions (ESPP)', 'Aktienkaufplan (ESPP)'],
                'benefits', 'annual', [
                    'annual_amount' => ['money', ['Employer discount or match per year', 'Jaarlijkse werkgeverskorting of bijdrage', 'Réduction ou abondement annuel de l’employeur', 'Jährlicher Rabatt oder Zuschuss des Arbeitgebers']],
                ],
            ],
            'future_equity' => [
                ['Outstanding stock grants', 'Openstaande aandelentoekenningen', 'Attributions d’actions en attente', 'Ausstehende Aktienzusagen'],
                'benefits', 'exclude', [
                    'grant' => ['money', ['Estimated outstanding value', 'Geschatte openstaande waarde', 'Valeur estimée en attente', 'Geschätzter ausstehender Wert']],
                    'years' => ['decimal', ['Years left to vest', 'Resterende jaren tot verwerving', 'Années avant acquisition', 'Jahre bis zur Übertragung']],
                ],
            ],
        ];
    }

    public static function options(string $country, int $locale): array
    {
        $market = self::source($country);
        $options = LaunchPack::options($market ? 'NL' : $country, $locale);
        $options['currency'] = self::currency($country);
        $options['version'] = self::VERSION;
        $options['scale'] = self::scale($country);
        $options['period'] = $market['period'] ?? 'month';
        $options['from'] = substr(self::from($country), 0, 7);
        $options['hint'] = $market['pay_hint'][$locale] ?? [
            'Use your regular gross pay. Add any separate holiday and year-end pay once under benefits.',
            'Gebruik je gewone brutoloon. Vul apart vakantiegeld en de eindejaarspremie één keer in bij voordelen.',
            'Indiquez le brut habituel. Ajoutez une seule fois les primes de vacances et de fin d’année dans les avantages.',
            'Gib dein reguläres Bruttogehalt ein. Erfasse separates Urlaubs- und Weihnachtsgeld einmal bei den Extras.',
        ][$locale];
        if ($market !== null) {
            $other = ['Other', 'Andere', 'Autre', 'Sonstige'][$locale];
            foreach (['freelance_sole_trader' => 'sole', 'freelance_company' => 'company'] as $track => $key) {
                $forms = [];
                foreach ($market[$key] as $i => $form) {
                    $forms[strtolower($country).'_'.$key.'_'.($i + 1)] = $form;
                }
                $options['legal_forms'][$track] = $forms + ['other' => $other];
            }
        }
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

            $local = $market['benefits'][$code] ?? null;
            $benefits[$code] = [
                'label' => $labels[$locale], 'category' => $category, 'tracks' => ['employee'], 'fields' => $fields,
                'excluded' => $operation === 'exclude',
                'local' => $local['local'] ?? null,
                'help' => $local['help'][$locale] ?? self::EXPLAIN[$code][$locale] ?? null,
            ];
        }
        if ($market === null) {
            $benefits['expenses']['label'] = [
                'Onkostenvergoeding · Other net allowances', 'Overige netto-onkostenvergoedingen',
                'Autres indemnités nettes de frais', 'Weitere Netto-Aufwandsentschädigungen',
            ][$locale];
        }
        if ($country !== 'BE') {
            $benefits['company_car']['help'] = [
                'Use the monthly cost of private use. Deduct your own payments and any salary sacrifice already in base pay. Leave blank if you only know the taxable value.',
                'Trek van de maandkosten voor privégebruik je eigen bijdrage en het ingeruilde loon dat al in je basisloon zit af. Laat leeg als je enkel de belastbare waarde kent.',
                'Déduisez du coût mensuel de l’usage privé vos versements et le salaire converti déjà inclus dans le brut. Laissez vide si vous ne connaissez que la valeur imposable.',
                'Gib die Monatskosten für Privatnutzung nach Abzug deines Eigenanteils an. Dazu zählt auch im Grundgehalt erfasster Gehaltsverzicht. Lass das Feld leer, wenn du nur den Steuerwert kennst.',
            ][$locale];
        }
        // Display a period-independent caption for a backdated entry.
        $benefits['equity']['fields']['annual_amount']['label'] = [
            'Value at vesting in the pay year', 'Waarde bij verwerving in het loonjaar',
            'Valeur à l’acquisition dans l’année de paie', 'Wert bei Übertragung im ausgewählten Jahr',
        ][$locale];
        $benefits['stock_options']['fields']['annual_amount']['label'] = [
            'Gain at exercise in the pay year', 'Voordeel bij uitoefening in het loonjaar',
            'Gain à la levée dans l’année de paie', 'Vorteil bei Ausübung im ausgewählten Jahr',
        ][$locale];
        $options['benefits'] = $benefits;

        return $options;
    }

    private const array EXPLAIN = [
        'equity' => [
            'For direct share awards and RSUs, use the market value at vesting before tax, less your contribution. Enter options and share purchases separately.',
            'Gebruik voor rechtstreeks toegekende aandelen en RSU’s de marktwaarde bij verwerving vóór belasting, min je eigen bijdrage. Vul opties en aandelenaankopen apart in.',
            'Pour les actions attribuées directement et les RSU, indiquez la valeur de marché à l’acquisition définitive avant impôt, moins votre apport. Déclarez séparément les options et les achats d’actions.',
            'Nutze für direkt zugeteilte Aktien und RSUs den Marktwert bei Übertragung vor Steuern abzüglich deines Eigenanteils. Erfasse Optionen und Aktienkäufe getrennt.',
        ],
        'stock_options' => [
            'For each exercise, multiply the gain per share (market price less strike price) by the number exercised. Add the gains and count the shares only here.',
            'Vermenigvuldig bij elke uitoefening de winst per aandeel (koers min uitoefenprijs) met het aantal uitgeoefende opties. Tel de winsten op en tel de aandelen alleen hier mee.',
            'À chaque levée, multipliez le gain par action (cours moins prix d’exercice) par le nombre d’options levées. Additionnez les gains et comptez les actions uniquement ici.',
            'Multipliziere bei jeder Ausübung den Gewinn je Aktie (Kurs minus Ausübungspreis) mit der Anzahl ausgeübter Optionen. Addiere die Gewinne und zähle die Aktien nur hier.',
        ],
        'share_purchase' => [
            'Enter only the employer discount or match. Exclude your savings and any contribution already listed under a savings plan or bonus.',
            'Vul alleen de korting of bijdrage van je werkgever in. Laat je eigen inleg en bedragen die al bij een spaarplan of bonus staan weg.',
            'Indiquez uniquement la réduction ou l’abondement de l’employeur. Excluez votre apport et les montants déjà déclarés dans un plan d’épargne ou une prime.',
            'Gib nur den Rabatt oder Zuschuss des Arbeitgebers an. Lass eigene Einzahlungen und bereits als Sparleistung oder Bonus erfasste Beträge weg.',
        ],
        'future_equity' => [
            'Record grants still waiting to vest and options you have yet to exercise. These estimates stay out of total compensation.',
            'Noteer nog te verwerven aandelen en nog niet uitgeoefende opties. Deze schattingen tellen niet mee voor je totaalpakket.',
            'Indiquez les actions à acquérir et les options non exercées. Ces estimations sont exclues de la rémunération totale.',
            'Erfasse noch ausstehende Aktien und nicht ausgeübte Optionen. Diese Schätzungen zählen nicht zur Gesamtvergütung.',
        ],
        'expenses' => [
            'Report reimbursements separately. They do not increase salary or total compensation.',
            'Vermeld kostenvergoedingen apart. Ze tellen niet mee als loon of voor je totaalpakket.',
            'Séparez les frais remboursés. Ils sont exclus du salaire et de la rémunération totale.',
            'Gib Erstattungen separat an. Sie zählen weder zum Gehalt noch zur Gesamtvergütung.',
        ],
        'company_car' => [
            'Use your employer’s cost for private use after your contribution. If the car is in a mobility budget, we count it there only.',
            'Vul de werkgeverskosten voor privégebruik na je eigen bijdrage in. Binnen een mobiliteitsbudget tellen we de wagen alleen daar mee.',
            'Indiquez le coût privé pour l’employeur après votre part. Une voiture dans le budget mobilité ne compte que dans ce budget.',
            'Gib die Kosten für die Privatnutzung nach Eigenanteil an. Ein Auto im Mobilitätsbudget wird nur dort berücksichtigt.',
        ],
        'employer_bike' => [
            'Count only the employer top-up outside other budgets. Leave out your own payments and any salary exchanged for the bike.',
            'Tel alleen de extra werkgeversbijdrage buiten andere budgetten mee. Laat je eigen bijdrage en ingeruild loon voor de fiets weg.',
            'Comptez uniquement le complément de l’employeur hors autres budgets. Excluez vos versements et la part de salaire convertie pour le vélo.',
            'Zähle nur den Arbeitgeberzuschuss außerhalb anderer Budgets. Lass eigene Zahlungen und für das Rad umgewandeltes Gehalt weg.',
        ],
        'pension' => [
            'Enter the additional contribution from your employer. Exclude your own payroll deduction and mandatory public contributions.',
            'Vul de aanvullende werkgeversbijdrage in. Laat je eigen inhouding en wettelijke sociale bijdragen weg.',
            'Saisissez la cotisation complémentaire de l’employeur. Excluez vos retenues et les cotisations publiques obligatoires.',
            'Gib die Zusatzleistung des Arbeitgebers ein. Lass eigene Abzüge und gesetzliche Pflichtbeiträge weg.',
        ],
        'bonus' => [
            'Add gross cash bonuses paid in the selected year. Leave out targets and any amounts reported in another field.',
            'Tel in het gekozen jaar uitbetaalde brutobonussen op. Laat streefbedragen en elders vermelde bedragen weg.',
            'Additionnez les primes brutes versées dans l’année choisie. Excluez les objectifs et montants déjà saisis.',
            'Addiere die ausgezahlten Bruttoboni dieses Jahres. Lass Zielwerte und schon erfasste Beträge weg.',
        ],
    ];
}
