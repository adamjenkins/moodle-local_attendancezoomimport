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
 * Review screen enhancements: filter by match result, sortable columns, searchable learner choice.
 *
 * Without JavaScript every section is shown, the tables keep their order and the learner choices are plain selects.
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
 * What a row sorts by in one column: the cell's data-sort value, else its text.
 *
 * @param {HTMLTableRowElement} row
 * @param {Number} column
 * @returns {String}
 */
const sortValue = (row, column) => {
    const cell = row.cells[column];
    return (cell.dataset.sort ?? cell.textContent).trim();
};

/**
 * Turns the headings marked data-sortable into buttons that sort the table.
 *
 * The rows are moved, not rebuilt or reloaded, so the choices already made in them stay.
 *
 * @param {HTMLTableElement} table
 */
const makeSortable = (table) => {
    const headings = Array.from(table.querySelectorAll('thead th[data-sortable]'));
    const collator = new Intl.Collator(document.documentElement.lang || undefined, {numeric: true});
    headings.forEach((heading) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-link p-0 fw-bold text-start';
        button.textContent = heading.textContent.trim();
        const arrow = document.createElement('span');
        arrow.setAttribute('aria-hidden', 'true');
        arrow.dataset.region = 'sortarrow';
        heading.replaceChildren(button, arrow);

        button.addEventListener('click', () => {
            const descending = heading.getAttribute('aria-sort') === 'ascending';
            headings.forEach((other) => {
                other.removeAttribute('aria-sort');
                other.querySelector('[data-region="sortarrow"]').textContent = '';
            });
            heading.setAttribute('aria-sort', descending ? 'descending' : 'ascending');
            arrow.textContent = descending ? ' \u25BC' : ' \u25B2';

            const column = heading.cellIndex;
            const sign = descending ? -1 : 1;
            const compare = heading.dataset.sortable === 'number'
                ? (a, b) => Number(sortValue(a, column)) - Number(sortValue(b, column))
                : (a, b) => collator.compare(sortValue(a, column), sortValue(b, column));
            const body = table.tBodies[0];
            body.append(...Array.from(body.rows).sort((a, b) => sign * compare(a, b)));
        });
    });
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

    root.querySelectorAll('table').forEach(makeSortable);

    const placeholder = await getString('searchlearner', 'local_attendancezoomimport');
    const noselection = await getString('ignorerow', 'local_attendancezoomimport');
    // Enhance each learner choice when first used: a long report can have many rows with long learner lists.
    root.querySelectorAll('select[data-learner-select]').forEach((select) => {
        // Core re-points the select's label to the search input it creates (form-autocomplete.js), so keep the label
        // to move keyboard focus there once the input exists.
        const label = root.querySelector('label[for="' + select.id + '"]');
        select.addEventListener('focus', () => {
            Promise.resolve(Autocomplete.enhance('#' + select.id, false, '', placeholder, false, true, noselection))
                .then(() => {
                    const input = label ? document.getElementById(label.getAttribute('for')) : null;
                    if (input && input !== select) {
                        input.focus();
                    }
                    return null;
                })
                .catch(() => null);
        }, {once: true});
    });
};
