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

/**
 * A version sent from VECOS: VECOS asks this site to fetch it, the plugin fetches it with the linked account of the teacher.
 *
 * Off by default (setting `accept_push`): a site that installs the plugin keeps the usual direction, Moodle pulls and VECOS never
 * asks. When it is on, only the account holding `local/vecos:receive` (the VECOS service account) may ask, and it only says which
 * course and version: the content itself is read from VECOS with the teacher's own link, by the routes the plugin already calls.
 * Each send makes a NEW course in the push category, the teacher enrolled as editing teacher; nothing existing changes.
 *
 * @package    local_vecos
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class push {
    /** A VECOS identifier. */
    const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    /**
     * Whether this site accepts sends from VECOS.
     *
     * @return bool
     */
    public static function accepted(): bool {
        return (bool) get_config('local_vecos', 'enabled') && (bool) get_config('local_vecos', 'accept_push');
    }

    /**
     * The category of the courses sent from VECOS (the setting, or the default category).
     *
     * @return int
     */
    public static function category(): int {
        $id = (int) get_config('local_vecos', 'pushcategory');
        if ($id && \core_course_category::get($id, IGNORE_MISSING, true)) {
            return $id;
        }
        return (int) \core_course_category::get_default()->id;
    }

    /**
     * The Moodle user linked to this VECOS account (the most recent link), or null.
     *
     * @param string $sub
     * @return int|null
     */
    public static function linked_user(string $sub): ?int {
        global $DB;
        $links = $DB->get_records(account_link::TABLE, ['sub' => $sub], 'timemodified DESC', 'id, userid', 0, 1);
        $link = reset($links);
        if (!$link) {
            return null;
        }
        $user = \core_user::get_user($link->userid);
        return $user && !$user->deleted && !$user->suspended ? (int) $user->id : null;
    }

    /**
     * Queues a send.
     *
     * @param int $userid the linked teacher
     * @param string $vecosid the course in « Mes cours Moodle »
     * @param string $versionid the version (copy)
     * @param string $origin `lea` or `moodle-vecos`
     * @param string $lea `lea`: the course created with Léa
     * @param int $moodlecourse `moodle-vecos`: the course of this site it came from
     * @return int the transfer id
     */
    public static function queue(
        int $userid,
        string $vecosid,
        string $versionid,
        string $origin,
        string $lea,
        int $moodlecourse
    ): int {
        global $DB;
        if (!preg_match(self::UUID, $vecosid) || !preg_match(self::UUID, $versionid)) {
            throw new \invalid_parameter_exception('vecosid, versionid');
        }
        if ($origin === 'lea') {
            if (!preg_match(self::UUID, $lea)) {
                throw new \invalid_parameter_exception('lea');
            }
            $moodlecourse = SITEID; // Filed under the site course, so that the privacy provider finds it.
        } else if ($origin === 'moodle-vecos') {
            if ($moodlecourse <= SITEID || !$DB->record_exists('course', ['id' => $moodlecourse])) {
                throw new \invalid_parameter_exception('moodlecourse');
            }
            $lea = '';
        } else {
            throw new \invalid_parameter_exception('origin');
        }
        $now = time();
        $id = $DB->insert_record(transfer::TABLE, (object) ['direction' => 'push', 'courseid' => $moodlecourse,
            'userid' => $userid, 'status' => 'queued', 'vecosid' => $vecosid, 'versionid' => $versionid,
            'categoryid' => self::category(), 'name' => null, 'done' => 0, 'total' => 0,
            'timecreated' => $now, 'timemodified' => $now]);
        $task = new task\receive_course();
        $task->set_custom_data(['transferid' => $id, 'lea' => $lea]);
        \core\task\manager::queue_adhoc_task($task);
        return $id;
    }

    /**
     * Runs a queued send.
     *
     * @param int $id the transfer id
     * @param string $lea `lea`: the course created with Léa (empty for `moodle-vecos`)
     */
    public static function run(int $id, string $lea): void {
        global $DB;
        $t = $DB->get_record(transfer::TABLE, ['id' => $id, 'direction' => 'push'], '*', MUST_EXIST);
        if ($t->status === 'done' || $t->status === 'failed') {
            return; // A send is never replayed on its own: it would create a second course.
        }
        if (!self::accepted()) {
            transfer::update($id, ['status' => 'failed', 'message' => get_string('push_disabled', 'local_vecos')]);
            return;
        }
        $file = null;
        try {
            transfer::update($id, ['status' => 'reading']);
            $token = account_link::access_token($t->userid);
            $path = '/v1/moodle/cours/' . rawurlencode($t->vecosid) . '/versions/' . rawurlencode($t->versionid)
                . '/nouveau-cours?format=moodle';
            [$status, $version] = client::call('GET', $path, $token);
            if ($status !== 200 || !is_array($version) || !isset($version['champs'])) {
                throw new \moodle_exception('error_vecos', 'local_vecos', '', client::reason($status, $version));
            }
            // The backup and the restore run as the administrator (the teacher cannot create courses in the push category);
            // the course is then given to the teacher.
            $run = clone $t;
            $run->userid = (int) get_admin()->id;
            $run->name = (string) ($version['nouveau']['nomComplet'] ?? '') ?: null;
            if ((int) $t->courseid > SITEID) {
                // A course that left this site: the version is written into a fresh backup of it, as when it is brought back.
                $context = \context_course::instance($t->courseid);
                if (!has_all_capabilities(['local/vecos:send', 'moodle/backup:backupcourse'], $context, $t->userid)) {
                    throw new \moodle_exception('nopermissions', 'error', '', 'local/vecos:send');
                }
                $newcourseid = version_restore::restore($run, $version);
            } else {
                // A course created with Léa: VECOS rebuilds the very backup the version was read from; the version is written
                // there.
                [$status, $json, $raw] = client::call(
                    'GET',
                    '/v1/moodle/cours-vecos/' . rawurlencode($lea) . '/moodle.mbz?depot=' . rawurlencode($t->vecosid),
                    $token,
                    null,
                    ['Accept: application/vnd.moodle.backup']
                );
                if ($status !== 200 || strlen($raw) < 2 || substr($raw, 0, 2) !== "\x1f\x8b") {
                    throw new \moodle_exception('error_vecos', 'local_vecos', '', client::reason($status, $json));
                }
                if (strlen($raw) > course_import::MAXBYTES) {
                    throw new \moodle_exception('error_vecos', 'local_vecos', '', get_string('import_toolarge', 'local_vecos'));
                }
                $file = make_request_directory() . '/vecos.mbz';
                file_put_contents($file, $raw);
                unset($raw);
                $newcourseid = course_import::restore_file($run, $file, function (string $dir) use ($version) {
                    rewriter::write_version($dir, $version);
                });
            }
            self::give($newcourseid, (int) $t->userid);
            transfer::update($id, ['status' => 'done', 'newcourseid' => $newcourseid]);
        } catch (\Throwable $ex) {
            transfer::update($id, ['status' => 'failed', 'message' => \core_text::substr($ex->getMessage(), 0, 1000)]);
        } finally {
            if ($file && file_exists($file)) {
                @unlink($file);
            }
        }
    }

    /**
     * Enrols the teacher in the new course as editing teacher (manual enrolment).
     *
     * @param int $courseid
     * @param int $userid
     */
    public static function give(int $courseid, int $userid): void {
        global $DB;
        $manual = enrol_get_plugin('manual');
        if (!$manual) {
            throw new \moodle_exception('enrolnotpermitted', 'enrol');
        }
        $instance = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'manual'], '*', IGNORE_MULTIPLE);
        if (!$instance) {
            $instanceid = $manual->add_default_instance(get_course($courseid));
            $instance = $DB->get_record('enrol', ['id' => $instanceid], '*', MUST_EXIST);
        }
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        $manual->enrol_user($instance, $userid, $roleid);
    }

    /**
     * The state of a send, for VECOS.
     *
     * @param int $id
     * @return array status, message, courseurl
     */
    public static function status(int $id): array {
        global $DB;
        $t = $DB->get_record(transfer::TABLE, ['id' => $id, 'direction' => 'push'], 'id, status, message, newcourseid', MUST_EXIST);
        $url = $t->status === 'done' && $t->newcourseid
            ? (new \moodle_url('/course/view.php', ['id' => $t->newcourseid]))->out(false) : '';
        $message = $t->status === 'failed' ? (string) $t->message : '';
        return ['status' => (string) $t->status, 'message' => $message, 'courseurl' => $url];
    }
}
