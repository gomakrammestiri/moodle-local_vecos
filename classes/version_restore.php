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
 * "Bring my version back": the VECOS version of a course, restored into a NEW course, never over the original.
 *
 * The plugin reads the texts of the version (`GET .../versions/{id}/nouveau-cours?format=moodle`), backs up the original course
 * without personal data, writes those texts into the backup, then restores it as a new course in the chosen category.
 *
 * @package    local_vecos
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class version_restore {
    /**
     * The categories where this user can create and restore a course.
     *
     * @return array id => name
     */
    public static function categories(): array {
        return \core_course_category::make_categories_list(['moodle/course:create', 'moodle/restore:restorecourse']);
    }

    /**
     * Queues a restore.
     *
     * @param int $courseid the original course
     * @param int $userid
     * @param string $vecosid the course in VECOS
     * @param string $versionid the version
     * @param int $categoryid
     * @param string $name the name of the new course (empty: the one VECOS suggests)
     * @return int the transfer id
     */
    public static function queue(
        int $courseid,
        int $userid,
        string $vecosid,
        string $versionid,
        int $categoryid,
        string $name
    ): int {
        global $DB;
        $now = time();
        $id = $DB->insert_record(transfer::TABLE, (object) ['direction' => 'restore', 'courseid' => $courseid,
            'userid' => $userid, 'status' => 'queued', 'vecosid' => $vecosid, 'versionid' => $versionid,
            'categoryid' => $categoryid, 'name' => $name !== '' ? \core_text::substr($name, 0, 254) : null,
            'done' => 0, 'total' => 0,
            'timecreated' => $now, 'timemodified' => $now]);
        $task = new task\restore_version();
        $task->set_custom_data(['transferid' => $id]);
        $task->set_userid($userid);
        \core\task\manager::queue_adhoc_task($task);
        return $id;
    }

    /**
     * Runs the restore.
     *
     * @param int $id
     */
    public static function run(int $id): void {
        global $DB;
        $t = $DB->get_record(transfer::TABLE, ['id' => $id, 'direction' => 'restore'], '*', MUST_EXIST);
        if ($t->status === 'done' || $t->status === 'failed') {
            return; // A restore is never replayed on its own: it would create a second course.
        }
        if (!get_config('local_vecos', 'enabled')) {
            transfer::update($id, ['status' => 'failed', 'message' => get_string('disabled', 'local_vecos')]);
            return;
        }
        try {
            $category = \context_coursecat::instance($t->categoryid);
            if (
                !has_capability('local/vecos:send', \context_course::instance($t->courseid), $t->userid)
                    || !has_all_capabilities(['moodle/course:create', 'moodle/restore:restorecourse'], $category, $t->userid)
            ) {
                throw new \moodle_exception('nopermissions', 'error', '', 'moodle/course:create');
            }
            transfer::update($id, ['status' => 'reading']);
            $token = account_link::access_token($t->userid);
            $path = '/v1/moodle/cours/' . rawurlencode($t->vecosid) . '/versions/' . rawurlencode($t->versionid)
                . '/nouveau-cours?format=moodle';
            [$status, $version] = client::call('GET', $path, $token);
            if ($status !== 200 || !is_array($version) || !isset($version['champs'])) {
                throw new \moodle_exception('error_vecos', 'local_vecos', '', client::reason($status, $version));
            }
            self::restore($t, $version);
        } catch (\Throwable $ex) {
            transfer::update($id, ['status' => 'failed', 'message' => \core_text::substr($ex->getMessage(), 0, 1000)]);
        }
    }

    /**
     * Backs up the original course without personal data, writes the version into it and restores it as a new course.
     *
     * @param \stdClass $t the transfer record (id, courseid, userid, categoryid, name)
     * @param array $version the VECOS response to `nouveau-cours?format=moodle`
     * @return int the new course id
     */
    public static function restore(\stdClass $t, array $version): int {
        global $CFG;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        require_once($CFG->dirroot . '/course/lib.php');
        $id = (int) $t->id;
        $newcourseid = null;
        try {
            transfer::update($id, ['status' => 'backup']);
            $bc = new \backup_controller(
                \backup::TYPE_1COURSE,
                $t->courseid,
                \backup::FORMAT_MOODLE,
                \backup::INTERACTIVE_NO,
                \backup::MODE_GENERAL,
                $t->userid
            );
            $file = null;
            try {
                archive::strip_personal_data($bc->get_plan());
                $bc->execute_plan();
                $file = $bc->get_results()['backup_destination'] ?? null;
                if (!$file) {
                    throw new \moodle_exception('error_backup', 'local_vecos');
                }
                $tempdir = \restore_controller::get_tempdir_name($t->courseid, $t->userid);
                $fulltempdir = make_backup_temp_directory($tempdir);
                $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), $fulltempdir);
            } finally {
                if ($file) {
                    $file->delete();
                }
                $bc->destroy();
            }
            $report = rewriter::write_version($fulltempdir, $version);

            transfer::update($id, ['status' => 'restoring']);
            $fullname = $t->name ?: (string) ($version['nouveau']['nomComplet'] ?? get_course($t->courseid)->fullname);
            $shortname = (string) ($version['nouveau']['nomCourt'] ?? $fullname);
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
            // The "to do" items (aFaire: titre, motif) come from VECOS; the rest is what could not be placed.
            $summary = [
                'todo' => array_map(function ($x) {
                    return ['title' => (string) ($x['titre'] ?? ''), 'reason' => (string) ($x['motif'] ?? '')];
                }, $version['aFaire'] ?? []),
                'kept' => count($report['kept']),
                'rewritten' => count($report['rewritten']),
                'notfound' => array_map(function ($c) {
                    return ['title' => (string) ($c['champ'] ?? ''), 'reason' => (string) ($c['texte'] ?? '')];
                }, $report['notfound']),
            ];
            transfer::update($id, ['status' => 'done', 'newcourseid' => $newcourseid,
                'name' => \core_text::substr($fullname, 0, 254), 'report' => json_encode($summary, JSON_UNESCAPED_UNICODE)]);
            return $newcourseid;
        } catch (\Throwable $ex) {
            if ($newcourseid) {
                delete_course($newcourseid, false);
            }
            throw $ex;
        }
    }
}
