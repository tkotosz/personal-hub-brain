Feature: Import memories
  In order to bring memories kept elsewhere into the brain without losing anything
  As the owner
  I want them imported exactly as they were, as one action I can take back

  Rules:
    - An import brings memories with their notes, aliases, references and links exactly as they were: their ids, who made them and when are kept.
    - It is one action of the system; undoing it takes the whole import back.
    - Nothing is imported when anything in it is already there: a memory, note, alias, reference or link of the same id, a reference's address (in either mind), an alias's name on its memory (whatever the letters' case), or the same thing twice in the import.
    - Every memory it points at must be there, in the import or in the brain: the memory a note, alias or reference is on, both ends of a link, a memory's origin and where it happened or was recorded.
    - A memory comes in after the memories of the import it points at; memories pointing at each other in a circle are refused.
    - A dry run checks everything and records nothing.

  Scenario: Memories come in as they were
    Given the import holds a person called "Anna", made by Claude
    And the import holds an organization called "The bank", made by Claude
    And the import holds the note "Lives in Buda" on "Anna"
    And the import holds the alias "Ani" on "Anna"
    And the import holds the reference "https://example.com/anna" on "Anna"
    And the import holds a related link from "Anna" to "The bank"
    When the system imports it
    Then "Anna" is in the brain with the id it had, made by Claude
    And "The bank" is in the brain with the id it had, made by Claude
    And "Anna" has the note "Lives in Buda", written by Claude
    And "Anna" is found by the alias "Ani"
    And "Anna" refers to "https://example.com/anna"
    And "Anna" is linked related to "The bank"
    And it is recorded as one action by the system: Imported 2 memories
    And it changed 6 rows

  Scenario: An import can point at a memory already in the brain
    Given the owner has a topic called "The flat"
    And the import holds a person called "Anna", made by Claude
    And the import holds a related link from "Anna" to "The flat"
    When the system imports it
    Then "Anna" is linked related to "The flat"

  Scenario: A memory pointing at another of the import comes in after it
    Given the import holds a person called "Anna" that happened in "Budapest", made by Claude
    And the import holds a place called "Budapest", made by Claude
    When the system imports it
    Then "Anna" is in the brain with the id it had, made by Claude

  Scenario: A dry run records nothing
    Given the import holds a person called "Anna", made by Claude
    And the import holds the note "Lives in Buda" on "Anna"
    When the system checks the import without recording it
    Then it would import 1 memory and 1 note
    And nothing is recorded

  Scenario: A memory already there is refused
    Given the owner has a person called "Anna"
    And the import holds "Anna" again
    When the system imports it
    Then it is refused: the memory "Anna" is already there
    And nothing is recorded

  Scenario: An address already taken is refused
    Given the owner has a person called "Béla"
    And "Béla" has the reference "https://example.com/anna"
    And the import holds a person called "Anna", made by Claude
    And the import holds the reference "https://example.com/anna" on "Anna"
    When the system imports it
    Then it is refused: the address "https://example.com/anna" is already there
    And nothing is recorded

  Scenario: The same alias twice on a memory is refused, whatever the case
    Given the import holds a person called "Anna", made by Claude
    And the import holds the alias "Ani" on "Anna"
    And the import holds the alias "ANI" on "Anna"
    When the system imports it
    Then it is refused: the alias name "Anna ani" is already there
    And nothing is recorded

  Scenario: A link to a memory that is nowhere is refused
    Given the import holds a person called "Anna", made by Claude
    And the import holds a related link from "Anna" to a memory that is nowhere
    When the system imports it
    Then it is refused: there is no such memory
    And nothing is recorded

  Scenario: Memories pointing at each other in a circle are refused
    Given the import holds a place called "Here" that happened in "There", made by Claude
    And the import holds a place called "There" that happened in "Here", made by Claude
    When the system imports it
    Then it is refused because memories point at each other in a circle
    And nothing is recorded

  Scenario: A row that can't be read is refused, naming it
    Given the import holds a person called "Anna", made by Claude
    And the import holds a note on "Anna" without its text
    When the system imports it
    Then it is refused because notes[0].text is empty
    And nothing is recorded

  Scenario: An empty import is refused
    When the system imports it
    Then it is refused because memories is empty
