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

/**
 * Backup support for local_attendancezoomimport.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Backs up a course's remembered Zoom names and its ignore list.
 *
 * Both hold names and email addresses of people, so they are included only when the backup includes users and does
 * not anonymise them. The import history, and the participant rows of an unfinished import, are never backed up.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_local_attendancezoomimport_plugin extends backup_local_plugin {
    /**
     * Attach both lists to the course backup.
     *
     * @return backup_plugin_element
     */
    protected function define_course_plugin_structure() {
        $plugin = $this->get_plugin_element();
        if (!$this->get_setting_value('users') || $this->get_setting_value('anonymize')) {
            return $plugin;
        }

        $wrapper = new backup_nested_element($this->get_recommended_name());
        $aliases = new backup_nested_element('attzoom_aliases');
        $alias = new backup_nested_element('attzoom_alias', ['id'], [
            'alias', 'userid', 'usercreated', 'timecreated', 'timemodified',
        ]);
        $ignores = new backup_nested_element('attzoom_ignores');
        $ignore = new backup_nested_element('attzoom_ignore', ['id'], ['kind', 'value', 'usercreated', 'timecreated']);

        $plugin->add_child($wrapper);
        $wrapper->add_child($aliases);
        $aliases->add_child($alias);
        $wrapper->add_child($ignores);
        $ignores->add_child($ignore);

        $alias->set_source_table('local_attendancezoomimport_alias', ['courseid' => backup::VAR_COURSEID], 'id ASC');
        $ignore->set_source_table('local_attendancezoomimport_ignore', ['courseid' => backup::VAR_COURSEID], 'id ASC');

        $alias->annotate_ids('user', 'userid');
        $alias->annotate_ids('user', 'usercreated');
        $ignore->annotate_ids('user', 'usercreated');

        return $plugin;
    }
}
