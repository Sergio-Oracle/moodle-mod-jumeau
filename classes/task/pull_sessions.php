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
use mod_jumeau\conversations;

/**
 * Figures of the conversations read back from the platform (completion, report) and expiry of old conversations
 * (each activity's retention period).
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pull_sessions extends \core\task\scheduled_task {
    #[\Override]
    public function get_name() {
        return get_string('task_pull_sessions', 'mod_jumeau');
    }

    #[\Override]
    public function execute() {
        global $DB;
        if (!config::has_platform()) {
            return;
        }
        // Activities with a conversation not yet closed, or closed recently.
        $ids = $DB->get_fieldset_sql(
            'SELECT DISTINCT jumeauid FROM {jumeau_conv} WHERE ended = 0 OR timemodified > ?',
            [time() - DAYSECS]
        );
        foreach ($ids as $id) {
            try {
                conversations::refresh((int) $id);
            } catch (\moodle_exception $e) {
                mtrace('mod_jumeau: activity ' . $id . ' not refreshed: ' . $e->getMessage());
            }
        }
        foreach ($DB->get_records('jumeau') as $jumeau) {
            try {
                conversations::expire($jumeau);
            } catch (\moodle_exception $e) {
                mtrace('mod_jumeau: activity ' . $jumeau->id . ' not purged: ' . $e->getMessage());
            }
        }
    }
}
