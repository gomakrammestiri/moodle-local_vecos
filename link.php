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
 * Link my VECOS account: a short code to confirm on VECOS, no password in Moodle (OAuth 2.0 device authorization grant).
 *
 * @package    local_vecos
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_vecos\account_link;
use local_vecos\client;

$id = required_param('id', PARAM_INT);
$newcode = optional_param('newcode', 0, PARAM_BOOL);
$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/vecos:send', $context);
if (!get_config('local_vecos', 'enabled')) {
    throw new moodle_exception('disabled', 'local_vecos');
}

$url = new moodle_url('/local/vecos/link.php', ['id' => $course->id]);
$back = new moodle_url('/local/vecos/course.php', ['id' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('link', 'local_vecos'));
$PAGE->set_heading(format_string($course->fullname));

$device = $SESSION->local_vecos_device ?? null;
$message = null;
if ($newcode || !$device || $device->expires <= time()) {
    if ($newcode) {
        require_sesskey();
    }
    if ($device && $device->expires <= time() && !$newcode) {
        $message = get_string('link_expired', 'local_vecos');
    }
    $json = client::request_device_code();
    $device = (object) [
        'devicecode' => $json['device_code'],
        'usercode' => $json['user_code'],
        'url' => $json['verification_uri_complete'] ?? $json['verification_uri'],
        'expires' => time() + (int) ($json['expires_in'] ?? 600),
        'interval' => max(5, (int) ($json['interval'] ?? 5)),
        'lastpoll' => time(),
    ];
    $SESSION->local_vecos_device = $device;
} else if (time() - $device->lastpoll >= $device->interval - 1) {
    // One poll per page load, at the pace VECOS asks for.
    [$status, $json] = client::poll_device_code($device->devicecode);
    $device->lastpoll = time();
    if ($status === 200) {
        account_link::save($USER->id, $json);
        unset($SESSION->local_vecos_device);
        redirect($back, get_string('link_done', 'local_vecos'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    $error = $json['error'] ?? '';
    if ($error === 'slow_down') {
        $device->interval += 5;
    } else if ($error === 'access_denied') {
        unset($SESSION->local_vecos_device);
        redirect($back, get_string('link_refused', 'local_vecos'), null, \core\output\notification::NOTIFY_WARNING);
    } else if ($error === 'expired_token') {
        unset($SESSION->local_vecos_device);
        redirect($url, get_string('link_expired', 'local_vecos'), null, \core\output\notification::NOTIFY_INFO);
    } else if ($error !== 'authorization_pending') {
        $message = get_string('error_vecos', 'local_vecos', s($json['error_description'] ?? $error ?: $status));
    }
    $SESSION->local_vecos_device = $device;
}
$PAGE->set_periodic_refresh_delay($device->interval);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('link', 'local_vecos'));
if ($message) {
    echo $OUTPUT->notification($message, 'info');
}
echo html_writer::tag('p', get_string('link_step1', 'local_vecos'));
echo html_writer::tag('p', html_writer::tag('span', s($device->usercode), [
    'class' => 'h1 font-monospace border rounded px-3 py-2 d-inline-block',
    'aria-label' => get_string('link_code', 'local_vecos'),
]), ['class' => 'my-3']);
echo html_writer::link($device->url, get_string('link_open', 'local_vecos'), ['class' => 'btn btn-primary', 'target' => '_blank',
    'rel' => 'noopener']);
echo html_writer::tag(
    'p',
    get_string('link_step2', 'local_vecos', userdate($device->expires, get_string('strftimetime'))),
    ['class' => 'mt-3 text-muted']
);
echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'd-inline-block me-2']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'newcode', 'value' => 1]);
echo html_writer::tag('button', get_string('link_newcode', 'local_vecos'), ['type' => 'submit', 'class' => 'btn btn-secondary']);
echo html_writer::end_tag('form');
echo html_writer::link($back, get_string('cancel'), ['class' => 'btn btn-link']);
echo $OUTPUT->footer();
