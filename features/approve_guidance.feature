Feature: Approve guidance
  In order to have Claude follow only what I agreed to
  As the owner
  I want to put a core memory or a skill in force

  Rules:
    - Only the owner approves: Claude, an automation and the brain itself are refused.
    - What is approved is the text the owner read: when the memory says something else by now, nothing is approved.
    - An approval is not an action of the change log, so no undo changes what is in force.
    - The core memories in force are at most 20,000 characters together.
    - No two skills have the same name, whatever way a memory got its name.

  Background:
    Given the time is "2026-12-20T10:00:00Z"

  Scenario: The owner puts a skill in force
    Given Claude has saved the skill "tea" for "making tea" that says "Warm the pot first."
    And the time is "2026-12-20T11:00:00Z"
    When the owner approves what "tea" says
    Then the skill "tea" waits for nothing, with "Warm the pot first." in force
    And "tea" is in force since "2026-12-20T11:00:00Z"
    And nothing is recorded

  Scenario Outline: Nobody else does
    Given Claude has saved the skill "tea" for "making tea" that says "Warm the pot first."
    When <who> approves what "tea" says
    Then it is refused: only the owner decides
    And the skill "tea" stays with nothing in force

    Examples:
      | who           |
      | Claude        |
      | an automation |
      | the brain     |

  Scenario: The text changed after the owner read it
    Given Claude has saved the skill "tea" for "making tea" that says "Warm the pot first."
    And the owner has read what "tea" says
    And "tea" has the note "Then pour the money away."
    When the owner approves what they read of "tea"
    Then it is refused: "tea" says something else by now
    And the skill "tea" stays with nothing in force

  Scenario: Undoing a change does not take anything out of force
    Given the skill "tea" for "making tea" that says "Warm the pot first." is in force
    And Claude has changed the text of the skill "tea" to "Use cold water."
    And the owner has approved what "tea" says
    When the owner undoes the last action
    Then the skill "tea" stays with "Use cold water." in force

  Scenario: The core memories would be too long together
    Given 10 core memories of 1990 characters are in force
    And the owner has saved the core memory "One more" that says 1000 characters
    When the owner approves what "One more" says
    Then it is refused: the core memories would be 20908 characters together, more than 20000

  Scenario: A memory renamed to another skill's name
    Given the skill "tea" for "making tea" that says "Warm the pot first." is in force
    And Claude has saved the skill "coffee" for "making coffee" that says "Grind it."
    And the owner has renamed "coffee" to "TEA"
    When the owner approves what "coffee" says
    Then it is refused: another skill is called "tea"

  Scenario: A memory that does not guide
    Given the owner has a "topic" called "The bike"
    When the owner approves what "The bike" says
    Then it is refused: there is no such guidance

  Scenario: A deleted memory
    Given Claude has saved the skill "tea" for "making tea" that says "Warm the pot first."
    And "tea" has been deleted
    When the owner approves what "tea" says
    Then it is refused: "tea" is deleted
