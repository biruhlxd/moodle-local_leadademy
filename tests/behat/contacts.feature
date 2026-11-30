@local @local_leadademy
Feature: Staff manage contacts
  In order to keep one record of everyone the site deals with
  As a manager
  I need to add contacts, write on their timeline and delete them

  Background:
    Given I log in as "admin"
    And I visit "/local/leadademy/index.php"

  Scenario: A manager adds a contact and logs a call
    When I press "Add contact"
    And I set the following fields to these values:
      | Email address | ada@example.com |
      | First name    | Ada             |
      | Last name     | Lovelace        |
    And I press "Save changes"
    Then I should see "Ada Lovelace"
    And I should see "Contact added"
    And I set the field "Add note" to "Asked about the spring course"
    And I set the field "Kind" to "Call"
    And I press "Add note"
    And I should see "Call: Asked about the spring course"

  Scenario: A manager deletes a contact
    Given the following Leadademy contacts exist:
      | email           | firstname | lastname |
      | old@example.com | Olga      | Old      |
    And I visit "/local/leadademy/index.php"
    When I follow "Olga Old"
    And I press "Delete"
    And I press "Continue"
    Then I should see "Contact deleted."
    And I should not see "Olga Old"

  Scenario: The dashboard shows the figures of the last 30 days
    Given the following Leadademy contacts exist:
      | email           | firstname |
      | new@example.com | Nia       |
    When I visit "/local/leadademy/dashboard.php"
    Then I should see "The last 30 days."
    And I should see "1 new"
