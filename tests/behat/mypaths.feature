@local @local_flow
Feature: Learners follow their paths
  In order to know which course comes next
  As a learner
  I need a My paths page with my courses in order and the one up next

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | learner1 | Lena      | One      |
      | outsider | Otto      | Side     |
    And the following "courses" exist:
      | fullname           | shortname | enablecompletion |
      | Company basics     | ONB1      | 1                |
      | Tools and accounts | ONB2      | 1                |
      | Security           | ONB3      | 1                |
      | Your team          | ONB4      | 1                |
      | First project      | ONB5      | 1                |
      | Elsewhere          | OTHER     | 1                |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | learner1 | ONB1   | student |
      | learner1 | ONB2   | student |
      | learner1 | ONB3   | student |
      | learner1 | ONB4   | student |
      | learner1 | ONB5   | student |
      | outsider | OTHER  | student |
    And the following "local_flow > paths" exist:
      | name       | courses                  |
      | Onboarding | ONB1,ONB2,ONB3,ONB4,ONB5 |

  Scenario: The next course moves on as the learner finishes one
    Given I log in as "learner1"
    When I follow "My paths"
    Then I should see "Onboarding"
    And I should see "0 of 5 courses done"
    And "Company basics" "text" should exist in the "li[data-state='upnext']" "css_element"
    And "li[data-state='waiting']" "css_element" should exist
    And I should see "Later" in the "Tools and accounts" "list_item"
    And I should see "After “Company basics” is finished" in the "Tools and accounts" "list_item"
    And "Continue" "link" should exist in the "Company basics" "list_item"
    And "Continue" "link" should not exist in the "Tools and accounts" "list_item"
    And "learner1" has finished the course "ONB1"
    And I reload the page
    And I should see "1 of 5 courses done"
    And I should see "Done" in the "Company basics" "list_item"
    And "Tools and accounts" "text" should exist in the "li[data-state='upnext']" "css_element"
    And "Continue" "link" should exist in the "Tools and accounts" "list_item"

  Scenario: A user in no path gets no entry
    When I log in as "outsider"
    Then I should not see "My paths"
    And I am on the "local_flow > My paths" page
    And I should see "You are not on any path yet."
