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
 * Upgrade steps.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Runs the upgrade steps.
 *
 * @param int $oldversion Version before the upgrade
 * @return bool
 */
function xmldb_local_flow_upgrade($oldversion) {
    global $DB;
    if ($oldversion < 2026121620) {
        // Paths read Moodle's completion instead of writing it.
        foreach ((new \local_flow\upgrade\finished_migration())->run() as $line) {
            mtrace('local_flow: ' . $line);
        }
        upgrade_plugin_savepoint(true, 2026121620, 'local', 'flow');
    }
    if ($oldversion < 2026123100) {
        // Deleting a path that shared a course used to leave its lock there.
        \local_flow\path\leftovers::release(false);
        upgrade_plugin_savepoint(true, 2026123100, 'local', 'flow');
    }
    if ($oldversion < 2026123102) {
        $table = new xmldb_table('local_flow_waiting');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('userenrolmentid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userenrolmentid', XMLDB_KEY_FOREIGN_UNIQUE, ['userenrolmentid'], 'user_enrolments', ['id']);
        if (!$DB->get_manager()->table_exists($table)) {
            $DB->get_manager()->create_table($table);
        }
        // Never changed since the path made them; the task sorts the others, as an upgrade cannot read courses.
        $DB->execute("INSERT INTO {local_flow_waiting} (userenrolmentid)
                           SELECT ue.id
                             FROM {user_enrolments} ue
                             JOIN {enrol} e ON e.id = ue.enrolid
                        LEFT JOIN {local_flow_waiting} w ON w.userenrolmentid = ue.id
                            WHERE e.enrol = 'self' AND e.customchar1 = 'local_flow' AND ue.status = 1
                                  AND ue.timemodified <= ue.timecreated AND w.id IS NULL");
        \core\task\manager::queue_adhoc_task(new \local_flow\task\mark_waiting(), true);
        upgrade_plugin_savepoint(true, 2026123102, 'local', 'flow');
    }
    if ($oldversion < 2026123103) {
        \core\task\manager::queue_adhoc_task(new \local_flow\task\own_enrolments(), true);
        upgrade_plugin_savepoint(true, 2026123103, 'local', 'flow');
    }
    return true;
}
