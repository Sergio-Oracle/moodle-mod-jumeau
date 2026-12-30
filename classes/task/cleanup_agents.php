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

/**
 * Ends the expired sessions with the Moodle agents and deletes their one-hour tokens.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup_agents extends \core\task\scheduled_task {
    #[\Override]
    public function get_name() {
        return get_string('task_cleanup_agents', 'mod_jumeau');
    }

    #[\Override]
    public function execute() {
        $count = \mod_jumeau\agents::cleanup();
        if ($count) {
            mtrace("mod_jumeau: $count expired agent token(s) deleted");
        }
    }
}
