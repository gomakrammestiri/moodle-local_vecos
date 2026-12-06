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

namespace local_vecos\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider: the VECOS link of a person (user context) and their transfers (course context).
 *
 * @package    local_vecos
 * @copyright  2026 Valutec
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * What is stored, and what is sent to VECOS.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_vecos_link', [
            'userid' => 'privacy:metadata:local_vecos_link:userid',
            'sub' => 'privacy:metadata:local_vecos_link:sub',
            'displayname' => 'privacy:metadata:local_vecos_link:displayname',
            'token' => 'privacy:metadata:local_vecos_link:token',
            'timecreated' => 'privacy:metadata:local_vecos_link:timecreated',
        ], 'privacy:metadata:local_vecos_link');
        $collection->add_database_table('local_vecos_transfer', [
            'userid' => 'privacy:metadata:local_vecos_transfer:userid',
            'courseid' => 'privacy:metadata:local_vecos_transfer:courseid',
            'status' => 'privacy:metadata:local_vecos_transfer:status',
            'timecreated' => 'privacy:metadata:local_vecos_transfer:timecreated',
        ], 'privacy:metadata:local_vecos_transfer');
        $collection->add_external_location_link('vecos', [
            'course' => 'privacy:metadata:vecos:course',
            'site' => 'privacy:metadata:vecos:site',
        ], 'privacy:metadata:vecos');
        return $collection;
    }

    /**
     * The contexts where this person has data.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $list->add_from_sql('SELECT ctx.id FROM {context} ctx JOIN {local_vecos_link} l ON l.userid = ctx.instanceid
            WHERE ctx.contextlevel = :level AND l.userid = :userid', ['level' => CONTEXT_USER, 'userid' => $userid]);
        $list->add_from_sql('SELECT ctx.id FROM {context} ctx JOIN {local_vecos_transfer} t ON t.courseid = ctx.instanceid
            WHERE ctx.contextlevel = :level AND t.userid = :userid', ['level' => CONTEXT_COURSE, 'userid' => $userid]);
        return $list;
    }

    /**
     * The people who have data in this context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if ($context->contextlevel == CONTEXT_USER) {
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {local_vecos_link} WHERE userid = :userid',
                ['userid' => $context->instanceid]
            );
        } else if ($context->contextlevel == CONTEXT_COURSE) {
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {local_vecos_transfer} WHERE courseid = :courseid',
                ['courseid' => $context->instanceid]
            );
        }
    }

    /**
     * Exports the data of the person (never the token).
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel == CONTEXT_USER && $context->instanceid == $userid) {
                if ($link = $DB->get_record('local_vecos_link', ['userid' => $userid], 'sub, displayname, timecreated')) {
                    writer::with_context($context)->export_data([get_string('pluginname', 'local_vecos')], $link);
                }
            } else if ($context->contextlevel == CONTEXT_COURSE) {
                $transfers = $DB->get_records(
                    'local_vecos_transfer',
                    ['userid' => $userid, 'courseid' => $context->instanceid],
                    'timecreated',
                    'id, direction, status, vecosid, timecreated'
                );
                if ($transfers) {
                    writer::with_context($context)->export_data(
                        [get_string('pluginname', 'local_vecos')],
                        (object) ['transfers' => array_values($transfers)]
                    );
                }
            }
        }
    }

    /**
     * Deletes everything in a context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if ($context->contextlevel == CONTEXT_USER) {
            $DB->delete_records('local_vecos_link', ['userid' => $context->instanceid]);
        } else if ($context->contextlevel == CONTEXT_COURSE) {
            $DB->delete_records('local_vecos_transfer', ['courseid' => $context->instanceid]);
        }
    }

    /**
     * Deletes the data of a person.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel == CONTEXT_USER && $context->instanceid == $userid) {
                $DB->delete_records('local_vecos_link', ['userid' => $userid]);
            } else if ($context->contextlevel == CONTEXT_COURSE) {
                $DB->delete_records('local_vecos_transfer', ['userid' => $userid, 'courseid' => $context->instanceid]);
            }
        }
    }

    /**
     * Deletes the data of these people in this context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;
        $context = $userlist->get_context();
        $userids = $userlist->get_userids();
        if (!$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        if ($context->contextlevel == CONTEXT_USER) {
            $DB->delete_records_select('local_vecos_link', "userid $insql", $params);
        } else if ($context->contextlevel == CONTEXT_COURSE) {
            $DB->delete_records_select(
                'local_vecos_transfer',
                "courseid = :courseid AND userid $insql",
                $params + ['courseid' => $context->instanceid]
            );
        }
    }
}
