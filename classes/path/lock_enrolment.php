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
 * A path's lock on a course: a self enrolment instance closed to sign-ups, whose learners Path flow lets in.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\path;

use local_flow\model\flow;
use local_flow\model\gate;
use local_flow\model\step;
use local_flow\store\flow_repository;

/**
 * Lock instances per course and path, and each learner's enrolment in them, worked out from Moodle's completion.
 */
final class lock_enrolment {
    /** @var string Marks an enrolment instance as a path's lock (enrol.customchar1). */
    public const MARK = 'local_flow';

    /** @var array<string, int> Mode stored in enrol.customint7. */
    private const MODES = [lock_gate::HIDDEN => 1, lock_gate::ENROL => 2];

    /**
     * Builds the lock enrolments.
     *
     * @param finished_when $finished What finishes a course
     * @param flow_repository $repository Flow tables
     */
    public function __construct(
        /** @var finished_when What finishes a course. */
        private readonly finished_when $finished = new finished_when(),
        /** @var flow_repository Flow tables. */
        private readonly flow_repository $repository = new flow_repository(),
    ) {
    }

    /**
     * Lock instances of a course by path id.
     *
     * @param int $courseid Course id
     * @return array<int, \stdClass> Instance records, with mode set to the policy name
     */
    public function instances(int $courseid): array {
        global $DB;
        $instances = [];
        $rows = $DB->get_records('enrol', ['courseid' => $courseid, 'enrol' => 'self', 'customchar1' => self::MARK], 'id');
        foreach ($rows as $row) {
            $row->mode = array_search((int) $row->customint7, self::MODES, true) ?: lock_gate::HIDDEN;
            $instances[(int) $row->customint8] = $instances[(int) $row->customint8] ?? $row;
        }
        return $instances;
    }

    /**
     * A path's lock instance in a course, or null.
     *
     * @param int $courseid Course id
     * @param int $pathid Path id
     * @return \stdClass|null
     */
    public function instance(int $courseid, int $pathid): ?\stdClass {
        return $this->instances($courseid)[$pathid] ?? null;
    }

    /**
     * Adds a path's lock to a course: self enrolment, no sign-ups, the student role.
     *
     * @param int $courseid Course id
     * @param int $pathid Path id
     * @param string $mode Policy name
     */
    public function add(int $courseid, int $pathid, string $mode): void {
        $path = $this->repository->get($pathid);
        $name = get_string('lock:instancename', 'local_flow', $path?->name ?? '');
        enrol_get_plugin('self')->add_instance(get_course($courseid), [
            'status' => ENROL_INSTANCE_ENABLED, 'name' => \core_text::substr($name, 0, 255),
            'roleid' => (int) array_key_first(get_archetype_roles('student')),
            'customint1' => 0, 'customint2' => 0, 'customint3' => 0, 'customint4' => 0, 'customint5' => 0, 'customint6' => 0,
            'customint7' => self::MODES[$mode], 'customint8' => $pathid, 'customchar1' => self::MARK,
            'enrolperiod' => 0, 'expirynotify' => 0,
        ]);
    }

    /**
     * Changes the mode of a lock instance.
     *
     * @param \stdClass $instance Instance
     * @param string $mode Policy name
     */
    public function set_mode(\stdClass $instance, string $mode): void {
        global $DB;
        $DB->set_field('enrol', 'customint7', self::MODES[$mode], ['id' => $instance->id]);
    }

    /**
     * Removes a lock instance and the enrolments in it.
     *
     * @param \stdClass $instance Instance
     */
    public function remove(\stdClass $instance): void {
        enrol_get_plugin('self')->delete_instance($instance);
    }

    /**
     * Brings every learner of a path in line with Moodle's completion, in one course or all of them.
     *
     * @param int $pathid Path id
     * @param int|null $courseid Only this course
     */
    public function sync_path(int $pathid, ?int $courseid = null): void {
        global $DB;
        $path = $this->repository->get($pathid);
        if (!$path) {
            return;
        }
        $userids = $path->cohortid ? $DB->get_fieldset('cohort_members', 'userid', ['cohortid' => $path->cohortid]) : [];
        foreach ($path->steps() as $step) {
            $instance = $this->instance($step->instanceid, $path->id);
            if ($instance && ($courseid === null || $courseid === $step->instanceid)) {
                $userids = array_merge($userids, $DB->get_fieldset('user_enrolments', 'userid', ['enrolid' => $instance->id]));
            }
        }
        $rules = $this->rules($path);
        foreach (array_unique(array_map('intval', $userids)) as $userid) {
            $this->sync($path, $userid, $rules, false, $courseid);
        }
    }

