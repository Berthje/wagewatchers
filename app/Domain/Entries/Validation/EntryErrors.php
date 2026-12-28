<?php

declare(strict_types=1);

namespace App\Domain\Entries\Validation;

use App\Domain\Entries\Catalog;
use Illuminate\Validation\ValidationException;

/** Messages never interpolate an untrusted key, salary, identifier or private text. */
final class EntryErrors
{
    private const array MESSAGES = [
        'required' => ['Complete this field.', 'Vul dit veld in.', 'Complétez ce champ.', 'Bitte fülle dieses Feld aus.'],
        'choice' => ['Choose one of the available options.', 'Kies een van de beschikbare opties.', 'Choisissez l’une des options proposées.', 'Bitte wähle eine verfügbare Option.'],
        'month' => ['Choose a valid pay month up to the current month.', 'Kies een geldige loonmaand tot en met de huidige maand.', 'Choisissez un mois de paie valide, au plus tard le mois en cours.', 'Wähle einen gültigen Lohnmonat bis einschließlich des aktuellen Monats.'],
        'city' => ['Select a city in this region or leave the city blank.', 'Kies een stad in deze regio of laat de stad leeg.', 'Choisissez une ville de cette région ou laissez ce champ vide.', 'Wähle einen Ort in dieser Region oder lass das Feld leer.'],
        'money' => ['Enter an amount with up to two decimal places.', 'Vul een bedrag in met maximaal twee decimalen.', 'Saisissez un montant avec deux décimales au maximum.', 'Gib einen Betrag mit höchstens zwei Nachkommastellen ein.'],
        'number' => ['Enter a number with up to two decimal places.', 'Vul een getal in met maximaal twee decimalen.', 'Saisissez un nombre avec deux décimales au maximum.', 'Gib eine Zahl mit höchstens zwei Nachkommastellen ein.'],
        'integer' => ['Enter a whole number.', 'Vul een geheel getal in.', 'Saisissez un nombre entier.', 'Bitte gib eine ganze Zahl ein.'],
        'days_pair' => ['Enter both working days and remote days, or leave both blank.', 'Vul zowel de werkdagen als de telewerkdagen in of laat beide velden leeg.', 'Indiquez les jours travaillés et les jours de télétravail ou laissez les deux champs vides.', 'Gib Arbeitstage und mobile Arbeitstage an oder lass beide Felder leer.'],
        'remote_days' => ['Remote days cannot exceed working days.', 'Het aantal telewerkdagen mag niet hoger zijn dan het aantal werkdagen.', 'Le nombre de jours de télétravail ne peut pas dépasser le nombre de jours travaillés.', 'Die Zahl der mobilen Arbeitstage darf die Zahl der Arbeitstage nicht übersteigen.'],
        'telework_mismatch' => ['Check that both answers use the same number of days at home.', 'Controleer of beide antwoorden hetzelfde aantal thuiswerkdagen vermelden.', 'Vérifiez que les deux réponses indiquent le même nombre de jours à domicile.', 'Prüfe, ob beide Angaben zu den Tagen im Homeoffice übereinstimmen.'],
        'work_life' => ['Choose a whole number from 1 to 5.', 'Kies een geheel getal van 1 tot en met 5.', 'Choisissez un nombre entier de 1 à 5.', 'Wähle eine ganze Zahl von 1 bis 5.'],
        'positive' => ['Enter a value greater than zero.', 'Vul een waarde groter dan nul in.', 'Saisissez une valeur supérieure à zéro.', 'Gib einen Wert größer als null ein.'],
        'adult_age' => ['Enter an age from 18 to 120 or keep it private.', 'Vul een leeftijd in van 18 tot 120 of houd deze privé.', 'Indiquez un âge entre 18 et 120 ans ou gardez-le privé.', 'Gib ein Alter von 18 bis 120 Jahren an oder behalte es für dich.'],
        'years_age' => ['Experience cannot exceed age.', 'Ervaring kan niet langer zijn dan je leeftijd.', 'L’expérience ne peut pas dépasser l’âge.', 'Die Berufserfahrung kann das Alter nicht übersteigen.'],
        'range' => ['Check the amount and its unit. It exceeds the available range.', 'Controleer het bedrag en de eenheid. De waarde is te hoog.', 'Vérifiez la valeur et son unité. Elle dépasse la limite possible.', 'Prüfe Wert und Einheit. Der Wert liegt über dem möglichen Bereich.'],
        'boolean' => ['Choose yes or no.', 'Kies ja of nee.', 'Choisissez oui ou non.', 'Bitte wähle Ja oder Nein.'],
        'text' => ['Enter valid text without special control characters.', 'Vul geldige tekst in zonder stuurtekens.', 'Saisissez un texte valide sans caractères de contrôle.', 'Gib gültigen Text ohne Steuerzeichen ein.'],
        'length' => ['Shorten this text to at most :max characters.', 'Kort deze tekst in tot maximaal :max tekens.', 'Limitez ce texte à :max caractères.', 'Kürze diesen Text auf höchstens :max Zeichen.'],
        'unknown' => ['This information does not apply to the selected arrangement.', 'Deze informatie past niet bij de gekozen werkvorm.', 'Ces informations ne s’appliquent pas à la formule choisie.', 'Diese Angaben passen nicht zur gewählten Beschäftigungsform.'],
        'pay' => ['Enter gross pay or an identifiable monthly net salary.', 'Vul een brutoloon of een duidelijk nettomaandloon in.', 'Indiquez le salaire brut ou un salaire mensuel net identifiable.', 'Gib deinen Bruttolohn oder einen eindeutig bestimmbaren monatlichen Nettolohn ein.'],
        'rate' => ['Enter an invoice rate or actual annual turnover excluding VAT.', 'Vul een factuurtarief of werkelijke jaaromzet zonder btw in.', 'Indiquez un tarif ou un chiffre d’affaires annuel réel hors TVA.', 'Gib einen Rechnungssatz oder den tatsächlichen Jahresumsatz ohne MwSt. ein.'],
        'deposit' => ['These deductions leave no ordinary salary. Check the split or use gross pay only.', 'Na deze aftrek blijft geen gewoon loon over. Controleer de verdeling of gebruik alleen het brutoloon.', 'Ces déductions ne laissent aucun salaire ordinaire. Vérifiez la répartition ou utilisez uniquement le brut.', 'Nach diesen Abzügen bleibt kein regulärer Lohn übrig. Prüfe die Aufteilung oder verwende nur den Bruttolohn.'],
        'voucher' => ['Check the voucher value and both shares. They must add up.', 'Controleer de waarde en beide bijdragen. Samen moeten ze kloppen.', 'Vérifiez la valeur du titre et la somme des deux parts.', 'Prüfe Gutscheinwert und beide Anteile. Die Summe muss stimmen.'],
        'period_order' => ['Select a month after the previous package and before the next one.', 'Kies een maand na het vorige pakket en vóór het volgende.', 'Choisissez un mois postérieur au paquet précédent et antérieur au suivant.', 'Wähle einen Monat nach dem vorherigen und vor dem nächsten Paket.'],
        'stale' => ['This entry has changed. Reopen it before applying your correction.', 'Deze inzending is gewijzigd. Open ze opnieuw voordat je corrigeert.', 'Cette saisie a changé. Rouvrez-la avant d’appliquer la correction.', 'Dieser Eintrag wurde geändert. Öffne ihn erneut, bevor du ihn korrigierst.'],
        'missing' => ['This entry is unavailable.', 'Deze inzending is niet beschikbaar.', 'Cette saisie est indisponible.', 'Dieser Eintrag ist nicht verfügbar.'],
        'last_period' => ['Use the whole-entry deletion option for the final period.', 'Verwijder de volledige inzending als er nog maar één periode is.', 'Supprimez la saisie complète pour retirer la dernière période.', 'Lösche den gesamten Eintrag, um den letzten Zeitraum zu entfernen.'],
    ];

    public static function message(string $code, ?int $max = null): string
    {
        return str_replace(':max', (string) $max, self::MESSAGES[$code][Catalog::localeIndex()]);
    }

    public static function fail(string $field, string $code): never
    {
        throw ValidationException::withMessages([$field => self::message($code)]);
    }
}
