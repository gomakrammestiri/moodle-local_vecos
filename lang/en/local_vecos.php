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
 * English strings.
 *
 * @package    local_vecos
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['account'] = 'Your VECOS account';
$string['coursepage_title'] = 'VECOS for this course';
$string['direction'] = 'What';
$string['direction_import'] = 'Brought into Moodle from VECOS';
$string['direction_push'] = 'Sent from VECOS';
$string['direction_restore'] = 'Brought back into Moodle';
$string['direction_send'] = 'Sent to VECOS';
$string['disabled'] = 'VECOS for Moodle is disabled on this site.';
$string['error_backup'] = 'The course backup could not be made.';
$string['error_network'] = 'VECOS does not answer: {$a}';
$string['error_restore'] = 'The restore could not be done: {$a}';
$string['error_vecos'] = 'VECOS refused: {$a}';
$string['files_missing'] = '{$a} file(s) are no longer in Moodle and were not sent.';
$string['files_progress'] = '({$a->n} of {$a->total})';
$string['import'] = 'Courses created in VECOS';
$string['import_course'] = 'Course created in VECOS';
$string['import_courseof'] = '{$a->title} ({$a->lessons} lesson(s), changed on {$a->date})';
$string['import_intro'] = 'A course you wrote in VECOS with Léa comes into Moodle as a NEW course: one section and one Page per lesson, self-check questions in the page with the answer folded. Nothing existing changes, and no personal data comes with it.';
$string['import_newname_help'] = 'Empty: the title of the course in VECOS';
$string['import_none'] = 'No course created in VECOS yet. Write one in VECOS (Moodle page, "Create a course with Léa"): it will appear here.';
$string['import_queued'] = 'Bringing the course in has started: the new course will appear here when it is ready.';
$string['import_toolarge'] = 'The course is too large to be brought in.';
$string['import_untitled'] = 'Untitled course';
$string['link'] = 'Link my VECOS account';
$string['link_code'] = 'Code to confirm';
$string['link_done'] = 'Your VECOS account is linked.';
$string['link_expired'] = 'The code expired: here is a new one.';
$string['link_intro'] = 'Link your VECOS account once: you confirm a code on VECOS, and no VECOS password ever enters Moodle.';
$string['link_lost'] = 'The link with VECOS has ended: link your account again.';
$string['link_missing'] = 'No VECOS account is linked: link your account first.';
$string['link_newcode'] = 'New code';
$string['link_open'] = 'Open VECOS to confirm';
$string['link_refused'] = 'The link was refused on VECOS.';
$string['link_step1'] = 'Open VECOS, sign in (or create your account), then confirm this code:';
$string['link_step2'] = 'This page updates by itself as soon as you confirm. The code is valid until {$a}.';
$string['linked_to'] = 'Linked to the VECOS account: <strong>{$a}</strong>';
$string['log'] = 'VECOS sending log';
$string['log_empty'] = 'Nothing sent yet.';
$string['log_intro'] = 'The last 200 sendings and returns. VECOS accounts linked on this site: {$a}.';
$string['menu'] = 'VECOS';
$string['message'] = 'Message';
$string['open_in_vecos'] = 'Open in VECOS';
$string['pluginname'] = 'VECOS for Moodle';
$string['privacy:metadata:local_vecos_link'] = 'The VECOS account linked by the person.';
$string['privacy:metadata:local_vecos_link:displayname'] = 'The display name of the VECOS account.';
$string['privacy:metadata:local_vecos_link:sub'] = 'The VECOS account identifier.';
$string['privacy:metadata:local_vecos_link:timecreated'] = 'When the account was linked.';
$string['privacy:metadata:local_vecos_link:token'] = 'The VECOS refresh token, encrypted.';
$string['privacy:metadata:local_vecos_link:userid'] = 'The person who linked their account.';
$string['privacy:metadata:local_vecos_transfer'] = 'The log of courses sent to VECOS, and of versions and courses brought into Moodle.';
$string['privacy:metadata:local_vecos_transfer:courseid'] = 'The course sent or brought back.';
$string['privacy:metadata:local_vecos_transfer:status'] = 'The status of the sending.';
$string['privacy:metadata:local_vecos_transfer:timecreated'] = 'When it was sent.';
$string['privacy:metadata:local_vecos_transfer:userid'] = 'The person who sent the course.';
$string['privacy:metadata:vecos'] = 'The course (its structure and the teacher\'s files) is sent to VECOS on behalf of the linked VECOS account. No personal data is sent.';
$string['privacy:metadata:vecos:course'] = 'The course content, without any personal data.';
$string['privacy:metadata:vecos:site'] = 'The address of this Moodle and the course number.';
$string['push_disabled'] = 'This site does not accept courses sent from VECOS.';
$string['restore'] = 'Bring my version back';
$string['restore_button'] = 'Bring back as a new course';
$string['restore_intro'] = 'The version you prepared in VECOS comes back into Moodle as a NEW course: the original course never changes. Students, grades and logs are not copied.';
$string['restore_newname'] = 'Name of the new course';
$string['restore_newname_help'] = 'Empty: "course name — version name"';
$string['restore_nocategory'] = 'To bring a version back, you need to be able to create and restore a course in a category. Ask a manager of this Moodle.';
$string['restore_noversion'] = 'No version of this course in VECOS yet. Send the course, then prepare your version in VECOS.';
$string['restore_open'] = 'Open "{$a}"';
$string['restore_othercourse'] = 'This course is not the one VECOS read ("{$a}").';
$string['restore_queued'] = 'Bringing back has started: the new course will appear here when it is ready.';
$string['restore_todo'] = '{$a} item(s) to carry over by hand';
$string['restore_version'] = 'Version';
$string['restore_versionof'] = '{$a->version} (course sent on {$a->date})';
$string['send'] = 'Send the course to VECOS';
$string['send_button'] = 'Send to VECOS';
$string['send_intro'] = 'Moodle backs up the course without any personal data (no accounts, enrolments, grades or logs), then sends it to VECOS along with the files VECOS asks for. The course arrives in your VECOS courses. Each sending makes a new import, which you can compare with the previous one.';
$string['send_queued'] = 'Sending has started. This page updates by itself.';
$string['setting_accept_push'] = 'Accept courses sent from VECOS';
$string['setting_accept_push_desc'] = 'Off by default. When on, the VECOS service account (capability local/vecos:receive, web service "VECOS sends") may ask this site to fetch a version for a teacher whose account is linked; the plugin reads it from VECOS with the teacher\'s own link and makes a new course where the teacher is editing teacher. Turn it on only on a site run with VECOS.';
$string['setting_enabled'] = 'Enable VECOS for Moodle';
$string['setting_enabled_desc'] = 'When disabled, the VECOS menu disappears from courses and nothing is sent.';
$string['setting_pushcategory'] = 'Category of the courses sent from VECOS';
$string['setting_pushcategory_desc'] = 'The category id. 0: the default category.';
$string['setting_serviceurl'] = 'VECOS address';
$string['setting_serviceurl_desc'] = 'The address of the VECOS service. Default: https://start.vecos.us';
$string['status'] = 'Status';
$string['status_backup'] = 'Backing up';
$string['status_done'] = 'Done';
$string['status_failed'] = 'Failed';
$string['status_files'] = 'Sending files';
$string['status_queued'] = 'Queued';
$string['status_reading'] = 'Reading the version';
$string['status_restoring'] = 'Restoring';
$string['unlink'] = 'Unlink';
$string['unlinked'] = 'Your VECOS account is no longer linked to this Moodle.';
$string['vecos:receive'] = 'Ask this site to fetch a course from VECOS for a linked teacher (VECOS service account only)';
$string['vecos:send'] = 'Send the course to VECOS, bring a version back and bring in courses created in VECOS';
