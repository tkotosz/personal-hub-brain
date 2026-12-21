Feature: Delete a memory
  In order to drop what no longer matters
  As the owner or Claude
  I want to delete a memory

  Rules:
    - A deleted memory is kept, marked deleted, with everything it had, so it can be restored.
    - A memory is deleted once.

  Background:
    Given the owner has a note called "Old wifi password hint"
    And "Old wifi password hint" has the note "the one on the router"

  Scenario: A memory is deleted and kept
    When the owner deletes "Old wifi password hint"
    Then "Old wifi password hint" is deleted
    And the notes of "Old wifi password hint" are, oldest first:
      | text                  | by    |
      | the one on the router | owner |
    And it is recorded as one action by the owner: delete note "Old wifi password hint"

  Scenario: A memory is deleted once
    Given "Old wifi password hint" has been deleted
    When the owner deletes "Old wifi password hint"
    Then it is refused: "Old wifi password hint" was deleted before
    And nothing is recorded

  Scenario: A memory that doesn't exist can't be deleted
    When the owner deletes a memory that doesn't exist
    Then it is refused: there is no such memory
