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

namespace local_vecos;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_vecos\push::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_vecos\external\receive::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_vecos\external\transfer_status::class)]
/**
 * Courses sent from VECOS (setting accept_push, web services local_vecos_receive and local_vecos_transfer_status).
 *
 * @package    local_vecos
 * @category   test
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_vecos\push
 * @covers     \local_vecos\external\receive
 * @covers     \local_vecos\external\transfer_status
 */
final class push_test extends \advanced_testcase {
    /** A VECOS course. */
    const VECOSID = '7c5d939a-a466-4feb-b690-aed1ca6f0439';
    /** A VECOS version. */
    const VERSIONID = '2b0c0e8e-3f7a-4c55-9d8e-6a1f0c2d4e5f';
    /** A course created with Léa. */
    const LEA = '103c3abd-24e4-4366-896b-ab754ea20ea8';

    /**
     * The VECOS service account: a user with local/vecos:receive at system level, logged in.
     *
     * @return \stdClass
     */
    private function service_account(): \stdClass {
        $generator = $this->getDataGenerator();
        $service = $generator->create_user(['username' => 'vecos-service']);
        $roleid = $generator->create_role(['shortname' => 'vecosservice']);
        assign_capability('local/vecos:receive', CAP_ALLOW, $roleid, \context_system::instance()->id);
        role_assign($roleid, $service->id, \context_system::instance()->id);
        $this->setUser($service);
        return $service;
    }

    /**
     * A teacher whose account is linked to this VECOS account.
     *
     * @param string $sub
     * @return \stdClass
     */
    private function linked_teacher(string $sub): \stdClass {
        global $DB;
        $teacher = $this->getDataGenerator()->create_user();
        $DB->insert_record(account_link::TABLE, (object) ['userid' => $teacher->id, 'sub' => $sub, 'displayname' => 'T',
            'token' => \core\encryption::encrypt('refresh'), 'timecreated' => time(), 'timemodified' => time()]);
        return $teacher;
    }

