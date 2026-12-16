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
 * Tests for the words of a path's review.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\service;

use local_flow\path\cohort_enrolment_adapter;
use local_flow\store\flow_repository;
use local_flow\template\registry;
use local_flow\write\enrol_instance;
use local_flow\write\lock_instance;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * "See what changes" names the cohort a path will create, and never a cohort that does not exist yet.
 */
#[CoversClass(cohort_enrolment_adapter::class)]
#[CoversClass(lock_instance::class)]
#[CoversClass(path_service::class)]
final class review_words_test extends \advanced_testcase {
    /**
     * Before a cohort: the lock's "now" names no cohort; with people picked, the enrolment names the cohort to be made.
     */
    public function test_review_before_a_cohort_exists(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $courses = [$gen->create_course(), $gen->create_course()];
        $person = $gen->create_user();
        $path = registry::path('linear', 'Starters', \context_system::instance()->id, array_column($courses, 'id'));
        $path = (new flow_repository())->save($path->with(['accesspolicy' => 'hidden']), 2);
        $service = new path_service();

        $nobody = $service->preview($service->wanted($path->id, $path->to_array()));
        $words = array_merge(array_map(fn($w) => $w->nowwords, $nobody), array_map(fn($w) => $w->afterwords, $nobody));
        $this->assertNotEmpty($words);
        foreach ($words as $text) {
            $this->assertStringNotContainsString('cohort', $text);
        }

        $picked = $service->preview($service->wanted($path->id, ['people' => [$person->id]] + $path->to_array()));
        $enrol = array_values(array_filter($picked, fn($w) => $w->kind === enrol_instance::KIND));
        $this->assertCount(1, $enrol);
        $this->assertSame('Everyone in “Starters” (a new cohort)', $enrol[0]->afterwords);
        foreach ($picked as $write) {
            $this->assertStringNotContainsString('the people you picked', $write->afterwords);
        }
    }
}
