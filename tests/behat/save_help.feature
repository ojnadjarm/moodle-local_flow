@local @local_flow @javascript
Feature: The flow editor saves from the top bar and keeps its shortcuts in Help
  In order to know where to start and how to keep my work
  As an editing teacher
  I need one Save button and a Help modal, with the selected step's settings in a modal

  Background:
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

  Scenario: Shortcuts live in Help, and picking one applies it and closes Help
    Given I am on the "C1" "local_flow > Flow" page logged in as "teacher1"
    Then I should not see "Shortcuts" in the ".lf-pane--inspector" "css_element"
    And ".lf-top .lf-save[disabled]" "css_element" should exist
    When I click on "Help" "button" in the ".lf-top" "css_element"
    Then I should see "Sections one after another" in the ".lf-sheet[role='dialog']" "css_element"
    And I should see "press C on a card" in the ".lf-sheet[role='dialog']" "css_element"
    When I click on "Sections one after another" "button" in the ".lf-sheet[role='dialog']" "css_element"
    Then ".lf-sheet[role='dialog']" "css_element" should not exist
    And I should see "1 unsaved edit"
    And ".lf-top .lf-save:not([disabled])" "css_element" should exist

  Scenario: Save writes an edit with one click and a confirm
    Given I am on the "C1" "local_flow > Flow" page logged in as "teacher1"
    And I click on "Next steps" "button" in the "nav.lf-pane--list" "css_element"
    And I set the field with xpath "//select[@aria-label='Add a step it waits for']" to "Basics"
    And I click on "Done" "button" in the ".lf-sheet--card" "css_element"
    When I click on "Save" "button" in the ".lf-top" "css_element"
    And I click on "Save" "button" in the ".modal-dialog" "css_element"
    Then I should see "Saved" in the ".lf-top" "css_element"
    And ".lf-top .lf-save[disabled]" "css_element" should exist
    And I reload the page
    And I should see "Order set: each step opens when the one before meets its completion criteria."
