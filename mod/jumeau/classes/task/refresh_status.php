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
use mod_jumeau\rag\indexer;

/**
 * Indexing state of the documents sent to RAGFlow (ready, failed, retried with OCR).
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class refresh_status extends \core\task\scheduled_task {
    #[\Override]
    public function get_name() {
        return get_string('task_refresh_status', 'mod_jumeau');
    }

    #[\Override]
    public function execute() {
        if (config::is_configured()) {
            mtrace('mod_jumeau: ' . json_encode(indexer::refresh_media()));
            mtrace('mod_jumeau: ' . json_encode(indexer::refresh_status()));
            mtrace('mod_jumeau: ' . json_encode(indexer::refresh_raw()));
        }
    }
}
