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

namespace mod_jumeau\rag;

use mod_jumeau\config;

/**
 * Which RAGFlow knowledge base holds the documents of a course.
 *
 * mod_jumeau indexes the courses that contain a twin activity on its own. When the AI provider aiprovider_ragflow
 * is also installed, already indexes the course and uses the same RAGFlow engine, its knowledge base is reused
 * instead (setting "reuseprovider"): the course is not sent twice. This is an option, never a requirement.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sources {
    /**
     * Knowledge base of aiprovider_ragflow for this course, when it can be reused.
     *
     * @param int $courseid Course id.
     * @return string|null RAGFlow knowledge base id.
     */
    public static function provider_dataset(int $courseid): ?string {
        global $DB;
        if (!config::get('reuseprovider', 1) || !config::is_configured()) {
            return null;
        }
        $dbman = $DB->get_manager();
        if (!$dbman->table_exists('aiprovider_ragflow_dataset') || !$dbman->table_exists('aiprovider_ragflow_doc')) {
            return null;
        }
        // Same engine only: a knowledge base id means nothing on another RAGFlow server.
        try {
            $theirs = ragflow_client::normalize_url((string) get_config('aiprovider_ragflow', 'ragflowurl'));
            $ours = ragflow_client::normalize_url((string) config::get('ragflowurl'));
        } catch (ragflow_exception $e) {
            return null;
        }
        if ($theirs !== $ours) {
            return null;
        }
        $row = $DB->get_record('aiprovider_ragflow_dataset', ['courseid' => $courseid]);
        if (!$row || !$DB->record_exists('aiprovider_ragflow_doc', ['courseid' => $courseid, 'status' => 'ready'])) {
            return null;
        }
        return $row->datasetid;
    }

    /**
     * Knowledge bases searched for a course's twin (empty when nothing is indexed yet).
     *
     * @param int $courseid Course id.
     * @return string[]
     */
    public static function datasets(int $courseid): array {
        global $DB;
        if ($provider = self::provider_dataset($courseid)) {
            return [$provider];
        }
        $own = $DB->get_record('jumeau_dataset', ['courseid' => $courseid]);
        if ($own && $DB->record_exists('jumeau_doc', ['courseid' => $courseid, 'status' => 'ready'])) {
            return [$own->datasetid];
        }
        return [];
    }

    /**
     * Courses this plugin indexes itself: those with a twin activity grounded in the course, unless the AI
     * provider already covers them.
     *
     * @return int[]
     */
    public static function courses_to_index(): array {
        global $DB;
        $courses = $DB->get_fieldset_sql('SELECT DISTINCT course FROM {jumeau} WHERE usecourse = 1');
        return array_values(array_filter(array_map('intval', $courses), fn($c) => self::provider_dataset($c) === null));
    }

    /**
     * Indexing state of a course for the activity page: documents ready, being indexed, failed.
     *
     * @param int $courseid Course id.
     * @return array source ('provider', 'own' or 'none'), ready, indexing, failed.
     */
    public static function state(int $courseid): array {
        global $DB;
        if (self::provider_dataset($courseid)) {
            $table = 'aiprovider_ragflow_doc';
            $source = 'provider';
        } else {
            $table = 'jumeau_doc';
            $source = $DB->record_exists('jumeau_doc', ['courseid' => $courseid]) ? 'own' : 'none';
        }
        $count = fn($status) => $source === 'none' ? 0 : $DB->count_records($table, ['courseid' => $courseid, 'status' => $status]);
        // A video or audio recording being transcribed by the platform counts as being indexed.
        $indexing = $count('indexing') + ($table === 'jumeau_doc' ? $count('transcribing') : 0);
        return ['source' => $source, 'ready' => $count('ready'), 'indexing' => $indexing, 'failed' => $count('failed')];
    }
}
