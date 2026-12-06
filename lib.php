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
 * Library functions: the VECOS entry in the course navigation.
 *
 * @package    local_vecos
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds "VECOS" to the course navigation for users who have local/vecos:send.
 *
 * @param navigation_node $parentnode
 * @param stdClass $course
 * @param context_course $context
 */
function local_vecos_extend_navigation_course(navigation_node $parentnode, stdClass $course, context_course $context) {
    if (!get_config('local_vecos', 'enabled') || $course->id == SITEID) {
        return;
    }
    if (!has_capability('local/vecos:send', $context)) {
        return;
    }
    $parentnode->add(
        get_string('menu', 'local_vecos'),
        new moodle_url('/local/vecos/course.php', ['id' => $course->id]),
        navigation_node::TYPE_SETTING,
        null,
        'local_vecos',
        new pix_icon('i/export', '')
    );
}
