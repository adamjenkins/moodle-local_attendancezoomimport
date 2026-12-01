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
 * Navigation callbacks for local_attendancezoomimport.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds "Import Zoom attendance" to an Attendance activity's settings navigation (and so to its
 * secondary navigation, next to Attendance's own Import and Export).
 *
 * @param settings_navigation $settingsnav
 * @param context $context
 */
function local_attendancezoomimport_extend_settings_navigation(settings_navigation $settingsnav, context $context): void {
    if (!($context instanceof context_module)) {
        return;
    }
    $cm = $settingsnav->get_page()->cm;
    if (!$cm || $cm->modname !== 'attendance' || !has_capability('mod/attendance:takeattendances', $context)) {
        return;
    }
    $modulenode = $settingsnav->find('modulesettings', navigation_node::TYPE_SETTING);
    if (!$modulenode) {
        return;
    }
    $params = ['id' => $cm->id];
    $page = $settingsnav->get_page();
    if ($page->url->compare(new moodle_url('/mod/attendance/take.php'), URL_MATCH_BASE)) {
        $sessionid = $page->url->get_param('sessionid');
        if ($sessionid) {
            $params['sessionid'] = (int)$sessionid;
        }
    }
    $node = navigation_node::create(
        get_string('importzoom', 'local_attendancezoomimport'),
        new moodle_url('/local/attendancezoomimport/index.php', $params),
        navigation_node::TYPE_SETTING,
        null,
        'local_attendancezoomimport',
        new pix_icon('i/import', '')
    );
    $modulenode->add_node($node);
}
