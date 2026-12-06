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
 * Sends a course to VECOS right away (without waiting for the background tasks), or brings a version back.
 *
 * php local/vecos/cli/send.php --username=teacher1 --course=2
 * php local/vecos/cli/send.php --username=teacher1 --course=2 --restore=<VECOS course>/<version> --category=1
 * php local/vecos/cli/send.php --structure=2 > structure.tar.gz   (the structure backup only, nothing is sent)
 *
 * @package    local_vecos
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options] = cli_get_params(['username' => '', 'course' => 0, 'restore' => '', 'category' => 0, 'name' => '', 'structure' => 0,
    'help' => false], ['h' => 'help']);
if ($options['structure']) {
    $admin = get_admin();
    \core\cron::setup_user($admin);
    fwrite(STDOUT, \local_vecos\archive::structure_backup((int) $options['structure'], (int) $admin->id));
    exit(0);
}
if ($options['help'] || $options['username'] === '' || !$options['course']) {
    cli_writeln('php local/vecos/cli/send.php --username=<username> --course=<id>');
    cli_writeln('php local/vecos/cli/send.php --username=<username> --course=<id> --restore=<course>/<version> --category=<id>');
    exit(0);
}
$user = $DB->get_record('user', ['username' => $options['username'], 'deleted' => 0], '*', MUST_EXIST);
\core\cron::setup_user($user);
if ($options['restore'] !== '') {
    [$vecosid, $versionid] = array_pad(explode('/', $options['restore'], 2), 2, '');
    $id = \local_vecos\version_restore::queue(
        (int) $options['course'],
        (int) $user->id,
        $vecosid,
        $versionid,
        (int) $options['category'],
        (string) $options['name']
    );
    \local_vecos\version_restore::run($id);
} else {
    $id = \local_vecos\transfer::queue((int) $options['course'], (int) $user->id);
    \local_vecos\transfer::run($id);
}
$t = $DB->get_record('local_vecos_transfer', ['id' => $id]);
cli_writeln(json_encode(
    ['status' => $t->status, 'vecos' => $t->vecosid, 'files' => $t->done . '/' . $t->total,
    'newcourseid' => $t->newcourseid, 'message' => $t->message, 'report' => json_decode((string) $t->report, true)],
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
));
