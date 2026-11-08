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

namespace mod_jumeau\admin;

use mod_jumeau\jumeaux_client;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/adminlib.php');

/**
 * Address setting (Jumeaux platform or RAGFlow): validated and normalised (no trailing slash, no /api/v1).
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_url extends \admin_setting_configtext {
    #[\Override]
    public function write_setting($data) {
        $data = trim((string) $data);
        if ($data !== '') {
            try {
                $data = jumeaux_client::normalize_url($data); // Same rules for both addresses.
            } catch (\moodle_exception $e) {
                return s(get_string('error_badurl', 'mod_jumeau'));
            }
        }
        return parent::write_setting($data);
    }
}
