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

namespace local_attendancezoomimport\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Upload step: session and Zoom report, with the rarely changed options collapsed.
 *
 * @package    local_attendancezoomimport
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upload_form extends \moodleform {
    /**
     * Definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $sessions = $this->_customdata['sessions'];
        $maxbytes = $this->_customdata['maxbytes'];

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        $mform->addElement('select', 'sessionid', get_string('session', 'local_attendancezoomimport'), $sessions);
        $mform->setType('sessionid', PARAM_INT);
        $mform->addRule('sessionid', null, 'required', null, 'client');
        $mform->addHelpButton('sessionid', 'session', 'local_attendancezoomimport');

        $mform->addElement(
            'filepicker',
            'zoomfile',
            get_string('zoomfile', 'local_attendancezoomimport'),
            null,
            ['accepted_types' => ['.csv'], 'maxbytes' => $maxbytes]
        );
        $mform->addRule('zoomfile', null, 'required', null, 'client');
        $mform->addHelpButton('zoomfile', 'zoomfile', 'local_attendancezoomimport');

        $mform->addElement('header', 'advanced', get_string('advancedoptions', 'local_attendancezoomimport'));
        $mform->setExpanded('advanced', false);
        $mform->addElement('text', 'minduration', get_string('minduration', 'local_attendancezoomimport'), ['size' => 5]);
        $mform->setType('minduration', PARAM_INT);
        $mform->setDefault('minduration', 0);
        $mform->addHelpButton('minduration', 'minduration', 'local_attendancezoomimport');

        $this->add_action_buttons(true, get_string('readreport', 'local_attendancezoomimport'));
    }

    /**
     * Validation.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (!array_key_exists((int)$data['sessionid'], $this->_customdata['sessions'])) {
            $errors['sessionid'] = get_string('error:nosession', 'local_attendancezoomimport');
        }
        if ((int)$data['minduration'] < 0 || (int)$data['minduration'] > 1440) {
            $errors['minduration'] = get_string('error:minduration', 'local_attendancezoomimport');
        }
        return $errors;
    }
}
