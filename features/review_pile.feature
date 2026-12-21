Feature: Review pile
  In order to answer what the intake could not decide
  As the owner (or Claude)
  I want to read the proposals it holds, oldest first

  Rules:
    - The review pile is the held proposals, oldest first (when they arrived); of one service when asked for.
    - A page holds 20 proposals unless asked for fewer or more, at most 100; the page after goes on after the last one given, so a proposal answered meanwhile moves nothing.
    - Each held proposal comes with its choices, each with the index to answer it by; the first is the suggestion.
    - The pile says how many proposals it holds in all (of that service, when one was asked for).

  Background:
    Given the time is "2026-12-20T08:00:00Z"
    And "mail" has proposed the mail "m-1" as "p-1" titled "Your invoice" from "billing@example.com"
    And the time is "2026-12-20T09:00:00Z"
    And "notes" has proposed the topic "t-1" as "p-2" titled "Water meter"
    And the time is "2026-12-20T10:00:00Z"
    And "mail" has proposed the mail "m-2" as "p-3" titled "Weekly news" from "news@example.com"
    And the intake processes the waiting candidates

  Scenario: The held proposals come oldest first, with their choices
    When the owner lists the review pile
    Then the pile lists "p-1, p-2, p-3"
    And the pile holds 3 in all
    And there is no further page
    And the held proposal "p-1" has the choices "0 keep, 1 forget"

  Scenario: The pile of one service
    When the owner lists the review pile of "mail"
    Then the pile lists "p-1, p-3"
    And the pile holds 2 in all

  Scenario: A page at a time, the next going on after the last one given
    When the owner lists the first 2 held proposals
    Then the pile lists "p-1, p-2"
    And the pile holds 3 in all
    And there is a further page
    When the owner lists the next 2 held proposals
    Then the pile lists "p-3"
    And there is no further page

  Scenario: What is answered between two pages moves nothing
    When the owner lists the first 1 held proposals
    And the owner answers the proposal "p-1" with the choice 1
    And the owner lists the next 1 held proposals
    Then the pile lists "p-2"
    And the pile holds 2 in all

  Scenario: What is decided is not in the pile
    Given the owner answers the proposal "p-2" with the choice 1
    When the owner lists the review pile
    Then the pile lists "p-1, p-3"

  Scenario: An empty pile
    When the owner lists the review pile of "activities"
    Then the pile is empty
    And the pile holds 0 in all

  Scenario: A page of no proposals is refused
    When the owner lists the first 0 held proposals
    Then it is refused because first must be at least 1
