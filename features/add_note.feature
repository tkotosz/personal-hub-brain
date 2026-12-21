Feature: Add a note
  In order to keep what I notice about a memory
  As the owner or Claude
  I want to add notes to it

  Rules:
    - A note has text; it is kept in the memory's mind, with who wrote it and when.
    - A memory keeps its notes in the order they were written.
    - A deleted memory gets no notes.

  Background:
    Given the owner has a note called "Water meter"

  Scenario: Notes are added, oldest first
    When the owner adds the note "123.45 m³ on 2026-12-01" to "Water meter"
    And Claude adds the note "The reading is due again on 2027-01-01" to "Water meter"
    Then the notes of "Water meter" are, oldest first:
      | text                                   | by     |
      | 123.45 m³ on 2026-12-01                | owner  |
      | The reading is due again on 2027-01-01 | claude |
    And it is recorded as one action by Claude: add a note to "Water meter"

  Scenario: A note without text is refused
    When the owner adds the note " " to "Water meter"
    Then it is refused because text is empty

  Scenario: A deleted memory gets no notes
    Given "Water meter" has been deleted
    When the owner adds the note "Anything" to "Water meter"
    Then it is refused: "Water meter" is deleted
