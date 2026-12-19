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
 * The VECOS page of a course: link the account, send the course, follow the sending, bring a version back, bring a course
 * created in VECOS into Moodle.
 *
 * @package    local_vecos
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_vecos\account_link;
use local_vecos\client;
use local_vecos\course_import;
use local_vecos\transfer;
use local_vecos\version_restore;

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/vecos:send', $context);

$url = new moodle_url('/local/vecos/course.php', ['id' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('menu', 'local_vecos') . ': ' . format_string($course->shortname));
$PAGE->set_heading(format_string($course->fullname));

if (!get_config('local_vecos', 'enabled')) {
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('disabled', 'local_vecos'), 'info');
    echo $OUTPUT->footer();
    exit;
}

if ($action !== '') {
    require_sesskey();
    if ($action === 'unlink') {
        account_link::unlink($USER->id);
        redirect($url, get_string('unlinked', 'local_vecos'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    if (!account_link::get($USER->id)) {
        redirect(new moodle_url('/local/vecos/link.php', ['id' => $course->id]));
    }
    if ($action === 'send') {
        transfer::queue($course->id, $USER->id);
        redirect($url, get_string('send_queued', 'local_vecos'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    if ($action === 'restore') {
        $choice = required_param('version', PARAM_RAW);
        $categoryid = required_param('categoryid', PARAM_INT);
        $name = trim(optional_param('name', '', PARAM_TEXT));
        $valid = preg_match('/^([0-9a-f-]{36})\|([0-9a-f-]{36})$/', $choice, $m);
        if (!$valid || !isset(version_restore::categories()[$categoryid])) {
            throw new moodle_exception('invalidparameter', 'debug');
        }
        version_restore::queue($course->id, $USER->id, $m[1], $m[2], $categoryid, $name);
        redirect($url, get_string('restore_queued', 'local_vecos'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    if ($action === 'import') {
        $vecosid = required_param('vecoscourse', PARAM_ALPHANUMEXT);
        $categoryid = required_param('categoryid', PARAM_INT);
        $name = trim(optional_param('name', '', PARAM_TEXT));
        if (!preg_match('/^[0-9a-f-]{36}$/', $vecosid) || !isset(version_restore::categories()[$categoryid])) {
            throw new moodle_exception('invalidparameter', 'debug');
        }
        course_import::queue($course->id, $USER->id, $vecosid, $categoryid, $name);
        redirect($url, get_string('import_queued', 'local_vecos'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
}

$link = account_link::get($USER->id);
$transfers = $DB->get_records(transfer::TABLE, ['courseid' => $course->id, 'userid' => $USER->id], 'timecreated DESC', '*', 0, 10);
foreach ($transfers as $t) {
    if (!in_array($t->status, ['done', 'failed'], true)) {
        $PAGE->set_periodic_refresh_delay(5);
        break;
    }
}
$button = function (string $action, string $label, bool $primary = true) use ($url) {
    $html = html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'd-inline-block me-2']);
    foreach (['sesskey' => sesskey(), 'action' => $action] as $n => $v) {
        $html .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $n, 'value' => $v]);
    }
    $class = 'btn ' . ($primary ? 'btn-primary' : 'btn-secondary');
    $html .= html_writer::tag('button', $label, ['type' => 'submit', 'class' => $class]);
    return $html . html_writer::end_tag('form');
};

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('coursepage_title', 'local_vecos'));

// 1. The VECOS account.
echo $OUTPUT->heading(get_string('account', 'local_vecos'), 3);
if ($link) {
    echo html_writer::tag('p', get_string('linked_to', 'local_vecos', s($link->displayname ?: $link->sub)));
    echo $button('unlink', get_string('unlink', 'local_vecos'), false);
} else {
    echo html_writer::tag('p', get_string('link_intro', 'local_vecos'));
    echo html_writer::link(
        new moodle_url('/local/vecos/link.php', ['id' => $course->id]),
        get_string('link', 'local_vecos'),
        ['class' => 'btn btn-primary']
    );
}

// 2. Send the course.
echo $OUTPUT->heading(get_string('send', 'local_vecos'), 3, 'mt-4');
echo html_writer::tag('p', get_string('send_intro', 'local_vecos'));
if ($link) {
    echo $button('send', get_string('send_button', 'local_vecos'));
}

// Progress.
if ($transfers) {
    $table = new html_table();
    $table->head = [get_string('date'), get_string('direction', 'local_vecos'), get_string('status', 'local_vecos'), ''];
    foreach ($transfers as $t) {
        $status = get_string('status_' . $t->status, 'local_vecos');
        if ($t->status === 'files' && $t->total) {
            $status .= ' ' . get_string('files_progress', 'local_vecos', (object) ['n' => $t->done, 'total' => $t->total]);
        }
        if ($t->message) {
            $status .= html_writer::div(s($t->message), 'small text-muted');
        }
        $links = [];
        if ($t->direction === 'send' && $t->vecosid && $t->status === 'done') {
            $links[] = html_writer::link(
                client::base_url() . '/moodle#/cours/' . $t->vecosid,
                get_string('open_in_vecos', 'local_vecos'),
                ['target' => '_blank', 'rel' => 'noopener']
            );
        }
        if (in_array($t->direction, ['restore', 'import', 'push'], true) && $t->newcourseid && $t->status === 'done') {
            $links[] = html_writer::link(
                new moodle_url('/course/view.php', ['id' => $t->newcourseid]),
                get_string('restore_open', 'local_vecos', format_string($t->name))
            );
            $report = json_decode((string) $t->report, true) ?: [];
            $items = array_merge($report['todo'] ?? [], $report['notfound'] ?? []);
            if ($items) {
                $list = '';
                foreach ($items as $x) {
                    $list .= html_writer::tag('li', s($x['title'] . ($x['reason'] !== '' ? ': ' . $x['reason'] : '')));
                }
                $links[] = print_collapsible_region(
                    html_writer::tag('ul', $list),
                    '',
                    'local_vecos_todo_' . $t->id,
                    get_string('restore_todo', 'local_vecos', count($items)),
                    '',
                    true,
                    true
                );
            }
        }
        $table->data[] = [userdate($t->timecreated), get_string('direction_' . $t->direction, 'local_vecos'), $status,
            implode('<br>', $links)];
    }
    echo html_writer::table($table);
}

// 3. Bring my version back.
echo $OUTPUT->heading(get_string('restore', 'local_vecos'), 3, 'mt-4');
echo html_writer::tag('p', get_string('restore_intro', 'local_vecos'));
if ($link) {
    $categories = version_restore::categories();
    $options = [];
    try {
        $token = account_link::access_token($USER->id);
        [$status, $json] = client::call('GET', '/v1/moodle/cours', $token);
        // Only the imports sent by the plugin from this site and this course (field names from the VECOS API).
        $imports = [];
        foreach (($status === 200 ? $json['cours'] ?? [] : []) as $c) {
            $origin = $c['origine'] ?? [];
            if (
                ($origin['genre'] ?? '') === 'greffon' && rtrim((string) ($origin['site'] ?? ''), '/') === rtrim($CFG->wwwroot, '/')
                    && (int) ($origin['coursMoodle'] ?? 0) === (int) $course->id
            ) {
                $imports[] = $c;
            }
        }
        foreach (array_slice($imports, 0, 3) as $c) {
            [$status, $json] = client::call('GET', '/v1/moodle/cours/' . $c['id'] . '/versions', $token);
            foreach (($status === 200 ? $json['versions'] ?? [] : []) as $v) {
                $options[$c['id'] . '|' . $v['id']] = get_string('restore_versionof', 'local_vecos', (object) [
                    'version' => $v['nom'] ?? '',
                    'date' => userdate(strtotime((string) $c['deposeLe']), get_string('strftimedatetimeshort')),
                ]);
            }
        }
    } catch (Throwable $e) {
        echo $OUTPUT->notification(s($e->getMessage()), 'warning');
    }
    if (!$options) {
        echo html_writer::tag('p', get_string('restore_noversion', 'local_vecos'), ['class' => 'text-muted']);
    } else if (!$categories) {
        echo html_writer::tag('p', get_string('restore_nocategory', 'local_vecos'), ['class' => 'text-muted']);
    } else {
        echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'restore']);
        echo html_writer::div(
            html_writer::label(get_string('restore_version', 'local_vecos'), 'local_vecos_version', true, ['class' => 'form-label'])
            . html_writer::select(
                $options,
                'version',
                array_key_first($options),
                false,
                ['id' => 'local_vecos_version', 'class' => 'form-select']
            ),
            'mb-3'
        );
        echo html_writer::div(
            html_writer::label(get_string('category'), 'local_vecos_category', true, ['class' => 'form-label'])
            . html_writer::select(
                $categories,
                'categoryid',
                $course->category,
                false,
                ['id' => 'local_vecos_category', 'class' => 'form-select']
            ),
            'mb-3'
        );
        echo html_writer::div(
            html_writer::label(get_string('restore_newname', 'local_vecos'), 'local_vecos_name', true, ['class' => 'form-label'])
            . html_writer::empty_tag('input', ['type' => 'text', 'name' => 'name', 'id' => 'local_vecos_name',
                'class' => 'form-control', 'maxlength' => 254, 'placeholder' => get_string('restore_newname_help', 'local_vecos')]),
            'mb-3'
        );
        echo html_writer::tag(
            'button',
            get_string('restore_button', 'local_vecos'),
            ['type' => 'submit', 'class' => 'btn btn-primary']
        );
        echo html_writer::end_tag('form');
    }
}

echo $OUTPUT->heading(get_string('import', 'local_vecos'), 3, 'mt-4');
echo html_writer::tag('p', get_string('import_intro', 'local_vecos'));
if ($link) {
    $categories = version_restore::categories();
    $created = [];
    try {
        foreach (course_import::courses($USER->id) as $c) {
            $title = (string) ($c['titre'] ?? '');
            $created[$c['id']] = get_string('import_courseof', 'local_vecos', (object) [
                'title' => $title !== '' ? $title : get_string('import_untitled', 'local_vecos'),
                'lessons' => (int) ($c['lecons'] ?? 0),
                'date' => userdate(strtotime((string) ($c['modifieLe'] ?? '')), get_string('strftimedatetimeshort')),
            ]);
        }
    } catch (Throwable $e) {
        echo $OUTPUT->notification(s($e->getMessage()), 'warning');
    }
    if (!$created) {
        echo html_writer::tag('p', get_string('import_none', 'local_vecos'), ['class' => 'text-muted']);
    } else if (!$categories) {
        echo html_writer::tag('p', get_string('restore_nocategory', 'local_vecos'), ['class' => 'text-muted']);
    } else {
        echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'import']);
        echo html_writer::div(
            html_writer::label(
                get_string('import_course', 'local_vecos'),
                'local_vecos_vecoscourse',
                true,
                ['class' => 'form-label']
            )
            . html_writer::select(
                $created,
                'vecoscourse',
                array_key_first($created),
                false,
                ['id' => 'local_vecos_vecoscourse', 'class' => 'form-select']
            ),
            'mb-3'
        );
        echo html_writer::div(
            html_writer::label(get_string('category'), 'local_vecos_importcategory', true, ['class' => 'form-label'])
            . html_writer::select(
                $categories,
                'categoryid',
                $course->category,
                false,
                ['id' => 'local_vecos_importcategory', 'class' => 'form-select']
            ),
            'mb-3'
        );
        echo html_writer::div(
            html_writer::label(
                get_string('restore_newname', 'local_vecos'),
                'local_vecos_importname',
                true,
                ['class' => 'form-label']
            )
            . html_writer::empty_tag('input', ['type' => 'text', 'name' => 'name', 'id' => 'local_vecos_importname',
                'class' => 'form-control', 'maxlength' => 254, 'placeholder' => get_string('import_newname_help', 'local_vecos')]),
            'mb-3'
        );
        echo html_writer::tag(
            'button',
            get_string('restore_button', 'local_vecos'),
            ['type' => 'submit', 'class' => 'btn btn-primary']
        );
        echo html_writer::end_tag('form');
    }
}

echo $OUTPUT->footer();
