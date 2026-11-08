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

namespace mod_jumeau;

/**
 * Error raised when the Jumeaux platform cannot be reached or refuses a request.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class jumeaux_exception extends \moodle_exception {
    /** @var int HTTP status (0 when the platform was not reached). */
    public int $status;

    /**
     * Constructor.
     *
     * @param string $message Human readable cause.
     * @param int $status HTTP status.
     */
    public function __construct(string $message, int $status = 0) {
        $this->status = $status;
        parent::__construct('jumeauxerror', 'mod_jumeau', '', $message);
    }
}
