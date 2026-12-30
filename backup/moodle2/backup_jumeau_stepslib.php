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
 * Backup structure of the activity.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Backup structure: the activity record.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_jumeau_activity_structure_step extends backup_activity_structure_step {
    #[\Override]
    protected function define_structure() {
        $jumeau = new backup_nested_element('jumeau', ['id'], ['name', 'intro', 'introformat', 'personaid', 'personaname',
            'usecourse', 'transcript', 'contact', 'retentiondays', 'completionminutes', 'agents', 'voiceagents',
            'timecreated', 'timemodified']);
        $jumeau->set_source_table('jumeau', ['id' => backup::VAR_ACTIVITYID]);
        $jumeau->annotate_files('mod_jumeau', 'intro', null);
        return $this->prepare_activity_structure($jumeau);
    }
}
