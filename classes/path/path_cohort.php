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
 * The cohorts a path can take, and the one a path makes from the people picked for it.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\path;

use local_flow\model\flow;

/**
 * A path's own cohort: site level, idnumber local_flow_path_<id>, component local_flow, members kept as picked.
 */
final class path_cohort {
    /** @var string Idnumber prefix of a path's own cohort. */
    public const PREFIX = 'local_flow_path_';

    /** @var int Cohort id a preview uses for an own cohort not made yet. */
    public const PENDING = -1;

    /**
     * Loads core's cohort library.
     */
    public function __construct() {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
    }

    /**
     * The idnumber of a path's own cohort.
     *
     * @param int $pathid Path id
     * @return string
     */
    public static function idnumber(int $pathid): string {
        return self::PREFIX . $pathid;
    }

    /**
     * Whether the user may make and fill cohorts at site level.
     *
     * @return bool
     */
    public static function can_manage(): bool {
        return has_all_capabilities(['moodle/cohort:manage', 'moodle/cohort:assign'], \context_system::instance());
    }

    /**
     * The path's own cohort, never one it did not make.
     *
     * @param int $pathid Path id
     * @return \stdClass|null
     */
    public function find(int $pathid): ?\stdClass {
        global $DB;
        return $DB->get_record('cohort', ['idnumber' => self::idnumber($pathid), 'component' => 'local_flow']) ?: null;
    }

    /**
     * Cohorts of a context and its parents the user may see: all with moodle/cohort:view there, else the visible ones.
     *
     * @param \context $context Context of the path
     * @return array[] Each: id, name
     */
    public function available(\context $context): array {
        global $DB;
        $any = [];
        $visible = [];
        foreach (array_merge([$context->id], $context->get_parent_context_ids()) as $id) {
            if (has_capability('moodle/cohort:view', \context::instance_by_id($id))) {
                $any[] = $id;
            } else {
                $visible[] = $id;
            }
        }
        $where = [];
        $params = [];
        if ($any) {
            [$sql, $p] = $DB->get_in_or_equal($any, SQL_PARAMS_NAMED, 'any');
            $where[] = "contextid $sql";
            $params += $p;
        }
        if ($visible) {
            [$sql, $p] = $DB->get_in_or_equal($visible, SQL_PARAMS_NAMED, 'vis');
            $where[] = "(visible = 1 AND contextid $sql)";
            $params += $p;
        }
        $rows = $DB->get_records_select('cohort', implode(' OR ', $where), $params, 'name, idnumber', 'id, name, contextid');
        return array_values(array_map(fn($c) => ['id' => (int) $c->id,
            'name' => format_string($c->name, true, ['context' => $c->contextid, 'escape' => false])], $rows));
    }

    /**
     * Members of a cohort, by name.
     *
     * @param int $cohortid Cohort id
     * @return array[] Each: id, name
     */
    public function members(int $cohortid): array {
        global $DB;
        $fields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $users = $DB->get_records_sql("SELECT u.id, $fields
                                         FROM {user} u
                                         JOIN {cohort_members} cm ON cm.userid = u.id
                                        WHERE cm.cohortid = :cohortid AND u.deleted = 0
                                     ORDER BY u.lastname, u.firstname, u.id", ['cohortid' => $cohortid]);
        return array_values(array_map(fn($u) => ['id' => (int) $u->id, 'name' => fullname($u)], $users));
    }

    /**
     * People whose name, or identity field the user may see, matches the words.
     *
     * @param string $query Search words
     * @param int $limit Most results
     * @return array[] Each: id, name, detail
     */
    public function search(string $query, int $limit = 20): array {
        if ($query === '') {
            return [];
        }
        $identity = \core_user\fields::get_identity_fields(\context_system::instance(), false);
        return array_values(array_map(fn($u) => ['id' => (int) $u->id, 'name' => fullname($u),
            'detail' => (string) ($identity ? ($u->{$identity[0]} ?? '') : '')], \core_user::search($query, null, $limit)));
    }

    /**
     * The active learners of a course: those course completion reports list.
     *
     * @param int $courseid Course id
     * @return array[] Each: id, name, detail
     */
    public function learners(int $courseid): array {
        $context = \context_course::instance($courseid);
        require_capability('moodle/course:viewparticipants', $context);
        $fields = 'u.id, ' . \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $learner = 'moodle/course:isincompletionreports';
        $users = get_enrolled_users($context, $learner, 0, $fields, 'u.lastname, u.firstname', 0, 0, true);
        return array_values(array_map(fn($u) => ['id' => (int) $u->id, 'name' => fullname($u), 'detail' => ''], $users));
    }

    /**
     * Makes or updates the path's own cohort so its members are exactly these users.
     *
     * @param flow $path Saved path
     * @param int[] $userids People picked
     * @return int Cohort id, 0 when nobody is picked and there is no cohort yet
     */
    public function sync(flow $path, array $userids): int {
        global $DB;
        $userids = array_values(array_unique(array_map('intval', $userids)));
        $cohort = $this->find($path->id);
        if (!$cohort && !$userids) {
            return 0;
        }
        if (!$cohort) {
            $id = cohort_add_cohort((object) ['contextid' => \context_system::instance()->id, 'name' => $path->name,
                'idnumber' => self::idnumber($path->id), 'component' => 'local_flow', 'visible' => 1]);
            $cohort = $DB->get_record('cohort', ['id' => $id], '*', MUST_EXIST);
        }
        $this->rename($path);
        $have = array_map('intval', $DB->get_fieldset('cohort_members', 'userid', ['cohortid' => $cohort->id]));
        foreach (array_diff($have, $userids) as $userid) {
            cohort_remove_member($cohort->id, $userid);
        }
        $real = [];
        if ($userids) {
            [$insql, $params] = $DB->get_in_or_equal($userids);
            $real = array_map('intval', $DB->get_fieldset_select('user', 'id', "deleted = 0 AND id $insql", $params));
        }
        foreach (array_diff($real, $have) as $userid) {
            cohort_add_member($cohort->id, $userid);
        }
        return (int) $cohort->id;
    }

    /**
     * Gives the path's own cohort the path's name.
     *
     * @param flow $path Path
     */
    public function rename(flow $path): void {
        $cohort = $this->find($path->id);
        if ($cohort && $cohort->name !== $path->name) {
            $cohort->name = $path->name;
            cohort_update_cohort($cohort);
        }
    }

    /**
     * Deletes the path's own cohort; cohorts it only took stay.
     *
     * @param int $pathid Path id
     */
    public function delete(int $pathid): void {
        $cohort = $this->find($pathid);
        if ($cohort) {
            cohort_delete_cohort($cohort);
        }
    }
}
