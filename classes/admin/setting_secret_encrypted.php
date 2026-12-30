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

use mod_jumeau\config;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/adminlib.php');

/**
 * Secret stored encrypted and never displayed again (key of the Moodle MCP server). An empty field keeps the
 * current value.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_secret_encrypted extends setting_secret {
    #[\Override]
    public function get_setting() {
        return get_config('mod_jumeau', $this->name) === false ? null : '';
    }

    #[\Override]
    public function write_setting($data) {
        $value = trim((string) $data);
        if ($value === '') {
            if (get_config('mod_jumeau', $this->name) === false) {
                set_config($this->name, '', 'mod_jumeau'); // Left empty on purpose: not asked again at every upgrade.
            }
            return '';
        }
        try {
            config::set_secret($this->name, $value);
        } catch (\Throwable $e) {
            return s(get_string('error_encrypt', 'mod_jumeau', $e->getMessage()));
        }
        return '';
    }
}
