@local @local_flow
Feature: Editing teachers open the course's Path flow
  In order to set how learners move through a course
  As an editing teacher
  I need a Path flow tab that only editors see

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Tess      | One      |
      | student1 | Sam       | One      |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |

  Scenario: An editing teacher sees the tab and opens the editor
    Given I am on the "C1" "Course" page logged in as "teacher1"
    When I click on "Path flow" "link" in the ".secondary-navigation" "css_element"
    Then "[data-region='local-flow-editor']" "css_element" should exist

  @javascript
  Scenario: The course's flow opens ready to edit, with nothing to pick first
    Given I am on the "C1" "Course" page logged in as "teacher1"
    When I click on "Path flow" "link" in the ".secondary-navigation" "css_element"
    Then I should see "No order set: students open activities in any order Moodle allows."
    And I should not see "Guided" in the "[data-region='local-flow-editor']" "css_element"
    And I click on "nav.lf-pane--list .lf-row" "css_element"
    And "//select[@aria-label='Add a step it waits for' and not(@disabled)]" "xpath_element" should exist

  Scenario: A student sees no tab
    When I am on the "C1" "Course" page logged in as "student1"
    Then I should not see "Path flow" in the ".secondary-navigation" "css_element"

  Scenario: A user without the capability is denied
    When I log in as "student1"
    Then I should be denied the "C1" "local_flow > Flow" page
