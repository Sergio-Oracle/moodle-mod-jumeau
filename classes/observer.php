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

namespace mod_jumeau;

/**
 * Course content changes: a course with a twin activity is indexed again soon; a deleted course loses its
 * knowledge base and its conversations on the platform.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * A course module was created, updated or deleted.
     *
     * @param \core\event\base $event Event.
     */
    public static function content_changed(\core\event\base $event): void {
        global $DB;
        $courseid = (int) $event->courseid;
        if (!$courseid || !$DB->record_exists('jumeau', ['course' => $courseid, 'usecourse' => 1])) {
            return;
        }
        task\sync_course::queue($courseid);
    }

    /**
     * A course was deleted.
     *
     * @param \core\event\course_deleted $event Event.
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        global $CFG;
        $courseid = (int) $event->objectid;
        rag\indexer::remove_course($courseid);
        if (config::has_platform()) {
            try {
                config::platform()->delete_sessions($CFG->wwwroot, ['course_ref' => (string) $courseid]);
            } catch (jumeaux_exception $e) {
                debugging('mod_jumeau: conversations not deleted on the platform: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
    }
}
