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

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the Zoom report parser and the name normaliser.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(csv_parser::class)]
#[CoversClass(normaliser::class)]
final class csv_parser_test extends \basic_testcase {
    /**
     * The fixture has the client report's shape: BOM, CRLF, a metadata table, a blank line, then participants.
     */
    public function test_parse_two_table_fixture(): void {
        $content = file_get_contents(__DIR__ . '/../fixtures/zoom_synthetic.csv');
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString("\r\n", $content);

        $parsed = (new csv_parser())->parse($content);

        $this->assertTrue($parsed['meta']['found']);
        $this->assertSame('01. Synthetic Test Class', $parsed['meta']['topic']);
        $this->assertSame('90000000001', $parsed['meta']['meetingid']);
        $this->assertSame('26/11/2026 02:41:34 PM', $parsed['meta']['start']);
        $this->assertSame(40, $parsed['meta']['participants']);
        $this->assertCount(10, $parsed['participants']);

        $first = $parsed['participants'][0];
        $this->assertSame('Aroha Ngata', $first['name']);
        $this->assertSame('Aroha.Ngata@example.com', $first['email']);
        $this->assertSame(118.0, $first['duration']);
        $this->assertTrue($first['guest']);
        $this->assertSame(5, $first['line']);

        // A quoted name with a comma, and missing emails as empty strings, not errors.
        $names = array_column($parsed['participants'], 'name');
        $this->assertContains('Pene, Nikau', $names);
        $this->assertContains('Mere Rāwiri (phone)', $names);
        $this->assertSame('', $parsed['participants'][1]['email']);

        // The metadata count differs from the rows: a warning, never an error.
        $keys = array_column($parsed['warnings'], 0);
        $this->assertContains('warning:countmismatch', $keys);
    }

    /**
     * Header found anywhere, LF line endings, no metadata, extra columns ignored.
     */
    public function test_parse_header_not_first_and_extra_columns(): void {
        $content = "Some preamble\n\nExtra,Name (Original Name),Email,Total Duration (Minutes),Guest,Join time\n" .
            "x,\"Smith, Jo\",jo@example.com,12,No,10:00\n,,,,\n" .
            "y,Mere Rāwiri,,7,Yes,10:05\n";
        $parsed = (new csv_parser())->parse($content);
        $this->assertCount(2, $parsed['participants']);
        $this->assertSame('Smith, Jo', $parsed['participants'][0]['name']);
        $this->assertSame(7.0, $parsed['participants'][1]['duration']);
        $this->assertFalse($parsed['meta']['found']);
        $this->assertContains('warning:nometa', array_column($parsed['warnings'], 0));
    }

    /**
     * Unusable files are refused with a reason.
     */
    public function test_parse_rejects(): void {
        $parser = new csv_parser(2);
        foreach (
            [
            'error:noparticipantheader' => "Topic,ID\nA,1\n",
            'error:noparticipants' => "Name (original name),Email,Total duration (minutes)\n",
            'error:toomanyrows' => "Name (original name),Total duration (minutes)\na,1\nb,2\nc,3\n",
            'error:notcsv' => "Name\0\0",
            // An unbalanced quote swallows the following rows into one cell.
            'error:malformed' => "Name (original name),Total duration (minutes),Guest\na,1,\"Yes\nb,2,No\n",
            ] as $code => $content
        ) {
            try {
                $parser->parse($content);
                $this->fail("No exception for $code");
            } catch (\moodle_exception $e) {
                $this->assertSame($code, $e->errorcode);
            }
        }
    }

    /**
     * Bad durations and over-long values are reported per line and skipped or blanked.
     */
    public function test_parse_bad_values(): void {
        $long = str_repeat('a', 300);
        $content = "Name (original name),Email,Total duration (minutes)\nA B,,abc\n$long,,5\nC D,,-1\n";
        $parsed = (new csv_parser())->parse($content);
        $this->assertCount(2, $parsed['participants']);
        $this->assertNull($parsed['participants'][0]['duration']);
        $warnings = array_column($parsed['warnings'], 1, 0);
        $this->assertSame('2, 4', $warnings['warning:baddurationrows']);
        $this->assertSame('3', $warnings['warning:toolongrows']);
    }

