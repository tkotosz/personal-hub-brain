Feature: Add a filter rule
  In order to have what my services propose sorted the way I sort it
  As the owner or Claude
  I want to add a rule that keeps or forgets what a service proposes

  Rules:
    - A filter rule is for the proposals of one service and kind: kept or forgotten, with the reason shown with every decision it makes. A mail rule narrows by sender (an address, or a host, which covers its subdomains) and by a part of the subject, any case; it needs one of them at least.
    - One rule per service, kind, sender and subject: an equal one is refused, whatever its decision or reason.
    - A rule is made by whoever adds it; adding is one action, and undoing it takes the rule away.
    - The held proposals of the service that the rules now decide are decided at once; the rest stays held.

  Background:
    Given the time is "2026-12-20T10:00:00Z"

  Scenario: A rule keeps the later mail of its sender
    When the owner adds the rule "Bank letters" to keep mail from "kh.hu"
    And "mail" has proposed the mail "m-1" as "p-1" titled "Statement" from "service@kh.hu"
    And the intake processes the waiting candidates
    Then the filter rules are: keep mail from @kh.hu
    And the filter rule "keep mail from @kh.hu" was made by owner at "2026-12-20T10:00:00Z" because "Bank letters"
    And the proposal "p-1" is decided keep: Bank letters

  Scenario: A rule forgets the later mail of a sender with a part of the subject
    When the owner adds the rule "Dependabot noise" to forget mail from "Notifications@Example.com" with "Dependabot" in the subject
    And "mail" has proposed the mail "m-1" as "p-1" titled "Bump the dependabot group" from "notifications@example.com"
    And "mail" has proposed the mail "m-2" as "p-2" titled "A real question" from "notifications@example.com"
    And the intake processes the waiting candidates
    Then the filter rules are: forget mail from notifications@example.com with "Dependabot" in the subject
    And the proposal "p-1" is decided forget: Dependabot noise
    And the proposal "p-2" is held: no filter rule applies, with the choices keep, forget

  Scenario: A rule by subject alone
    When the owner adds the rule "Receipts" to keep mail with "receipt" in the subject
    Then the filter rules are: keep mail proposed by mail with "receipt" in the subject

  Scenario: A rule is one action of whoever adds it
    When Claude adds the rule "Bank letters" to keep mail from "kh.hu"
    Then it is recorded as one action by Claude: add the filter rule: keep mail from @kh.hu
    And it changed 1 row
    And the filter rule "keep mail from @kh.hu" was made by claude at "2026-12-20T10:00:00Z" because "Bank letters"

  Scenario: A rule decides the held proposals it covers and leaves the rest held
    Given "mail" has proposed the mail "m-1" as "p-1" titled "Statement" from "service@kh.hu"
    And "mail" has proposed the mail "m-2" as "p-2" titled "Newsletter" from "news@example.org"
    And "recipes" has proposed the topic "soup" as "p-3" titled "Soup"
    And the intake processes the waiting candidates
    When the owner adds the rule "Bank letters" to keep mail from "kh.hu"
    Then it settled 1 held proposal
    And the proposal "p-1" is decided keep: Bank letters
    And the proposal "p-2" is held: no filter rule applies, with the choices keep, forget
    And the proposal "p-3" is held: no filter rule applies, with the choices keep, forget
    And there is 1 memory

  Scenario: A rule for another service leaves the held mail alone
    Given "mail" has proposed the mail "m-1" as "p-1" titled "Statement" from "service@kh.hu"
    And the intake processes the waiting candidates
    When the owner adds the rule "Recipes" to keep topics from "recipes"
    Then it settled 0 held proposals
    And the proposal "p-1" is held: no filter rule applies, with the choices keep, forget

  Scenario: Undoing the action takes the rule away
    Given the owner has the rule "Bank letters" to keep mail from "kh.hu"
    When the owner adds the rule "Receipts" to keep mail with "receipt" in the subject
    And the owner undoes the last action
    Then the filter rules are: keep mail from @kh.hu

  Scenario: An equal rule is refused, whatever its decision
    Given the owner has the rule "Bank letters" to keep mail from "kh.hu"
    When the owner adds the rule "Not their mail" to forget mail from "KH.hu"
    Then it is refused: the filter rule "keep mail from @kh.hu" exists already
    And the filter rules are: keep mail from @kh.hu
    And nothing is recorded

  Scenario: The same sender with another subject is another rule
    Given the owner has the rule "Bank letters" to keep mail from "kh.hu"
    And the time is "2026-12-20T11:00:00Z"
    When the owner adds the rule "Their ads" to forget mail from "kh.hu" with "offer" in the subject
    Then the filter rules are: keep mail from @kh.hu; forget mail from @kh.hu with "offer" in the subject

  Scenario: A sender that is no address or host is refused
    When the owner adds the rule "Bank letters" to keep mail from "kh"
    Then it is refused because sender "kh" is not an address (a@example.com) or a host (@example.com)
    And nothing is recorded

  Scenario: A rule without its reason is refused
    When the owner adds the rule "  " to keep mail from "kh.hu"
    Then it is refused because reason is empty
    And nothing is recorded
