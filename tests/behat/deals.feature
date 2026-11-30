@local @local_leadademy
Feature: Staff track deals and tasks
  In order to follow sales through to enrolment
  As a manager
  I need to add deals and tasks, win deals and finish tasks

  Background:
    Given the following Leadademy contacts exist:
      | email           | firstname | lastname |
      | ana@example.com | Ana       | Lee      |
    And I log in as "admin"
    And I visit "/local/leadademy/index.php"
    And I follow "Ana Lee"

  Scenario: A manager adds a deal for a contact and wins it
    When I press "Add deal"
    And I set the field "Name" to "Team licence"
    And I press "Save changes"
    Then I should see "Team licence"
    And I should see "Deal \"Team licence\" added in New lead"
    And I follow "Team licence"
    And I press "Mark won"
    And I should not see "Mark won"
    And I should see "Won"
    And I visit "/local/leadademy/deals.php?status=won"
    And I should see "Team licence"

  Scenario: A manager adds a task and marks it done
    When I press "Add task"
    And I set the field "Task" to "Send the offer"
    And I press "Save changes"
    Then I should see "Send the offer"
    And I visit "/local/leadademy/tasks.php"
    And I should see "Send the offer"
    And I click on "Mark done" "link"
    And I should not see "Send the offer"
    And I visit "/local/leadademy/index.php"
    And I follow "Ana Lee"
    And I should see "To-do done: Send the offer"
