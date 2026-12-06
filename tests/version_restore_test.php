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

#[\PHPUnit\Framework\Attributes\CoversClass(\local_vecos\version_restore::class)]
/**
 * Tests for bringing a version back: always a new course, the original untouched, no personal data.
 *
 * @package    local_vecos
 * @category   test
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_vecos\version_restore
 */
final class version_restore_test extends \advanced_testcase {
    /**
     * A simulated version (shaped like the VECOS response) restored into a new course.
     */
    public function test_restore_into_a_new_course(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['fullname' => 'Original', 'shortname' => 'ORIG', 'summary' => '<p>Summary.</p>']);
        $page = $generator->create_module('page', ['course' => $course->id, 'name' => 'Week 1',
            'content' => '<p>Read <strong>chapter one</strong> before class.</p>']);
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        $cmids = array_map('intval', $DB->get_fieldset_select('course_modules', 'id', 'course = ?', [$course->id]));
        $version = [
            'nouveau' => ['nomComplet' => 'Original (VECOS)', 'nomCourt' => 'ORIG-V'],
            'origine' => ['nomComplet' => 'Original', 'nomCourt' => 'ORIG', 'activites' => $cmids],
            'champs' => [
                ['champ' => 'cours.resume', 'section' => null, 'activite' => null, 'module' => null, 'texte' => '',
                    'html' => "<p>Summary.</p>\n<p>Added.</p>",
                    'changements' => [['genre' => 'ajoute', 'avant' => null, 'apres' => 'Added.', 'html' => '<p>Added.</p>']]],
                ['champ' => 'activite.contenu', 'section' => null, 'activite' => (int) $page->cmid, 'module' => 'page',
                    'texte' => '', 'html' => '<p>Read chapter two before class.</p>',
                    'changements' => [['genre' => 'remplace', 'avant' => 'chapter one', 'apres' => 'chapter two',
                        'html' => '<p>chapter two</p>']]],
            ],
            'aFaire' => [['titre' => 'Quiz 1', 'motif' => 'to carry over by hand']],
        ];
        $t = (object) ['direction' => 'restore', 'courseid' => $course->id, 'userid' => get_admin()->id, 'status' => 'queued',
            'categoryid' => $course->category, 'name' => null, 'done' => 0, 'total' => 0, 'timecreated' => time(),
            'timemodified' => time()];
        $t->id = $DB->insert_record(transfer::TABLE, $t);

        $newcourseid = version_restore::restore($t, $version);

        $this->assertNotEquals($course->id, $newcourseid);
        $new = get_course($newcourseid);
        $this->assertSame('Original (VECOS)', $new->fullname);
        $this->assertStringContainsString('Added.', $new->summary);
        $content = $DB->get_field_sql('SELECT p.content FROM {page} p JOIN {course_modules} cm ON cm.instance = p.id
            JOIN {modules} m ON m.id = cm.module AND m.name = ? WHERE cm.course = ?', ['page', $newcourseid]);
        $this->assertSame('<p>Read <strong>chapter two</strong> before class.</p>', $content, 'formatting kept');
        $this->assertSame(0, $DB->count_records_sql('SELECT COUNT(1) FROM {user_enrolments} ue
            JOIN {enrol} e ON e.id = ue.enrolid WHERE e.courseid = ?', [$newcourseid]), 'no enrolments copied');
        $this->assertSame('<p>Summary.</p>', get_course($course->id)->summary, 'original course unchanged');
        $this->assertSame(
            '<p>Read <strong>chapter one</strong> before class.</p>',
            $DB->get_field('page', 'content', ['id' => $page->id])
        );
        $record = $DB->get_record(transfer::TABLE, ['id' => $t->id]);
        $this->assertSame('done', $record->status);
        $report = json_decode($record->report, true);
        $this->assertSame([['title' => 'Quiz 1', 'reason' => 'to carry over by hand']], $report['todo']);
        $this->assertSame(2, $report['kept']);
    }

    /**
     * A version of another course is refused, and no course is created.
     */
    public function test_other_course_refused(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Mine', 'shortname' => 'MINE']);
        $before = $DB->count_records('course');
        $t = (object) ['id' => $DB->insert_record(transfer::TABLE, (object) ['direction' => 'restore', 'courseid' => $course->id,
            'userid' => get_admin()->id, 'status' => 'queued', 'categoryid' => $course->category, 'done' => 0, 'total' => 0,
            'timecreated' => time(), 'timemodified' => time()]), 'courseid' => $course->id, 'userid' => get_admin()->id,
            'categoryid' => $course->category, 'name' => null];
        $version = ['nouveau' => [], 'origine' => ['nomComplet' => 'Other', 'nomCourt' => 'OTHER', 'activites' => [999999]],
            'champs' => [['champ' => 'activite.consigne', 'activite' => 999999, 'module' => 'page', 'html' => '<p>x</p>',
                'changements' => []]]];
        try {
            version_restore::restore($t, $version);
            $this->fail('a version of another course must be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('restore_othercourse', $e->errorcode);
        }
        $this->assertSame($before, $DB->count_records('course'));
    }
}
