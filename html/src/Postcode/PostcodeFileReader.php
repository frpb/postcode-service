<?php

namespace App\Postcode;

/**
 * Reads a DATAFACTORY BASIC file: semicolon separated, header line, ISO-8859-1.
 */
final class PostcodeFileReader
{
    private const HEADER = 'PLZ;ALORT;ONAME;OZUSATZ;OTL_NAME;BUNDESLAND;REGIERUNGSBEZIRK;KREIS;GEMEINDE;PLZ_ART_AUSLIEFERUNG;PLZ_KGS';

    private const DELIVERY_BY_KIND = [
        'Zustellung' => true,
        'Zustellung und Postfach' => true,
        'Postfach' => false,
        'Aktions-PLZ' => false,
        'Einzel-Großempfänger' => false,
        'Gruppen-Großempfänger' => false,
    ];

    /**
     * @return iterable<array{postcode: string, city: string, state: ?string, delivery: bool}>
     */
    public function read(string $path): iterable
    {
        $handle = is_file($path) ? @fopen($path, 'r') : false;
        if (false === $handle) {
            throw new ImportException(\sprintf('Die Datei "%s" ist nicht lesbar.', $path));
        }

        try {
            if (self::HEADER !== rtrim((string) fgets($handle), "\r\n")) {
                throw new ImportException('Zeile 1: Die Kopfzeile entspricht nicht dem erwarteten Format.');
            }

            for ($number = 2; false !== $line = fgets($handle); ++$number) {
                yield $this->parse(rtrim($line, "\r\n"), $number);
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return array{postcode: string, city: string, state: ?string, delivery: bool}
     */
    private function parse(string $line, int $number): array
    {
        if (!mb_check_encoding($line, 'UTF-8')) {
            $line = mb_convert_encoding($line, 'UTF-8', 'Windows-1252');
        }

        $fields = explode(';', $line);
        if (11 !== \count($fields)) {
            throw new ImportException(\sprintf('Zeile %d: 11 Spalten erwartet, %d gefunden.', $number, \count($fields)));
        }

        [$postcode, , $name, $addition, , $state, , , , $kind] = $fields;

        if (!preg_match('/^\d{5}$/D', $postcode)) {
            throw new ImportException(\sprintf('Zeile %d: Ungültige Postleitzahl "%s".', $number, $postcode));
        }
        if ('' === $name) {
            throw new ImportException(\sprintf('Zeile %d: Der Ortsname fehlt.', $number));
        }
        if (!isset(self::DELIVERY_BY_KIND[$kind])) {
            throw new ImportException(\sprintf('Zeile %d: Unbekannte Auslieferungsart "%s".', $number, $kind));
        }

        // "Baruth" + "/Mark", "Dierhagen" + ", Ostseebad", but "Frankfurt" + "am Main"
        $separator = '' === $addition || \in_array($addition[0], ['/', ','], true) ? '' : ' ';

        return [
            'postcode' => $postcode,
            'city' => $name.$separator.$addition,
            'state' => '' === $state ? null : $state,
            'delivery' => self::DELIVERY_BY_KIND[$kind],
        ];
    }
}
