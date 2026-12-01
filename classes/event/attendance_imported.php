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

namespace local_attendancezoomimport\event;

/**
 * Fired when a Zoom participant report has been applied to an Attendance session.
 *
 * @property-read array $other {
 *      - int sessionid: the attendance session
 *      - int marked: learners newly marked
 *      - int overridden: recorded statuses replaced by an explicit override
 *      - int changed: learners skipped because their record changed since the preview
 *      - int markedabsent: learners with no record marked by the "remaining learners" option (optional)
 * }
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class attendance_imported extends \core\event\base {
    /**
     * Init.
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'local_attendancezoomimport_run';
    }

    /**
     * Name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventattendanceimported', 'local_attendancezoomimport');
    }

    /**
     * Description.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '{$this->userid}' imported a Zoom participant report (import id '{$this->objectid}') " .
            "into the attendance session with id '{$this->other['sessionid']}' of the course module with id " .
            "'{$this->contextinstanceid}': {$this->other['marked']} marked, {$this->other['overridden']} overridden, " .
            "{$this->other['changed']} changed since the preview, " . ($this->other['markedabsent'] ?? 0) .
            " remaining learners marked.";
    }

    /**
     * URL.
     *
     * @return \moodle_url
     */
    public function get_url() {
        // The review page is the importer's own; the Attendance page is open to everyone who can read the log.
        return new \moodle_url('/mod/attendance/manage.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * Validation.
     */
    protected function validate_data() {
        parent::validate_data();
        foreach (['sessionid', 'marked', 'overridden', 'changed'] as $key) {
            if (!isset($this->other[$key])) {
                throw new \coding_exception("The '{$key}' value must be set in other.");
            }
        }
    }

    /**
     * Object id mapping for restore (the import history is not backed up).
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'local_attendancezoomimport_run', 'restore' => \core\event\base::NOT_MAPPED];
    }

    /**
     * Other mapping for restore.
     *
     * @return array
     */
    public static function get_other_mapping() {
        return ['sessionid' => \core\event\base::NOT_MAPPED];
    }
}
