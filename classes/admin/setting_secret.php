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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/adminlib.php');

/**
 * Secret (API key) setting rendered as a plain password input.
 *
 * Moodle's own "click to enter text" password widget depends on JavaScript that may not run on every
 * site (caching, blocked scripts); a plain field always works. The value is masked in the configuration log.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_secret extends \admin_setting_configtext {
    /**
     * Constructor.
     *
     * @param string $name Setting name, 'plugin/name'.
     * @param string $visiblename Label.
     * @param string $description Help text.
     * @param string $defaultsetting Default value.
     */
    public function __construct($name, $visiblename, $description, $defaultsetting) {
        parent::__construct($name, $visiblename, $description, $defaultsetting, PARAM_RAW, 40);
    }

    #[\Override]
    protected function add_to_config_log($name, $oldvalue, $value) {
        parent::add_to_config_log($name, $oldvalue ? '********' : $oldvalue, $value !== '' ? '********' : $value);
    }

    #[\Override]
    public function output_html($data, $query = '') {
        $input = \html_writer::empty_tag('input', [
            'type' => 'password',
            'name' => $this->get_full_name(),
            'id' => $this->get_id(),
            'value' => $this->is_readonly() ? '' : $data,
            'size' => $this->size,
            'class' => 'form-control text-ltr',
            'autocomplete' => 'new-password',
            'disabled' => $this->is_readonly() ? 'disabled' : null,
        ]);
        $element = \html_writer::div($input, 'form-text defaultsnext');
        return format_admin_setting($this, $this->visiblename, $element, $this->description, true, '', null, $query);
    }
}
