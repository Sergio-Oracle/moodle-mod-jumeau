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
 * Teacher's digital twin: Moodle callbacks.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Features supported by the activity.
 *
 * @param string $feature FEATURE_xx constant.
 * @return mixed True/false, purpose, or null when unknown.
 */
function jumeau_supports($feature) {
    switch ($feature) {
        case FEATURE_MOD_INTRO:
        case FEATURE_SHOW_DESCRIPTION:
        case FEATURE_BACKUP_MOODLE2:
        case FEATURE_COMPLETION_TRACKS_VIEWS:
        case FEATURE_COMPLETION_HAS_RULES:
            return true;
        case FEATURE_GRADE_HAS_GRADE:
        case FEATURE_GROUPS:
            return false;
        case FEATURE_MOD_PURPOSE:
            return MOD_PURPOSE_COMMUNICATION;
        default:
            return null;
    }
}

/**
 * Normalise the form data of an activity.
 *
 * @param stdClass $data Form data.
 * @return stdClass
 */
function jumeau_prepare_record(stdClass $data): stdClass {
    $data->usecourse = empty($data->usecourse) ? 0 : 1;
    $data->transcript = empty($data->transcript) ? 0 : 1;
    $data->contact = \core_text::substr(trim(preg_replace('~\s+~u', ' ', (string) ($data->contact ?? ''))), 0, 300);
    $data->retentiondays = max(0, (int) ($data->retentiondays ?? 180));
    // The form already sets 0 when the rule is unticked (data_postprocessing).
    $data->completionminutes = max(0, (int) ($data->completionminutes ?? 0));
    if (property_exists($data, 'agents')) {
        $data->agents = empty($data->agents) ? 0 : 1;
    }
    if (property_exists($data, 'voiceagents')) {
        $data->voiceagents = empty($data->agents) || empty($data->voiceagents) ? 0 : 1;
    }
    $data->timemodified = time();
    return $data;
}

/**
 * Create an activity.
 *
 * @param stdClass $data Form data.
 * @param mod_jumeau_mod_form|null $mform Form.
 * @return int Instance id.
 */
function jumeau_add_instance($data, $mform = null) {
    global $DB;
    $data = jumeau_prepare_record($data);
    $data->timecreated = $data->timemodified;
    $data->id = $DB->insert_record('jumeau', $data);
    if ($data->usecourse) {
        \mod_jumeau\task\sync_course::queue((int) $data->course); // Course documents for the twin.
    }
    return $data->id;
}

/**
 * Update an activity.
 *
 * @param stdClass $data Form data.
 * @param mod_jumeau_mod_form|null $mform Form.
 * @return bool
 */
function jumeau_update_instance($data, $mform = null) {
    global $DB;
    $data = jumeau_prepare_record($data);
    $data->id = $data->instance;
    $DB->update_record('jumeau', $data);
    if ($data->usecourse) {
        \mod_jumeau\task\sync_course::queue((int) $data->course);
    }
    return true;
}

/**
 * Delete an activity, with its conversations here and on the platform.
 *
 * @param int $id Instance id.
 * @return bool
 */
function jumeau_delete_instance($id) {
    global $CFG, $DB;
    $jumeau = $DB->get_record('jumeau', ['id' => $id]);
    if (!$jumeau) {
        return false;
    }
    $cm = get_coursemodule_from_instance('jumeau', $id, $jumeau->course, false, IGNORE_MISSING);
    if ($cm && \mod_jumeau\config::has_platform()) {
        try {
            \mod_jumeau\config::platform()->delete_sessions($CFG->wwwroot, ['activity_ref' => (string) $cm->id]);
        } catch (\mod_jumeau\jumeaux_exception $e) {
            debugging('mod_jumeau: conversations not deleted on the platform: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
    $DB->delete_records('jumeau_conv', ['jumeauid' => $id]);
    if ($cm) {
        // Open sessions with the Moodle agents end with the activity (their one-hour tokens too).
        foreach ($DB->get_records('jumeau_agent', ['cmid' => $cm->id]) as $row) {
            $DB->delete_records('external_tokens', ['id' => $row->tokenid]);
        }
        $DB->delete_records('jumeau_agent', ['cmid' => $cm->id]);
        $DB->delete_records('jumeau_voice', ['cmid' => $cm->id]);
    }
    $DB->delete_records('jumeau', ['id' => $id]);
    return true;
}

/**
 * Course module info: the completion rule shown on the course page.
 *
 * @param stdClass $coursemodule Course module.
 * @return cached_cm_info|false
 */
function jumeau_get_coursemodule_info($coursemodule) {
    global $DB;
    $jumeau = $DB->get_record(
        'jumeau',
        ['id' => $coursemodule->instance],
        'id, name, intro, introformat, completionminutes'
    );
    if (!$jumeau) {
        return false;
    }
    $info = new cached_cm_info();
    $info->name = $jumeau->name;
    if ($coursemodule->showdescription) {
        $info->content = format_module_intro('jumeau', $jumeau, $coursemodule->id, false);
    }
    if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC) {
        $info->customdata['customcompletionrules']['completionminutes'] = (int) $jumeau->completionminutes;
    }
    return $info;
}

/**
 * Report link in the activity's settings menu.
 *
 * @param settings_navigation $settings Settings navigation.
 * @param navigation_node $node Activity node.
 */
function jumeau_extend_settings_navigation(settings_navigation $settings, navigation_node $node) {
    $cm = $settings->get_page()->cm;
    if ($cm && has_capability('mod/jumeau:viewreports', $cm->context)) {
        $node->add(
            get_string('report', 'mod_jumeau'),
            new moodle_url('/mod/jumeau/report.php', ['id' => $cm->id]),
            navigation_node::TYPE_SETTING,
            null,
            'jumeaureport'
        );
    }
}

/**
 * Mark the activity viewed (completion on view, log).
 *
 * @param stdClass $jumeau Activity record.
 * @param stdClass $course Course.
 * @param cm_info $cm Course module.
 * @param context_module $context Context.
 */
function jumeau_view($jumeau, $course, $cm, $context) {
    global $CFG;
    $event = \mod_jumeau\event\course_module_viewed::create(['objectid' => $jumeau->id, 'context' => $context]);
    $event->add_record_snapshot('course', $course);
    $event->add_record_snapshot('jumeau', $jumeau);
    $event->trigger();
    require_once($CFG->libdir . '/completionlib.php');
    (new completion_info($course))->set_module_viewed($cm);
}
