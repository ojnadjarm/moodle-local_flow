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
 * Privacy provider.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Who changed a flow and who applied each revision; learner progress is core completion data.
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_flow', [
            'usermodified' => 'privacy:metadata:local_flow:usermodified',
            'name' => 'privacy:metadata:local_flow:name',
            'timemodified' => 'privacy:metadata:local_flow:timemodified',
        ], 'privacy:metadata:local_flow');
        $collection->add_database_table('local_flow_revision', [
            'userid' => 'privacy:metadata:local_flow_revision:userid',
            'summary' => 'privacy:metadata:local_flow_revision:summary',
            'timecreated' => 'privacy:metadata:local_flow_revision:timecreated',
        ], 'privacy:metadata:local_flow_revision');
        return $collection;
    }

    /**
     * SQL selecting flow ids touched by a user, with its params.
     *
     * @param int $userid User id
     * @return array [sql, params]
     */
    private static function flows_of_user(int $userid): array {
        $sql = "SELECT f.id
                  FROM {local_flow} f
                 WHERE f.usermodified = :u1
                    OR EXISTS (SELECT 1 FROM {local_flow_revision} r WHERE r.flowid = f.id AND r.userid = :u2)";
        return [$sql, ['u1' => $userid, 'u2' => $userid]];
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        [$flows, $params] = self::flows_of_user($userid);
        $contextlist = new contextlist();
        $contextlist->add_from_sql("SELECT contextid FROM {local_flow} WHERE id IN ($flows)", $params);
        return $contextlist;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        $params = ['contextid' => $userlist->get_context()->id];
        $userlist->add_from_sql('usermodified', "SELECT usermodified FROM {local_flow} WHERE contextid = :contextid", $params);
        $userlist->add_from_sql('userid', "SELECT r.userid
                                             FROM {local_flow_revision} r
                                             JOIN {local_flow} f ON f.id = r.flowid
                                            WHERE f.contextid = :contextid", $params);
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $flows = [];
            foreach ($DB->get_records('local_flow', ['contextid' => $context->id]) as $flow) {
                $revisions = $DB->get_records('local_flow_revision', ['flowid' => $flow->id, 'userid' => $userid], 'id');
                if ((int) $flow->usermodified !== $userid && !$revisions) {
                    continue;
                }
                $flows[] = (object) [
                    'name' => format_string($flow->name, true, ['context' => $context]),
                    'lastmodifiedbyyou' => \core_privacy\local\request\transform::yesno((int) $flow->usermodified === $userid),
                    'timemodified' => \core_privacy\local\request\transform::datetime($flow->timemodified),
                    'revisions' => array_values(array_map(fn($r) => (object) [
                        'summary' => $r->summary,
                        'timecreated' => \core_privacy\local\request\transform::datetime($r->timecreated),
                    ], $revisions)),
                ];
            }
            if ($flows) {
                writer::with_context($context)->export_data([get_string('pluginname', 'local_flow')], (object) ['flows' => $flows]);
            }
        }
    }

    /**
     * Removes the link to users in the flows of a context; flows and revisions stay.
     *
     * @param \context $context Context
     * @param int[]|null $userids Users, null = all
     */
    private static function anonymise(\context $context, ?array $userids): void {
        global $DB;
        $flowids = $DB->get_fieldset_select('local_flow', 'id', 'contextid = ?', [$context->id]);
        if (!$flowids || ($userids !== null && !$userids)) {
            return;
        }
        [$flowin, $flowparams] = $DB->get_in_or_equal($flowids, SQL_PARAMS_NAMED, 'f');
        $userwhere = '';
        $userparams = [];
        if ($userids !== null) {
            [$userin, $userparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');
        }
        $userwhere = $userids === null ? '' : " AND usermodified $userin";
        $DB->execute("UPDATE {local_flow} SET usermodified = 0 WHERE id $flowin $userwhere", $flowparams + $userparams);
        $userwhere = $userids === null ? '' : " AND userid $userin";
        $DB->execute("UPDATE {local_flow_revision} SET userid = 0 WHERE flowid $flowin $userwhere", $flowparams + $userparams);
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context): void {
        self::anonymise($context, null);
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        foreach ($contextlist->get_contexts() as $context) {
            self::anonymise($context, [(int) $contextlist->get_user()->id]);
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist): void {
        self::anonymise($userlist->get_context(), $userlist->get_userids());
    }
}
