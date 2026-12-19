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
 * Web service `local_vecos_transfer_status`: where a send from VECOS stands, and the new course when it is done.
 *
 * @package    local_vecos
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class transfer_status extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'transferid' => new external_value(PARAM_INT, 'The transfer returned by local_vecos_receive'),
        ]);
    }

    /**
     * The state.
     *
     * @param int $transferid
     * @return array status, message, courseurl
     */
    public static function execute(int $transferid): array {
        $p = self::validate_parameters(self::execute_parameters(), ['transferid' => $transferid]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/vecos:receive', $context);
        return \local_vecos\push::status($p['transferid']);
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHA, 'queued, reading, backup, restoring, done or failed'),
            'message' => new external_value(PARAM_RAW, 'Why it failed (empty otherwise)'),
            'courseurl' => new external_value(PARAM_RAW, 'The new course, when done (empty otherwise)'),
        ]);
    }
}
