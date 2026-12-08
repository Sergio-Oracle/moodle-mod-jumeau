<?php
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
 * Create or manage one's twin: one-time sign-in to the platform's Lab, with the Moodle identity.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

$courseid = required_param('course', PARAM_INT);
$course = get_course($courseid);
require_login($course);
require_sesskey();
require_capability('mod/jumeau:managetwin', context_course::instance($course->id));

$PAGE->set_url('/mod/jumeau/manage.php', ['course' => $course->id]);
try {
    $url = \mod_jumeau\config::platform()->login_link($USER->email, fullname($USER));
} catch (\mod_jumeau\jumeaux_exception $e) {
    throw new moodle_exception(
        'jumeauxerror',
        'mod_jumeau',
        new moodle_url('/course/view.php', ['id' => $course->id]),
        $e->getMessage()
    );
}
redirect($url);