    /**
     * Off by default: nobody may send, even with the capability.
     */
    public function test_refused_when_the_site_does_not_accept_sends(): void {
        $this->resetAfterTest();
        $this->service_account();
        $this->assertFalse(push::accepted());
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('push_disabled', 'local_vecos'));
        external\receive::execute('u_prof', self::VECOSID, self::VERSIONID, 'lea', self::LEA, 0);
    }

    /**
     * Only the account holding local/vecos:receive may ask.
     */
    public function test_refused_without_the_capability(): void {
        $this->resetAfterTest();
        set_config('accept_push', 1, 'local_vecos');
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\required_capability_exception::class);
        external\receive::execute('u_prof', self::VECOSID, self::VERSIONID, 'lea', self::LEA, 0);
    }

    /**
     * A teacher without a link: `notlinked`, nothing queued, no account made.
     */
    public function test_not_linked(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('accept_push', 1, 'local_vecos');
        $this->service_account();
        $users = $DB->count_records('user');
        $r = external\receive::execute('u_nobody', self::VECOSID, self::VERSIONID, 'lea', self::LEA, 0);
        $this->assertSame(['status' => 'notlinked', 'transfer' => 0], $r);
        $this->assertSame(0, $DB->count_records(transfer::TABLE));
        $this->assertSame($users, $DB->count_records('user'));
    }

    /**
     * A linked teacher: the send is queued for them, in the push category, with a background task; the state can be followed.
     */
    public function test_queued_then_followed(): void {
        global $DB;
        $this->resetAfterTest();
        $category = $this->getDataGenerator()->create_category();
        set_config('accept_push', 1, 'local_vecos');
        set_config('pushcategory', $category->id, 'local_vecos');
        $teacher = $this->linked_teacher('u_prof');
        $this->service_account();
        $r = external\receive::execute('u_prof', self::VECOSID, self::VERSIONID, 'lea', self::LEA, 0);
        $r = \core_external\external_api::clean_returnvalue(external\receive::execute_returns(), $r);
        $this->assertSame('queued', $r['status']);
        $t = $DB->get_record(transfer::TABLE, ['id' => $r['transfer']], '*', MUST_EXIST);
        $expected = ['push', (int) $teacher->id, (int) SITEID, (int) $category->id, self::VECOSID, self::VERSIONID];
        $actual = [$t->direction, (int) $t->userid, (int) $t->courseid, (int) $t->categoryid, $t->vecosid, $t->versionid];
        $this->assertSame($expected, $actual);
        $tasks = \core\task\manager::get_adhoc_tasks(task\receive_course::class);
        $this->assertCount(1, $tasks);
        $this->assertSame(self::LEA, reset($tasks)->get_custom_data()->lea);
        $s = external\transfer_status::execute((int) $r['transfer']);
        $this->assertSame(['status' => 'queued', 'message' => '', 'courseurl' => ''], $s);

        $course = $this->getDataGenerator()->create_course();
        transfer::update((int) $t->id, ['status' => 'done', 'newcourseid' => $course->id]);
        $s = external\transfer_status::execute((int) $r['transfer']);
        $this->assertSame((new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false), $s['courseurl']);
        transfer::update((int) $t->id, ['status' => 'failed', 'message' => 'restore: error']);
        $s = external\transfer_status::execute((int) $r['transfer']);
        $this->assertSame(['status' => 'failed', 'message' => 'restore: error', 'courseurl' => ''], $s);
    }

    /**
     * Bad identifiers, an unknown origin, a course of this site that does not exist: refused.
     */
    public function test_bad_parameters(): void {
        $this->resetAfterTest();
        set_config('accept_push', 1, 'local_vecos');
        $this->linked_teacher('u_prof');
        $this->service_account();
        $cases = [
            ['not-a-uuid', self::VERSIONID, 'lea', self::LEA, 0],
            [self::VECOSID, self::VERSIONID, 'lea', '', 0],
            [self::VECOSID, self::VERSIONID, 'other', self::LEA, 0],
            [self::VECOSID, self::VERSIONID, 'moodle-vecos', '', 99999],
        ];
        foreach ($cases as $a) {
            try {
                external\receive::execute('u_prof', ...$a);
                $this->fail('accepted: ' . json_encode($a));
            } catch (\invalid_parameter_exception $e) {
                $this->assertInstanceOf(\invalid_parameter_exception::class, $e);
            }
        }
    }

    /**
     * A course created with Léa: the version is written into the backup VECOS rebuilt, restored as a new course of the push
     * category under the name VECOS gives, and the teacher is its editing teacher.
     */
    public function test_lea_backup_with_the_version_written_then_given(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $category = $this->getDataGenerator()->create_category();
        $teacher = $this->getDataGenerator()->create_user();
        $t = (object) ['direction' => 'push', 'courseid' => SITEID, 'userid' => get_admin()->id, 'status' => 'reading',
            'vecosid' => self::VECOSID, 'versionid' => self::VERSIONID, 'categoryid' => $category->id,
            'name' => 'Welcoming customers — My copy', 'done' => 0, 'total' => 0, 'timecreated' => time(),
            'timemodified' => time()];
        $t->id = $DB->insert_record(transfer::TABLE, $t);
        $version = [
            'origine' => ['nomComplet' => 'Welcoming customers', 'nomCourt' => 'Welcoming customers', 'activites' => [1, 3]],
            'nouveau' => ['nomComplet' => 'Welcoming customers — My copy', 'nomCourt' => 'Welcoming customers — My copy'],
            'champs' => [['champ' => 'activite.contenu', 'section' => 1, 'activite' => 1, 'module' => 'page',
                'texte' => 'Say hello warmly and smile.', 'html' => '<p>Say hello warmly and smile.</p>',
                'changements' => [['genre' => 'remplace', 'avant' => 'Say hello', 'apres' => 'Say hello warmly',
                    'html' => 'Say hello warmly']]]],
            'aFaire' => [],
        ];

        $write = function (string $dir) use ($version) {
            rewriter::write_version($dir, $version);
        };
        $newcourseid = course_import::restore_file($t, __DIR__ . '/fixtures/vecos_course.mbz', $write);
        push::give($newcourseid, (int) $teacher->id);

        $new = get_course($newcourseid);
        $this->assertSame('Welcoming customers — My copy', $new->fullname);
        $this->assertSame((int) $category->id, (int) $new->category);
        $content = $DB->get_field_sql('SELECT p.content FROM {page} p WHERE p.course = ? AND p.name = ?', [$newcourseid,
            'Greeting a customer']);
        $this->assertStringContainsString('Say hello warmly and smile.', $content, 'the version is written');
        $context = \context_course::instance($newcourseid);
        $this->assertTrue(is_enrolled($context, $teacher));
        $this->assertSame(['editingteacher'], array_values(array_map(function ($r) {
            return $r->shortname;
        }, get_user_roles($context, $teacher->id, false))));
        $this->assertSame(1, $DB->count_records_sql('SELECT COUNT(1) FROM {user_enrolments} ue
            JOIN {enrol} e ON e.id = ue.enrolid WHERE e.courseid = ?', [$newcourseid]), 'only the teacher');
    }

    /**
     * A send that runs while the site stopped accepting sends fails without making a course.
     */
    public function test_run_when_no_longer_accepted(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('accept_push', 1, 'local_vecos');
        $teacher = $this->linked_teacher('u_prof');
        $id = push::queue((int) $teacher->id, self::VECOSID, self::VERSIONID, 'lea', self::LEA, 0);
        set_config('accept_push', 0, 'local_vecos');
        $courses = $DB->count_records('course');
        push::run($id, self::LEA);
        $this->assertSame('failed', $DB->get_field(transfer::TABLE, 'status', ['id' => $id]));
        $this->assertSame($courses, $DB->count_records('course'));
    }
}
