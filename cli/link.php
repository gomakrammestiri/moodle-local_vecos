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
 * Links the VECOS account of a user from the command line (tests, administration): prints the code and waits for the confirmation.
 *
 * php local/vecos/cli/link.php --username=teacher1
 *
 * @package    local_vecos
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options] = cli_get_params(['username' => '', 'help' => false], ['h' => 'help']);
if ($options['help'] || $options['username'] === '') {
    cli_writeln('php local/vecos/cli/link.php --username=<Moodle username>');
    exit(0);
}
$user = $DB->get_record('user', ['username' => $options['username'], 'deleted' => 0], '*', MUST_EXIST);
$json = \local_vecos\client::request_device_code();
cli_writeln('Code to confirm: ' . $json['user_code']);
cli_writeln('Address: ' . ($json['verification_uri_complete'] ?? $json['verification_uri']));
$expires = time() + (int) ($json['expires_in'] ?? 600);
$interval = max(5, (int) ($json['interval'] ?? 5));
while (time() < $expires) {
    sleep($interval);
    [$status, $response] = \local_vecos\client::poll_device_code($json['device_code']);
    if ($status === 200) {
        $link = \local_vecos\account_link::save($user->id, $response);
        cli_writeln('Linked to the VECOS account: ' . ($link->displayname ?: $link->sub));
        exit(0);
    }
    $error = $response['error'] ?? '';
    if ($error === 'slow_down') {
        $interval += 5;
    } else if ($error !== 'authorization_pending') {
        cli_error('Refused: ' . ($response['error_description'] ?? $error ?: $status));
    }
}
cli_error('The code expired.');
