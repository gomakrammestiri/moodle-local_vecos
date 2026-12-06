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
 * The structure backup sent to VECOS.
 *
 * Only the entries that the VECOS reader reads are sent (a closed list, STRUCTURE), packed in a tar.gz that is rebuilt identically
 * every time: sorted entries, zero dates, no files. Never users.xml, logs or grades.
 *
 * @package    local_vecos
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class archive {
    /** The backup entries that VECOS reads. */
    const STRUCTURE = '#^(moodle_backup\.xml|files\.xml|course/(course|competencies)\.xml|sections/[^/]+/section\.xml|'
        . 'activities/([a-z0-9]+)_\d+/(module|competencies|\3)\.xml)$#';

    /** Backup settings that carry personal data: always off. */
    const PERSONAL_SETTINGS = ['users', 'anonymize', 'role_assignments', 'comments', 'badges', 'userscompletion', 'logs',
        'grade_histories', 'groups'];

    /**
     * Is this backup entry sent to VECOS?
     *
     * @param string $name
     * @return bool
     */
    public static function keep(string $name): bool {
        return (bool) preg_match(self::STRUCTURE, $name);
    }

    /**
     * Turns off the personal data settings of a backup or restore plan (and, if asked, the files: they stay in Moodle).
     *
     * @param \backup_plan|\restore_plan $plan
     * @param bool $withoutfiles
     */
    public static function strip_personal_data($plan, bool $withoutfiles = true): void {
        $names = self::PERSONAL_SETTINGS;
        if ($withoutfiles) {
            $names[] = 'files';
        }
        foreach ($names as $name) {
            if ($plan->setting_exists($name)) {
                $setting = $plan->get_setting($name);
                if ($setting->get_value()) {
                    $setting->set_status(\base_setting::NOT_LOCKED);
                    $setting->set_value(false);
                }
            }
        }
        foreach ($plan->get_settings() as $setting) {
            if (preg_match('/_userinfo$/', $setting->get_name()) && $setting->get_value()) {
                $setting->set_status(\base_setting::NOT_LOCKED);
                $setting->set_value(false);
            }
        }
    }

    /**
     * moodle_backup.xml without what changes from one backup to the next (file name, random identifier, date): two sendings of an
     * unchanged course give the same archive, and VECOS returns the same import (idempotency by checksum).
     *
     * @param string $xml
     * @param int $courseid
     * @param int $date the date kept (the course last modification)
     * @return string
     */
    public static function stabilise(string $xml, int $courseid, int $date): string {
        global $CFG;
        $id = md5('local_vecos|' . $CFG->wwwroot . '|' . $courseid);
        $xml = preg_replace('#<name>[^<]*\.mbz</name>#', '<name>vecos-course-' . $courseid . '.mbz</name>', $xml, 1);
        $xml = preg_replace('#<backup_date>\d+</backup_date>#', '<backup_date>' . $date . '</backup_date>', $xml, 1);
        return preg_replace('#backup_id="[0-9a-f]{32}"#', 'backup_id="' . $id . '"', $xml);
    }

    /**
     * A ustar header, with a zero date.
     *
     * @param string $name at most 100 bytes
     * @param int $size
     * @param string $type
     * @param string $prefix the ustar prefix (at most 155 bytes), for long names
     * @return string
     */
    private static function tar_header(string $name, int $size, string $type = '0', string $prefix = ''): string {
        $header = str_pad(substr($name, 0, 100), 100, "\0")
            . sprintf('%07o', 0644) . "\0" . sprintf('%07o', 0) . "\0" . sprintf('%07o', 0) . "\0"
            . sprintf('%011o', $size) . "\0" . sprintf('%011o', 0) . "\0"
            . '        ' . $type . str_repeat("\0", 100) . "ustar\0" . '00'
            . str_repeat("\0", 32 + 32 + 8 + 8) . str_pad(substr($prefix, 0, 155), 155, "\0") . str_repeat("\0", 12);
        $sum = 0;
        for ($i = 0; $i < 512; $i++) {
            $sum += ord($header[$i]);
        }
        return substr_replace($header, sprintf('%06o', $sum) . "\0 ", 148, 8);
    }

    /**
     * Splits a long name into a ustar prefix and name, at a slash.
     *
     * @param string $name
     * @return array|null [prefix, name], or null if it cannot be split
     */
    private static function ustar_split(string $name): ?array {
        $offset = strlen($name);
        while (($slash = strrpos(substr($name, 0, $offset), '/')) !== false) {
            if ($slash <= 155 && strlen($name) - $slash - 1 <= 100 && $slash > 0) {
                return [substr($name, 0, $slash), substr($name, $slash + 1)];
            }
            $offset = $slash;
        }
        return null;
    }

    /**
     * The tar.gz of the entries, sorted by name.
     *
     * @param array $entries name => content
     * @return string
     */
    public static function tar_gz(array $entries): string {
        ksort($entries, SORT_STRING);
        $tar = '';
        foreach ($entries as $name => $content) {
            $name = (string) $name;
            $prefix = '';
            if (strlen($name) > 100) {
                $split = self::ustar_split($name);
                if ($split) {
                    [$prefix, $name] = $split;
                } else {
                    $long = $name . "\0";
                    $tar .= self::tar_header('././@LongLink', strlen($long), 'L') . $long
                        . str_repeat("\0", (512 - strlen($long) % 512) % 512);
                }
            }
            $tar .= self::tar_header($name, strlen($content), '0', $prefix) . $content
                . str_repeat("\0", (512 - strlen($content) % 512) % 512);
        }
        $tar .= str_repeat("\0", 1024);
        return gzencode($tar, 9);
    }

    /**
     * Backs up the course (no personal data, no files) and returns the structure archive.
     *
     * @param int $courseid
     * @param int $userid the sender (Moodle checks their backup capabilities)
     * @return string the tar.gz
     */
    public static function structure_backup(int $courseid, int $userid): string {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $courseid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $userid
        );
        $file = null;
        $dir = make_request_directory();
        try {
            self::strip_personal_data($bc->get_plan());
            $bc->execute_plan();
            $file = $bc->get_results()['backup_destination'] ?? null;
            if (!$file) {
                throw new \moodle_exception('error_backup', 'local_vecos');
            }
            $packer = get_file_packer('application/vnd.moodle.backup');
            $names = [];
            foreach ($file->list_files($packer) as $entry) {
                $name = ltrim(str_replace('\\', '/', $entry->pathname), './');
                if (!$entry->is_directory && self::keep($name)) {
                    $names[] = $entry->pathname;
                }
            }
            $packer->extract_to_pathname($file, $dir, $names);
        } finally {
            if ($file) {
                $file->delete();
            }
            $bc->destroy();
        }
        $entries = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $name = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($dir))), '/');
            if (self::keep($name)) {
                $entries[$name] = file_get_contents($f->getPathname());
            }
        }
        if (!isset($entries['moodle_backup.xml'])) {
            throw new \moodle_exception('error_backup', 'local_vecos');
        }
        $modified = (int) $DB->get_field('course', 'timemodified', ['id' => $courseid]);
        $entries['moodle_backup.xml'] = self::stabilise($entries['moodle_backup.xml'], $courseid, $modified);
        return self::tar_gz($entries);
    }
}
