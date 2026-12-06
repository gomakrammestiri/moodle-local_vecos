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

#[\PHPUnit\Framework\Attributes\CoversClass(\local_vecos\archive::class)]
/**
 * Tests for the structure backup: the closed list of entries, the rebuilt tar.gz, stability between sendings.
 *
 * @package    local_vecos
 * @category   test
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_vecos\archive
 */
final class archive_test extends \advanced_testcase {
    /**
     * The entries of a tar.gz.
     *
     * @param string $tgz
     * @return array name => content
     */
    private function entries(string $tgz): array {
        $dir = make_request_directory();
        file_put_contents($dir . '/a.tar.gz', $tgz);
        $prefix = 'phar://' . $dir . '/a.tar.gz/';
        $entries = [];
        foreach (new \RecursiveIteratorIterator(new \PharData($dir . '/a.tar.gz')) as $f) {
            $name = substr($f->getPathname(), strlen($prefix));
            $entries[$name] = file_get_contents($prefix . $name);
        }
        ksort($entries);
        return $entries;
    }

    /**
     * Only the closed list of entries is kept.
     */
    public function test_closed_list(): void {
        foreach (
            ['moodle_backup.xml', 'files.xml', 'course/course.xml', 'course/competencies.xml', 'sections/section_12/section.xml',
                'activities/page_7/page.xml', 'activities/page_7/module.xml', 'activities/assign_3/competencies.xml'] as $yes
        ) {
            $this->assertTrue(archive::keep($yes), $yes);
        }
        foreach (
            ['users.xml', 'course/logs.xml', 'activities/assign_3/grades.xml', 'activities/assign_3/page.xml', 'gradebook.xml',
                'files/ab/abcdef', 'activities/forum_2/forum.xml/../users.xml', 'course/enrolments.xml', 'roles.xml'] as $no
        ) {
            $this->assertFalse(archive::keep($no), $no);
        }
    }

    /**
     * Same entries, same archive; long names are kept.
     */
    public function test_tar_gz(): void {
        $long = 'activities/' . str_repeat('a', 60) . '_1/' . str_repeat('a', 60) . '.xml';
        $tgz = archive::tar_gz(['moodle_backup.xml' => '<x/>', 'course/course.xml' => str_repeat('é', 300), $long => 'L']);
        $this->assertSame($tgz, archive::tar_gz([$long => 'L', 'course/course.xml' => str_repeat('é', 300),
            'moodle_backup.xml' => '<x/>']));
        $this->assertSame(['activities/' . str_repeat('a', 60) . '_1/' . str_repeat('a', 60) . '.xml' => 'L',
            'course/course.xml' => str_repeat('é', 300), 'moodle_backup.xml' => '<x/>'], $this->entries($tgz));
    }

    /**
     * The changing parts of moodle_backup.xml are made stable.
     */
    public function test_stabilise(): void {
        $xml = '<moodle_backup><information><name>backup-moodle2-course-2-x-20261206-1200.mbz</name>'
            . '<backup_date>1796000000</backup_date><details><detail backup_id="0123456789abcdef0123456789abcdef"></detail>'
            . '</details></information></moodle_backup>';
        $a = archive::stabilise($xml, 2, 1700000000);
        $this->assertStringContainsString('<name>vecos-course-2.mbz</name>', $a);
        $this->assertStringContainsString('<backup_date>1700000000</backup_date>', $a);
        $this->assertStringNotContainsString('0123456789abcdef0123456789abcdef', $a);
        $this->assertSame($a, archive::stabilise(str_replace('0123456789abcdef', 'fedcba9876543210', $xml), 2, 1700000000));
    }

    /**
     * The structure backup carries no personal data and is identical for an unchanged course.
     */
    public function test_structure_backup_without_personal_data(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['fullname' => 'Test course']);
        $generator->create_module('page', ['course' => $course->id, 'name' => 'A page', 'content' => '<p>Text</p>']);
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        $tgz = archive::structure_backup($course->id, get_admin()->id);
        $entries = $this->entries($tgz);
        $this->assertArrayHasKey('moodle_backup.xml', $entries);
        $this->assertArrayHasKey('course/course.xml', $entries);
        foreach ($entries as $name => $content) {
            $this->assertTrue(archive::keep($name), $name);
            $this->assertStringNotContainsString($student->email, $content, $name);
            $this->assertStringNotContainsString($student->username, $content, $name);
        }
        $this->assertSame($tgz, archive::structure_backup($course->id, get_admin()->id), 'same course, same archive');
    }
}
