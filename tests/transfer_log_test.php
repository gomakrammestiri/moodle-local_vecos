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

#[\PHPUnit\Framework\Attributes\CoversClass(\local_vecos\transfer::class)]
/**
 * The rows of the transfer log of the site administrator (log.php).
 *
 * @package    local_vecos
 * @category   test
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_vecos\transfer
 */
final class transfer_log_test extends \advanced_testcase {
    /**
     * Writes one row of the log.
     *
     * @param string $direction
     * @param int $courseid
     * @param int $userid
     * @param int $time
     * @return int the transfer id
     */
    private function transfer_row(string $direction, int $courseid, int $userid, int $time): int {
        global $DB;
        return $DB->insert_record(transfer::TABLE, (object) ['direction' => $direction, 'courseid' => $courseid,
            'userid' => $userid, 'status' => 'done', 'done' => 2, 'total' => 2, 'timecreated' => $time, 'timemodified' => $time]);
    }

    /**
     * Without any transfer the query runs and gives nothing.
     */
    public function test_log_without_transfers(): void {
        $this->resetAfterTest();
        $this->assertSame([], transfer::log_rows());
    }

    /**
     * With transfers: the most recent first, the short name of the course, and the name fields that fullname() needs.
     */
    public function test_log_with_transfers(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['shortname' => 'LOG101']);
        $teacher = $generator->create_user(['firstname' => 'Ada', 'lastname' => 'Example']);
        $other = $generator->create_user(['firstname' => 'Bao', 'lastname' => 'Sample']);
        $first = $this->transfer_row('send', $course->id, $teacher->id, 1000);
        $second = $this->transfer_row('restore', $course->id, $other->id, 2000);

        $rows = transfer::log_rows();
        $this->assertSame([$second, $first], array_map('intval', array_keys($rows)));
        $this->assertSame('LOG101', $rows[$first]->courseshortname);
        $this->assertSame('send', $rows[$first]->direction);
        $this->assertEquals($teacher->id, $rows[$first]->userid);
        $this->assertSame(fullname($teacher), fullname($rows[$first]));
        $this->assertSame(fullname($other), fullname($rows[$second]));
        $this->assertDebuggingNotCalled();

        // The limit keeps the most recent rows.
        $this->assertSame([$second], array_map('intval', array_keys(transfer::log_rows(1))));
    }
}
