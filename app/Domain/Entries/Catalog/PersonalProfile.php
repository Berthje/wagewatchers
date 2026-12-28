<?php

declare(strict_types=1);

namespace App\Domain\Entries\Catalog;

final class PersonalProfile
{
    /** Upper inclusive boundary of each public range. */
    public const array EXPERIENCE = [
        '0_2' => 2, '3_5' => 5, '6_10' => 10, '11_14' => 14, '15_19' => 19,
        '20_24' => 24, '25_29' => 29, '30_34' => 34, '35_39' => 39, '40_plus' => 110,
    ];

    public const array AGES = [
        'under_25' => 24, '25_34' => 34, '35_44' => 44, '45_54' => 54, '55_plus' => 120,
    ];

    public const array STUDIES = [
        'arts' => ['Arts & design', 'Kunst en ontwerp', 'Arts et design', 'Kunst und Design'],
        'architecture' => ['Architecture', 'Architectuur', 'Architecture', 'Architektur'],
        'business' => ['Business & management', 'Bedrijfskunde en management', 'Gestion et management', 'Betriebswirtschaft und Management'],
        'computing' => ['Computer science & IT', 'Informatica en IT', 'Informatique', 'Informatik und IT'],
        'data' => ['Data science & AI', 'Datawetenschap en AI', 'Science des données et IA', 'Datenwissenschaft und KI'],
        'economics' => ['Economics', 'Economie', 'Économie', 'Volkswirtschaft'],
        'education' => ['Teaching & education', 'Onderwijs en pedagogiek', 'Enseignement et pédagogie', 'Lehramt und Pädagogik'],
        'engineering' => ['Engineering', 'Ingenieurswetenschappen', 'Ingénierie', 'Ingenieurwesen'],
        'finance' => ['Finance & accounting', 'Financiën en boekhouding', 'Finance et comptabilité', 'Finanzen und Rechnungswesen'],
        'health' => ['Health & nursing', 'Gezondheid en verpleegkunde', 'Santé et soins infirmiers', 'Gesundheit und Pflege'],
        'humanities' => ['Humanities & languages', 'Letteren en talen', 'Lettres et langues', 'Geisteswissenschaften und Sprachen'],
        'law' => ['Law', 'Rechten', 'Droit', 'Recht'],
        'life_sciences' => ['Life sciences & biotechnology', 'Biowetenschappen en biotechnologie', 'Sciences de la vie et biotechnologies', 'Biowissenschaften und Biotechnologie'],
        'marketing' => ['Marketing & communication', 'Marketing en communicatie', 'Marketing et communication', 'Marketing und Kommunikation'],
        'maths' => ['Mathematics & statistics', 'Wiskunde en statistiek', 'Mathématiques et statistiques', 'Mathematik und Statistik'],
        'medicine' => ['Medicine & dentistry', 'Geneeskunde en tandheelkunde', 'Médecine et dentisterie', 'Medizin und Zahnmedizin'],
        'pharmacy' => ['Pharmacy', 'Farmacie', 'Pharmacie', 'Pharmazie'],
        'psychology' => ['Psychology', 'Psychologie', 'Psychologie', 'Psychologie'],
        'sciences' => ['Natural sciences', 'Natuurwetenschappen', 'Sciences naturelles', 'Naturwissenschaften'],
        'social_sciences' => ['Social sciences', 'Sociale wetenschappen', 'Sciences sociales', 'Sozialwissenschaften'],
        'trades' => ['Technical trades', 'Technische beroepen', 'Métiers techniques', 'Technische Berufe'],
        'agriculture' => ['Agriculture & environment', 'Landbouw en milieu', 'Agriculture et environnement', 'Landwirtschaft und Umwelt'],
        'services' => ['Services & hospitality', 'Dienstverlening en horeca', 'Services et hôtellerie', 'Dienstleistung und Gastgewerbe'],
        'transport' => ['Transport & logistics', 'Transport en logistiek', 'Transport et logistique', 'Transport und Logistik'],
    ];

    public static function band(int $value, array $ranges): string
    {
        foreach ($ranges as $name => $end) {
            if ($value <= $end) {
                return $name;
            }
        }

        throw new \OutOfRangeException('No matching range.');
    }

    public static function exact(int $low, int $high, int $locale): array
    {
        $labels = [];
        foreach (range($low, $high) as $years) {
            $unit = $years === 1 ? ['year', 'jaar', 'an', 'Jahr'] : ['years', 'jaar', 'ans', 'Jahre'];
            $labels['y'.$years] = $years.' '.$unit[$locale];
        }

        return $labels;
    }
}
