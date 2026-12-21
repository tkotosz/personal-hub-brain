Feature: Recent actions
  In order to see what changed lately, and undo what was wrong
  As the owner or Claude
  I want to list the actions of the change log

  Rules:
    - Actions are listed newest first, a page at a time: 20 unless asked, at most 100. The next page goes on after the last action of the one before.
    - Asking for fewer than one action is refused.

  Scenario: The latest actions are listed
    Given the owner has a topic called "The bike"
    And the owner has a place called "The garage"
    And "The bike" has been linked related to "The garage"
    When the owner lists the first 2 actions
    Then the actions listed are, newest first:
      | action                               |
      | link "The bike" related "The garage" |
      | create place "The garage"            |
    And there are more actions after them
    And 3 actions are recorded in all

  Scenario: The next page goes on after the last action of the one before
    Given the owner has a topic called "The bike"
    And the owner has a place called "The garage"
    And "The bike" has been linked related to "The garage"
    When the owner lists the first 2 actions after the action: create place "The garage"
    Then the actions listed are, newest first:
      | action                     |
      | create topic "The bike"    |
    And there are no more actions after them

  Scenario: The last page says there are no more
    Given the owner has a topic called "The bike"
    And the owner has a place called "The garage"
    When the owner lists the first 2 actions
    Then the actions listed are, newest first:
      | action                     |
      | create place "The garage"  |
      | create topic "The bike"    |
    And there are no more actions after them

  Scenario: Twenty actions are listed unless more are asked for
    Given 25 actions have been recorded
    When the owner lists the actions
    Then 20 actions are listed
    And there are more actions after them

  Scenario: At most a hundred actions are listed
    Given 105 actions have been recorded
    When the owner lists the first 500 actions
    Then 100 actions are listed
    And there are more actions after them

  Scenario: At least one action is asked for
    When the owner lists the first 0 actions
    Then it is refused because first must be at least 1

  Scenario: A page can only go on after an action
    When the owner lists the actions after "not an action"
    Then it is refused because after is not the id of an action
