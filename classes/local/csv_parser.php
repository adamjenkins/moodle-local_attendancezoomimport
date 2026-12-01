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

use moodle_exception;

/**
 * Reads a Zoom meeting participant report (CSV) without assuming its layout.
 *
 * The report holds a meeting metadata table and a participant table separated by a blank line.
 * Both are located by their column headings. No database access.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class csv_parser {
    /** @var int Longest participant name accepted. */
    const MAX_NAME_LENGTH = 255;
    /** @var int Longest email accepted. */
    const MAX_EMAIL_LENGTH = 254;
    /** @var int Longest duration in minutes accepted (one week). */
    const MAX_DURATION = 10080;

    /** @var string[] Accepted participant name headings, normalised. */
    const NAME_HEADINGS = ['name (original name)', 'name', 'participant', 'participant name',
        'user name (original name)', 'user name'];
    /** @var string[] Accepted duration headings, normalised. */
    const DURATION_HEADINGS = ['total duration (minutes)', 'duration (minutes)', 'total duration (min)',
        'duration (min)', 'total duration'];
    /** @var string[] Accepted email headings, normalised. */
    const EMAIL_HEADINGS = ['email', 'user email', 'email address', 'e-mail'];
    /** @var string[] Accepted guest headings, normalised. */
    const GUEST_HEADINGS = ['guest'];

    /** @var int Maximum participant rows. */
    protected int $maxrows;

    /**
     * Constructor.
     *
     * @param int $maxrows maximum participant rows accepted
     */
    public function __construct(int $maxrows = 5000) {
        $this->maxrows = $maxrows;
    }

    /**
     * Parses a report.
     *
     * @param string $content raw file content
     * @return array{meta: array, participants: array, warnings: array}
     * @throws moodle_exception with a local_attendancezoomimport string when the file cannot be used
     */
    public function parse(string $content): array {
        $content = $this->to_utf8($content);
        $records = $this->read_records($content);

        $meta = $this->find_meta($records);
        [$headerindex, $columns] = $this->find_participant_header($records);

        $participants = [];
        $warnings = [];
        $skippedblank = 0;
        $badduration = [];
        $toolong = [];
        $count = count($records);
        for ($i = $headerindex + 1; $i < $count; $i++) {
            [$line, $cells] = $records[$i];
            if ($this->is_blank($cells)) {
                continue;
            }
            if ($this->is_participant_header($cells)) {
                // A repeated heading row (some exports repeat it per page).
                continue;
            }
            foreach ($cells as $cell) {
                if (strpbrk($cell, "\r\n") !== false) {
                    // Zoom never writes a line break inside a field: this is an unbalanced quote that swallowed
                    // the following rows.
                    throw new moodle_exception('error:malformed', 'local_attendancezoomimport', '', $line);
                }
            }
            $name = trim((string)($cells[$columns['name']] ?? ''));
            $email = $columns['email'] === null ? '' : trim((string)($cells[$columns['email']] ?? ''));
            $durationraw = trim((string)($cells[$columns['duration']] ?? ''));
            $guestraw = $columns['guest'] === null ? null : trim((string)($cells[$columns['guest']] ?? ''));

            if ($name === '' && $email === '') {
                $skippedblank++;
                continue;
            }
            if (\core_text::strlen($name) > self::MAX_NAME_LENGTH || \core_text::strlen($email) > self::MAX_EMAIL_LENGTH) {
                $toolong[] = $line;
                continue;
            }
            $duration = null;
            if ($durationraw !== '') {
                $normalised = str_replace(',', '.', $durationraw);
                if (is_numeric($normalised) && (float)$normalised >= 0 && (float)$normalised <= self::MAX_DURATION) {
                    $duration = (float)$normalised;
                } else {
                    $badduration[] = $line;
                }
            }
            $guest = null;
            if ($guestraw !== null && $guestraw !== '') {
                $guest = in_array(\core_text::strtolower($guestraw), ['yes', 'true', '1', 'y'], true);
            }
            $participants[] = [
                'line' => $line,
                'name' => $name,
                'email' => $email,
                'duration' => $duration,
                'guest' => $guest,
            ];
            if (count($participants) > $this->maxrows) {
                throw new moodle_exception('error:toomanyrows', 'local_attendancezoomimport', '', $this->maxrows);
            }
        }

        if (!$participants) {
            throw new moodle_exception('error:noparticipants', 'local_attendancezoomimport');
        }
        if ($skippedblank) {
            $warnings[] = ['warning:nonamerows', $skippedblank];
        }
        if ($toolong) {
            $warnings[] = ['warning:toolongrows', implode(', ', $toolong)];
        }
        if ($badduration) {
            $warnings[] = ['warning:baddurationrows', implode(', ', $badduration)];
        }
        if ($columns['email'] === null) {
            $warnings[] = ['warning:noemailcolumn', null];
        }
        if ($meta['participants'] !== null && $meta['participants'] !== count($participants)) {
            $warnings[] = ['warning:countmismatch', (object)['meta' => $meta['participants'],
                'rows' => count($participants)]];
        }
        if (!$meta['found']) {
            $warnings[] = ['warning:nometa', null];
        }

        return ['meta' => $meta, 'participants' => $participants, 'warnings' => $warnings];
    }

    /**
     * Converts the content to UTF-8 without a BOM.
     *
     * @param string $content
     * @return string
     */
    protected function to_utf8(string $content): string {
        if (strncmp($content, "\xEF\xBB\xBF", 3) === 0) {
            $content = substr($content, 3);
        } else if (strncmp($content, "\xFF\xFE", 2) === 0) {
            $content = \core_text::convert(substr($content, 2), 'UTF-16LE', 'UTF-8');
        } else if (strncmp($content, "\xFE\xFF", 2) === 0) {
            $content = \core_text::convert(substr($content, 2), 'UTF-16BE', 'UTF-8');
        }
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = \core_text::convert($content, 'windows-1252', 'UTF-8');
        }
        if (strpos($content, "\0") !== false) {
            throw new moodle_exception('error:notcsv', 'local_attendancezoomimport');
        }
        return $content;
    }

    /**
     * Reads every CSV record with its starting line number.
     *
     * @param string $content
     * @return array<int, array{0: int, 1: string[]}>
     */
    protected function read_records(string $content): array {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $content);
        rewind($handle);
        $records = [];
        $line = 1;
        while (($cells = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $cells = array_map(fn($c) => $c === null ? '' : (string)$c, $cells);
            $records[] = [$line, $cells];
            // A quoted field may span lines: count the newlines this record consumed.
            $line += 1 + array_sum(array_map(fn($c) => substr_count($c, "\n"), $cells));
        }
        fclose($handle);
        if (!$records) {
            throw new moodle_exception('error:emptyfile', 'local_attendancezoomimport');
        }
        return $records;
    }

    /**
     * Whether a record is blank.
     *
     * @param string[] $cells
     * @return bool
     */
    protected function is_blank(array $cells): bool {
        foreach ($cells as $cell) {
            if (trim($cell) !== '') {
                return false;
            }
        }
        return true;
    }

    /**
     * Normalises a heading for comparison.
     *
     * @param string $heading
     * @return string
     */
    protected function heading(string $heading): string {
        return \core_text::strtolower(preg_replace('/\s+/u', ' ', trim($heading)) ?? '');
    }

    /**
     * Index of the first cell whose heading is in a list.
     *
     * @param string[] $cells
     * @param string[] $accepted
     * @return int|null
     */
    protected function column(array $cells, array $accepted): ?int {
        foreach ($cells as $index => $cell) {
            if (in_array($this->heading($cell), $accepted, true)) {
                return $index;
            }
        }
        return null;
    }

    /**
     * Whether a record is the participant table's heading row.
     *
     * @param string[] $cells
     * @return bool
     */
    protected function is_participant_header(array $cells): bool {
        return $this->column($cells, self::NAME_HEADINGS) !== null
            && $this->column($cells, self::DURATION_HEADINGS) !== null;
    }

    /**
     * Finds the participant heading row.
     *
     * @param array $records
     * @return array{0: int, 1: array}
     */
    protected function find_participant_header(array $records): array {
        foreach ($records as $index => [, $cells]) {
            if ($this->is_participant_header($cells)) {
                return [$index, [
                    'name' => $this->column($cells, self::NAME_HEADINGS),
                    'duration' => $this->column($cells, self::DURATION_HEADINGS),
                    'email' => $this->column($cells, self::EMAIL_HEADINGS),
                    'guest' => $this->column($cells, self::GUEST_HEADINGS),
                ]];
            }
        }
        throw new moodle_exception('error:noparticipantheader', 'local_attendancezoomimport');
    }

    /**
     * Reads the meeting metadata table, if there is one.
     *
     * @param array $records
     * @return array
     */
    protected function find_meta(array $records): array {
        $meta = ['found' => false, 'topic' => '', 'meetingid' => '', 'start' => '', 'end' => '',
            'duration' => null, 'participants' => null];
        $count = count($records);
        for ($i = 0; $i < $count - 1; $i++) {
            $cells = $records[$i][1];
            if ($this->is_participant_header($cells)) {
                break;
            }
            $topic = $this->column($cells, ['topic', 'meeting topic']);
            $id = $this->column($cells, ['id', 'meeting id']);
            if ($topic === null || $id === null) {
                continue;
            }
            $values = $records[$i + 1][1];
            $get = function (array $names) use ($cells, $values): string {
                $col = $this->column($cells, $names);
                return $col === null ? '' : trim((string)($values[$col] ?? ''));
            };
            $meta['found'] = true;
            $meta['topic'] = \core_text::substr($get(['topic', 'meeting topic']), 0, 255);
            // Meeting IDs are strings: keep digits and spaces exactly, never cast to a number.
            $meta['meetingid'] = \core_text::substr($get(['id', 'meeting id']), 0, 64);
            $meta['start'] = \core_text::substr($get(['start time', 'start']), 0, 64);
            $meta['end'] = \core_text::substr($get(['end time', 'end']), 0, 64);
            $duration = $get(['duration (minutes)', 'duration']);
            $meta['duration'] = is_numeric($duration) ? (int)$duration : null;
            $participants = str_replace([',', ' '], '', $get(['participants', 'participant count']));
            $meta['participants'] = ctype_digit($participants) ? (int)$participants : null;
            break;
        }
        return $meta;
    }

    /**
     * Reads a Zoom date/time in a timezone.
     *
     * Zoom writes the account's locale format, so several are tried. A value that reads as two
     * different days (05/11/2026: 5 November or 11 May) is ambiguous and returns null, so the user
     * must confirm the session; it is never settled by picking the reading that suits the session.
     *
     * @param string $raw
     * @param \DateTimeZone $tz
     * @return int|null timestamp, null when unreadable or ambiguous
     */
    public static function parse_date(string $raw, \DateTimeZone $tz): ?int {
        $raw = trim(preg_replace('/\s+/u', ' ', $raw) ?? '');
        if ($raw === '') {
            return null;
        }
        $formats = [
            'm/d/Y h:i:s A', 'm/d/Y h:i A', 'm/d/Y H:i:s', 'm/d/Y H:i',
            'd/m/Y h:i:s A', 'd/m/Y h:i A', 'd/m/Y H:i:s', 'd/m/Y H:i',
            'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:sP', 'Y-m-d\TH:i:s\Z', 'Y/m/d H:i:s', 'Y/m/d h:i:s A',
            'd.m.Y H:i:s', 'd.m.Y H:i', 'M d, Y h:i:s A', 'M d, Y h:i A', 'M j, Y h:i:s A', 'M j, Y h:i A',
            'd M Y H:i:s', 'j M Y H:i', 'd M Y h:i A',
        ];
        $candidates = [];
        foreach ($formats as $format) {
            $date = \DateTimeImmutable::createFromFormat('!' . $format, $raw, $tz);
            if ($date === false) {
                continue;
            }
            $errors = \DateTimeImmutable::getLastErrors();
            if ($errors && ($errors['warning_count'] || $errors['error_count'])) {
                continue;
            }
            $candidates[] = $date->getTimestamp();
        }
        $candidates = array_values(array_unique($candidates));
        if (!$candidates) {
            return null;
        }
        $days = array_unique(array_map(
            fn($t) => (new \DateTimeImmutable('@' . $t))->setTimezone($tz)->format('Y-m-d'),
            $candidates
        ));
        return count($days) === 1 ? $candidates[0] : null;
    }
}
