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

namespace local_vecos\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Web service `local_vecos_receive`: VECOS asks this site to fetch a version for a linked teacher.
 *
 * Only for the account holding `local/vecos:receive`, and only when the site accepts sends (`accept_push`). It carries no content:
 * the plugin reads the course from VECOS with the teacher's own link. A teacher without a link gets `notlinked`: no account is
 * made.
 *
 * @package    local_vecos
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class receive extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'sub' => new external_value(PARAM_RAW_TRIMMED, 'The VECOS account of the teacher (token subject)'),
            'vecosid' => new external_value(PARAM_ALPHANUMEXT, 'The course in « Mes cours Moodle »'),
            'versionid' => new external_value(PARAM_ALPHANUMEXT, 'The version (copy) to send'),
            'origin' => new external_value(PARAM_ALPHANUMEXT, 'lea or moodle-vecos'),
            'lea' => new external_value(PARAM_ALPHANUMEXT, 'lea: the course created with Léa', VALUE_DEFAULT, ''),
            'moodlecourse' => new external_value(PARAM_INT, 'moodle-vecos: the course of this site it came from', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Queues the send.
     *
     * @param string $sub
     * @param string $vecosid
     * @param string $versionid
     * @param string $origin
     * @param string $lea
     * @param int $moodlecourse
     * @return array status (queued or notlinked), transfer
     */
    public static function execute(
        string $sub,
        string $vecosid,
        string $versionid,
        string $origin,
        string $lea = '',
        int $moodlecourse = 0
    ): array {
        $params = ['sub' => $sub, 'vecosid' => $vecosid, 'versionid' => $versionid, 'origin' => $origin, 'lea' => $lea,
            'moodlecourse' => $moodlecourse];
        $p = self::validate_parameters(self::execute_parameters(), $params);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/vecos:receive', $context);
        if (!\local_vecos\push::accepted()) {
            throw new \moodle_exception('push_disabled', 'local_vecos');
        }
        if ($p['sub'] === '' || strlen($p['sub']) > 64) {
            throw new \invalid_parameter_exception('sub');
        }
        $userid = \local_vecos\push::linked_user($p['sub']);
        if (!$userid) {
            return ['status' => 'notlinked', 'transfer' => 0];
        }
        $id = \local_vecos\push::queue($userid, $p['vecosid'], $p['versionid'], $p['origin'], $p['lea'], $p['moodlecourse']);
        return ['status' => 'queued', 'transfer' => $id];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHA, 'queued or notlinked'),
            'transfer' => new external_value(PARAM_INT, 'The transfer, to follow it (0 when not linked)'),
        ]);
    }
}
