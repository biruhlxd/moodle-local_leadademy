@local @local_leadademy
Feature: Staff build automations
  In order to follow up with contacts without doing it by hand
  As a manager
  I need to add an automation with steps, turn it on and try it on a contact

  Background:
    Given I log in as "admin"

  Scenario: A manager adds an automation with a step and activates it
    Given I visit "/local/leadademy/automations.php"
    And I should see "No automations yet."
    When I press "Add automation"
    And I set the following fields to these values:
      | Name    | Welcome   |
      | Trigger | Tag added |
    And I press "Save changes"
    Then I should see "Tag added: Any"
    And I should see "No steps yet."
    And I start adding a "addtag" step to the Leadademy automation "Welcome"
    And I set the field "Or a new tag" to "welcomed"
    And I press "Save changes"
    And I should see "Add a tag: tag \"welcomed\""
    And I press "Activate"
    And I should see "Active"
    And I should see "Pause"

  Scenario: The dry run shows what would happen to a contact
    Given the following Leadademy contacts exist:
      | email           | firstname |
      | ann@example.com | Ann       |
    And the following Leadademy automations exist:
      | name    | trigger | tag      | active |
      | Welcome | manual  | welcomed | 1      |
    And I am on the Leadademy automation "Welcome"
    When I set the field "Contact email" to "ann@example.com"
    And I press "Show what would happen"
    Then I should see "What would happen now"
    And I should see "Would do this"

  Scenario: Only three automations can be active at once
    Given the following Leadademy automations exist:
      | name   | trigger | tag | active |
      | One    | manual  | a   | 1      |
      | Two    | manual  | b   | 1      |
      | Three  | manual  | c   | 1      |
      | Four   | manual  | d   | 0      |
    And I am on the Leadademy automation "Four"
    When I press "Activate"
    Then I should see "Only 3 automations can be active at once."
