Feature: Announce what changed
  In order to let the rest of the platform follow the brain, and find the owner's memories
  As the owner
  I want every change to a memory announced, and the owner's memories sent to search

  Rules:
    - After every recorded action the brain announces, for each memory the action touched (a memory itself, its notes, references, aliases, or either end of a link), one lifecycle event, in either mind: created, changed, deleted, restored, or merged (with the memory it went into).
    - A lifecycle event says the memory, its mind and kind, the action and who made it, so whoever made a change can skip its own.
    - The owner's memories, and only those, are also sent to search: the whole document again after every change, or that the memory is no longer to be found when it is deleted or gone. Claude's mind is never sent to search.
    - A search document holds the title, the notes' text (oldest first), the kind and the aliases as keywords, when it happened, and where to open it. Nothing else of the memory: no evidence, no properties, no web addresses, no attached files.
    - It says when the words describe something, so search finds the memory by meaning too: every kind but activities and places, which are a name and numbers.
    - It names the hub record the memory is about (the one it refers to), so search shows the record once, not the record and its memory.
    - A merge or an undo touches both memories, so both are announced.

  Background:
    Given the owner has a note called "Water meter"

  Scenario: A memory made is announced and sent to search
    When the owner makes a topic called "The flat"
    Then the brain announces:
      | type                         | about    |
      | brain.memory.created         | The flat |
      | brain.searchDocument.updated | The flat |
    And the announcement "brain.memory.created" about "The flat" says:
      | field    | value        |
      | id       | {The flat}   |
      | mind     | owner        |
      | kind     | topic        |
      | madeBy   | owner        |
      | actionId | {the action} |

  Scenario: A memory in Claude's mind is announced but never sent to search
    When Claude makes a topic called "How the owner likes reports" in its own mind
    Then the brain announces:
      | type                 | about                       |
      | brain.memory.created | How the owner likes reports |
    And the announcement "brain.memory.created" about "How the owner likes reports" says:
      | field    | value                                       |
      | id       | {How the owner likes reports}               |
      | mind     | claude                                      |
      | kind     | topic                                       |
      | madeBy   | claude                                      |
      | actionId | {the action} |

  Scenario: A note added changes the memory and its document
    When the owner adds the note "123.45 m³" to "Water meter"
    Then the brain announces:
      | type                         | about       |
      | brain.memory.changed         | Water meter |
      | brain.searchDocument.updated | Water meter |
    And the search document of "Water meter" is:
      | field     | value                         |
      | type      | memory                        |
      | id        | {Water meter}                 |
      | title     | Water meter                   |
      | text      | 123.45 m³                     |
      | link      | /brain/memories/{Water meter} |
      | keywords  | ["note"]                      |
      | described | true                          |

  Scenario: Who made a change is told
    When Claude adds the note "Reading looks high" to "Water meter"
    Then the announcement "brain.memory.changed" about "Water meter" says:
      | field    | value                                |
      | id       | {Water meter}                        |
      | mind     | owner                                |
      | kind     | note                                 |
      | madeBy   | claude                               |
      | actionId | {the action} |

  Scenario: A memory deleted is no longer to be found
    When the owner deletes "Water meter"
    Then the brain announces:
      | type                         | about       |
      | brain.memory.deleted         | Water meter |
      | brain.searchDocument.deleted | Water meter |
    And the announcement "brain.searchDocument.deleted" about "Water meter" says:
      | field | value         |
      | type  | memory        |
      | id    | {Water meter} |

  Scenario: A memory restored is found again
    Given "Water meter" has been deleted
    When the owner restores "Water meter"
    Then the brain announces:
      | type                         | about       |
      | brain.memory.restored        | Water meter |
      | brain.searchDocument.updated | Water meter |

  Scenario: A memory merged away is told where it went
    Given the owner has a note called "Vízóra"
    And "Vízóra" has the note "123.45 m³"
    When the owner merges "Vízóra" into "Water meter"
    Then the brain announces:
      | type                         | about       |
      | brain.memory.merged          | Vízóra      |
      | brain.searchDocument.deleted | Vízóra      |
      | brain.memory.changed         | Water meter |
      | brain.searchDocument.updated | Water meter |
    And the announcement "brain.memory.merged" about "Vízóra" says:
      | field    | value                                |
      | id       | {Vízóra}                             |
      | mind     | owner                                |
      | kind     | note                                 |
      | madeBy   | owner                                |
      | actionId | {the action} |
      | intoId   | {Water meter}                        |
    And the search document of "Water meter" is:
      | field     | value                         |
      | type      | memory                        |
      | id        | {Water meter}                 |
      | title     | Water meter                   |
      | text      | 123.45 m³                     |
      | link      | /brain/memories/{Water meter} |
      | keywords  | ["note"]                      |
      | described | true                          |

  Scenario: A merge taken back announces both memories again
    Given the owner has a note called "Vízóra"
    And the owner merged "Vízóra" into "Water meter"
    When the owner unmerges the last merge
    Then the brain announces:
      | type                         | about       |
      | brain.memory.restored        | Vízóra      |
      | brain.searchDocument.updated | Vízóra      |
      | brain.memory.changed         | Water meter |
      | brain.searchDocument.updated | Water meter |

  Scenario: A merge undone announces both memories again
    Given the owner has a note called "Vízóra"
    And the owner merged "Vízóra" into "Water meter"
    When the owner undoes the last action
    Then the brain announces:
      | type                         | about       |
      | brain.memory.restored        | Vízóra      |
      | brain.searchDocument.updated | Vízóra      |
      | brain.memory.changed         | Water meter |
      | brain.searchDocument.updated | Water meter |

  Scenario: A memory made and undone is deleted
    When the owner undoes the last action
    Then the brain announces:
      | type                         | about       |
      | brain.memory.deleted         | Water meter |
      | brain.searchDocument.deleted | Water meter |

  Scenario: A link changes both memories it joins
    Given the owner has a topic called "The flat"
    When the owner links "Water meter" part_of to "The flat"
    Then the brain announces:
      | type                         | about       |
      | brain.memory.changed         | Water meter |
      | brain.searchDocument.updated | Water meter |
      | brain.memory.changed         | The flat    |
      | brain.searchDocument.updated | The flat    |

  Scenario: A link to Claude's mind changes both, but only the owner's memory is sent to search
    Given Claude has a topic called "How the owner likes reports"
    When Claude links "How the owner likes reports" related to "Water meter"
    Then the brain announces:
      | type                         | about                       |
      | brain.memory.changed         | How the owner likes reports |
      | brain.memory.changed         | Water meter                 |
      | brain.searchDocument.updated | Water meter                 |

  Scenario: The search document holds what the owner would search by
    Given the owner has a topic called "Balaton"
    And "Balaton" has the note "Lake in Hungary"
    And "Balaton" has the note "Best in June"
    And "Balaton" is also known as "the big lake"
    And "Balaton" has the reference "https://example.com/balaton"
    When the owner adds the note "Take the ferry" to "Balaton"
    Then the search document of "Balaton" is:
      | field     | value                                             |
      | type      | memory                                            |
      | id        | {Balaton}                                         |
      | title     | Balaton                                           |
      | text      | Lake in Hungary\n\nBest in June\n\nTake the ferry |
      | link      | /brain/memories/{Balaton}                         |
      | keywords  | ["topic", "the big lake"]                         |
      | described | true                                              |

  Scenario: A search document says when the memory happened, in UTC
    When the owner makes a note called "Meter reading" that happened from "2026-06-01T10:00:00+02:00" to "2026-06-01T10:30:00+02:00"
    Then the search document of "Meter reading" is:
      | field     | value                           |
      | type      | memory                          |
      | id        | {Meter reading}                 |
      | title     | Meter reading                   |
      | link      | /brain/memories/{Meter reading} |
      | date      | 2026-06-01T08:00:00.000Z        |
      | keywords  | ["note"]                        |
      | described | true                            |

  Scenario: The search document of an activity's memory names the activity, and is found by its words only
    Given the owner has a "ride" activity called "Morning loop"
    And "Morning loop" has the reference "hub://activities/ride-1"
    When the owner adds the note "Windy" to "Morning loop"
    Then the search document of "Morning loop" is:
      | field    | value                                  |
      | type     | memory                                 |
      | id       | {Morning loop}                         |
      | title    | Morning loop                           |
      | text     | Windy                                  |
      | link     | /brain/memories/{Morning loop}         |
      | keywords | ["activity"]                           |
      | about    | {"service":"activities","id":"ride-1"} |

  Scenario: A change that is refused announces nothing
    When the owner deletes a memory that doesn't exist
    Then the brain announces nothing
