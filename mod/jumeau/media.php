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
 * Photo of the activity's twin, relayed by Moodle (the platform key never reaches the browser).
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_DEBUG_DISPLAY', true);
require(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'jumeau');
require_login($course, true, $cm);
require_capability('mod/jumeau:view', context_module::instance($cm->id));
$personaid = $DB->get_field('jumeau', 'personaid', ['id' => $cm->instance], MUST_EXIST);

$cache = cache::make('mod_jumeau', 'portraits');
$photo = $cache->get($personaid);
if ($photo === false) {
    try {
        $photo = \mod_jumeau\config::platform()->portrait($personaid) ?? '';
    } catch (\mod_jumeau\jumeaux_exception $e) {
        $photo = null; // Not cached: the platform may be back soon.
    }
    if ($photo !== null) {
        $cache->set($personaid, $photo);
    }
}
if (!$photo) {
    http_response_code(404);
    die();
}
header('Content-Type: image/jpeg');
header('Cache-Control: private, max-age=3600');
header('X-Content-Type-Options: nosniff');
echo $photo;
