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
 * Review screen enhancements: filter by match result, searchable learner choice.
 *
 * Without JavaScript every section is shown and the learner choices are plain selects.
 *
 * @module     local_attendancezoomimport/review
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Autocomplete from 'core/form-autocomplete';
import {getString} from 'core/str';

/**
 * Shows only the chosen section and announces how many are shown.
 *
 * @param {HTMLElement} root
 * @param {string} value
 */
const applyFilter = async(root, value) => {
    const sections = root.querySelectorAll('[data-section]');
    let shown = 0;
    sections.forEach((section) => {
        const visible = value === 'all' || section.dataset.section === value;
        section.hidden = !visible;
        if (visible) {
            shown++;
        }
    });
    const status = root.querySelector('[data-region="local_attendancezoomimport-filterstatus"]');
    if (status) {
        status.textContent = await getString('filtershown', 'local_attendancezoomimport', shown);
    }
};

/**
 * Initialise.
 */
export const init = async() => {
    const root = document.querySelector('[data-region="local_attendancezoomimport-review"]');
    if (!root) {
        return;
    }
    const filter = root.querySelector('[data-action="local_attendancezoomimport-filter"]');
    if (filter) {
        filter.addEventListener('change', () => applyFilter(root, filter.value));
    }

    const placeholder = await getString('searchlearner', 'local_attendancezoomimport');
    const noselection = await getString('ignorerow', 'local_attendancezoomimport');
    root.querySelectorAll('select[data-learner-select]').forEach((select) => {
        Autocomplete.enhance('#' + select.id, false, '', placeholder, false, true, noselection);
    });
};
