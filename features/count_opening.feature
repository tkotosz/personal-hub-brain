Feature: Count an opening
  In order to have memories that are looked up again and again come forward by themselves
  As Claude
  I want opening a memory to count a little for it

  Rules:
    - An opening counts 0.2 for the memory, once a day.
    - A memory of the core gets nothing for being opened: it was loaded already.
    - Only an agent's openings count (Claude's, ChatGPT's, Gemini's, Muse's).
    - Rules and skills, mail, and memories made from mail get nothing.

  Background:
    Given the time is "2026-12-20T10:00:00Z"
    And the owner has a topic called "The bike"

  Scenario: Claude opens a memory twice on one day
    Given Claude has opened "The bike"
    When Claude opens "The bike"
    Then the opening counts
    And the votes on "The bike" are:
      | by     | what   | points | reason |
      | claude | opened | 0.2    |        |

  Scenario: An opening is added to a vote of the same day
    Given the owner has voted "The bike" down
    When Claude opens "The bike"
    Then the opening counts
    And the votes on "The bike" are:
      | by     | what   | points | reason |
      | claude | opened | 0.2    |        |
      | owner  | vote   | -3     |        |

  Scenario: Opening a memory of the core counts nothing
    Given Claude has voted "The bike" up
    When Claude opens "The bike"
    Then the opening does not count

  Scenario Outline: Only Claude's openings count
    When <who> opens "The bike"
    Then the opening does not count

    Examples:
      | who           |
      | the owner     |
      | an automation |
      | the brain     |

  Scenario: A mail gets nothing
    Given the owner has a mail called "Your parcel is on its way"
    When Claude opens "Your parcel is on its way"
    Then the opening does not count

  Scenario: A deleted memory
    Given "The bike" has been deleted
    When Claude opens "The bike"
    Then it is refused: "The bike" is deleted
