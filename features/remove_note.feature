Feature: Remove a note
  In order to drop a note that is wrong or no longer useful
  As the owner or Claude
  I want to remove it

  Rules:
    - A removed note is gone from its memory; the change log keeps its text, so undo brings it back.

  Scenario: A note is removed
    Given the owner has a note called "Water meter"
    And "Water meter" has the note "wrong reading"
    When the owner removes the note "wrong reading"
    Then "Water meter" has no notes
    And it is recorded as one action by the owner: remove a note from "Water meter"

  Scenario: A note that doesn't exist can't be removed
    When the owner removes a note that doesn't exist
    Then it is refused: there is no such note
