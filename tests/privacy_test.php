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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/jumeau/tests/classes/http_mock.php');

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_jumeau\privacy\provider;
use mod_jumeau\tests\http_mock;

/**
 * Privacy: export and deletion of a student's conversations, here and on the platform.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_jumeau\privacy\provider
 */
final class privacy_test extends \core_privacy\tests\provider_testcase {
    /**
     * Export then deletion of one user's data; the platform is asked to delete it too.
     */
    public function test_export_and_delete(): void {
        global $DB;
        $this->resetAfterTest();
        $mock = (new http_mock())->on('DELETE', '~/integration/sessions~', [200, ['deleted' => 1]]);
        $mock->install();
        $course = $this->getDataGenerator()->create_course();
        $jumeau = $this->getDataGenerator()->create_module('jumeau', ['course' => $course->id]);
        $context = \context_module::instance($jumeau->cmid);
        $u1 = $this->getDataGenerator()->create_user();
        $u2 = $this->getDataGenerator()->create_user();
        foreach ([[$u1, 's1', 300], [$u2, 's2', 60]] as [$u, $sid, $duration]) {
            $DB->insert_record('jumeau_conv', (object) ['jumeauid' => $jumeau->id, 'userid' => $u->id, 'sessionid' => $sid,
                'duration' => $duration, 'turns' => 3, 'mode' => 'video', 'timecreated' => time()]);
        }

        $this->assertEquals([$context->id], provider::get_contexts_for_userid($u1->id)->get_contextids());
        $userlist = new userlist($context, 'mod_jumeau');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$u1->id, $u2->id], $userlist->get_userids());

        provider::export_user_data(new approved_contextlist($u1, 'mod_jumeau', [$context->id]));
        $data = writer::with_context($context)->get_data([get_string('conversations', 'mod_jumeau')]);
        $this->assertSame(300, $data->conversations[0]['duration_seconds']);

        provider::delete_data_for_user(new approved_contextlist($u1, 'mod_jumeau', [$context->id]));
        $this->assertFalse($DB->record_exists('jumeau_conv', ['userid' => $u1->id]));
        $this->assertTrue($DB->record_exists('jumeau_conv', ['userid' => $u2->id]));
        $uri = urldecode($mock->calls('DELETE', '~/integration/sessions~')[0]['uri']);
        $this->assertStringContainsString('learner_ref=' . conversations::learner_ref((int) $u1->id), $uri);

        provider::delete_data_for_users(new approved_userlist($context, 'mod_jumeau', [$u2->id]));
        $this->assertSame(0, $DB->count_records('jumeau_conv'));
        provider::delete_data_for_all_users_in_context($context);
        $this->assertCount(3, $mock->calls('DELETE', '~/integration/sessions~'));
    }
}
