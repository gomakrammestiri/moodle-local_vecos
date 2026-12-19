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
 * Admin settings: the VECOS address, the global switch and the transfer log.
 *
 * @package    local_vecos
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_vecos', get_string('pluginname', 'local_vecos'));
    $settings->add(new admin_setting_configcheckbox(
        'local_vecos/enabled',
        get_string('setting_enabled', 'local_vecos'),
        get_string('setting_enabled_desc', 'local_vecos'),
        1
    ));
    $settings->add(new admin_setting_configtext(
        'local_vecos/serviceurl',
        get_string('setting_serviceurl', 'local_vecos'),
        get_string('setting_serviceurl_desc', 'local_vecos'),
        'https://start.vecos.us',
        PARAM_URL
    ));
    $settings->add(new admin_setting_configcheckbox(
        'local_vecos/accept_push',
        get_string('setting_accept_push', 'local_vecos'),
        get_string('setting_accept_push_desc', 'local_vecos'),
        0
    ));
    $settings->add(new admin_setting_configtext(
        'local_vecos/pushcategory',
        get_string('setting_pushcategory', 'local_vecos'),
        get_string('setting_pushcategory_desc', 'local_vecos'),
        0,
        PARAM_INT
    ));
    $ADMIN->add('localplugins', $settings);
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_vecos_log',
        get_string('log', 'local_vecos'),
        new moodle_url('/local/vecos/log.php')
    ));
}
