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
 * Loads the Path flow editor bundle, which mounts on the page's editor roots.
 *
 * @module     local_flow/boot
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds the editor's stylesheet and ES module bundle to the page once.
 *
 * @param {string} bundleurl URL of dist/editor.js
 * @param {string} cssurl URL of dist/editor.css
 */
export const init = (bundleurl, cssurl) => {
    if (document.querySelector('script[data-local-flow]')) {
        return;
    }
    const link = document.createElement('link');
    link.rel = 'stylesheet';
    link.href = cssurl;
    document.head.appendChild(link);
    const script = document.createElement('script');
    script.type = 'module';
    script.src = bundleurl;
    script.dataset.localFlow = '1';
    document.head.appendChild(script);
};
