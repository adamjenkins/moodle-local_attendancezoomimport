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
 * Admin settings for local_attendancezoomimport: upload limits and retention.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage(
        'local_attendancezoomimport',
        new lang_string('pluginname', 'local_attendancezoomimport')
    );

    $settings->add(new admin_setting_configtext(
        'local_attendancezoomimport/maxfilesize',
        new lang_string('maxfilesize', 'local_attendancezoomimport'),
        new lang_string('maxfilesize_desc', 'local_attendancezoomimport'),
        2048,
        PARAM_INT
    ));
    $settings->add(new admin_setting_configtext(
        'local_attendancezoomimport/maxrows',
        new lang_string('maxrows', 'local_attendancezoomimport'),
        new lang_string('maxrows_desc', 'local_attendancezoomimport'),
        5000,
        PARAM_INT
    ));
    $settings->add(new admin_setting_configtext(
        'local_attendancezoomimport/previewhours',
        new lang_string('previewhours', 'local_attendancezoomimport'),
        new lang_string('previewhours_desc', 'local_attendancezoomimport'),
        24,
        PARAM_INT
    ));
    $settings->add(new admin_setting_configtext(
        'local_attendancezoomimport/historydays',
        new lang_string('historydays', 'local_attendancezoomimport'),
        new lang_string('historydays_desc', 'local_attendancezoomimport'),
        365,
        PARAM_INT
    ));

    $ADMIN->add('localplugins', $settings);
}
