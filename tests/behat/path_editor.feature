@local @local_flow @javascript
Feature: The path editor takes courses out with Del, shows course actions as buttons, and makes its own group of people
  In order to shape a path of courses quickly
  As a manager
  I need keyboard shortcuts, clear buttons, an obvious way back to Path settings and a Who picker that works

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | manager1 | Mara      | One      |
      | learner1 | Lena      | Learner  |
    And the following "courses" exist:
      | fullname | shortname | enablecompletion |
      | Course 1 | C1        | 1                |
      | Course 2 | C2        | 1                |
    And the following "activities" exist:
      | activity | course | name    | completion |
      | page     | C1     | Intro 1 | 1          |
      | page     | C2     | Intro 2 | 1          |
    And the following "role assigns" exist:
      | user     | role    | contextlevel | reference |
      | manager1 | manager | System       |           |
    And the following "local_flow > paths" exist:
      | name       | courses |
      | Onboarding | C1, C2  |

  Scenario: Del takes the selected course out, Undo puts it back, Esc and the back button return to Path settings
    Given I am on the "Onboarding" "local_flow > Path" page logged in as "manager1"
    When I click on "Course 2" "button" in the "nav.lf-pane--list" "css_element"
    Then "Edit this course's flow" "link" should exist in the ".lf-inspector__actions" "css_element"
    And "Take out of the path" "button" should exist in the ".lf-inspector__actions" "css_element"
    And "a.lf-btn" "css_element" should exist in the ".lf-inspector__actions" "css_element"
    When I press the delete key
    Then I should see "“Course 2” is out of the path."
    And "Course 2" "button" should not exist in the "nav.lf-pane--list" "css_element"
    And I should see "1 unsaved edit"
    When I click on "Undo" "button" in the ".lf-notice" "css_element"
    Then "Course 2" "button" should exist in the "nav.lf-pane--list" "css_element"
    And I should see "Take out of the path" in the ".lf-pane--inspector" "css_element"
    When I press the escape key
    Then "Name" "field" should exist in the ".lf-pane--inspector" "css_element"
    When I click on "Course 1" "button" in the "nav.lf-pane--list" "css_element"
    And I click on "Path settings" "button" in the ".lf-pane--inspector" "css_element"
    Then "Name" "field" should exist in the ".lf-pane--inspector" "css_element"

  Scenario: Typing in a field never takes the course out
    Given I am on the "Onboarding" "local_flow > Path" page logged in as "manager1"
    And I click on "Course 1" "button" in the "nav.lf-pane--list" "css_element"
    When I click on "Starts" "field"
    And I press the delete key
    Then "Course 1" "button" should exist in the "nav.lf-pane--list" "css_element"
    And I should not see "is out of the path"

  Scenario: Who lists the site's groups of people on a site-level path
    Given the following "cohorts" exist:
      | name     | idnumber | contextlevel | reference |
      | Starters | ST       | System       |           |
      | Managers | MG       | System       |           |
    And I am on the "Onboarding" "local_flow > Path" page logged in as "manager1"
    When I click on "A group that already exists" "radio"
    Then "//select[@aria-label='A group that already exists']/option[.='Starters']" "xpath_element" should exist
    And "//select[@aria-label='A group that already exists']/option[.='Managers']" "xpath_element" should exist

  Scenario: With no groups yet the picker says so, and picked people become the path's own group on Save
    Given I am on the "Onboarding" "local_flow > Path" page logged in as "manager1"
    When I click on "A group that already exists" "radio"
    Then I should see "No groups of people yet."
    When I click on "People I pick" "radio"
    And I set the field "Add people" to "Lena"
    And I click on "Lena Learner" "button" in the ".lf-people" "css_element"
    Then I should see "1 person picked"
    When I click on "Save" "button" in the ".lf-top" "css_element"
    And I click on "Save" "button" in the ".modal-dialog" "css_element"
    Then I should see "Saved" in the ".lf-top" "css_element"
    And I reload the page
    And I should see "Lena Learner" in the ".lf-people__list" "css_element"
    And I navigate to "Users > Accounts > Cohorts" in site administration
    And I should see "Onboarding"
    And I should see "local_flow_path_"
