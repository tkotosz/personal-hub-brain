Feature: Remove guidance
  In order to have Claude stop following something
  As the owner
  I want to take a core memory or a skill out of force

  Rules:
    - Only the owner removes: what is in force, or what waits.
    - The memory stays; it can be saved as guidance again, and waits for approval again.
    - It is not an action of the change log: no undo brings it back in force.

  Scenario: The owner takes a skill out of force
    Given the skill "tea" for "making tea" that says "Warm the pot first." is in force
    When the owner removes the guidance "tea"
    Then nothing guides Claude
    And "tea" is called "tea"
    And nothing is recorded

  Scenario: Saved again, it waits again
    Given the skill "tea" for "making tea" that says "Warm the pot first." is in force
    And the owner has removed the guidance "tea"
    When Claude changes the text of the skill "tea" to "Warm the pot first."
    Then the skill "tea" waits for the owner, with nothing in force

  Scenario: Claude can't
    Given the skill "tea" for "making tea" that says "Warm the pot first." is in force
    When Claude removes the guidance "tea"
    Then it is refused: only the owner decides
    And the skill "tea" stays with "Warm the pot first." in force

  Scenario: A memory that does not guide
    Given the owner has a "topic" called "The bike"
    When the owner removes the guidance "The bike"
    Then it is refused: there is no such guidance
