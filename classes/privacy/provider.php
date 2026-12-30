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

namespace mod_jumeau\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_jumeau\config;
use mod_jumeau\conversations;

/**
 * Privacy: the conversations started by a user (figures kept in Moodle) and what is sent to the Jumeaux platform.
 * Deleting a user's data also deletes their conversations on the platform.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('jumeau_conv', [
            'userid' => 'privacy:metadata:jumeau_conv:userid',
            'sessionid' => 'privacy:metadata:jumeau_conv:sessionid',
            'duration' => 'privacy:metadata:jumeau_conv:duration',
            'turns' => 'privacy:metadata:jumeau_conv:turns',
            'timecreated' => 'privacy:metadata:jumeau_conv:timecreated',
        ], 'privacy:metadata:jumeau_conv');
        $collection->add_database_table('jumeau_agent', [
            'userid' => 'privacy:metadata:jumeau_agent:userid',
            'role' => 'privacy:metadata:jumeau_agent:role',
            'history' => 'privacy:metadata:jumeau_agent:history',
            'expires' => 'privacy:metadata:jumeau_agent:expires',
        ], 'privacy:metadata:jumeau_agent');
        $collection->add_database_table('jumeau_voice', [
            'userid' => 'privacy:metadata:jumeau_voice:userid',
            'expires' => 'privacy:metadata:jumeau_voice:expires',
        ], 'privacy:metadata:jumeau_voice');
        $collection->add_external_location_link('jumeaux', [
            'learner_ref' => 'privacy:metadata:jumeaux:learner_ref',
            'learner_name' => 'privacy:metadata:jumeaux:learner_name',
            'speech' => 'privacy:metadata:jumeaux:speech',
            'exchanges' => 'privacy:metadata:jumeaux:exchanges',
            'contact' => 'privacy:metadata:jumeaux:contact',
            'replier_name' => 'privacy:metadata:jumeaux:replier_name',
        ], 'privacy:metadata:jumeaux');
        $collection->add_external_location_link('agents', [
            'question' => 'privacy:metadata:agents:question',
            'firstname' => 'privacy:metadata:agents:firstname',
            'token' => 'privacy:metadata:agents:token',
        ], 'privacy:metadata:agents');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $sql = "SELECT ctx.id FROM {context} ctx
                   JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :level
                   JOIN {modules} m ON m.id = cm.module AND m.name = 'jumeau'
                   JOIN {jumeau_conv} c ON c.jumeauid = cm.instance
                  WHERE c.userid = :userid";
        $list = new contextlist();
        $list->add_from_sql($sql, ['level' => CONTEXT_MODULE, 'userid' => $userid]);
        return $list;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if (!$context instanceof \context_module) {
            return;
        }
        $sql = "SELECT c.userid FROM {jumeau_conv} c
                   JOIN {course_modules} cm ON cm.instance = c.jumeauid
                   JOIN {modules} m ON m.id = cm.module AND m.name = 'jumeau'
                  WHERE cm.id = :cmid";
        $userlist->add_from_sql('userid', $sql, ['cmid' => $context->instanceid]);
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_module) {
                continue;
            }
            $cm = get_coursemodule_from_id('jumeau', $context->instanceid);
            if (!$cm) {
                continue;
            }
            $rows = $DB->get_records('jumeau_conv', ['jumeauid' => $cm->instance, 'userid' => $userid], 'timecreated');
            $data = array_map(fn($r) => [
                'started' => \core_privacy\local\request\transform::datetime($r->timecreated),
                'duration_seconds' => (int) $r->duration,
                'questions' => (int) $r->turns,
                'mode' => $r->mode,
            ], array_values($rows));
            writer::with_context($context)->export_data(
                [get_string('conversations', 'mod_jumeau')],
                (object) ['conversations' => $data]
            );
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB, $CFG;
        if (!$context instanceof \context_module || !($cm = get_coursemodule_from_id('jumeau', $context->instanceid))) {
            return;
        }
        self::delete_remote(['activity_ref' => (string) $cm->id]);
        $DB->delete_records('jumeau_conv', ['jumeauid' => $cm->instance]);
        $DB->delete_records('jumeau_agent', ['cmid' => $cm->id]);
        $DB->delete_records('jumeau_voice', ['cmid' => $cm->id]);
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_module && ($cm = get_coursemodule_from_id('jumeau', $context->instanceid))) {
                self::delete_remote(['learner_ref' => conversations::learner_ref($userid), 'activity_ref' => (string) $cm->id]);
                $DB->delete_records('jumeau_conv', ['jumeauid' => $cm->instance, 'userid' => $userid]);
                $DB->delete_records('jumeau_agent', ['cmid' => $cm->id, 'userid' => $userid]);
                $DB->delete_records('jumeau_voice', ['cmid' => $cm->id, 'userid' => $userid]);
            }
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;
        $context = $userlist->get_context();
        if (!$context instanceof \context_module || !($cm = get_coursemodule_from_id('jumeau', $context->instanceid))) {
            return;
        }
        foreach ($userlist->get_userids() as $userid) {
            self::delete_remote(['learner_ref' => conversations::learner_ref((int) $userid), 'activity_ref' => (string) $cm->id]);
            $DB->delete_records('jumeau_conv', ['jumeauid' => $cm->instance, 'userid' => $userid]);
            $DB->delete_records('jumeau_agent', ['cmid' => $cm->id, 'userid' => $userid]);
            $DB->delete_records('jumeau_voice', ['cmid' => $cm->id, 'userid' => $userid]);
        }
    }

    /**
     * Delete conversations on the platform (best effort: a later retry is the administrator's call).
     *
     * @param array $filters learner_ref and/or activity_ref.
     */
    private static function delete_remote(array $filters): void {
        global $CFG;
        if (!config::has_platform()) {
            return;
        }
        try {
            config::platform()->delete_sessions($CFG->wwwroot, $filters);
        } catch (\mod_jumeau\jumeaux_exception $e) {
            debugging('mod_jumeau: conversations not deleted on the platform: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
