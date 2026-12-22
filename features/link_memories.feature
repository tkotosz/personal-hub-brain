Feature: Link memories
  In order to recall one memory from another
  As the owner, Claude or the system
  I want to link any two memories

  Rules:
    - Any memory can link to any other, whatever their kinds, in any mind the caller reaches; a link has a type (related, part_of, replaced_by, came_from, about, with; merged_into only a merge makes).
    - A link is kept in the mind of the memory it starts from.
    - A link made by the system is only proposed, until the owner or Claude confirms it.
    - Two memories have each type of link once, each way round; related says the same both ways, so they have it once. A memory doesn't link to itself.
    - Deleted memories get no links.

  Background:
    Given the owner has a topic called "The bike"
    And the owner has a note called "Chain replaced"

  Scenario: Two memories are linked
    When the owner links "Chain replaced" about to "The bike"
    Then "Chain replaced" is linked about to "The bike", confirmed
    And it is recorded as one action by the owner: link "Chain replaced" about "The bike"

  Scenario: A contract is linked with its organization
    Given the owner has a contract called "Example life insurance, policy 55500123"
    And the owner has a organization called "Example Bank"
    When the owner links "Example life insurance, policy 55500123" with to "Example Bank"
    Then "Example life insurance, policy 55500123" is linked with to "Example Bank", confirmed

  Scenario: Claude's know-how links to the owner's memory
    Given Claude has a note called "Ask before booking a bike service"
    When Claude links "Ask before booking a bike service" about to "The bike"
    Then "Ask before booking a bike service" is linked about to "The bike", confirmed

  Scenario: The system only proposes links
    When the system proposes linking "Chain replaced" part_of to "The bike"
    Then "Chain replaced" is linked part_of to "The bike", proposed

  Scenario: Each type of link once, each way round
    Given "Chain replaced" has been linked about to "The bike"
    When the owner links "Chain replaced" about to "The bike"
    Then it is refused: "Chain replaced" is already linked about to "The bike"
    When the owner links "The bike" about to "Chain replaced"
    Then "The bike" is linked about to "Chain replaced", confirmed

  Scenario: Related once, whichever way round
    Given "Chain replaced" has been linked related to "The bike"
    When the owner links "The bike" related to "Chain replaced"
    Then it is refused: "Chain replaced" is already linked related to "The bike"

  Scenario: A memory doesn't link to itself
    When the owner links "The bike" related to "The bike"
    Then it is refused: a memory doesn't link to itself

  Scenario: Only the listed types are links
    When the owner links "Chain replaced" loves to "The bike"
    Then it is refused because type "loves" is not a link type: related, part_of, replaced_by, came_from, about, merged_into, with

  Scenario: Deleted memories get no links
    Given "The bike" has been deleted
    When the owner links "Chain replaced" about to "The bike"
    Then it is refused: "The bike" is deleted

  Scenario: A merge makes merged_into, not a person
    When the owner links "Chain replaced" merged_into to "The bike"
    Then it is refused because type "merged_into" is made by merging two memories, not by hand
