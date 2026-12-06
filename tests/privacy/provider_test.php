<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_vecos\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_vecos\privacy\provider::class)]
/**
 * Tests for the privacy provider.
 *
 * @package    local_vecos
 * @category   test
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_vecos\privacy\provider
 */
final class provider_test extends provider_testcase {
    /**
     * A user with a link and a transfer in a course.
     *
     * @return array [user, course]
     */
    private function setup_data(): array {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $now = time();
        $DB->insert_record('local_vecos_link', (object) ['userid' => $user->id, 'sub' => 'sub-1', 'displayname' => 'Teacher',
            'token' => \core\encryption::encrypt('secret'), 'timecreated' => $now, 'timemodified' => $now]);
        $DB->insert_record('local_vecos_transfer', (object) ['direction' => 'send', 'courseid' => $course->id,
            'userid' => $user->id, 'status' => 'done', 'done' => 0, 'total' => 0, 'timecreated' => $now, 'timemodified' => $now]);
        return [$user, $course];
    }

    /**
     * Contexts, export and deletion.
     */
    public function test_export_and_delete(): void {
        global $DB;
        $this->resetAfterTest();
        [$user, $course] = $this->setup_data();
        $usercontext = \context_user::instance($user->id);
        $coursecontext = \context_course::instance($course->id);
        $contexts = provider::get_contexts_for_userid($user->id)->get_contextids();
        sort($contexts);
        $expected = [$usercontext->id, $coursecontext->id];
        sort($expected);
        $this->assertEquals($expected, $contexts);

        $list = new approved_contextlist($user, 'local_vecos', $expected);
        provider::export_user_data($list);
        $exported = writer::with_context($usercontext)->get_data([get_string('pluginname', 'local_vecos')]);
        $this->assertSame('sub-1', $exported->sub);
        $this->assertObjectNotHasProperty('token', $exported);
        $this->assertCount(1, writer::with_context($coursecontext)->get_data([get_string('pluginname', 'local_vecos')])->transfers);

        provider::delete_data_for_user($list);
        $this->assertSame(0, $DB->count_records('local_vecos_link'));
        $this->assertSame(0, $DB->count_records('local_vecos_transfer'));
    }

    /**
     * Users in a context and deletion for a user list.
     */
    public function test_userlist(): void {
        global $DB;
        $this->resetAfterTest();
        [$user, $course] = $this->setup_data();
        $coursecontext = \context_course::instance($course->id);
        $userlist = new userlist($coursecontext, 'local_vecos');
        provider::get_users_in_context($userlist);
        $this->assertEquals([$user->id], $userlist->get_userids());
        provider::delete_data_for_users(new approved_userlist($coursecontext, 'local_vecos', [$user->id]));
        $this->assertSame(0, $DB->count_records('local_vecos_transfer'));
        $this->assertSame(1, $DB->count_records('local_vecos_link'));
        provider::delete_data_for_all_users_in_context(\context_user::instance($user->id));
        $this->assertSame(0, $DB->count_records('local_vecos_link'));
    }
}
