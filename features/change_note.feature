Feature: Change a note
  In order to correct what I wrote
  As the owner or Claude
  I want to rewrite a note

  Rules:
    - A rewritten note keeps who wrote it and when; the change log says who changed it.
    - Nothing is recorded when the text is the same.
    - A deleted memory's notes don't change.

  Background:
    Given the owner has a note called "Water meter"
    And "Water meter" has the note "123.54 m³"

  Scenario: A note is rewritten
    When the owner rewrites the note "123.54 m³" as "123.45 m³"
    Then the notes of "Water meter" are, oldest first:
      | text      | by    |
      | 123.45 m³ | owner |
    And it is recorded as one action by the owner: change a note on "Water meter"

  Scenario: Nothing is recorded when the text is the same
    When the owner rewrites the note "123.54 m³" as "123.54 m³"
    Then nothing is recorded

  Scenario: A note can't be emptied
    When the owner rewrites the note "123.54 m³" as ""
    Then it is refused because text is empty

  Scenario: A deleted memory's notes don't change
    Given "Water meter" has been deleted
    When the owner rewrites the note "123.54 m³" as "123.45 m³"
    Then it is refused: "Water meter" is deleted