    /**
     * Brings one learner in line on every locked path with a course, after a completion or a group change.
     *
     * @param flow $path Path
     * @param int $userid User id
     * @param bool $notify Tell the learner about courses that open now
     */
    public function sync_user(flow $path, int $userid, bool $notify): void {
        $this->sync($path, $userid, $this->rules($path), $notify);
    }

    /**
     * Learners of the path who can enter a course now and would be held back by the lock; who it let in before stays in.
     *
     * @param flow $path Path
     * @param step $step Course step
     * @param int $cap Most learners checked
     * @return array{0: int, 1: bool} [count, sampled]
     */
    public function would_lose(flow $path, step $step, int $cap): array {
        global $DB;
        $userids = $DB->get_fieldset_select('cohort_members', 'userid', 'cohortid = ?', [$path->cohortid]);
        $sampled = count($userids) > $cap;
        $context = \context_course::instance($step->instanceid);
        $rules = $this->rules($path);
        $lock = $this->instance($step->instanceid, $path->id);
        $active = ['enrolid' => $lock->id ?? 0, 'status' => ENROL_USER_ACTIVE];
        $in = $DB->get_records_menu('user_enrolments', $active, '', 'userid, id');
        $lose = 0;
        foreach (array_slice($userids, 0, $cap) as $userid) {
            $done = [];
            $enters = !isset($in[$userid]) && is_enrolled($context, (int) $userid, '', true);
            if ($enters && !$this->opens($step, (int) $userid, $rules, $done)) {
                $lose++;
            }
        }
        return [$lose, $sampled];
    }

    /**
     * Tells suspensions made before the path marked its own apart: one changed after it was made, in a course the path has
     * open for the learner, is a teacher's; the others are the path's.
     */
    public function mark_waiting(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/cohort/lib.php');
        foreach ($this->repository->paths() as $path) {
            $rules = $this->rules($path);
            foreach ($path->steps() as $step) {
                $instance = $this->instance($step->instanceid, $path->id);
                $suspended = ['enrolid' => $instance->id ?? 0, 'status' => ENROL_USER_SUSPENDED];
                foreach ($DB->get_records('user_enrolments', $suspended) as $ue) {
                    $done = [];
                    $byhand = $ue->timemodified > $ue->timecreated && $path->cohortid
                        && cohort_is_member($path->cohortid, $ue->userid)
                        && $this->opens($step, (int) $ue->userid, $rules, $done);
                    if (!$byhand) {
                        $this->suspended($instance, (int) $ue->userid);
                    }
                }
            }
        }
    }

    /**
     * Marks a learner's suspension in a lock as the path's own, so that it may end it.
     *
     * @param \stdClass $instance Lock instance
     * @param int $userid User id
     */
    private function suspended(\stdClass $instance, int $userid): void {
        global $DB;
        $ueid = $DB->get_field('user_enrolments', 'id', ['enrolid' => $instance->id, 'userid' => $userid], MUST_EXIST);
        if (!$DB->record_exists('local_flow_waiting', ['userenrolmentid' => $ueid])) {
            $DB->insert_record('local_flow_waiting', ['userenrolmentid' => $ueid]);
        }
    }

    /**
     * What finishes each course of a path, by course id.
     *
     * @param flow $path Path
     * @return array<int, array>
     */
    private function rules(flow $path): array {
        $rules = [];
        foreach ($path->steps() as $step) {
            if ($this->exists($step->instanceid)) {
                $rules[$step->instanceid] = $this->finished->rule($step->instanceid, $step->settings);
            }
        }
        return $rules;
    }

    /**
     * Whether a course still exists.
     *
     * @param int $courseid Course id
     * @return bool
     */
    private function exists(int $courseid): bool {
        global $DB;
        return $DB->record_exists('course', ['id' => $courseid]);
    }

