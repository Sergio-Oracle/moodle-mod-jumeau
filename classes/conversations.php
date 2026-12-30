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

use mod_jumeau\rag\sources;

/**
 * Conversations of the students with the teacher's twin.
 *
 * The platform holds the conversation (questions, answers when the activity keeps transcripts); Moodle keeps
 * which student started which conversation and its figures (duration, questions), for completion and the
 * report. A student is known to the platform only by an opaque reference (hash of this site and user id) and
 * a first name.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class conversations {
    /**
     * Opaque reference of a user on the platform (stable, not reversible without this site's identifier).
     *
     * @param int $userid User id.
     * @return string
     */
    public static function learner_ref(int $userid): string {
        return substr(hash('sha256', get_site_identifier() . '|' . $userid), 0, 32);
    }

    /**
     * Open a conversation for the current user and return the one-time link to it.
     *
     * @param \stdClass $jumeau Activity record.
     * @param \cm_info|\stdClass $cm Course module.
     * @param \stdClass $course Course.
     * @param \stdClass $user Student.
     * @return string Link to the conversation (single use, a few minutes).
     * @throws jumeaux_exception
     */
    public static function start(\stdClass $jumeau, $cm, \stdClass $course, \stdClass $user): string {
        global $CFG, $DB, $SITE;
        $rag = null;
        if ($jumeau->usecourse && config::is_configured() && ($datasets = sources::datasets((int) $course->id))) {
            $rag = [
                'url' => (string) config::get('ragflowurl'),
                'api_key' => config::secret('ragflowkey'),
                'dataset_ids' => $datasets,
            ];
        }
        $session = config::platform()->create_session([
            'persona_id' => $jumeau->personaid,
            'platform' => $CFG->wwwroot,
            'institution' => \core_text::substr(format_string($SITE->fullname), 0, 200),
            'course_ref' => (string) $course->id,
            'course_name' => \core_text::substr(format_string($course->fullname), 0, 200),
            'activity_ref' => (string) $cm->id,
            'learner_ref' => self::learner_ref((int) $user->id),
            'learner_name' => \core_text::substr((string) $user->firstname, 0, 120),
            'transcript' => (bool) $jumeau->transcript,
            'rag' => $rag,
            // Teacher's contact details: the twin gives them only if the student asks.
            'contact' => (string) ($jumeau->contact ?? ''),
        ] + self::assistant($jumeau, $cm));
        $now = time();
        $DB->insert_record('jumeau_conv', (object) [
            'jumeauid' => $jumeau->id, 'userid' => $user->id, 'sessionid' => $session['session_id'],
            'duration' => 0, 'turns' => 0, 'unanswered' => 0, 'ended' => 0,
            'timecreated' => $now, 'timemodified' => $now,
        ]);
        return $session['join_url'];
    }

    /**
     * Access of the twin to the person's Moodle assistant (voice option of the activity), none when off.
     *
     * @param \stdClass $jumeau Activity record.
     * @param \cm_info|\stdClass $cm Course module.
     * @return array ['assistant' => {url, key}] or []
     */
    private static function assistant(\stdClass $jumeau, $cm): array {
        $context = \context_module::instance($cm->id);
        if (!agents::voice_available($jumeau, $context)) {
            return [];
        }
        return ['assistant' => [
            'url' => (new \moodle_url('/mod/jumeau/agents_voice.php'))->out(false),
            'key' => agents::voice_key($cm),
        ]];
    }

    /**
     * Read the figures of an activity's conversations back from the platform, then update completion.
     *
     * @param int $jumeauid Activity id.
     * @return array[] Sessions as returned by the platform (with exchanges), newest first.
     */
    public static function refresh(int $jumeauid): array {
        global $CFG, $DB;
        $jumeau = $DB->get_record('jumeau', ['id' => $jumeauid], '*', MUST_EXIST);
        [$course, $cm] = get_course_and_cm_from_instance($jumeau, 'jumeau');
        $sessions = config::platform()->sessions($CFG->wwwroot, (string) $cm->id);
        $local = $DB->get_records('jumeau_conv', ['jumeauid' => $jumeauid], '', 'sessionid, id, userid, duration');
        $users = [];
        foreach ($sessions as $s) {
            $row = $local[$s['id']] ?? null;
            if (!$row) {
                continue;
            }
            $DB->update_record('jumeau_conv', (object) [
                'id' => $row->id, 'mode' => $s['mode'] ?? null, 'duration' => (int) ($s['duration_s'] ?? 0),
                'turns' => (int) ($s['turns'] ?? 0), 'unanswered' => (int) ($s['unanswered'] ?? 0),
                'ended' => empty($s['ended_at']) ? 0 : 1, 'timemodified' => time(),
            ]);
            if ((int) $row->duration !== (int) ($s['duration_s'] ?? 0)) {
                $users[$row->userid] = true;
            }
        }
        if ($users && $jumeau->completionminutes) {
            require_once($CFG->libdir . '/completionlib.php');
            $completion = new \completion_info($course);
            if ($completion->is_enabled($cm)) {
                foreach (array_keys($users) as $userid) {
                    $completion->update_state($cm, COMPLETION_UNKNOWN, $userid);
                }
            }
        }
        return $sessions;
    }

    /**
     * Questions the course did not answer, grouped by wording (anonymous: no student is named), newest first.
     *
     * @param array[] $sessions Sessions as returned by the platform.
     * @return array[] key => [question, targets ([sessionid, index]), reply, replyat, seen, total].
     */
    public static function unanswered(array $sessions): array {
        $groups = [];
        foreach ($sessions as $s) {
            foreach ($s['exchanges'] ?? [] as $i => $e) {
                if (!empty($e['covered']) || trim((string) ($e['question'] ?? '')) === '') {
                    continue;
                }
                $key = sha1(\core_text::strtolower(preg_replace('/\s+/u', ' ', trim($e['question']))));
                $g = $groups[$key] ?? ['question' => $e['question'], 'targets' => [], 'reply' => null,
                    'replyat' => null, 'seen' => 0, 'total' => 0];
                $g['targets'][] = [(string) $s['id'], (int) ($e['index'] ?? $i)];
                $g['total']++;
                if (!empty($e['reply'])) {
                    if ($g['replyat'] === null || strcmp((string) $e['reply_at'], (string) $g['replyat']) > 0) {
                        $g['reply'] = $e['reply'];
                        $g['replyat'] = $e['reply_at'];
                    }
                    $g['seen'] += empty($e['reply_seen_at']) ? 0 : 1;
                }
                $groups[$key] = $g;
            }
        }
        return $groups;
    }

    /**
     * Send the teacher's answer to every student who asked this question: it shows in their conversation with
     * the twin (now or at the next one), and they get a Moodle notification. The teacher never learns who asked.
     *
     * @param \stdClass $jumeau Activity record.
     * @param \cm_info|\stdClass $cm Course module.
     * @param array $targets [sessionid, index] pairs (from unanswered()).
     * @param string $text Teacher's answer.
     * @param \stdClass $teacher Teacher.
     * @param string $question Question, for the notification.
     * @return int Number of students reached.
     * @throws jumeaux_exception
     */
    public static function reply(
        \stdClass $jumeau,
        $cm,
        array $targets,
        string $text,
        \stdClass $teacher,
        string $question
    ): int {
        global $CFG, $DB;
        $platform = config::platform();
        $name = \core_text::substr(fullname($teacher), 0, 120);
        $users = [];
        foreach ($targets as [$sessionid, $index]) {
            $platform->reply($sessionid, (int) $index, $text, $name);
            $userid = $DB->get_field('jumeau_conv', 'userid', ['jumeauid' => $jumeau->id, 'sessionid' => $sessionid]);
            if ($userid) {
                $users[(int) $userid] = true;
            }
        }
        $url = new \moodle_url('/mod/jumeau/view.php', ['id' => $cm->id]);
        $activity = format_string($jumeau->name, true, ['context' => \context_module::instance($cm->id), 'escape' => false]);
        $a = (object) ['teacher' => $name, 'question' => $question, 'reply' => $text, 'activity' => $activity];
        [$plain, $html] = self::reply_message($a);
        foreach (array_keys($users) as $userid) {
            $message = new \core\message\message();
            $message->component = 'mod_jumeau';
            $message->name = 'teacherreply';
            $message->userfrom = $teacher;
            $message->userto = $userid;
            $message->subject = get_string('notify_subject', 'mod_jumeau');
            $message->fullmessage = $plain;
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = $html;
            $message->smallmessage = get_string('notify_small', 'mod_jumeau', $a);
            $message->notification = 1;
            $message->contexturl = $url->out(false);
            $message->contexturlname = $activity;
            $message->courseid = $jumeau->course;
            // A site without outgoing mail makes the email processor print debugging traces, which would also
            // stop the redirect after the answer: keep them in the server log, never on the teacher's page.
            $display = $CFG->debugdisplay ?? null;
            $CFG->debugdisplay = 0;
            ob_start();
            try {
                message_send($message);
            } finally {
                ob_end_clean();
                $CFG->debugdisplay = $display;
            }
        }
        return count($users);
    }

    /**
     * Body of the notification of a teacher's answer, as plain text (email) and HTML (Moodle notifications):
     * built here rather than in one language string, so that line breaks are real ones on every site.
     *
     * @param \stdClass $a teacher, activity, question, reply.
     * @return string[] [plain text, HTML]
     */
    public static function reply_message(\stdClass $a): array {
        $intro = get_string('notify_intro', 'mod_jumeau', $a);
        $asked = get_string('notify_question', 'mod_jumeau');
        $answer = get_string('notify_answer', 'mod_jumeau', $a->teacher);
        $footer = get_string('notify_footer', 'mod_jumeau');
        $plain = implode("\n\n", [$intro, $asked . "\n" . $a->question, $answer . "\n" . $a->reply, $footer]);
        $html = \html_writer::tag('p', s($intro))
            . \html_writer::tag('p', \html_writer::tag('strong', s($asked)) . \html_writer::empty_tag('br') . s($a->question))
            . \html_writer::tag('p', \html_writer::tag('strong', s($answer)) . \html_writer::empty_tag('br')
                . nl2br(s($a->reply)))
            . \html_writer::tag('p', s($footer));
        return [$plain, $html];
    }

    /**
     * Minutes of conversation of a user in an activity.
     *
     * @param int $jumeauid Activity id.
     * @param int $userid User id.
     * @return int
     */
    public static function minutes(int $jumeauid, int $userid): int {
        global $DB;
        $seconds = $DB->get_field_sql(
            'SELECT COALESCE(SUM(duration), 0) FROM {jumeau_conv} WHERE jumeauid = ? AND userid = ?',
            [$jumeauid, $userid]
        );
        return intdiv((int) $seconds, 60);
    }

    /**
     * Delete on the platform the conversations older than the activity's retention period. Moodle keeps only
     * their figures (duration, number of questions), which completion relies on.
     *
     * @param \stdClass $jumeau Activity record.
     * @return int Conversations deleted on the platform.
     */
    public static function expire(\stdClass $jumeau): int {
        global $CFG;
        if ((int) $jumeau->retentiondays <= 0) {
            return 0;
        }
        $cm = get_coursemodule_from_instance('jumeau', $jumeau->id, $jumeau->course, false, IGNORE_MISSING);
        if (!$cm) {
            return 0;
        }
        $before = gmdate('Y-m-d\TH:i:s\Z', time() - (int) $jumeau->retentiondays * DAYSECS);
        return config::platform()->delete_sessions($CFG->wwwroot, ['activity_ref' => (string) $cm->id, 'before' => $before]);
    }
}
