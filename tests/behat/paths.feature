@local @local_flow
Feature: Managers keep the paths of courses
  In order to put courses in order for a group of people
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

  Scenario: A manager finds Paths, creates one and deletes it
    Given I log in as "manager1"
    When I navigate to "Courses > Paths" in site administration
    Then I should see "No paths yet"
    And I press "New path"
    And "[data-region='local-flow-editor']" "css_element" should exist
    And I am on the "local_flow > Paths" page
    And I should see "Untitled path"
    And I click on "Delete" "link" in the "Untitled path" "table_row"
    And I press "Continue"
    And I should not see "Untitled path"

  Scenario: An editing teacher without the capability gets no Paths
    When I log in as "teacher1"
    Then I should not see "Site administration"
    And I should be denied the "Paths" page
