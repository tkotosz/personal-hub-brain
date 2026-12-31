Feature: List memories
  In order to see the memories of a kind without knowing what to search for (the coupons still valid)
  As the owner or an agent of theirs
  I want to list a mind's memories by when they happened, or those that matter most first

  Rules:
    - One mind's memories are listed, the owner's unless another is named, never a deleted one: of one kind, or of every kind.
    - The one that started latest comes first; those without a time come last, the latest recorded first.
    - By score, the highest comes first; alike, or without votes, the newest: when it started, or without a time when it was recorded. One voted down comes last.
    - Each is listed with its score and with how many links it has, both ways, to memories that are not deleted.
    - Narrowed to a span, either end open, the list holds the memories whose own time meets it; one without a time meets none.
    - A page at a time: 20 unless asked, at most 100. The next page goes on after the last memory of the one before, even when that one has been deleted since.

  Background:
    Given the owner has a coupon called "Coffee" valid from "2026-01-01" to "2026-01-10"
    And the owner has a coupon called "Bread" valid from "2026-01-05" to "2026-01-31"
    And the owner has a coupon called "Cheese" valid from "2026-02-01" to "2026-02-14"
    And the owner has a coupon called "No date on it"
    And the owner has a note called "Not a coupon"

  Scenario: The memories of a kind, the latest first
    When the owner lists the coupons
    Then the memories listed are "Cheese", "Bread", "Coffee", "No date on it"
    And there are no more memories after them
    And 4 memories match in all

  Scenario: The ones not over yet
    When the owner lists the coupons from "2026-01-11"
    Then the memories listed are "Cheese", "Bread"

  Scenario: The ones that started by a day
    When the owner lists the coupons to "2026-01-05"
    Then the memories listed are "Bread", "Coffee"

  Scenario: The ones valid in a span
    When the owner lists the coupons from "2026-01-11" to "2026-01-20"
    Then the memories listed are "Bread"

  Scenario: A deleted memory is not listed
    Given "Bread" has been deleted
    When the owner lists the coupons
    Then the memories listed are "Cheese", "Coffee", "No date on it"
    And 3 memories match in all

  Scenario: Claude's own memories are not listed
    Given Claude has a note called "Keep replies short"
    When the owner lists the notes
    Then the memories listed are "Not a coupon"

  Scenario: The next page goes on after the last memory of the one before
    When the owner lists the first 2 coupons
    Then the memories listed are "Cheese", "Bread"
    And there are more memories after them
    And 4 memories match in all
    When the owner lists the first 2 coupons after "Bread"
    Then the memories listed are "Coffee", "No date on it"
    And there are no more memories after them

  Scenario: The memories of every kind
    When the owner lists all memories
    Then 5 memories match in all

  Scenario: The highest score first, then the newest, one voted down last
    Given the owner has voted "Coffee" up
    And the owner has voted "Cheese" down
    And Claude has voted "Not a coupon" up
    When the owner lists all memories by score
    Then the memories listed are "Coffee", "Not a coupon", "No date on it", "Bread", "Cheese"
    And "Coffee" is listed with the score 3.00
    And "Bread" is listed with the score 0.00
    And "Cheese" is listed with the score -3.00

  Scenario: Another mind's memories
    Given Claude has a note called "Tea is at four"
    When the owner lists Claude's memories
    Then the memories listed are "Tea is at four"
    When the owner lists ChatGPT's memories
    Then 0 memories are listed

  Scenario: Links are counted both ways, those to a deleted memory not
    Given "Coffee" has been linked related to "Bread"
    And "Cheese" has been linked related to "Coffee"
    And "Coffee" has been linked related to "No date on it"
    And "No date on it" has been deleted
    When the owner lists the coupons
    Then "Coffee" is listed with 2 links
    And "Bread" is listed with 1 links

  Scenario: The next page goes on after a memory deleted since
    Given "Bread" has been deleted
    When the owner lists the first 2 coupons after "Bread"
    Then the memories listed are "Coffee", "No date on it"

  Scenario: Twenty are listed unless more are asked for, a hundred at most
    Given the owner has 105 topics
    When the owner lists the topics
    Then 20 memories are listed
    When the owner lists the first 500 topics
    Then 100 memories are listed
    And there are more memories after them

  Scenario: What can't be listed is refused
    When the owner lists Santa's memories
    Then it is refused because mind "santa" is not owner, claude, chatgpt, gemini or muse
    When the owner lists all memories by color
    Then it is refused because order "color" is not latest or score
    When the owner lists the recipes
    Then it is refused because kind "recipe" is not a kind
    When the owner lists the coupons from "yesterday"
    Then it is refused because happened_from "yesterday" is not a date and time in ISO 8601
    When the owner lists the coupons to "2026-02-30"
    Then it is refused because happened_to "2026-02-30" is not a date and time in ISO 8601
    When the owner lists the first 0 coupons
    Then it is refused because first must be at least 1
    When the owner lists the coupons after something that is no memory
    Then it is refused because after is not the id of a memory
