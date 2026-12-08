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
 * Backup task of the activity.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/jumeau/backup/moodle2/backup_jumeau_stepslib.php');

/**
 * Backup task: the activity settings (the conversations stay on the Jumeaux platform).
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_jumeau_activity_task extends backup_activity_task {
    #[\Override]
    protected function define_my_settings() {
    }

    #[\Override]
    protected function define_my_steps() {
        $this->add_step(new backup_jumeau_activity_structure_step('jumeau_structure', 'jumeau.xml'));
    }

    #[\Override]
    public static function encode_content_links($content) {
        global $CFG;
        $base = preg_quote($CFG->wwwroot . '/mod/jumeau', '/');
        $content = preg_replace('/(' . $base . '\/index.php\?id=)([0-9]+)/', '$@JUMEAUINDEX*$2@$', $content);
        return preg_replace('/(' . $base . '\/view.php\?id=)([0-9]+)/', '$@JUMEAUVIEWBYID*$2@$', $content);
    }
}
