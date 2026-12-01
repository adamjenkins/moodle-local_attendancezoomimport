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

namespace local_attendancezoomimport\task;

use local_attendancezoomimport\local\importer;
use local_attendancezoomimport\observer;

/**
 * Applies the retention settings: expires old previews and deletes old import history.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup extends \core\task\scheduled_task {
    /**
     * Name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('taskcleanup', 'local_attendancezoomimport');
    }

    /**
     * Run.
     */
    public function execute() {
        global $DB;
        $now = time();

        $previewhours = (int)get_config('local_attendancezoomimport', 'previewhours');
        // Participant rows are personal data: hold them at most a week whatever the setting says.
        $previewhours = $previewhours > 0 ? min($previewhours, 168) : 24;
        $DB->execute(
            'UPDATE {' . importer::RUN . '} SET status = ?, participants = NULL, timemodified = ?
                       WHERE status = ? AND timemodified < ?',
            [importer::STATUS_EXPIRED, $now, importer::STATUS_PREVIEW, $now - $previewhours * HOURSECS]
        );
        // Cancelled runs never keep participant rows, but make sure.
        $DB->execute('UPDATE {' . importer::RUN . '} SET participants = NULL
                       WHERE status <> ? AND participants IS NOT NULL', [importer::STATUS_PREVIEW]);

        $historydays = (int)get_config('local_attendancezoomimport', 'historydays');
        if ($historydays > 0) {
            observer::delete_runs('timecreated < ?', [$now - $historydays * DAYSECS]);
        }
    }
}
