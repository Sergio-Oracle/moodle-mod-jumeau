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
use mod_jumeau\jumeaux_client;
use mod_jumeau\jumeaux_exception;
use mod_jumeau\rag\ragflow_client;
use mod_jumeau\rag\ragflow_exception;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/adminlib.php');

/**
 * API key setting (Jumeaux platform or RAGFlow). The connection is verified with the address typed in the same form
 * before anything is saved; the key is stored encrypted and never displayed again. An empty field keeps the
 * current key.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_key extends setting_secret {
    #[\Override]
    public function get_setting() {
        return get_config('mod_jumeau', $this->name) === false ? null : '';
    }

    #[\Override]
    public function write_setting($data) {
        $key = trim((string) $data);
        if ($key === '') {
            if (get_config('mod_jumeau', $this->name) === false) {
                set_config($this->name, '', 'mod_jumeau'); // Left empty on purpose: not asked again at every upgrade.
            }
            return '';
        }
        $urlsetting = $this->name === 'jumeauxkey' ? 'jumeauxurl' : 'ragflowurl';
        $baseurl = optional_param('s_mod_jumeau_' . $urlsetting, '', PARAM_RAW_TRIMMED);
        if ($baseurl === '') {
            $baseurl = (string) config::get($urlsetting, '');
        }
        try {
            if ($this->name === 'jumeauxkey') {
                (new jumeaux_client($baseurl, $key))->twins();
            } else {
                (new ragflow_client($baseurl, $key))->diagnose();
            }
        } catch (jumeaux_exception | ragflow_exception $e) {
            return s(get_string('error_verify', 'mod_jumeau', $e->getMessage()));
        }
        try {
            config::set_secret($this->name, $key);
        } catch (\Throwable $e) {
            return s(get_string('error_encrypt', 'mod_jumeau', $e->getMessage()));
        }
        return '';
    }
}
