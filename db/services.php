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
 * Web service functions: VECOS asks this site to fetch a version (only when the site accepts sends).
 *
 * @package    local_vecos
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_vecos_receive' => [
        'classname' => 'local_vecos\external\receive',
        'description' => 'VECOS asks this site to fetch a version for a linked teacher (only when the site accepts sends).',
        'type' => 'write',
        'capabilities' => 'local/vecos:receive',
    ],
    'local_vecos_transfer_status' => [
        'classname' => 'local_vecos\external\transfer_status',
        'description' => 'Where a send from VECOS stands, and the new course when it is done.',
        'type' => 'read',
        'capabilities' => 'local/vecos:receive',
    ],
];

$services = [
    'VECOS sends' => [
        'functions' => ['local_vecos_receive', 'local_vecos_transfer_status'],
        'restrictedusers' => 1,
        'enabled' => 0,
        'shortname' => 'local_vecos_push',
        'downloadfiles' => 0,
        'uploadfiles' => 0,
    ],
];
