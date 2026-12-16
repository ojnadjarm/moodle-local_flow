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
 * Tests for the privacy provider.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_flow\model\flow;
use local_flow\store\flow_repository;
use local_flow\store\revision_repository;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Metadata, contexts, export and delete keep flows and revisions but drop the user link.
 */
#[CoversClass(provider::class)]
final class provider_test extends \core_privacy\tests\provider_testcase {
    /** @var \stdClass A teacher. */
    private \stdClass $user;
    /** @var \context_course The course context. */
    private \context_course $context;
    /** @var int Flow id. */
    private int $flowid;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->user = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $this->context = \context_course::instance($course->id);
        $flow = (new flow_repository())->save(new flow(
            flow::SCOPE_COURSE,
            [],
            [],
            0,
            $this->context->id,
            $course->id,
            'Flow'
        ), $this->user->id);
        $this->flowid = $flow->id;
        (new revision_repository())->add($flow->id, $this->user->id, 'Locked section 2', []);
    }

    /**
     * Metadata lists both tables.
     */
    public function test_metadata(): void {
        $items = provider::get_metadata(new \core_privacy\local\metadata\collection('local_flow'))->get_collection();
        $this->assertCount(2, $items);
    }

    /**
     * The course context holds the user's data, and export writes it.
     */
    public function test_contexts_and_export(): void {
        $contexts = provider::get_contexts_for_userid($this->user->id)->get_contextids();
        $this->assertEquals([$this->context->id], array_values($contexts));
        $userlist = new userlist($this->context, 'local_flow');
        provider::get_users_in_context($userlist);
        $this->assertEquals([$this->user->id], $userlist->get_userids());
        provider::export_user_data(new approved_contextlist($this->user, 'local_flow', [$this->context->id]));
        $data = writer::with_context($this->context)->get_data([get_string('pluginname', 'local_flow')]);
        $this->assertSame('Locked section 2', $data->flows[0]->revisions[0]->summary);
    }

    /**
     * Deleting for a user keeps the flow and revision with user id 0.
     */
    public function test_delete_for_user(): void {
        global $DB;
        provider::delete_data_for_user(new approved_contextlist($this->user, 'local_flow', [$this->context->id]));
        $this->assertSame(0, (int) $DB->get_field('local_flow', 'usermodified', ['id' => $this->flowid]));
        $this->assertSame(0, (int) $DB->get_field('local_flow_revision', 'userid', ['flowid' => $this->flowid]));
        $this->assertEquals(1, $DB->count_records('local_flow_revision'));
    }

    /**
     * Deleting for a user list and for the whole context anonymise too.
     */
    public function test_delete_for_users_and_context(): void {
        global $DB;
        $other = $this->getDataGenerator()->create_user();
        (new revision_repository())->add($this->flowid, $other->id, 'Other', []);
        provider::delete_data_for_users(new approved_userlist($this->context, 'local_flow', [$this->user->id]));
        $this->assertEquals(1, $DB->count_records('local_flow_revision', ['userid' => $other->id]));
        provider::delete_data_for_all_users_in_context($this->context);
        $this->assertEquals(0, $DB->count_records_select('local_flow_revision', 'userid <> 0'));
    }
}
