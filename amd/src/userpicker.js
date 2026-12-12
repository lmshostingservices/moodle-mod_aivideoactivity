// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Attempts report: type or pick a learner's name to open their attempts.
 *
 * @module     mod_aivideoactivity/userpicker
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Wire up the name field.
 *
 * @param {String} allUrl the report for everyone
 */
export const init = (allUrl) => {
    const input = document.getElementById('va-userinput');
    const list = document.getElementById('va-userdatalist');
    if (!input || !list) {
        return;
    }
    const options = Array.from(list.querySelectorAll('option')).map((o) => ({
        label: (o.value || '').toLowerCase(),
        url: o.dataset.url,
    }));
    const go = (value) => {
        const val = (value || '').trim().toLowerCase();
        if (!val) {
            window.location.href = allUrl;
            return true;
        }
        const exact = options.find((o) => o.label === val);
        if (exact) {
            window.location.href = exact.url;
            return true;
        }
        const partial = options.filter((o) => o.label.indexOf(val) !== -1);
        if (partial.length === 1) {
            window.location.href = partial[0].url;
            return true;
        }
        return false;
    };
    input.addEventListener('change', () => go(input.value));
    input.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && go(input.value)) {
            e.preventDefault();
        }
    });
};
