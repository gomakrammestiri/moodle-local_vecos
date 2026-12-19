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
 * Brings a course created in VECOS (with Léa) into Moodle as a new course, in a background task.
 *
 * VECOS makes a complete Moodle backup of the course (one section and one Page per lesson, no personal data); the plugin downloads
 * it with the linked account and restores it into a new course of the chosen category. Nothing existing is ever changed.
 *
 * @package    local_vecos
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_import {
    /** The largest backup accepted from VECOS, in bytes. */
    const MAXBYTES = 100 * 1024 * 1024;

    /**
     * The courses created in VECOS by the linked account (those with at least one written lesson).
     *
     * @param int $userid
     * @return array of ['id', 'titre', 'langue', 'etat', 'lecons', 'modifieLe']
     */
    public static function courses(int $userid): array {
        [$status, $json] = client::call('GET', '/v1/moodle/cours-vecos', account_link::access_token($userid));
        if ($status !== 200 || !is_array($json) || !isset($json['cours']) || !is_array($json['cours'])) {
            throw new \moodle_exception('error_vecos', 'local_vecos', '', client::reason($status, $json));
        }
        return array_values(array_filter($json['cours'], function ($c) {
            return is_array($c) && preg_match('/^[0-9a-f-]{36}$/', (string) ($c['id'] ?? ''));
        }));
    }

    /**
     * Queues the import.
     *
     * @param int $courseid the course whose VECOS page started it
     * @param int $userid
     * @param string $vecosid the course in VECOS
     * @param int $categoryid the category of the new course
     * @param string $name the name of the new course (empty: the VECOS title)
     * @return int the transfer id
     */
    public static function queue(int $courseid, int $userid, string $vecosid, int $categoryid, string $name): int {
        global $DB;
        $now = time();
        $id = $DB->insert_record(transfer::TABLE, (object) ['direction' => 'import', 'courseid' => $courseid,
            'userid' => $userid, 'status' => 'queued', 'vecosid' => $vecosid, 'versionid' => null,
            'categoryid' => $categoryid, 'name' => $name !== '' ? \core_text::substr($name, 0, 254) : null,
            'done' => 0, 'total' => 0, 'timecreated' => $now, 'timemodified' => $now]);
        $task = new task\import_course();
        $task->set_custom_data(['transferid' => $id]);
        $task->set_userid($userid);
        \core\task\manager::queue_adhoc_task($task);
        return $id;
    }

    /**
     * Runs a queued import: downloads the backup from VECOS, then restores it.
     *
     * @param int $id the transfer id
     */
    public static function run(int $id): void {
        global $DB;
        $t = $DB->get_record(transfer::TABLE, ['id' => $id, 'direction' => 'import'], '*', MUST_EXIST);
        if ($t->status === 'done' || $t->status === 'failed') {
            return; // An import is never replayed on its own: it would create a second course.
        }
        if (!get_config('local_vecos', 'enabled')) {
            transfer::update($id, ['status' => 'failed', 'message' => get_string('disabled', 'local_vecos')]);
            return;
        }
        $file = null;
        try {
            self::check_capabilities($t);
            transfer::update($id, ['status' => 'reading']);
            $token = account_link::access_token($t->userid);
            [$status, $json, $raw] = client::call(
                'GET',
                '/v1/moodle/cours-vecos/' . rawurlencode($t->vecosid) . '/moodle.mbz',
                $token,
                null,
                ['Accept: application/vnd.moodle.backup']
            );
            if ($status !== 200 || strlen($raw) < 2 || substr($raw, 0, 2) !== "\x1f\x8b") {
                throw new \moodle_exception('error_vecos', 'local_vecos', '', client::reason($status, $json));
            }
            if (strlen($raw) > self::MAXBYTES) {
                throw new \moodle_exception('error_vecos', 'local_vecos', '', get_string('import_toolarge', 'local_vecos'));
            }
            $file = make_request_directory() . '/vecos.mbz';
            file_put_contents($file, $raw);
            unset($raw);
            self::restore_file($t, $file);
        } catch (\Throwable $ex) {
            transfer::update($id, ['status' => 'failed', 'message' => \core_text::substr($ex->getMessage(), 0, 1000)]);
        } finally {
            if ($file && file_exists($file)) {
                @unlink($file);
            }
        }
    }

    /**
     * The person may still use VECOS from this course, and create and restore a course in the category.
     *
     * @param \stdClass $t the transfer
     */
    protected static function check_capabilities(\stdClass $t): void {
        $category = \context_coursecat::instance($t->categoryid);
        if (
            !has_capability('local/vecos:send', \context_course::instance($t->courseid), $t->userid)
                || !has_all_capabilities(['moodle/course:create', 'moodle/restore:restorecourse'], $category, $t->userid)
        ) {
            throw new \moodle_exception('nopermissions', 'error', '', 'moodle/course:create');
        }
    }

    /**
     * Restores a backup file into a new course of the category, without any personal data.
     *
     * @param \stdClass $t the transfer (id, userid, categoryid, name)
     * @param string $mbzpath the backup file
     * @param callable|null $prepare called with the extracted backup directory before the restore (a push writes the version there)
     * @return int the new course id
     */
    public static function restore_file(\stdClass $t, string $mbzpath, ?callable $prepare = null): int {
        global $CFG;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        require_once($CFG->dirroot . '/course/lib.php');
        $id = (int) $t->id;
        $newcourseid = null;
        $tempdir = \restore_controller::get_tempdir_name(0, $t->userid);
        $fulltempdir = make_backup_temp_directory($tempdir);
        try {
            if (!get_file_packer('application/vnd.moodle.backup')->extract_to_pathname($mbzpath, $fulltempdir)) {
                throw new \moodle_exception('error_restore', 'local_vecos', '', 'extract');
            }
            if ($prepare) {
                $prepare($fulltempdir);
            }
            $info = \backup_general_helper::get_backup_information($tempdir);
            transfer::update($id, ['status' => 'restoring']);
            $fullname = $t->name ?: (string) $info->original_course_fullname;
            $shortname = (string) ($info->original_course_shortname ?: $fullname);
            [$fullname, $shortname] = \restore_dbops::calculate_course_names(0, $fullname, $shortname);
            $newcourseid = \restore_dbops::create_new_course($fullname, $shortname, $t->categoryid);
            $rc = new \restore_controller(
                $tempdir,
                $newcourseid,
                \backup::INTERACTIVE_NO,
                \backup::MODE_GENERAL,
                $t->userid,
                \backup::TARGET_NEW_COURSE
            );
            try {
                archive::strip_personal_data($rc->get_plan(), false);
                foreach (['course_fullname' => $fullname, 'course_shortname' => $shortname] as $name => $value) {
                    if ($rc->get_plan()->setting_exists($name)) {
                        $rc->get_plan()->get_setting($name)->set_value($value);
                    }
                }
                if (!$rc->execute_precheck()) {
                    $precheck = $rc->get_precheck_results();
                    if (!empty($precheck['errors'])) {
                        throw new \moodle_exception('error_restore', 'local_vecos', '', implode('; ', $precheck['errors']));
                    }
                }
                $rc->execute_plan();
            } finally {
                $rc->destroy();
            }
            transfer::update($id, ['status' => 'done', 'newcourseid' => $newcourseid,
                'name' => \core_text::substr($fullname, 0, 254)]);
            return $newcourseid;
        } catch (\Throwable $ex) {
            if ($newcourseid) {
                delete_course($newcourseid, false);
            }
            throw $ex;
        } finally {
            if (is_dir($fulltempdir)) {
                fulldelete($fulltempdir);
            }
        }
    }
}
