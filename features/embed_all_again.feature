Feature: Embed all again
  In order to search by meaning with a new model
  As the owner
  I want every memory embedded again

  Rules:
    - Every memory, deleted ones too, is marked to be embedded again, whether its text changed or not; the worker makes their meanings.
    - A deleted memory loses its meaning when its turn comes.

  Scenario: Every memory is embedded again
    Given the owner has a note called "Esti kerékpározás"
    And the owner has a note called "Vízóra leolvasás"
    And the memories have their meanings
    When the owner has every memory embedded again
    Then 2 memories are marked to embed again
    When the memories are embedded
    Then the embedding made 2, left 0 unchanged and removed 0

  Scenario: A deleted memory loses its meaning
    Given the owner has a note called "Esti kerékpározás"
    And the memories have their meanings
    And "Esti kerékpározás" has been deleted
    And the memories are embedded
    When the owner has every memory embedded again
    Then 1 memories are marked to embed again
    When the memories are embedded
    Then the embedding made 0, left 0 unchanged and removed 1
