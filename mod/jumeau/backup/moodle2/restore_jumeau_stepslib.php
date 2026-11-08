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
 * Restore structure of the activity.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restore structure: the activity record.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_jumeau_activity_structure_step extends restore_activity_structure_step {
    #[\Override]
    protected function define_structure() {
        return $this->prepare_activity_structure([new restore_path_element('jumeau', '/activity/jumeau')]);
    }

    /**
     * Restore the activity record.
     *
     * @param array $data Backed-up data.
     */
    protected function process_jumeau($data) {
        global $DB;
        $data = (object) $data;
        $data->course = $this->get_courseid();
        $data->timemodified = time();
        $newid = $DB->insert_record('jumeau', $data);
        $this->apply_activity_instance($newid);
    }

    #[\Override]
    protected function after_execute() {
        $this->add_related_files('mod_jumeau', 'intro', null);
    }
}
