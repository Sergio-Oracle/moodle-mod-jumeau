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
 * Scheduled tasks.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$tasks = [
    // Course documents sent to RAGFlow (courses with a twin activity), a few files per pass.
    ['classname' => 'mod_jumeau\task\sync_courses', 'blocking' => 0, 'minute' => '*/10', 'hour' => '*',
        'day' => '*', 'month' => '*', 'dayofweek' => '*'],
    // Indexing state of the documents sent.
    ['classname' => 'mod_jumeau\task\refresh_status', 'blocking' => 0, 'minute' => '*/5', 'hour' => '*',
        'day' => '*', 'month' => '*', 'dayofweek' => '*'],
    // Figures of the conversations (completion, report) and expiry of transcripts.
    ['classname' => 'mod_jumeau\task\pull_sessions', 'blocking' => 0, 'minute' => '*/15', 'hour' => '*',
        'day' => '*', 'month' => '*', 'dayofweek' => '*'],
    // Expired sessions with the Moodle agents and their one-hour tokens.
    ['classname' => 'mod_jumeau\task\cleanup_agents', 'blocking' => 0, 'minute' => '*/10', 'hour' => '*',
        'day' => '*', 'month' => '*', 'dayofweek' => '*'],
];
