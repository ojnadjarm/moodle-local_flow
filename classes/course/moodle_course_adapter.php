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
 * Course port over Moodle's modinfo.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\course;

/**
 * Reads modinfo and writes availability the way core's own forms do.
 */
final class moodle_course_adapter implements course_port {
    /** @var int Core COMPLETION_TRACKING_NONE. */
    private const TRACKING_NONE = 0;

    /** @var \stdClass Course record. */
    private \stdClass $course;
    /** @var array<int, int>|null Grade item id => course module id. */
    private ?array $gradeitems = null;

    /**
     * Builds the adapter for one course.
     *
     * @param int $courseid Course id
     */
    public function __construct(int $courseid) {
        $this->course = get_course($courseid);
    }

    /**
     * Hash of a target's JSON, used for the optimistic lock.
     *
     * @param string|null $json JSON
     * @return string
     */
    public static function hash(?string $json): string {
        return sha1((string) $json);
    }

    #[\Override]
    public function courseid(): int {
        return (int) $this->course->id;
    }

    #[\Override]
    public function course_start(): int {
        return (int) $this->course->startdate;
    }

    #[\Override]
    public function targets(): array {
        $modinfo = get_fast_modinfo($this->course->id);
        $tracked = $this->tracked_by_section();
        $graded = array_flip($this->gradeitem_map());
        $targets = [];
        foreach ($modinfo->get_section_info_all() as $section) {
            if ($section->is_delegated()) {
                continue;
            }
            $targets[] = [
                'key' => 'section:' . $section->id, 'kind' => 'section', 'id' => (int) $section->id,
                'name' => html_entity_decode(get_section_name($this->course, $section), ENT_QUOTES | ENT_HTML5),
                'sectionid' => (int) $section->id,
                'number' => (int) $section->section, 'modname' => '', 'icon' => null, 'visible' => (bool) $section->visible,
                'tracked' => !empty($tracked[$section->id]), 'graded' => false,
                'json' => $section->availability, 'hash' => self::hash($section->availability),
            ];
            foreach ($modinfo->sections[$section->section] ?? [] as $cmid) {
                $cm = $modinfo->get_cm($cmid);
                if ($cm->deletioninprogress) {
                    continue;
                }
                $targets[] = [
                    'key' => 'cm:' . $cm->id, 'kind' => 'cm', 'id' => (int) $cm->id,
                    'name' => $cm->get_formatted_name(['escape' => false]),
                    'sectionid' => (int) $section->id, 'number' => (int) $section->section, 'modname' => $cm->modname,
                    'icon' => module_icon::of($cm), 'visible' => (bool) $cm->visible,
                    'tracked' => $cm->completion != self::TRACKING_NONE,
                    'url' => (new \moodle_url('/course/modedit.php', ['update' => $cm->id]))->out(false),
                    'graded' => isset($graded[$cm->id]), 'json' => $cm->availability, 'hash' => self::hash($cm->availability),
                ];
            }
        }
        return $targets;
    }

    #[\Override]
    public function current(string $key): ?string {
        global $DB;
        [$kind, $id] = explode(':', $key);
        $table = $kind === 'section' ? 'course_sections' : 'course_modules';
        $json = $DB->get_field($table, 'availability', ['id' => (int) $id, 'course' => $this->course->id], MUST_EXIST);
        return $json === '' ? null : $json;
    }

    #[\Override]
    public function write(string $key, ?string $json): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        [$kind, $id] = explode(':', $key);
        $id = (int) $id;
        if ($kind === 'section') {
            $section = $DB->get_record('course_sections', ['id' => $id, 'course' => $this->course->id], '*', MUST_EXIST);
            course_update_section($this->course, $section, ['availability' => $json]);
            return;
        }
        $DB->get_record('course_modules', ['id' => $id, 'course' => $this->course->id], 'id', MUST_EXIST);
        $DB->set_field('course_modules', 'availability', $json, ['id' => $id]);
        \course_modinfo::purge_course_module_cache($this->course->id, $id);
        rebuild_course_cache($this->course->id, false, true);
        $cm = get_fast_modinfo($this->course->id)->get_cm($id);
        \core\event\course_module_updated::create_from_cm($cm)->trigger();
    }

    #[\Override]
    public function cm_exists(int $cmid): bool {
        return isset(get_fast_modinfo($this->course->id)->cms[$cmid]);
    }

    #[\Override]
    public function cm_for_gradeitem(int $gradeitemid): ?int {
        return $this->gradeitem_map()[$gradeitemid] ?? null;
    }

    #[\Override]
    public function gradeitem_for_cm(int $cmid): ?int {
        $found = array_search($cmid, $this->gradeitem_map(), true);
        return $found === false ? null : (int) $found;
    }

    #[\Override]
    public function tracked_by_section(): array {
        $modinfo = get_fast_modinfo($this->course->id);
        $tracked = [];
        foreach ($modinfo->get_section_info_all() as $section) {
            $tracked[$section->id] = [];
            foreach ($modinfo->sections[$section->section] ?? [] as $cmid) {
                $cm = $modinfo->get_cm($cmid);
                if ($cm->completion != self::TRACKING_NONE && !$cm->deletioninprogress) {
                    $tracked[$section->id][] = (int) $cm->id;
                }
            }
        }
        return $tracked;
    }

    /**
     * Main grade items of the course's activities.
     *
     * @return array<int, int> Grade item id => course module id
     */
    private function gradeitem_map(): array {
        global $DB;
        if ($this->gradeitems === null) {
            $sql = "SELECT gi.id, cm.id AS cmid
                      FROM {grade_items} gi
                      JOIN {modules} m ON m.name = gi.itemmodule
                      JOIN {course_modules} cm ON cm.module = m.id AND cm.instance = gi.iteminstance AND cm.course = gi.courseid
                     WHERE gi.courseid = :courseid AND gi.itemtype = 'mod' AND gi.itemnumber = 0";
            $this->gradeitems = array_map('intval', $DB->get_records_sql_menu($sql, ['courseid' => $this->course->id]));
        }
        return $this->gradeitems;
    }
}
