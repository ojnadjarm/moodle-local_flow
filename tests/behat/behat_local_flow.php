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
 * Behat navigation for local_flow.
 *
 * @package    local_flow
 * @category   test
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Behat page resolvers for Path flow.
 */
class behat_local_flow extends behat_base {
    /**
     * Resolves "<course shortname>" "local_flow > Flow" and "<path name>" "local_flow > Path".
     *
     * @param string $type Page type
     * @param string $identifier Course shortname or path name
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        global $DB;
        switch (strtolower($type)) {
            case 'flow':
                return new moodle_url('/local/flow/flow.php', ['id' => $this->get_course_id($identifier)]);
            case 'path':
                $id = $DB->get_field('local_flow', 'id', ['scope' => 'path', 'name' => $identifier], MUST_EXIST);
                return new moodle_url('/local/flow/path.php', ['id' => $id]);
            default:
                throw new Exception('Unrecognised local_flow page type "' . $type . '."');
        }
    }

    /**
     * Resolves "local_flow > Paths" and "local_flow > My paths".
     *
     * @param string $page Page name
     * @return moodle_url
     */
    protected function resolve_page_url(string $page): moodle_url {
        switch (strtolower($page)) {
            case 'paths':
                return new moodle_url('/local/flow/paths.php');
            case 'my paths':
                return new moodle_url('/local/flow/mypaths.php');
            default:
                throw new Exception('Unrecognised local_flow page "' . $page . '."');
        }
    }

    /**
     * Opens a Path flow page and checks Moodle refuses it for lack of permission.
     *
     * @Then /^I should be denied the "(?P<identifier>[^"]*)" "local_flow > (?P<type>[^"]*)" page$/
     * @param string $identifier Course shortname or path name
     * @param string $type Page type
     */
    public function i_should_be_denied_the_page(string $identifier, string $type): void {
        $this->assert_denied($this->resolve_page_instance_url($type, $identifier));
    }

    /**
     * Opens a named Path flow page and checks Moodle refuses it for lack of permission.
     *
     * @Then /^I should be denied the "(?P<page>[^"]*)" page$/
     * @param string $page Page name
     */
    public function i_should_be_denied_the_named_page(string $page): void {
        $this->assert_denied($this->resolve_page_url($page));
    }

    /**
     * Marks a course finished for a user, as core does when the course's last activity is done.
     *
     * @Given /^"(?P<username>[^"]*)" has finished the course "(?P<shortname>[^"]*)"$/
     * @param string $username User name
     * @param string $shortname Course short name
     */
    public function has_finished_the_course(string $username, string $shortname): void {
        global $CFG;
        require_once($CFG->dirroot . '/completion/completion_completion.php');
        $userid = $this->get_user_id_by_identifier($username);
        (new completion_completion(['userid' => $userid, 'course' => $this->get_course_id($shortname)]))->mark_complete();
    }

    /**
     * Names a course's sections in order, from section 1.
     *
     * @Given /^the sections of "(?P<shortname>[^"]*)" are called "(?P<names>[^"]*)"$/
     * @param string $shortname Course short name
     * @param string $names Comma separated names
     */
    public function the_sections_are_called(string $shortname, string $names): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $courseid = $this->get_course_id($shortname);
        foreach (array_map('trim', explode(',', $names)) as $i => $name) {
            $section = get_fast_modinfo($courseid)->get_section_info($i + 1, MUST_EXIST);
            course_update_section($courseid, $section, ['name' => $name]);
        }
    }

    /**
     * Clicks, or drags 60 px from, a spot of the map or the step list where no card, link or control is.
     *
     * @When /^I (?P<action>click|drag) on empty space in the (?P<where>map|list)$/
     * @param string $action click or drag
     * @param string $where map or list
     */
    public function i_act_on_empty_space(string $action, string $where): void {
        $selector = $where === 'map' ? '.lf-canvas .svelte-flow__pane' : 'nav.lf-pane--list';
        $taken = 'button, a, input, select, label, .svelte-flow__node, .svelte-flow__edge, .svelte-flow__panel';
        $spot = $this->evaluate_script(<<<JS
            (() => {
                const pane = document.querySelector('{$selector}');
                const box = pane.getBoundingClientRect();
                for (let y = Math.ceil(box.bottom) - 12; y > box.top + 12; y -= 12) {
                    for (let x = Math.ceil(box.left) + 12; x < box.right - 12; x += 12) {
                        const on = document.elementFromPoint(x, y);
                        if (on === pane || (on && pane.contains(on) && !on.closest('{$taken}'))) {
                            return [x, y];
                        }
                    }
                }
                return null;
            })()
        JS);
        if (!$spot) {
            throw new \Behat\Mink\Exception\ExpectationException("No empty space in the {$where}", $this->getSession());
        }
        $move = fn(int $x, int $y): array =>
            ['type' => 'pointerMove', 'duration' => 50, 'origin' => 'viewport', 'x' => $x, 'y' => $y];
        [$x, $y] = array_map('intval', $spot);
        $steps = [$move($x, $y), ['type' => 'pointerDown', 'button' => 0]];
        if ($action === 'drag') {
            $steps[] = $move($x + 30, $y - 20);
            $steps[] = $move($x + 60, $y - 40);
        }
        $steps[] = ['type' => 'pointerUp', 'button' => 0];
        $this->getSession()->getDriver()->getWebDriver()->execute(\Facebook\WebDriver\Remote\DriverCommand::ACTIONS, [
            'actions' => [['type' => 'pointer', 'id' => 'mouse', 'parameters' => ['pointerType' => 'mouse'], 'actions' => $steps]],
        ]);
    }

    /**
     * Visits a URL, expects the permission error, then leaves the error page.
     *
     * @param moodle_url $url Page
     */
    private function assert_denied(moodle_url $url): void {
        $this->getSession()->visit($this->locate_path($url->out_as_local_url(false)));
        $text = $this->getSession()->getPage()->getText();
        if (
            strpos($text, get_string('nopermissions', 'error', '')) === false &&
                strpos($text, 'do not currently have permissions') === false
        ) {
            throw new \Behat\Mink\Exception\ExpectationException('The page was not denied', $this->getSession());
        }
        // Leave the error page so the exception check after the step sees a normal page.
        $this->getSession()->visit($this->locate_path('/my/courses.php'));
    }
}
