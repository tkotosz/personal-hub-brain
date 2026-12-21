Feature: Unmerge memories
  In order to take back a merge that undoing can't
  As the owner or Claude
  I want the memory merged away back with what the merge took from it

  Rules:
    - Unmerging takes a merge back when undoing it is refused because something changed since.
    - The memory merged away comes back with the notes, references, aliases and links the merge moved, while they are still on the memory kept; what the merge dropped comes back too.
    - What arrived on the memory kept after the merge stays there.
    - A field the merge filled on the memory kept is emptied again, unless it changed since; memories the merge pointed at the memory kept point back.
    - Unmerging is an action of its own: undoing it merges the two again.
    - Only a merge is unmerged, and only once; a merge undone is not unmerged.

  Background:
    Given the owner has a note called "Water meter"
    And the owner has a note called "Vízóra"
    And "Vízóra" has the note "123.45 m³"
    And "Vízóra" is also known as "The meter"

  Scenario: The memory merged away comes back with what the merge took
    Given the owner merged "Vízóra" into "Water meter"
    When the owner unmerges the last merge
    Then "Vízóra" is not deleted
    And the notes of "Vízóra" are, oldest first:
      | text      | by    |
      | 123.45 m³ | owner |
    And "Vízóra" is also called "The meter"
    And "Water meter" has no notes
    And "Vízóra" is no longer linked merged_into to "Water meter"
    And it is recorded as one action by the owner: unmerge note "Vízóra" from "Water meter"

  Scenario: What arrived after the merge stays on the memory kept
    Given the owner merged "Vízóra" into "Water meter"
    And "Water meter" has the note "130.00 m³"
    When the owner unmerges the last merge
    Then the notes of "Vízóra" are, oldest first:
      | text      | by    |
      | 123.45 m³ | owner |
    And the notes of "Water meter" are, oldest first:
      | text      | by    |
      | 130.00 m³ | owner |

  Scenario: Unmerging works where undoing is refused: a moved note changed since
    Given the owner merged "Vízóra" into "Water meter"
    And the owner rewrote the note "123.45 m³" as "123.46 m³"
    When the owner unmerges the last merge
    Then "Vízóra" is not deleted
    And the notes of "Vízóra" are, oldest first:
      | text      | by    |
      | 123.46 m³ | owner |

  Scenario: What the merge dropped comes back
    Given the owner has a topic called "The flat"
    And "Vízóra" has been linked part_of to "The flat"
    And "Water meter" has been linked part_of to "The flat"
    And "Vízóra" has been linked related to "Water meter"
    And the owner merged "Vízóra" into "Water meter"
    When the owner unmerges the last merge
    Then "Vízóra" is linked part_of to "The flat", confirmed
    And "Water meter" is linked part_of to "The flat", confirmed
    And "Vízóra" is linked related to "Water meter", confirmed

  Scenario: A proposed link the merge replaced comes back
    Given the owner has a topic called "The flat"
    And the system proposes linking "Water meter" part_of to "The flat"
    And "Vízóra" has been linked part_of to "The flat"
    And the owner merged "Vízóra" into "Water meter"
    When the owner unmerges the last merge
    Then "Vízóra" is linked part_of to "The flat", confirmed
    And "Water meter" is linked part_of to "The flat", proposed

  Scenario: A field the merge filled is emptied again
    Given the owner has a note called "Meter reading", kept because "the bills need it"
    And the owner has a note called "Óraállás", kept because "the landlord asks"
    And "Óraállás" applies when "a bill arrives"
    And the owner merged "Óraállás" into "Meter reading"
    When the owner unmerges the last merge
    Then "Meter reading" applies at no particular time

  Scenario: Memories the merge pointed at the memory kept point back
    Given the owner has a place called "Örs vezér tere"
    And the owner has a place called "Örs"
    And the owner has a note called "Bought a lamp" that happened in "Örs"
    And the owner merged "Örs" into "Örs vezér tere"
    When the owner unmerges the last merge
    Then "Bought a lamp" happened in "Örs"

  Scenario: Undoing the unmerge merges the two again
    Given the owner merged "Vízóra" into "Water meter"
    And the owner unmerged the last merge
    When the owner undoes the last action
    Then "Vízóra" is deleted

  Scenario: A merge is unmerged once
    Given the owner merged "Vízóra" into "Water meter"
    And the owner unmerged the last merge
    When the owner unmerges the last merge
    Then it is refused: the merge was taken back before
    And nothing is recorded

  Scenario: A merge undone is not unmerged
    Given the owner merged "Vízóra" into "Water meter"
    And the owner undid the last action
    When the owner unmerges the last merge
    Then it is refused: the merge was taken back before

  Scenario: Only a merge is unmerged
    When the owner unmerges the last action
    Then it is refused: that is not a merge

  Scenario: An action that doesn't exist is not unmerged
    When the owner unmerges an action that doesn't exist
    Then it is refused: there is no such action
