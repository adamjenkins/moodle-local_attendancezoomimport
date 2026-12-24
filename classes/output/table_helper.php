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

namespace local_attendancezoomimport\output;

use core_table\flexible_table;

/**
 * Small tables, built in PHP, that sort when a column heading is clicked.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class table_helper {
    /**
     * A table with sortable headings; core keeps the user's choice for the session.
     *
     * @param string $uniqueid different for every table of the site
     * @param string $suffix different for every table of the page (goes into the URL parameters)
     * @param \moodle_url $url the page showing the table
     * @param string[] $columns column name => heading
     * @param string[] $nosort columns that cannot be sorted
     * @param string $default column sorted by at first
     * @return flexible_table ready for output(), once a caption is set
     */
    public static function sortable_table(
        string $uniqueid,
        string $suffix,
        \moodle_url $url,
        array $columns,
        array $nosort,
        string $default
    ): flexible_table {
        global $CFG;
        require_once($CFG->libdir . '/tablelib.php');
        $table = new flexible_table($uniqueid);
        $table->set_control_variables([
            TABLE_VAR_SORT => 'tsort' . $suffix,
            TABLE_VAR_DIR => 'tdir' . $suffix,
            TABLE_VAR_RESET => 'treset' . $suffix,
        ]);
        $table->define_columns(array_keys($columns));
        $table->define_headers(array_values($columns));
        $table->define_baseurl($url);
        $table->sortable(true, $default);
        foreach ($nosort as $column) {
            $table->no_sorting($column);
        }
        // Not paged: without this the table is padded with empty rows.
        $table->pagesize = 0;
        $table->set_attribute('class', 'generaltable');
        $table->setup();
        return $table;
    }

    /**
     * Prints a table with its rows in the chosen order.
     *
     * @param flexible_table $table from sortable_table()
     * @param array[] $rows each with 'sort' (column => raw value) and 'cells' (HTML, in column order)
     */
    public static function output(flexible_table $table, array $rows): void {
        foreach (self::sort_rows($rows, $table->get_sort_columns()) as $row) {
            $table->add_data($row['cells']);
        }
        $table->finish_output();
    }

    /**
     * Sorts rows by raw values; rows with equal values keep the order they came in.
     *
     * @param array[] $rows each with 'sort' => [column => int|string raw value]
     * @param int[] $sortcolumns column => SORT_ASC or SORT_DESC, most important first
     * @return array[]
     */
    public static function sort_rows(array $rows, array $sortcolumns): array {
        foreach (array_reverse($sortcolumns, true) as $column => $order) {
            $values = array_map(fn($row) => $row['sort'][$column] ?? '', $rows);
            if (array_filter($values, 'is_string')) {
                // Texts are compared by their place in the order of the user's language.
                $texts = array_unique(array_map('strval', $values));
                \core_collator::asort($texts);
                $places = array_flip(array_values($texts));
                $values = array_map(fn($value) => $places[(string)$value], $values);
            }
            $sign = (int)$order === SORT_DESC ? -1 : 1;
            uksort($rows, fn($a, $b) => $sign * ($values[$a] <=> $values[$b]));
        }
        return array_values($rows);
    }
}
