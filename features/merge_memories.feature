Feature: Merge memories
  In order to have one memory of one thing
  As the owner or Claude
  I want to merge a memory into another that is the same thing

  Rules:
    - Everything the memory merged holds moves to the memory kept: its notes, references, aliases and links; memories pointing at it point at the memory kept.
    - The memory kept keeps its fields; those it lacks it takes from the memory merged (why, when it applies, when and where it happened, its shape, properties it has none of).
    - A link between the two goes. A link the memory kept has already is not doubled; of a confirmed and a proposed one, the confirmed one stays. An alias it has already is not doubled.
    - The memory merged is deleted and leads to the memory kept (merged_into); only a merge makes that link.
    - Of two activities, the one the activities service leads is kept, its fields still following the service. Two that the activities service both leads are two rides, not one.
    - Two memories of one kind and one mind are merged, neither of them deleted, and a memory not with itself.
    - A preview says what the merge would do and changes nothing.
    - A merge is one action: undoing it brings both back as they were.

  Background:
    Given the owner has a note called "Water meter"
    And the owner has a note called "Vízóra"

  Scenario: Everything the memory merged holds moves
    Given "Vízóra" has the note "123.45 m³"
    And "Vízóra" has the reference "https://example.com/meter-photo"
    And "Vízóra" is also known as "The meter"
    And the owner has a topic called "The flat"
    And "Vízóra" has been linked part_of to "The flat"
    When the owner merges "Vízóra" into "Water meter"
    Then the notes of "Water meter" are, oldest first:
      | text      | by    |
      | 123.45 m³ | owner |
    And the references of "Water meter" are "https://example.com/meter-photo"
    And "Water meter" is also called "The meter"
    And "Water meter" is linked part_of to "The flat", confirmed
    And "Vízóra" is deleted
    And "Vízóra" is linked merged_into to "Water meter", confirmed
    And it says it moves 1 notes, 1 references, 1 aliases and 1 links
    And it is recorded as one action by the owner: merge note "Vízóra" into "Water meter"

  Scenario: Claude merges too
    When Claude merges "Vízóra" into "Water meter"
    Then "Vízóra" is deleted
    And it is recorded as one action by Claude: merge note "Vízóra" into "Water meter"

  Scenario: The memory kept keeps its fields and fills those it lacks
    Given the owner has a note called "Meter reading", kept because "the bills need it"
    And the owner has a note called "Óraállás", kept because "the landlord asks"
    And "Óraállás" applies when "a bill arrives"
    When the owner merges "Óraállás" into "Meter reading"
    Then "Meter reading" is called "Meter reading"
    And "Meter reading" is kept because "the bills need it", applying when "a bill arrives"
    And it says "Meter reading" fills: applies_when

  Scenario: Memories pointing at the memory merged point at the memory kept
    Given the owner has a place called "Örs vezér tere"
    And the owner has a place called "Örs"
    And the owner has a note called "Bought a lamp" that happened in "Örs"
    When the owner merges "Örs" into "Örs vezér tere"
    Then "Bought a lamp" happened in "Örs vezér tere"
    And it says 1 other memories point at it now

  Scenario: A link between the two goes
    Given "Vízóra" has been linked related to "Water meter"
    When the owner merges "Vízóra" into "Water meter"
    Then "Vízóra" is no longer linked related to "Water meter"
    And it says it drops:
      | dropped                      |
      | link related between the two |

  Scenario: A link the memory kept has already is not doubled
    Given the owner has a topic called "The flat"
    And "Vízóra" has been linked part_of to "The flat"
    And "Water meter" has been linked part_of to "The flat"
    When the owner merges "Vízóra" into "Water meter"
    Then "Vízóra" is no longer linked part_of to "The flat"
    And "Water meter" is linked part_of to "The flat", confirmed
    And it says it drops:
      | dropped                                               |
      | link part_of "The flat": "Water meter" has it already |

  Scenario: Of a confirmed and a proposed link, the confirmed one stays
    Given the owner has a topic called "The flat"
    And the system proposes linking "Water meter" part_of to "The flat"
    And "Vízóra" has been linked part_of to "The flat"
    When the owner merges "Vízóra" into "Water meter"
    Then "Water meter" is linked part_of to "The flat", confirmed

  Scenario: An alias the memory kept has already is not doubled
    Given "Water meter" is also known as "The meter"
    And "Vízóra" is also known as "the meter"
    When the owner merges "Vízóra" into "Water meter"
    Then "Water meter" is also called "The meter"
    And it says it moves 0 notes, 0 references, 0 aliases and 0 links

  Scenario: The activity the activities service leads is kept, its time still the service's
    Given the owner has a cycling activity called "Morning Ride", starting at "2026-12-19T09:00:00Z"
    And "Morning Ride" has the reference "hub://activities/1"
    And the owner has a cycling activity called "Morning trip", starting at "2026-12-19T08:30:00Z"
    And "Morning trip" has the reference "https://ridewithgps.com/trips/5"
    When the owner merges "Morning trip" into "Morning Ride"
    Then "Morning Ride" holds the references hub://activities/1, https://ridewithgps.com/trips/5
    And "Morning Ride" happened from "2026-12-19T09:00:00Z"
    And it says "Morning Ride" fills: nothing

  Scenario: An activity no service leads takes the time it lacks
    Given the owner has a cycling activity called "Commute"
    And the owner has a cycling activity called "Commute trip", starting at "2026-12-19T08:30:00Z"
    And "Commute trip" has the reference "https://ridewithgps.com/trips/5"
    When the owner merges "Commute trip" into "Commute"
    Then "Commute" happened from "2026-12-19T08:30:00Z"
    And it says "Commute" fills: time

  Scenario: The activity the activities service leads is the one to keep
    Given the owner has a cycling activity called "Morning Ride"
    And "Morning Ride" has the reference "hub://activities/1"
    And the owner has a cycling activity called "Morning trip", starting at "2026-12-19T08:30:00Z"
    And "Morning trip" has the reference "https://ridewithgps.com/trips/5"
    When the owner merges "Morning Ride" into "Morning trip"
    Then it is refused: keep "Morning Ride", which activities leads
    And nothing is recorded

  Scenario: Two activities the activities service leads are two rides
    Given the owner has a cycling activity called "Morning Ride"
    And "Morning Ride" has the reference "hub://activities/1"
    And the owner has a cycling activity called "Evening Ride"
    And "Evening Ride" has the reference "hub://activities/2"
    When the owner merges "Evening Ride" into "Morning Ride"
    Then it is refused: both are led by activities
    And nothing is recorded

  Scenario: A memory isn't merged into itself
    When the owner merges "Water meter" into "Water meter"
    Then it is refused: a memory isn't merged into itself

  Scenario: Two kinds are not merged
    Given the owner has a topic called "Meters"
    When the owner merges "Meters" into "Water meter"
    Then it is refused: a note and a topic are two kinds

  Scenario: Two minds are not merged
    Given Claude has a note called "Read the meter monthly"
    When the owner merges "Read the meter monthly" into "Water meter"
    Then it is refused: the two are in two minds

  Scenario: A deleted memory is not merged
    Given "Vízóra" has been deleted
    When the owner merges "Vízóra" into "Water meter"
    Then it is refused: "Vízóra" is deleted

  Scenario: A preview changes nothing
    Given "Vízóra" has the note "123.45 m³"
    When the owner previews merging "Vízóra" into "Water meter"
    Then it says it moves 1 notes, 0 references, 0 aliases and 0 links
    And nothing is recorded
    And "Vízóra" is not deleted

  Scenario: Undoing a merge brings both back
    Given "Vízóra" has the note "123.45 m³"
    And the owner merged "Vízóra" into "Water meter"
    When the owner undoes the last action
    Then "Vízóra" is not deleted
    And the notes of "Vízóra" are, oldest first:
      | text      | by    |
      | 123.45 m³ | owner |
    And "Water meter" has no notes
    And "Vízóra" is no longer linked merged_into to "Water meter"
