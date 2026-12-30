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
 * Activity settings form.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');

/**
 * Activity settings form: which twin, grounded in the course documents, transcripts, completion.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_jumeau_mod_form extends moodleform_mod {
    /**
     * Twins offered in this course: those of the course's teachers and of the current user.
     *
     * @return array [options id => label, error message or null]
     */
    private function twin_options(): array {
        global $USER;
        if (!\mod_jumeau\config::has_platform()) {
            return [[], get_string('error_noplatform', 'mod_jumeau')];
        }
        $context = context_course::instance($this->current->course ?? $this->get_course()->id);
        $emails = [core_text::strtolower($USER->email) => true];
        foreach (get_enrolled_users($context, 'moodle/course:manageactivities', 0, 'u.id, u.email') as $u) {
            $emails[core_text::strtolower($u->email)] = true;
        }
        try {
            $twins = \mod_jumeau\config::platform()->twins();
        } catch (\mod_jumeau\jumeaux_exception $e) {
            return [[], $e->getMessage()];
        }
        $options = [];
        foreach ($twins as $t) {
            if (isset($emails[core_text::strtolower($t['owner_email'])])) {
                $suffix = $t['ready'] ? '' : ' ' . get_string('twin_voiceonly', 'mod_jumeau');
                $options[$t['id']] = format_string($t['name']) . ' (' . format_string($t['owner_name']) . ')' . $suffix;
            }
        }
        return [$options, null];
    }

    #[\Override]
    public function definition() {
        $mform = $this->_form;

        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->addElement('text', 'name', get_string('name'), ['size' => 64]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $this->standard_intro_elements();

        $mform->addElement('header', 'twinsection', get_string('twin', 'mod_jumeau'));
        $mform->setExpanded('twinsection');
        [$options, $error] = $this->twin_options();
        if (!empty($this->current->personaid) && !isset($options[$this->current->personaid])) {
            // Twin chosen earlier but no longer listed (platform unreachable, owner left the course): keep it.
            $options[$this->current->personaid] = format_string($this->current->personaname ?? $this->current->personaid);
        }
        if ($error) {
            $mform->addElement('static', 'twinerror', '', html_writer::div(s($error), 'alert alert-warning'));
        }
        $mform->addElement(
            'select',
            'personaid',
            get_string('twin', 'mod_jumeau'),
            ['' => get_string('choosedots')] + $options
        );
        $mform->addRule('personaid', null, 'required', null, 'client');
        $mform->addHelpButton('personaid', 'twin', 'mod_jumeau');
        $coursecontext = context_course::instance($this->current->course ?? $this->get_course()->id);
        if (has_capability('mod/jumeau:managetwin', $coursecontext) && \mod_jumeau\config::has_platform()) {
            $link = html_writer::link(
                new moodle_url('/mod/jumeau/manage.php', ['course' => $coursecontext->instanceid,
                'sesskey' => sesskey()]),
                get_string('managetwin', 'mod_jumeau'),
                ['target' => '_blank', 'class' => 'btn btn-secondary']
            );
            $mform->addElement('static', 'managetwin', '', $link . html_writer::div(
                get_string('managetwin_help', 'mod_jumeau'),
                'form-text text-muted mt-1'
            ));
        }

        $mform->addElement('advcheckbox', 'usecourse', get_string('usecourse', 'mod_jumeau'));
        $mform->setDefault('usecourse', 1);
        $mform->addHelpButton('usecourse', 'usecourse', 'mod_jumeau');

        // Given by the twin only when a student asks how to reach the teacher; pre-filled with the
        // address of the teacher creating the activity, and editable or clearable.
        global $USER;
        $mform->addElement('text', 'contact', get_string('contact', 'mod_jumeau'), ['size' => 50, 'maxlength' => 300]);
        $mform->setType('contact', PARAM_TEXT);
        $mform->addHelpButton('contact', 'contact', 'mod_jumeau');
        if (empty($this->current->instance)) {
            $mform->setDefault('contact', $USER->email ?? '');
        }

        // Moodle assistant (optional, only on sites that set up a Moodle MCP server): off by default.
        if (\mod_jumeau\agents::is_configured()) {
            $mform->addElement('advcheckbox', 'agents', get_string('agentsoption', 'mod_jumeau'));
            $mform->setDefault('agents', 0);
            $mform->addHelpButton('agents', 'agentsoption', 'mod_jumeau');
            // The twin itself may hand the person's Moodle requests to the assistant (confirmations stay on the page).
            $mform->addElement('advcheckbox', 'voiceagents', get_string('voiceagents', 'mod_jumeau'));
            $mform->setDefault('voiceagents', 0);
            $mform->addHelpButton('voiceagents', 'voiceagents', 'mod_jumeau');
            $mform->disabledIf('voiceagents', 'agents', 'notchecked');
        }

        $mform->addElement('header', 'privacysection', get_string('conversations', 'mod_jumeau'));
        $mform->addElement('advcheckbox', 'transcript', get_string('transcript', 'mod_jumeau'));
        $mform->setDefault('transcript', 0);
        $mform->addHelpButton('transcript', 'transcript', 'mod_jumeau');
        $mform->addElement('text', 'retentiondays', get_string('retentiondays', 'mod_jumeau'), ['size' => 5]);
        $mform->setType('retentiondays', PARAM_INT);
        $mform->setDefault('retentiondays', 180);
        $mform->addHelpButton('retentiondays', 'retentiondays', 'mod_jumeau');

        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    #[\Override]
    public function add_completion_rules() {
        $mform = $this->_form;
        $suffix = $this->get_suffix();
        $group = [
            $mform->createElement(
                'checkbox',
                'completionminutesenabled' . $suffix,
                '',
                get_string('completionminutes', 'mod_jumeau')
            ),
            $mform->createElement('text', 'completionminutes' . $suffix, '', ['size' => 3]),
        ];
        $mform->setType('completionminutes' . $suffix, PARAM_INT);
        $mform->addGroup(
            $group,
            'completionminutesgroup' . $suffix,
            get_string('completionminutesgroup', 'mod_jumeau'),
            ' ',
            false
        );
        $mform->disabledIf('completionminutes' . $suffix, 'completionminutesenabled' . $suffix, 'notchecked');
        return ['completionminutesgroup' . $suffix];
    }

    #[\Override]
    public function completion_rule_enabled($data) {
        $suffix = $this->get_suffix();
        return !empty($data['completionminutesenabled' . $suffix]) && (int) ($data['completionminutes' . $suffix] ?? 0) > 0;
    }

    #[\Override]
    public function data_preprocessing(&$defaultvalues) {
        parent::data_preprocessing($defaultvalues);
        $suffix = $this->get_suffix();
        $defaultvalues['completionminutesenabled' . $suffix] = !empty($defaultvalues['completionminutes']) ? 1 : 0;
        if (empty($defaultvalues['completionminutes'])) {
            $defaultvalues['completionminutes' . $suffix] = 5;
        }
    }

    #[\Override]
    public function data_postprocessing($data) {
        parent::data_postprocessing($data);
        $suffix = $this->get_suffix();
        if (!empty($data->completionunlocked)) {
            $auto = !empty($data->{'completion' . $suffix}) && $data->{'completion' . $suffix} == COMPLETION_TRACKING_AUTOMATIC;
            if (!$auto || empty($data->{'completionminutesenabled' . $suffix})) {
                $data->{'completionminutes' . $suffix} = 0;
            }
        }
        // Name shown if the platform is unreachable later.
        if (!empty($data->personaid)) {
            $element = $this->_form->getElement('personaid');
            foreach ($element->_options as $option) {
                if ((string) $option['attr']['value'] === (string) $data->personaid) {
                    $data->personaname = $option['text'];
                }
            }
        }
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (empty($data['personaid'])) {
            $errors['personaid'] = get_string('required');
        }
        if ((int) ($data['retentiondays'] ?? 0) < 0) {
            $errors['retentiondays'] = get_string('error_retention', 'mod_jumeau');
        }
        $suffix = $this->get_suffix();
        if (!empty($data['completionminutesenabled' . $suffix]) && (int) ($data['completionminutes' . $suffix] ?? 0) <= 0) {
            $errors['completionminutesgroup' . $suffix] = get_string('error_minutes', 'mod_jumeau');
        }
        return $errors;
    }
}
