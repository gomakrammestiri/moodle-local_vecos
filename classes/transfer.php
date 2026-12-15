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
 * "Send to VECOS": the structure backup, then each file that VECOS asks for, in a background task.
 *
 * It uses the same routes as the VECOS upload page: POST /v1/moodle/cours, then PUT /v1/moodle/cours/{id}/fichiers/{checksum},
 * in 16 MB chunks for large files. The SHA-1 checksum is the Moodle contenthash; VECOS checks it.
 * Field names in the VECOS responses (fichiersAttendus, empreinte, seau, recu) are part of the VECOS API.
 *
 * @package    local_vecos
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class transfer {
    /** The table, shared by sendings and restores. */
    const TABLE = 'local_vecos_transfer';
    /** The chunk size for large files. */
    const CHUNK = 16 * 1024 * 1024;

    /**
     * Queues a sending.
     *
     * @param int $courseid
     * @param int $userid
     * @return int the transfer id
     */
    public static function queue(int $courseid, int $userid): int {
        global $DB;
        $now = time();
        $id = $DB->insert_record(self::TABLE, (object) ['direction' => 'send', 'courseid' => $courseid, 'userid' => $userid,
            'status' => 'queued', 'done' => 0, 'total' => 0, 'timecreated' => $now, 'timemodified' => $now]);
        $task = new task\send_course();
        $task->set_custom_data(['transferid' => $id]);
        $task->set_userid($userid);
        \core\task\manager::queue_adhoc_task($task);
        return $id;
    }

    /**
     * The latest sendings and returns, for the log of the site administrator: each row carries the short name of the course and
     * the name fields of the user, so that fullname() can be called on it.
     *
     * @param int $limit
     * @return \stdClass[] the rows of the table, the most recent first
     */
    public static function log_rows(int $limit = 200): array {
        global $DB;
        // The selects begin with a comma (leading comma asked for).
        $userfields = \core_user\fields::for_name()->get_sql('u', false, '', '', true)->selects;
        return $DB->get_records_sql("SELECT t.*, c.shortname AS courseshortname $userfields
                                       FROM {" . self::TABLE . "} t
                                       JOIN {course} c ON c.id = t.courseid
                                       JOIN {user} u ON u.id = t.userid
                                   ORDER BY t.timecreated DESC, t.id DESC", [], 0, $limit);
    }

    /**
     * Updates a sending or a restore.
     *
     * @param int $id
     * @param array $fields
     */
    public static function update(int $id, array $fields): void {
        global $DB;
        $DB->update_record(self::TABLE, (object) (['id' => $id, 'timemodified' => time()] + $fields));
    }

    /**
     * Runs the sending. If the task runs again, it resumes where it stopped: VECOS says what it has already received.
     *
     * @param int $id
     */
    public static function run(int $id): void {
        global $DB, $CFG;
        $t = $DB->get_record(self::TABLE, ['id' => $id, 'direction' => 'send'], '*', MUST_EXIST);
        if ($t->status === 'done') {
            return;
        }
        if (!get_config('local_vecos', 'enabled')) {
            self::update($id, ['status' => 'failed', 'message' => get_string('disabled', 'local_vecos')]);
            return;
        }
        $context = \context_course::instance($t->courseid);
        if (!has_capability('local/vecos:send', $context, $t->userid)) {
            self::update($id, ['status' => 'failed', 'message' => get_string('nopermissions', 'error', 'local/vecos:send')]);
            return;
        }
        try {
            $token = account_link::access_token($t->userid);
            if (empty($t->vecosid)) {
                self::update($id, ['status' => 'backup']);
                $archive = archive::structure_backup($t->courseid, $t->userid);
                $name = clean_filename(get_course($t->courseid)->shortname) . '.mbz';
                // The origin parameters (origine, site, coursMoodle) are part of the VECOS API.
                $path = '/v1/moodle/cours?' . http_build_query(['nom' => $name, 'origine' => 'greffon', 'site' => $CFG->wwwroot,
                    'coursMoodle' => $t->courseid], '', '&');
                [$status, $json] = client::call('POST', $path, $token, $archive, ['Content-Type: application/vnd.moodle.backup']);
                if (!in_array($status, [200, 201], true) || empty($json['id'])) {
                    throw new \moodle_exception('error_vecos', 'local_vecos', '', client::reason($status, $json));
                }
                $expected = $json['fichiersAttendus'] ?? [];
                $t->vecosid = $json['id'];
                self::update($id, ['vecosid' => $json['id'], 'status' => 'files', 'total' => count($expected), 'done' => 0]);
            } else {
                [$status, $json] = client::call('GET', '/v1/moodle/cours/' . $t->vecosid, $token);
                if ($status !== 200) {
                    throw new \moodle_exception('error_vecos', 'local_vecos', '', client::reason($status, $json));
                }
                $expected = $json['fichiersAttendus'] ?? [];
                self::update($id, ['status' => 'files', 'total' => max((int) $t->total, (int) $t->done + count($expected))]);
            }
            $done = (int) $DB->get_field(self::TABLE, 'done', ['id' => $id]);
            $missing = 0;
            foreach ($expected as $e) {
                $hash = (string) ($e['empreinte'] ?? '');
                if (!preg_match('/^[0-9a-f]{40}$/', $hash)) {
                    continue;
                }
                $file = self::find_file($hash);
                if (!$file) {
                    $missing++;
                    continue;
                }
                $token = self::upload_file($t->vecosid, $file, $e, $token, $t->userid);
                $done++;
                self::update($id, ['done' => $done]);
            }
            self::update($id, ['status' => 'done',
                'message' => $missing ? get_string('files_missing', 'local_vecos', $missing) : null]);
        } catch (\Throwable $ex) {
            self::update($id, ['status' => 'failed', 'message' => \core_text::substr($ex->getMessage(), 0, 1000)]);
            throw $ex;
        }
    }

    /**
     * The Moodle file that has this contenthash, if it still exists.
     *
     * @param string $contenthash
     * @return \stored_file|null
     */
    private static function find_file(string $contenthash): ?\stored_file {
        global $DB;
        $records = $DB->get_records_select('files', 'contenthash = ? AND filename <> ?', [$contenthash, '.'], 'id', '*', 0, 1);
        if (!$records) {
            return null;
        }
        return get_file_storage()->get_file_instance(reset($records));
    }

    /**
     * Uploads an expected file: in one go, or in 16 MB chunks starting from what VECOS has already received.
     *
     * @param string $vecosid
     * @param \stored_file $file
     * @param array $expected {empreinte, octets, seau, recu}
     * @param string $token
     * @param int $userid
     * @return string the access token (renewed if it expired on the way)
     */
    private static function upload_file(string $vecosid, \stored_file $file, array $expected, string $token, int $userid): string {
        $path = '/v1/moodle/cours/' . $vecosid . '/fichiers/' . $expected['empreinte'];
        $type = ['Content-Type: application/octet-stream'];
        $put = function (string $body, array $headers) use (&$token, $path, $userid) {
            [$status, $json] = client::call('PUT', $path, $token, $body, $headers);
            if ($status === 401) {
                $token = account_link::access_token($userid);
                [$status, $json] = client::call('PUT', $path, $token, $body, $headers);
            }
            return [$status, $json];
        };
        if (empty($expected['seau'])) {
            [$status, $json] = $put($file->get_content(), $type);
            if ($status !== 200 && $status !== 201) {
                throw new \moodle_exception(
                    'error_vecos',
                    'local_vecos',
                    '',
                    $file->get_filename() . ': ' . client::reason($status, $json)
                );
            }
            return $token;
        }
        $size = (int) $file->get_filesize();
        $start = (int) ($expected['recu'] ?? 0);
        $handle = $file->get_content_file_handle();
        try {
            while ($start < $size) {
                fseek($handle, $start);
                $chunk = '';
                while (strlen($chunk) < self::CHUNK && !feof($handle)) {
                    $chunk .= fread($handle, min(1024 * 1024, self::CHUNK - strlen($chunk)));
                }
                if ($chunk === '') {
                    throw new \moodle_exception('error_vecos', 'local_vecos', '', $file->get_filename() . ': read interrupted');
                }
                $end = $start + strlen($chunk) - 1;
                [$status, $json] = $put($chunk, array_merge($type, ['Content-Range: bytes ' . $start . '-' . $end . '/' . $size]));
                if ($status === 409 && isset($json['recu'])) {
                    $start = (int) $json['recu']; // VECOS says where to resume.
                    continue;
                }
                if (!in_array($status, [200, 201, 202], true)) {
                    throw new \moodle_exception(
                        'error_vecos',
                        'local_vecos',
                        '',
                        $file->get_filename() . ': ' . client::reason($status, $json)
                    );
                }
                $start = isset($json['recu']) && $status === 202 ? (int) $json['recu'] : $end + 1;
            }
        } finally {
            fclose($handle);
        }
        return $token;
    }
}
