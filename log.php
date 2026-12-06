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

/**
 * The log of courses sent to VECOS and versions brought back, for the site administrator.
 *
 * @package    local_vecos
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_vecos_log');

// The selects begin with a comma.
$userfields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
$rows = $DB->get_records_sql("SELECT t.*, c.shortname AS courseshortname $userfields
                                FROM {local_vecos_transfer} t
                                JOIN {course} c ON c.id = t.courseid
                                JOIN {user} u ON u.id = t.userid
                            ORDER BY t.timecreated DESC", [], 0, 200);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('log', 'local_vecos'));
echo html_writer::tag('p', get_string('log_intro', 'local_vecos', $DB->count_records('local_vecos_link')));
if (!$rows) {
    echo html_writer::tag('p', get_string('log_empty', 'local_vecos'), ['class' => 'text-muted']);
} else {
    $table = new html_table();
    $table->head = [get_string('date'), get_string('direction', 'local_vecos'), get_string('course'), get_string('user'),
        get_string('status', 'local_vecos'), get_string('message', 'local_vecos')];
    foreach ($rows as $r) {
        $status = get_string('status_' . $r->status, 'local_vecos') . ($r->total ? ' (' . $r->done . '/' . $r->total . ')' : '');
        $table->data[] = [
            userdate($r->timecreated),
            get_string('direction_' . $r->direction, 'local_vecos'),
            html_writer::link(new moodle_url('/course/view.php', ['id' => $r->courseid]), format_string($r->courseshortname)),
            html_writer::link(new moodle_url('/user/profile.php', ['id' => $r->userid]), fullname($r)),
            $status,
            s((string) $r->message),
        ];
    }
    echo html_writer::table($table);
}
echo $OUTPUT->footer();
