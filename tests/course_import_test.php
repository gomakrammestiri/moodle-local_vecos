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

#[\PHPUnit\Framework\Attributes\CoversClass(\local_vecos\course_import::class)]
/**
 * Tests for bringing a course created in VECOS into Moodle.
 *
 * The fixture is a backup made by VECOS itself for an invented course: three lessons, the second one still empty.
 *
 * @package    local_vecos
 * @category   test
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_vecos\course_import
 */
final class course_import_test extends \advanced_testcase {
    /**
     * A transfer record for an import.
     *
     * @param int $courseid
     * @param int $userid
     * @param int $categoryid
     * @param string|null $name
     * @return \stdClass
     */
    private function transfer(int $courseid, int $userid, int $categoryid, ?string $name = null): \stdClass {
        global $DB;
        $t = (object) ['direction' => 'import', 'courseid' => $courseid, 'userid' => $userid, 'status' => 'queued',
            'vecosid' => '7c5d939a-a466-4feb-b690-aed1ca6f0439', 'categoryid' => $categoryid, 'name' => $name, 'done' => 0,
            'total' => 0, 'timecreated' => time(), 'timemodified' => time()];
        $t->id = $DB->insert_record(transfer::TABLE, $t);
        return $t;
    }

    /**
     * The backup made by VECOS becomes a new course: one section and one Page per written lesson, the answer folded.
     */
    public function test_restore_file_into_a_new_course(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['fullname' => 'Where it started', 'shortname' => 'START']);
        $category = $generator->create_category();
        $before = $DB->count_records('course');
        $t = $this->transfer($course->id, get_admin()->id, $category->id);

        $newcourseid = course_import::restore_file($t, __DIR__ . '/fixtures/vecos_course.mbz');

        $this->assertSame($before + 1, $DB->count_records('course'));
        $new = get_course($newcourseid);
        $this->assertSame('Welcoming customers', $new->fullname);
        $this->assertSame((int) $category->id, (int) $new->category);
        $this->assertSame('topics', $new->format);
        $this->assertStringContainsString('New sales staff', $new->summary);
        $sections = $DB->get_records('course_sections', ['course' => $newcourseid], 'section', 'section, name');
        $this->assertSame(['Greeting a customer', 'Still to write', 'Rephrasing'], [$sections[1]->name, $sections[2]->name,
            $sections[3]->name], 'one section per lesson, the empty one kept');
        $pages = $DB->get_records_sql('SELECT p.name, p.content FROM {page} p WHERE p.course = ? ORDER BY p.id', [$newcourseid]);
        $this->assertSame(['Greeting a customer', 'Rephrasing'], array_keys($pages), 'one Page per written lesson');
        $this->assertStringContainsString('<details><summary>Show the answer</summary>', $pages['Greeting a customer']->content);
        $this->assertSame(0, $DB->count_records_sql('SELECT COUNT(1) FROM {user_enrolments} ue
            JOIN {enrol} e ON e.id = ue.enrolid WHERE e.courseid = ?', [$newcourseid]), 'nobody enrolled');
        $this->assertSame('Where it started', get_course($course->id)->fullname, 'the course of the page is unchanged');
        $record = $DB->get_record(transfer::TABLE, ['id' => $t->id]);
        $this->assertSame('done', $record->status);
        $this->assertSame((int) $newcourseid, (int) $record->newcourseid);
    }

    /**
     * The name chosen by the teacher wins over the VECOS title.
     */
    public function test_restore_file_with_a_chosen_name(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $t = $this->transfer($course->id, get_admin()->id, (int) $course->category, 'Customers, spring session');
        $newcourseid = course_import::restore_file($t, __DIR__ . '/fixtures/vecos_course.mbz');
        $this->assertSame('Customers, spring session', get_course($newcourseid)->fullname);
    }

    /**
     * Without the right to create a course in the category, nothing is asked of VECOS and no course is created.
     */
    public function test_run_refused_without_capability(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('enabled', 1, 'local_vecos');
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $before = $DB->count_records('course');
        $id = course_import::queue($course->id, $teacher->id, '7c5d939a-a466-4feb-b690-aed1ca6f0439', (int) $course->category, '');
        $this->assertSame(1, $DB->count_records('task_adhoc', ['classname' => '\\local_vecos\\task\\import_course']));

        course_import::run($id);

        $record = $DB->get_record(transfer::TABLE, ['id' => $id]);
        $this->assertSame('failed', $record->status);
        $this->assertSame($before, $DB->count_records('course'));
        course_import::run($id);
        $this->assertSame($before, $DB->count_records('course'), 'never replayed');
    }
}
