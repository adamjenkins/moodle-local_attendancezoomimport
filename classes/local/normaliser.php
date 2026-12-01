<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_attendancezoomimport\local;

/**
 * Unicode-aware name and email normalisation used for matching.
 *
 * The original text is never replaced: these keys are only compared with each other.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class normaliser {
    /**
     * Case and whitespace normalisation (brief §4a rule 2). Keeps macrons and other diacritics.
     *
     * @param string $name
     * @return string
     */
    public static function name(string $name): string {
        if (class_exists(\Normalizer::class)) {
            $nfc = \Normalizer::normalize($name, \Normalizer::FORM_C);
            if ($nfc !== false) {
                $name = $nfc;
            }
        }
        // Treat every Unicode space (incl. no-break space) and punctuation used as separators as a space.
        $name = preg_replace('/[\s\x{00A0}\x{2000}-\x{200B}\x{202F}\x{205F}\x{3000}]+/u', ' ', $name) ?? $name;
        $name = \core_text::strtolower(trim($name));
        return $name;
    }

    /**
     * Name normalisation with diacritics removed (brief §4a rule 4): "Mere Rāwiri" == "mere rawiri".
     *
     * @param string $name
     * @return string
     */
    public static function folded(string $name): string {
        $name = self::name($name);
        if (class_exists(\Normalizer::class)) {
            $nfd = \Normalizer::normalize($name, \Normalizer::FORM_D);
            if ($nfd !== false) {
                $name = preg_replace('/\p{Mn}+/u', '', $nfd) ?? $name;
                $nfc = \Normalizer::normalize($name, \Normalizer::FORM_C);
                $name = $nfc === false ? $name : $nfc;
            }
        } else {
            $name = \core_text::specialtoascii($name);
        }
        // Apostrophes, hyphens, commas and full stops vary between systems (O'Brien, Te-Ao, "Smith, J.").
        $name = preg_replace("/[\\'\x{2019}\x{2018}\x{02BC}\\.\\-,]+/u", ' ', $name) ?? $name;
        $name = preg_replace('/\s+/u', ' ', $name) ?? $name;
        return trim($name);
    }

    /**
     * Email normalisation: trimmed and lower-cased; '' when not a plausible address.
     *
     * @param string $email
     * @return string
     */
    public static function email(string $email): string {
        $email = \core_text::strtolower(trim($email));
        if ($email === '' || strpos($email, '@') === false || !validate_email($email)) {
            return '';
        }
        return $email;
    }

    /**
     * The tokens of a folded name, in order.
     *
     * @param string $name
     * @return string[]
     */
    public static function tokens(string $name): array {
        $folded = self::folded($name);
        return $folded === '' ? [] : explode(' ', $folded);
    }

    /**
     * Reads the names a Zoom "Name (original name)" value carries.
     *
     * Real reports (the client's 2026-11-26 export) hold, besides plain names:
     * "Current name (Original name)" after a rename; an affiliation after a separator
     * ("Name | Taiwhirinaki", "Name - Taitoko", "Name l Taiwhirinaki" with a lower-case L, "Name\Team");
     * pronouns or a nickname in brackets ("Name (she/her)", "Victoria (Tory) Caines"); and two people
     * on one device ("Name One & Name Two"). The forms nest.
     *
     * 'exact' names are the value with only those decorations removed; they may match automatically.
     * 'loose' names (a bracketed nickname used as the first name, a part after a slash) are only
     * ever suggestions. Several people in one value give several exact names, so the row then
     * matches several learners and goes to review.
     *
     * @param string $value
     * @return array{exact: string[], loose: string[]}
     */
    public static function zoom_names(string $value): array {
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
        $exact = [$value];
        $loose = [];

        // Zoom's trailing "(original name)"; the rest is the display name.
        $bases = [$value];
        if (preg_match('/^(.+?)\s*\(([^()]+)\)\s*$/u', $value, $m)) {
            $bases[] = trim($m[1]);
            $bases[] = trim($m[2]);
        }

        foreach ($bases as $base) {
            // Every bracketed part is a nickname, pronoun or note.
            $nobrackets = trim(preg_replace('/\s+/u', ' ', preg_replace('/\([^()]*\)/u', ' ', $base) ?? $base) ?? $base);
            // An affiliation follows the first separator.
            $parts = preg_split('/\s*[|\\\\]\s*|\s+[-\x{2013}\x{2014}]\s+|\s+l\s+/u', $nobrackets) ?: [$nobrackets];
            $person = trim($parts[0]);
            // Two or more people on one device.
            foreach (preg_split('/\s+(?:&|and|\+)\s+/iu', $person) ?: [$person] as $one) {
                $exact[] = trim($one);
            }
            $exact[] = $nobrackets;

            // A bracketed nickname used instead of the first name: "Victoria (Tory) Caines" -> "Tory Caines".
            if (preg_match('/^(\S+)\s*\(([^()\/]+)\)\s*(.+)$/u', $base, $n)) {
                $loose[] = trim($n[2]) . ' ' . trim(preg_replace('/\([^()]*\)/u', ' ', $n[3]) ?? $n[3]);
            }
            // A slash without spaces: "Name/Other".
            if (strpos($person, '/') !== false) {
                $loose[] = trim(explode('/', $person)[0]);
            }
        }

        $clean = function (array $names): array {
            $out = [];
            foreach ($names as $name) {
                $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
                if ($name !== '' && !in_array($name, $out, true)) {
                    $out[] = $name;
                }
            }
            return $out;
        };
        $exact = $clean($exact);
        $loose = array_values(array_diff($clean($loose), $exact));
        return ['exact' => $exact, 'loose' => $loose];
    }
}
