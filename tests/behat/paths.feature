@local @local_flow
Feature: Managers keep the paths of courses
  In order to put courses in order for a cohort
  As a manager
  I need a Paths page that only path managers reach

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | manager1 | Mara      | One      |
      | teacher1 | Tess      | One      |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    And the following "role assigns" exist:
      | user     | role    | contextlevel | reference |
      | manager1 | manager | System       |           |

  Scenario: A manager finds Paths, leaves a new path unsaved, and deletes a saved one
    Given I log in as "manager1"
    When I navigate to "Courses > Path flow: paths of courses" in site administration
    Then I should see "No paths yet"
    And I press "New path"
    And "[data-region='local-flow-editor']" "css_element" should exist
    And I am on the "local_flow > Paths" page
    And I should see "No paths yet"
    And I should not see "Untitled path"
    And the following "local_flow > paths" exist:
      | name       | courses |
      | Onboarding | C1      |
    And I am on the "local_flow > Paths" page
    And I click on "Delete" "link" in the "Onboarding" "table_row"
    And I press "Continue"
    And I should see "No paths yet"

  @javascript
  Scenario: A manager edits a saved path from the list, and a course's own flow from the path
    Given the following "local_flow > paths" exist:
      | name       | courses |
      | Onboarding | C1      |
    And I log in as "manager1"
    And I am on the "local_flow > Paths" page
    When I click on "Edit" "link" in the "Onboarding" "table_row"
    Then "[data-region='local-flow-editor'] input[type='search']:not([disabled])" "css_element" should exist
    And I click on "Course 1" "button" in the "nav.lf-pane--list" "css_element"
    And I click on "Edit this course's flow" "link"
    And I should see "No order set: students open activities in any order Moodle allows."
    And I click on "nav.lf-pane--list .lf-row" "css_element"
    And "//select[@aria-label='Add a step it waits for' and not(@disabled)]" "xpath_element" should exist

  Scenario: An editing teacher without the capability gets no Paths
    When I log in as "teacher1"
    Then I should not see "Site administration"
    And I should be denied the "Paths" page
