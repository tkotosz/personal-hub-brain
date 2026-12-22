Feature: List guidance
  In order to know what Claude follows, and what waits for me
  As the owner or Claude
  I want to list the core memories and skills

  Rules:
    - All of them are listed, in force or waiting, the first asked for first.
    - One role, or one name (any case, as it is now or as it was approved), when asked for.
    - Those whose memory is deleted are left out, and are back when it is restored.

  Background:
    Given the time is "2026-12-20T10:00:00Z"
    And the skill "tea" for "making tea" that says "Warm the pot first." is in force
    And the time is "2026-12-20T11:00:00Z"
    And the owner has saved the core memory "The owner drinks tea"

  Scenario: All of them
    When the owner lists the guidance
    Then the listed guidance is: tea, The owner drinks tea

  Scenario: One role
    When the owner lists the core memories
    Then the listed guidance is: The owner drinks tea

  Scenario: A skill by the name it is in force under
    Given the owner has renamed "tea" to "chai"
    When Claude reads the skill "TEA"
    Then the listed guidance is: chai

  Scenario: A deleted memory guides nobody
    Given "tea" has been deleted
    When the owner lists the guidance
    Then the listed guidance is: The owner drinks tea
