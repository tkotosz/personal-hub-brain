Feature: Restore a memory
  In order to bring back what was deleted
  As the owner or Claude
  I want to restore a deleted memory

  Rules:
    - A restored memory has everything it had before it was deleted.
    - Only a deleted memory can be restored.
    - A memory merged into another is not restored alone: unmerging takes the merge back.

  Background:
    Given the owner has a topic called "The bike"
    And "The bike" has the note "Cube Attain, bought 2023"

  Scenario: A deleted memory is restored with everything it had
    Given "The bike" has been deleted
    When the owner restores "The bike"
    Then "The bike" is not deleted
    And the notes of "The bike" are, oldest first:
      | text                     | by    |
      | Cube Attain, bought 2023 | owner |
    And it is recorded as one action by the owner: restore topic "The bike"

  Scenario: A memory that isn't deleted can't be restored
    When the owner restores "The bike"
    Then it is refused: "The bike" is not deleted
    And nothing is recorded

  Scenario: A memory merged into another is unmerged, not restored
    Given the owner has a topic called "Bicycle"
    And "The bike" has been merged into "Bicycle"
    When the owner restores "The bike"
    Then it is refused: "The bike" was merged into "Bicycle"
    And nothing is recorded

  Scenario: A memory that doesn't exist can't be restored
    When the owner restores a memory that doesn't exist
    Then it is refused: there is no such memory
