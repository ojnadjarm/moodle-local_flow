@local @local_flow @javascript
Feature: A section linked to the next one opens it when every tracked activity is complete
  In order to lead learners through a course section by section
  As an editing teacher
  I need a section link that waits for all activities with completion tracking, shown greyed or hidden

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Tess      | One      |
      | student1 | Sam       | One      |
    And the following "courses" exist:
      | fullname | shortname | enablecompletion | numsections |
      | Course 1 | C1        | 1                | 2           |
    And the sections of "C1" are called "Basics, Next steps"
    And the following "activities" exist:
      | activity | course | section | name          | idnumber | completion |
      | page     | C1     | 1       | Read me       | p1       | 1          |
      | page     | C1     | 1       | Watch me      | p2       | 1          |
      | page     | C1     | 1       | Extra reading | p3       | 0          |
      | page     | C1     | 2       | Next page     | p4       | 1          |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |

  Scenario: Shown greyed, the next section opens once every tracked activity is complete
    Given I am on the "C1" "local_flow > Flow" page logged in as "teacher1"
    And I click on "Next steps" "button" in the "nav.lf-pane--list" "css_element"
    And I set the field with xpath "//select[@aria-label='Add a step it waits for']" to "Basics"
    And I click on "Done" "button" in the ".lf-sheet--card" "css_element"
    And I click on "Save" "button" in the ".lf-top" "css_element"
    And I click on "Save" "button" in the ".modal-dialog" "css_element"
    And I should see "Saved"
    When I am on the "C1" "Course" page logged in as "student1"
    Then I should see "Not available unless" in the "#section-2" "css_element"
    And I should not see "Next page"
    And I toggle the manual completion state of "Read me"
    And I reload the page
    And I should not see "Next page"
    And I toggle the manual completion state of "Watch me"
    And I reload the page
    And I should see "Next page"
    And I should not see "Not available unless" in the "#section-2" "css_element"

  Scenario: Hidden, the next section is not listed until it opens, and the choice stays editable
    Given I am on the "C1" "local_flow > Flow" page logged in as "teacher1"
    And I click on "Next steps" "button" in the "nav.lf-pane--list" "css_element"
    And I set the field with xpath "//select[@aria-label='Add a step it waits for']" to "Basics"
    And I set the field "Until then" to "Hide it from students"
    And I click on "Done" "button" in the ".lf-sheet--card" "css_element"
    And I click on "Save" "button" in the ".lf-top" "css_element"
    And I click on "Save" "button" in the ".modal-dialog" "css_element"
    And I should see "Saved"
    And I reload the page
    And I click on "Next steps" "button" in the "nav.lf-pane--list" "css_element"
    And the field "Until then" matches value "Hide it from students"
    When I am on the "C1" "Course" page logged in as "student1"
    Then I should not see "Next steps"
    And I toggle the manual completion state of "Read me"
    And I toggle the manual completion state of "Watch me"
    And I reload the page
    And I should see "Next steps"
    And I should see "Next page"
