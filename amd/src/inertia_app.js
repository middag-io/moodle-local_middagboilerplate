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
 * Thin AMD entry that middag-io/moodle calls on every Inertia page
 * (`{component}/inertia_app`, `init()`).
 *
 * It loads the Vite build of ui/src/main.tsx (dist/app.js, an ES module, and
 * dist/app.css) once per page. The React app then mounts on the element the
 * adapter emitted. amd/build/inertia_app.min.js is the same code with the
 * module id Moodle's loader expects; keep the two in sync.
 *
 * @module     local_middagboilerplate/inertia_app
 * @copyright  2026 MIDDAG <https://www.middag.com.br>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define(['core/config'], function(Config) {
    var started = false;

    return {
        init: function() {
            if (started) {
                return;
            }
            started = true;

            var base = Config.wwwroot + '/local/middagboilerplate/dist/';
            var rev = '?rev=' + encodeURIComponent(Config.jsrev);

            var link = document.createElement('link');
            link.rel = 'stylesheet';
            link.href = base + 'app.css' + rev;
            document.head.appendChild(link);

            var script = document.createElement('script');
            script.type = 'module';
            script.src = base + 'app.js' + rev;
            document.head.appendChild(script);
        }
    };
});
