Feature: Remove a filter rule
  In order to stop sorting what my services propose a way I no longer want
  As the owner or Claude
  I want to remove a filter rule

  Rules:
    - Removing a rule is one action, and undoing it brings the rule back as it was.
    - What the rule decided before stays decided; held proposals are not touched.
    - Later proposals are no longer decided by it.

  Background:
    Given the time is "2026-12-20T10:00:00Z"

  Scenario: A removed rule no longer decides later mail
    Given the owner has the rule "Bank letters" to keep mail from "kh.hu"
    When the owner removes the filter rule "keep mail from @kh.hu"
    And "mail" has proposed the mail "m-1" as "p-1" titled "Statement" from "service@kh.hu"
    And the intake processes the waiting candidates
    Then the filter rules are: none
    And the proposal "p-1" is held: no filter rule applies, with the choices keep, forget

  Scenario: Removing is one action and settles nothing
    Given the owner has the rule "Bank letters" to keep mail from "kh.hu"
    When the owner removes the filter rule "keep mail from @kh.hu"
    Then it is recorded as one action by the owner: remove the filter rule: keep mail from @kh.hu
    And it changed 1 row
    And it settled 0 held proposals

  Scenario: What the rule decided stays decided
    Given the owner has the rule "Bank letters" to keep mail from "kh.hu"
    And "mail" has proposed the mail "m-1" as "p-1" titled "Statement" from "service@kh.hu"
    And the intake processes the waiting candidates
    When the owner removes the filter rule "keep mail from @kh.hu"
    Then the proposal "p-1" is decided keep: Bank letters
    And there is 1 memory

  Scenario: Undoing the action brings the rule back
    Given the owner has the rule "Bank letters" to keep mail from "kh.hu"
    And the owner removes the filter rule "keep mail from @kh.hu"
    When the owner undoes the last action
    And "mail" has proposed the mail "m-1" as "p-1" titled "Statement" from "service@kh.hu"
    And the intake processes the waiting candidates
    Then the filter rules are: keep mail from @kh.hu
    And the filter rule "keep mail from @kh.hu" was made by owner at "2026-12-20T10:00:00Z" because "Bank letters"
    And the proposal "p-1" is decided keep: Bank letters

  Scenario: A rule that doesn't exist
    When the owner removes a filter rule that doesn't exist
    Then it is refused: there is no such filter rule
    And nothing is recorded
