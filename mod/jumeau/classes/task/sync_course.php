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
 * Index one course soon after its content changed (queued by the observer, one task per course at a time).
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_course extends \core\task\adhoc_task {
    /**
     * Queue an indexing of a course (once: an identical pending task is not added again).
     *
     * @param int $courseid Course id.
     */
    public static function queue(int $courseid): void {
        $task = new self();
        $task->set_custom_data(['courseid' => $courseid]);
        $task->set_next_run_time(time() + 60); // Several changes in a row: one pass.
        \core\task\manager::queue_adhoc_task($task, true);
    }

    #[\Override]
    public function execute() {
        $courseid = (int) ($this->get_custom_data()->courseid ?? 0);
        if (!$courseid || !config::is_configured() || sources::provider_dataset($courseid)) {
            return;
        }
        $report = indexer::sync_course($courseid, false, 10);
        mtrace('mod_jumeau: ' . json_encode(array_intersect_key($report, array_flip(
            ['courseid', 'documents', 'sent', 'removed', 'remaining', 'errors', 'skipped']
        ))));
        if (!empty($report['remaining'])) {
            self::queue($courseid); // Large course: the rest follows.
        }
    }
}
