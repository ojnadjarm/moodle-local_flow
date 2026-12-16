@local @local_flow @javascript
Feature: A click on empty space in the editor goes back to Path settings or Course settings
  In order to leave a selected card the way every map editor works
  As a manager or an editing teacher
  I need a plain click on empty space to deselect and show the settings of the path or the course

  Scenario: On the path map a click on empty space shows Path settings; a drag or a click in the inspector does not, and the edit stays
    Given the following "users" exist:
      | username | firstname | lastname |
      | manager1 | Mara      | One      |
    And the following "courses" exist:
      | fullname | shortname | enablecompletion |
      | Course 1 | C1        | 1                |
      | Course 2 | C2        | 1                |
    And the following "role assigns" exist:
      | user     | role    | contextlevel | reference |
      | manager1 | manager | System       |           |
    And the following "local_flow > paths" exist:
      | name       | courses |
      | Onboarding | C1, C2  |
    And I am on the "Onboarding" "local_flow > Path" page logged in as "manager1"
    When I click on "Course 2" "button" in the "nav.lf-pane--list" "css_element"
    And I click on "Remove Course 1" "button" in the ".lf-after" "css_element"
    And I drag on empty space in the map
    Then "Take out of the path" "button" should exist in the ".lf-pane--inspector" "css_element"
    When I click on ".lf-inspector__title" "css_element"
    Then "Take out of the path" "button" should exist in the ".lf-pane--inspector" "css_element"
    When I click on empty space in the map
    Then "Name" "field" should exist in the ".lf-pane--inspector" "css_element"
    And I should see "1 unsaved edit"
    When I click on "Course 2" "button" in the "nav.lf-pane--list" "css_element"
    Then "//select[@aria-label='Add a step it waits for']/option[.='Course 1']" "xpath_element" should exist
    When I click on empty space in the list
    Then "Name" "field" should exist in the ".lf-pane--inspector" "css_element"

  Scenario: In a course flow a click on empty space or Esc shows Course settings
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Tess      | One      |
    And the following "courses" exist:
      | fullname | shortname | enablecompletion | numsections |
      | Course 1 | C1        | 1                | 2           |
    And the sections of "C1" are called "Basics, Next steps"
    And the following "activities" exist:
      | activity | course | section | name      | idnumber | completion |
      | page     | C1     | 1       | Read me   | p1       | 1          |
      | page     | C1     | 2       | Next page | p2       | 1          |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    And I am on the "C1" "local_flow > Flow" page logged in as "teacher1"
    When I click on "Next steps" "button" in the "nav.lf-pane--list" "css_element"
    And I click on empty space in the map
    Then I should see "Course settings" in the ".lf-pane--inspector" "css_element"
    And "Course completion" "link" should exist in the ".lf-pane--inspector" "css_element"
    And ".lf-canvas .lf-card--selected" "css_element" should not exist
    When I click on "Read me" "button" in the "nav.lf-pane--list" "css_element"
    And I press the escape key
    Then I should see "Course settings" in the ".lf-pane--inspector" "css_element"
    When I click on "Read me" "button" in the "nav.lf-pane--list" "css_element"
    And I click on "Course settings" "button" in the ".lf-pane--inspector" "css_element"
    Then I should see "Course completion" in the ".lf-pane--inspector" "css_element"