    /**
     * Windows-1252 content is converted rather than refused.
     */
    public function test_parse_windows_1252(): void {
        $content = "Name (original name),Total duration (minutes)\n" . "Ren\xE9e Smith,10\n";
        $parsed = (new csv_parser())->parse($content);
        $this->assertSame('Renée Smith', $parsed['participants'][0]['name']);
    }

    /**
     * Dates: day-first as in the client export, month-first, ambiguity settled by the session date.
     */
    public function test_parse_date(): void {
        $tz = new \DateTimeZone('Pacific/Auckland');
        $expected = (new \DateTimeImmutable('2026-11-26 14:41:34', $tz))->getTimestamp();
        $this->assertSame($expected, csv_parser::parse_date('26/11/2026 02:41:34 PM', $tz));
        $this->assertSame($expected, csv_parser::parse_date('11/26/2026 02:41:34 PM', $tz));
        $this->assertSame($expected, csv_parser::parse_date('2026-11-26 14:41:34', $tz));

        // 05/11/2026 can be 11 May or 5 November: ambiguous, so unreadable (the user must confirm the session).
        $this->assertNull(csv_parser::parse_date('05/11/2026 02:00:00 PM', $tz));
        // 13/11/2026 has only one reading.
        $this->assertNotNull(csv_parser::parse_date('13/11/2026 02:00:00 PM', $tz));

        $this->assertNull(csv_parser::parse_date('', $tz));
        $this->assertNull(csv_parser::parse_date('next Thursday', $tz));
    }

    /**
     * Unicode-aware normalisation keeps macrons for exact comparison and removes them when folding.
     */
    public function test_normaliser(): void {
        $this->assertSame('mere rāwiri', normaliser::name("  Mere\u{00A0} RĀWIRI "));
        $this->assertSame('mere rawiri', normaliser::folded('Mere Rāwiri'));
        $this->assertSame(normaliser::folded('Mere Rāwiri'), normaliser::folded('mere rawiri'));
        // Decomposed input (a + combining macron) equals the composed form.
        $this->assertSame(normaliser::name("Ra\u{0304}wiri"), normaliser::name('Rāwiri'));
        $this->assertSame('o brien', normaliser::folded("O’Brien"));
        $this->assertSame('a@example.com', normaliser::email(' A@Example.com '));
        $this->assertSame('', normaliser::email('not an email'));
    }

    /**
     * Names as written in real Zoom exports.
     */
    public function test_zoom_names(): void {
        $cases = [
            'Hemi Walker | Taiwhirinaki (Hemi Walker)' => 'Hemi Walker',
            'Andrea Hall - Taiwhirinaki (Andrea Hall)' => 'Andrea Hall',
            'Adrienne  (Age) Peke l Taiwhirinaki' => 'Adrienne Peke',
            'Vix Tawhai (She/her) | Taituarā' => 'Vix Tawhai',
            'Sarah McKenzie (Daly)' => 'Sarah McKenzie',
            'Te Angihau Williams | Taiwhirinaki' => 'Te Angihau Williams',
        ];
        foreach ($cases as $value => $expected) {
            $this->assertContains($expected, normaliser::zoom_names($value)['exact'], $value);
        }
        $two = normaliser::zoom_names('Robyn Warden & Olwyn Johnston');
        $this->assertContains('Robyn Warden', $two['exact']);
        $this->assertContains('Olwyn Johnston', $two['exact']);

        $nick = normaliser::zoom_names('Victoria (Tory) Caines');
        $this->assertContains('Victoria Caines', $nick['exact']);
        $this->assertContains('Tory Caines', $nick['loose']);
        $this->assertNotContains('Tory Caines', $nick['exact']);
    }
}
