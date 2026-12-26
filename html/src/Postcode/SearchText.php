<?php

namespace App\Postcode;

use function Symfony\Component\String\u;

final class SearchText
{
    /**
     * Same form for stored names and user input: "Mühlhausen/Thüringen" => "muehlhausen thueringen".
     */
    public static function normalize(string $text): string
    {
        $text = strtr(mb_strtolower($text), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $text = u($text)->ascii()->lower()->toString();

        return trim(preg_replace('/[^a-z0-9]+/', ' ', $text));
    }
}
