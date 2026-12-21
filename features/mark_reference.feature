Feature: Mark a reference
  In order to know which data is no longer there
  As the system or Claude
  I want to mark a reference gone (its service deleted it) or broken (it no longer opens)

  Rules:
    - A mark says since when; a reference marked already keeps its first moment.
    - The memory is kept, whatever happened to its data.

  Background:
    Given the owner has a note called "Afternoon Ride"
    And "Afternoon Ride" has the reference "hub://activities/9"

  Scenario: A reference is marked gone
    When the system marks the reference "hub://activities/9" gone since "2026-12-01T10:00:00Z"
    Then the reference "hub://activities/9" is gone since "2026-12-01T10:00:00Z"
    And "Afternoon Ride" is not deleted
    And it is recorded as one action by the system: mark the reference hub://activities/9 gone

  Scenario: A reference marked already keeps its first moment
    Given the system marks the reference "hub://activities/9" broken since "2026-12-01T10:00:00Z"
    When the system marks the reference "hub://activities/9" broken since "2026-12-15T10:00:00Z"
    Then the reference "hub://activities/9" is broken since "2026-12-01T10:00:00Z"
    And nothing is recorded

  Scenario: Only gone and broken are marks
    When the system marks the reference "hub://activities/9" lost since "2026-12-01T10:00:00Z"
    Then it is refused because mark is not gone or broken
