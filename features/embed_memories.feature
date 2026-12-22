Feature: Embed memories
  In order to find a memory by what it means, in any language
  As the system
  I want each memory's meaning made by the embedder, and kept up to date as the memory changes

  Rules:
    - A memory's meaning is made from its title, aliases, notes and evidence, and for an activity the words of its sport ("road_biking" is "road biking").
    - A change to a memory, its notes or its aliases makes its meaning stale: the worker makes it again.
    - A memory whose text did not change keeps its meaning: nothing is sent to the embedder again.
    - A deleted memory loses its meaning.
    - At most 20 memories a run, the latest changed first; while more wait, the next run comes at once.
    - When the embedder does not answer, nothing is lost: the memories stay stale, for the next try.

  Scenario: A new memory's meaning is made from its title, aliases, sport and notes
    Given the owner has a "road_biking" activity called "Esti kerékpározás"
    And "Esti kerékpározás" is also known as "the evening loop"
    And "Esti kerékpározás" has the note "Windy on the dam."
    When the memories are embedded
    Then the embedding made 1, left 0 unchanged and removed 0
    And the embedder was sent "Esti kerékpározás | the evening loop | road biking | Windy on the dam."

  Scenario: A mail's text is part of its meaning
    Given the owner has a mail called "Értesítés" with the evidence "A vízmérő cseréje jövő héten lesz."
    When the memories are embedded
    Then the embedder was sent "Értesítés | A vízmérő cseréje jövő héten lesz."

  Scenario: A changed title is embedded again
    Given the owner has a note called "Esti kerékpározás"
    And the memories have their meanings
    And "Esti kerékpározás" was renamed "Reggeli kerékpározás"
    When the memories are embedded
    Then the embedding made 1, left 0 unchanged and removed 0
    And the embedder was sent "Esti kerékpározás", "Reggeli kerékpározás"

  Scenario: A text that did not change is not embedded again
    Given the owner has a note called "Esti kerékpározás"
    And the memories have their meanings
    And "Esti kerékpározás" happened on "2026-12-19T18:00:00Z"
    When the memories are embedded
    Then the embedding made 0, left 1 unchanged and removed 0
    And the embedder was sent "Esti kerékpározás"

  Scenario: A deleted memory loses its meaning
    Given the owner has a note called "Esti kerékpározás"
    And the memories have their meanings
    And "Esti kerékpározás" has been deleted
    When the memories are embedded
    Then the embedding made 0, left 0 unchanged and removed 1

  Scenario: Twenty a run, while more wait
    Given the owner has 21 notes
    When the memories are embedded
    Then the embedding made 20, left 0 unchanged and removed 0, and more wait
    When the memories are embedded
    Then the embedding made 1, left 0 unchanged and removed 0

  Scenario: Without the embedder the memories wait for the next try
    Given the owner has a note called "Esti kerékpározás"
    And the embedder is down
    When the memories are embedded
    Then the embedding is put off: the embedder did not answer
    Given the embedder is back
    When the memories are embedded
    Then the embedding made 1, left 0 unchanged and removed 0
