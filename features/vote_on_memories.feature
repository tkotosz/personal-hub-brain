Feature: Vote on memories
  In order to start every conversation with what matters most
  As the owner or Claude
  I want to say which memories helped, and which did not

  Rules:
    - A vote is up (it helped) or down (it was there and did not), with a reason if there is one. An agent's vote (Claude's, ChatGPT's, Gemini's, Muse's) counts 1, the owner's 3.
    - One vote per memory, voter and day (in UTC): a second one that day replaces the first.
    - A memory nobody has voted on can start with 1 to 5 votes at once: one moved in from elsewhere, where it mattered before.
    - 1 to 50 memories at once. A vote that can't be counted is refused on its own; the others count.
    - Rules and skills, mail, and memories made from mail take no votes: they can't be in the core.
    - Only the owner and the agents vote.
    - A vote is no change of a memory: nothing is recorded in the change log.

  Background:
    Given the time is "2026-12-20T10:00:00Z"
    And the owner has a topic called "The bike"
    And Claude has a note called "Tea is at four"

  Scenario: Claude votes for several memories at once
    When Claude votes on:
      | memory         | vote | reason                  |
      | The bike       | up   | it named the wheel size |
      | Tea is at four | down | it was not about tea    |
    Then the votes that counted are:
      | memory         | score | in the core |
      | The bike       | 1.00  | yes         |
      | Tea is at four | -1.00 | no          |
    And no vote is refused
    And nothing is recorded

  Scenario: The owner's vote counts three times
    When the owner votes "The bike" up
    Then "The bike" has the score 3.00

  Scenario: The votes of the owner and of Claude are added up
    Given the owner has voted "The bike" up
    When Claude votes "The bike" down
    Then "The bike" has the score 2.00

  Scenario: A second vote on the same day replaces the first
    Given Claude has voted "The bike" up
    And the time is "2026-12-20T23:59:59Z"
    When Claude votes "The bike" down
    Then "The bike" has the score -1.00

  Scenario: A vote on the next day is added
    Given Claude has voted "The bike" up
    And the time is "2026-12-21T00:00:00Z"
    When Claude votes "The bike" up
    Then "The bike" has the score 1.99

  Scenario Outline: A memory moved in from elsewhere starts with several votes
    When Claude gives "The bike" <votes> starting votes
    Then "The bike" has the score <score>

    Examples:
      | votes | score |
      | 1     | 1.00  |
      | 5     | 5.00  |

  Scenario Outline: Not that many starting votes
    When Claude gives "The bike" <votes> starting votes
    Then the vote on "The bike" is refused because starting is not 1 to 5

    Examples:
      | votes |
      | 0     |
      | 6     |

  Scenario: Starting votes only for a memory nobody has voted on
    Given the owner has voted "The bike" down
    When Claude gives "The bike" 3 starting votes
    Then the vote on "The bike" is refused: it has votes already

  Scenario: Having been opened is no vote on a memory
    Given Claude has opened "The bike"
    When Claude gives "The bike" 3 starting votes
    Then "The bike" has the score 3.20

  Scenario: Starting votes are votes up
    When Claude votes "The bike" down with 2 starting votes
    Then the vote on "The bike" is refused because starting goes with a vote up only

  Scenario: One vote that can't be counted does not stop the others
    Given "Tea is at four" has been deleted
    When Claude votes on:
      | memory         | vote | reason |
      | Tea is at four | up   |        |
      | The bike       | up   |        |
    Then the votes that counted are:
      | memory   | score | in the core |
      | The bike | 1.00  | yes         |
    And the vote on "Tea is at four" is refused: it is deleted

  Scenario: A memory there is not
    When Claude votes on a memory there is not
    Then the vote is refused: there is no such memory

  Scenario: A reason too long
    When Claude votes "The bike" up with a reason of 301 characters
    Then the vote on "The bike" is refused because reason is longer than 300 characters

  Scenario: The longest reason
    When Claude votes "The bike" up with a reason of 300 characters
    Then "The bike" has the score 1.00

  Scenario: A rule that waits takes no votes
    Given the owner has saved the rule "Warm the pot"
    When Claude votes "Warm the pot" up
    Then the vote on "Warm the pot" is refused: it is a rule or a skill

  Scenario: A mail takes no votes
    Given the owner has a mail called "Your parcel is on its way"
    When the owner votes "Your parcel is on its way" up
    Then the vote on "Your parcel is on its way" is refused: it is from a mail

  Scenario: A memory with a mail as its record takes no votes
    Given the owner has a note called "The parcel"
    And "The parcel" has the reference "hub://mail/message/17"
    When Claude votes "The parcel" up
    Then the vote on "The parcel" is refused: it is from a mail

  Scenario: A memory that came from one made from a mail takes no votes
    Given the owner has a mail called "Your parcel is on its way"
    And the owner has a note called "The parcel"
    And the owner has a note called "Parcels come on Mondays"
    And "The parcel" has been linked "came_from" to "Your parcel is on its way"
    And "Parcels come on Mondays" has been linked "came_from" to "The parcel"
    When Claude votes "Parcels come on Mondays" up
    Then the vote on "Parcels come on Mondays" is refused: it is from a mail

  Scenario: A memory whose origin is a mail takes no votes
    Given the owner has a mail called "Your parcel is on its way"
    And Claude has the note "The parcel weighs a lot" that came from "Your parcel is on its way"
    When Claude votes "The parcel weighs a lot" up
    Then the vote on "The parcel weighs a lot" is refused: it is from a mail

  Scenario: Memories that came from each other, none from a mail
    Given "The bike" has been linked "came_from" to "Tea is at four"
    And "Tea is at four" has been linked "came_from" to "The bike"
    When Claude votes "The bike" up
    Then "The bike" has the score 1.00

  Scenario: A memory only about a mail can be voted on
    Given the owner has a mail called "Your parcel is on its way"
    And "The bike" has been linked "about" to "Your parcel is on its way"
    When Claude votes "The bike" up
    Then "The bike" has the score 1.00

  Scenario Outline: Nobody else votes
    When <who> votes "The bike" up
    Then it is refused: only the owner and the agents vote

    Examples:
      | who           |
      | an automation |
      | the brain     |

  Scenario Outline: Too few or too many votes at once
    When Claude votes <times> times at once
    Then it is refused because votes are not 1 to 50

    Examples:
      | times |
      | 0     |
      | 51    |

  Scenario: The most votes at once
    When Claude votes 50 times at once
    Then "The bike" has the score 1.00
