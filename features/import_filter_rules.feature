Feature: Import filter rules
  In order to keep the mail rules I made in the standalone brain
  As the owner
  I want them imported as filter rules, exactly as they were

  Rules:
    - Each mail rule of the standalone brain becomes a filter rule of the mail service for mail: its id, maker and time are kept, and its reason says what it did ("the mail rule: keep mail from kh.hu").
    - All of them come in as one action of the system.
    - Nothing is imported when any of them is not right (an action that is not keep or forget, a sender that is no address or host, a maker or time that is no maker or time) or is a rule already there (the same id, or the same sender and subject), or the same as another in the file; every problem is told.
    - A dry run checks everything and records nothing.
    - The held mail the rules now decide is carried out.

  Background:
    Given the time is "2026-12-20T10:00:00Z"

  Scenario: Rules come in as they were
    Given the standalone brain's mail rules:
      | id                                   | action | sender              | subject    | made_by | made_at              |
      | 00000000-0000-7000-9000-000000000001 | keep   | kh.hu               |            | owner   | 2026-11-02T08:00:00Z |
      | 00000000-0000-7000-9000-000000000002 | forget | news@example.org    | Newsletter | claude  | 2026-11-03T09:30:00Z |
    When the system imports the rules
    Then it imported 2 filter rules
    And the filter rules are: keep mail from @kh.hu; forget mail from news@example.org with "Newsletter" in the subject
    And the filter rule "keep mail from @kh.hu" was made by owner at "2026-11-02T08:00:00Z" because "the mail rule: keep mail from kh.hu"
    And the filter rule "forget mail from news@example.org with "Newsletter" in the subject" was made by claude at "2026-11-03T09:30:00Z" because "the mail rule: forget mail from news@example.org with "Newsletter" in the subject"
    And it is recorded as one action by the system: Imported the standalone brain's mail rules
    And it changed 2 rows

  Scenario: Undoing the import takes the rules away
    Given the standalone brain's mail rules:
      | id                                   | action | sender | subject | made_by | made_at              |
      | 00000000-0000-7000-9000-000000000001 | keep   | kh.hu  |         | owner   | 2026-11-02T08:00:00Z |
    And the system imports the rules
    When the owner undoes the last action
    Then the filter rules are: none

  Scenario: One row that is not right refuses all of them
    Given the standalone brain's mail rules:
      | id                                   | action | sender | subject | made_by | made_at              |
      | 00000000-0000-7000-9000-000000000001 | keep   | kh.hu  |         | owner   | 2026-11-02T08:00:00Z |
      | 00000000-0000-7000-9000-000000000002 | delete | kh     |         | owner   | 2026-11-02T08:00:00Z |
    When the system imports the rules
    Then it is refused, saying: rules[1].action is not keep or forget
    And the filter rules are: none
    And nothing is recorded

  Scenario: A sender that is no address or host is told
    Given the standalone brain's mail rules:
      | id                                   | action | sender | subject | made_by | made_at              |
      | 00000000-0000-7000-9000-000000000001 | keep   | kh     |         | owner   | 2026-11-02T08:00:00Z |
    When the system imports the rules
    Then it is refused, saying: rules[0].sender "kh" is not an address (a@example.com) or a host (@example.com)

  Scenario: A rule that is there already refuses all of them
    Given the owner has the rule "Bank letters" to keep mail from "kh.hu"
    And the standalone brain's mail rules:
      | id                                   | action | sender           | subject | made_by | made_at              |
      | 00000000-0000-7000-9000-000000000001 | forget | news@example.org |         | owner   | 2026-11-02T08:00:00Z |
      | 00000000-0000-7000-9000-000000000002 | forget | KH.hu            |         | owner   | 2026-11-02T08:00:00Z |
    When the system imports the rules
    Then it is refused, saying: rules[1] is a rule kept already: keep mail from @kh.hu
    And the filter rules are: keep mail from @kh.hu
    And nothing is recorded

  Scenario: The same rule twice in the file is refused
    Given the standalone brain's mail rules:
      | id                                   | action | sender | subject | made_by | made_at              |
      | 00000000-0000-7000-9000-000000000001 | keep   | kh.hu  |         | owner   | 2026-11-02T08:00:00Z |
      | 00000000-0000-7000-9000-000000000002 | keep   | KH.hu  |         | owner   | 2026-11-02T08:00:00Z |
    When the system imports the rules
    Then it is refused, saying: rules[1] is the same rule as another in the file: keep mail from @kh.hu

  Scenario: A dry run records nothing
    Given the standalone brain's mail rules:
      | id                                   | action | sender | subject | made_by | made_at              |
      | 00000000-0000-7000-9000-000000000001 | keep   | kh.hu  |         | owner   | 2026-11-02T08:00:00Z |
    When the system checks the rules in a dry run
    Then it imported 1 filter rules
    And the filter rules are: none
    And nothing is recorded

  Scenario: The held mail the rules decide is carried out
    Given "mail" has proposed the mail "m-1" as "p-1" titled "Statement" from "service@kh.hu"
    And "mail" has proposed the mail "m-2" as "p-2" titled "Newsletter" from "news@example.org"
    And the intake processes the waiting candidates
    And the standalone brain's mail rules:
      | id                                   | action | sender | subject | made_by | made_at              |
      | 00000000-0000-7000-9000-000000000001 | keep   | kh.hu  |         | owner   | 2026-11-02T08:00:00Z |
    When the system imports the rules
    Then it settled 1 held proposal
    And the proposal "p-1" is decided keep: the mail rule: keep mail from kh.hu
    And the proposal "p-2" is held: no filter rule applies, with the choices keep, forget
