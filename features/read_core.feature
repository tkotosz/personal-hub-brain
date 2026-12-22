Feature: Read the core
  In order to know what matters most from the first word of a conversation
  As Claude, or as the owner who wants to know what Claude starts with
  I want the memories the votes brought to the top

  Rules:
    - The memories with the highest score are in the core, the highest first, until the first that does not fit in 10,000 characters: none gets in ahead of one with a higher score.
    - A memory needs a score of 0.5 to be in it.
    - A vote fades: it counts half after 60 days, and nothing after a year.
    - The core has a memory's title, when it applies (200 characters at most) and its notes (500 at most), and says when it left something out.
    - Up to 20 others with votes are told as the next ones; those with a score of 0 or less are not.
    - Deleted memories, rules and skills, mail, and memories made from mail are left out, whatever votes they had before.
    - Reading the core is no vote.

  Background:
    Given the time is "2026-12-20T10:00:00Z"
    And the owner has a topic called "The bike"
    And Claude has a note called "Tea is at four"
    And the owner has a note called "The garden gate"

  Scenario: Nobody has voted
    When Claude reads the core
    Then the core is empty
    And no memory is next

  Scenario: The highest score first
    Given Claude has voted "The bike" up
    And the owner has voted "Tea is at four" up
    When Claude reads the core
    Then the core is: Tea is at four, The bike
    And it takes 22 characters
    And no memory is next

  Scenario: What is said of a memory, and the votes that brought it there
    Given "The bike" has the note "The wheels are 28 inch."
    And "The bike" has the note "The chain is new."
    And Claude has voted "The bike" up because "it named the wheel size"
    And the time is "2026-12-21T10:00:00Z"
    And the owner has voted "The bike" up
    When Claude reads the core
    Then the core says of "The bike": "The wheels are 28 inch. / The chain is new."
    And the votes on "The bike" are:
      | by     | what | points | reason                  |
      | owner  | vote | 3      |                         |
      | claude | vote | 1      | it named the wheel size |

  Scenario: A vote fades
    Given Claude has voted "The bike" up
    And the time is "2027-02-18T10:00:00Z"
    When Claude reads the core
    Then the core is: The bike
    And "The bike" has 0.50 of a vote left

  Scenario: A vote faded too far
    Given Claude has voted "The bike" up
    And the time is "2027-02-18T10:00:01Z"
    When Claude reads the core
    Then the core is empty
    And next is: The bike

  Scenario: A vote is forgotten after a year
    Given the owner has voted "The bike" up
    And the time is "2027-12-20T10:00:01Z"
    When Claude reads the core
    Then the core is empty
    And no memory is next

  Scenario: Openings bring a memory in by themselves
    Given Claude has opened "The bike" on 3 days in a row
    When Claude reads the core
    Then the core is: The bike

  Scenario: A memory voted down is neither in nor next
    Given Claude has voted "The bike" down
    When Claude reads the core
    Then the core is empty
    And no memory is next

  Scenario: One that would fit does not get in ahead of one with a higher score
    Given 27 notes of 370 characters have been voted into the core
    And Claude has voted "Tea is at four" up
    And the time is "2026-12-19T10:00:00Z"
    And Claude has voted "The bike" up
    And the time is "2026-12-20T10:00:00Z"
    When Claude reads the core
    Then the core has 27 memories
    And it takes 9990 characters
    And next is: Tea is at four, The bike

  Scenario: Not more than 20 are next
    Given 41 notes of 500 characters have been voted into the core
    When Claude reads the core
    Then the core has 20 memories
    And it takes 10000 characters
    And 20 memories are next

  Scenario Outline: Memories that can't be in the core any more
    Given the owner has voted "The bike" up
    And <what happened>
    When Claude reads the core
    Then the core is empty

    Examples:
      | what happened                                               |
      | "The bike" has been deleted                                 |
      | "The bike" has the reference "hub://mail/message/17"        |
      | Claude has asked for "The bike" to be a rule                |
