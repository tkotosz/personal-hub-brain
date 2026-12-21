Feature: List filter rules
  In order to see how my services' proposals are sorted
  As the owner or Claude
  I want to list the filter rules

  Rules:
    - The rules are listed newest first, with who made them and when.
    - Asking for one service lists only its rules.

  Scenario: The newest rule comes first
    Given the time is "2026-12-20T10:00:00Z"
    And the owner has the rule "Bank letters" to keep mail from "kh.hu"
    And the time is "2026-12-20T11:00:00Z"
    And the owner has the rule "Their ads" to forget mail from "kh.hu" with "offer" in the subject
    And the time is "2026-12-20T12:00:00Z"
    And the owner has the rule "Recipes" to keep topics from "recipes"
    When the owner lists the filter rules
    Then the listed filter rules are: keep topic proposed by recipes; forget mail from @kh.hu with "offer" in the subject; keep mail from @kh.hu

  Scenario: The rules of one service
    Given the owner has the rule "Bank letters" to keep mail from "kh.hu"
    And the owner has the rule "Recipes" to keep topics from "recipes"
    When the owner lists the filter rules of "recipes"
    Then the listed filter rules are: keep topic proposed by recipes

  Scenario: No rules
    When the owner lists the filter rules
    Then the listed filter rules are: none
