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

namespace mod_jumeau\task;

use mod_jumeau\config;
use mod_jumeau\rag\indexer;
use mod_jumeau\rag\sources;

/**
 * Regular pass over the courses with a twin activity: new, replaced and removed documents (a few files per course
 * and per pass, so that a large course does not hold the cron).
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_courses extends \core\task\scheduled_task {
    #[\Override]
    public function get_name() {
        return get_string('task_sync_courses', 'mod_jumeau');
    }

    #[\Override]
    public function execute() {
        if (!config::is_configured()) {
            return;
        }
        foreach (sources::courses_to_index() as $courseid) {
            try {
                $report = indexer::sync_course($courseid, false, (int) config::get('maxuploads', 3));
                mtrace('mod_jumeau: course ' . $courseid . ' sent ' . ($report['sent'] ?? 0)
                    . ', remaining ' . ($report['remaining'] ?? 0));
            } catch (\moodle_exception $e) {
                mtrace('mod_jumeau: course ' . $courseid . ' not indexed: ' . $e->getMessage());
            }
        }
    }
}