    /**
     * Lets one learner into the courses of a path that open for them; a course once open is never locked again, and who a
     * teacher suspended stays out.
     *
     * @param flow $path Path
     * @param int $userid User id
     * @param array $rules Rules by course id
     * @param bool $notify Tell the learner about courses that open now
     * @param int|null $courseid Only this course
     */
    private function sync(flow $path, int $userid, array $rules, bool $notify, ?int $courseid = null): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $plugin = enrol_get_plugin('self');
        $member = $path->cohortid && cohort_is_member($path->cohortid, $userid);
        $done = [];
        foreach ($path->steps() as $step) {
            $instance = $this->instance($step->instanceid, $path->id);
            if (!$instance || ($courseid !== null && $courseid !== $step->instanceid)) {
                continue;
            }
            $ue = $DB->get_record('user_enrolments', ['enrolid' => $instance->id, 'userid' => $userid]);
            if (!$member) {
                if ($ue) {
                    $this->leave($instance, $ue);
                }
                continue;
            }
            $active = $ue && (int) $ue->status === ENROL_USER_ACTIVE;
            if ($ue && !$active && !$DB->record_exists('local_flow_waiting', ['userenrolmentid' => $ue->id])) {
                continue;
            }
            if ($this->opens($step, $userid, $rules, $done)) {
                $was = $active || !$notify || can_access_course(get_course($step->instanceid), $userid, '', true);
                if (!$ue) {
                    $plugin->enrol_user($instance, $userid, $instance->roleid);
                } else if (!$active) {
                    $plugin->update_user_enrol($instance, $userid, ENROL_USER_ACTIVE);
                }
                if (!$was && can_access_course(get_course($step->instanceid), $userid, '', true)) {
                    $this->notify($path, $step->instanceid, $userid);
                }
            } else if ($instance->mode === lock_gate::HIDDEN) {
                if (!$ue) {
                    $plugin->enrol_user($instance, $userid, $instance->roleid, 0, 0, ENROL_USER_SUSPENDED);
                    $this->suspended($instance, $userid);
                }
            } else if ($ue && !$active) {
                $plugin->unenrol_user($instance, $userid);
            }
        }
    }

    /**
     * Takes out a learner who left the path's cohort the way the site's cohort enrolment does.
     *
     * @param \stdClass $instance Lock instance
     * @param \stdClass $ue The learner's enrolment in it
     */
    private function leave(\stdClass $instance, \stdClass $ue): void {
        global $CFG;
        require_once($CFG->libdir . '/enrollib.php');
        $plugin = enrol_get_plugin('self');
        $action = get_config('enrol_cohort', 'unenrolaction');
        if ($action === false || (int) $action === ENROL_EXT_REMOVED_UNENROL) {
            $plugin->unenrol_user($instance, $ue->userid);
        } else if ((int) $ue->status === ENROL_USER_ACTIVE) {
            $plugin->update_user_enrol($instance, $ue->userid, ENROL_USER_SUSPENDED);
            $this->suspended($instance, (int) $ue->userid);
        }
    }

    /**
     * Whether every "after" gate of a course has one finished source, or the course itself is finished; missing sources
     * do not hold it back.
     *
     * @param step $step Course step
     * @param int $userid User id
     * @param array $rules Rules by course id
     * @param bool[] $done Finished per course id, filled as read
     * @return bool
     */
    private function opens(step $step, int $userid, array $rules, array &$done): bool {
        foreach ($step->gates_of(gate::AFTER) as $gate) {
            $open = false;
            foreach ($gate->sources as $source) {
                if (!isset($rules[$source->id])) {
                    $open = true;
                    break;
                }
                $done[$source->id] = $done[$source->id] ?? $this->finished->done($source->id, $rules[$source->id], $userid);
                if ($done[$source->id]) {
                    $open = true;
                    break;
                }
            }
            if (!$open) {
                return isset($rules[$step->instanceid])
                    && $this->finished->done($step->instanceid, $rules[$step->instanceid], $userid);
            }
        }
        return true;
    }

    /**
     * Tells a learner a course of their path is open now.
     *
     * @param flow $path Path
     * @param int $courseid Course id
     * @param int $userid User id
     */
    private function notify(flow $path, int $courseid, int $userid): void {
        $course = get_course($courseid);
        $context = \context_course::instance($courseid);
        $a = ['course' => format_string($course->fullname, true, ['context' => $context, 'escape' => false]),
            'path' => format_string($path->name, true, ['escape' => false])];
        $url = new \moodle_url('/course/view.php', ['id' => $courseid]);
        $message = new \core\message\message();
        $message->component = 'local_flow';
        $message->name = 'courseopened';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $userid;
        $message->subject = get_string('courseopened:subject', 'local_flow', $a);
        $message->fullmessage = get_string('courseopened:body', 'local_flow', $a);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '';
        $message->smallmessage = $message->subject;
        $message->notification = 1;
        $message->contexturl = $url->out(false);
        $message->contexturlname = $a['course'];
        $message->courseid = $courseid;
        message_send($message);
    }
}
