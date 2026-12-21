Feature: Change a memory
  In order to keep a memory right
  As the owner or Claude
  I want to change its fields

  Rules:
    - Only the fields named change; the rest stay as they are. An empty value empties a field.
    - A memory's kind never changes.
    - Nothing is recorded when nothing differs.
    - A deleted memory doesn't change until it is restored.
    - The change is one action of whoever made it, saying the memory (by its title before the change) and the fields changed.
    - On a memory holding a reference of its kind's leading service (the activities service, for activities), the owner and Claude can't change what that service fills: the title, when and where it happened. Its other fields change as any other's. The system can.

  Background:
    Given the owner has a note called "Bike service"

  Scenario: A memory is renamed
    When the owner renames "Bike service" to "Bike service at Kerékpárszerviz"
    Then "Bike service" is called "Bike service at Kerékpárszerviz"
    And it is recorded as one action by the owner: change note "Bike service": title

  Scenario: A field is set and emptied
    When the owner sets the why of "Bike service" to "the chain was loose"
    Then the why of "Bike service" is "the chain was loose"
    When the owner empties the why of "Bike service"
    Then "Bike service" has no why any more

  Scenario: Nothing is recorded when nothing differs
    When the owner renames "Bike service" to "Bike service"
    Then nothing is recorded

  Scenario: The kind can't change
    When the owner sets the kind of "Bike service" to "topic"
    Then it is refused because kind is not a field that can be set: title, why, applies_when, origin, origin_memory, evidence, happened_from, happened_to, happened_in, happened_shape, recorded_in, recorded_shape, properties

  Scenario: A deleted memory doesn't change
    Given "Bike service" has been deleted
    When the owner renames "Bike service" to "Something else"
    Then it is refused: "Bike service" is deleted

  Scenario: A memory that doesn't exist can't be changed
    When the owner renames a memory that doesn't exist
    Then it is refused: there is no such memory

  Scenario: A field the leading service fills can't be changed
    Given the owner has a cycling activity called "Morning Ride"
    And "Morning Ride" has the reference "hub://activities/1"
    When the owner renames "Morning Ride" to "Balaton loop"
    Then the change is refused: This activity's title follows the activities service: change it there, or add an alias.
    And "Morning Ride" is called "Morning Ride"
    When the owner sets the happened_from of "Morning Ride" to "2026-12-19T07:00:00Z"
    Then the change is refused: This activity's time follows the activities service: change it there.

  Scenario: The other fields of a memory a service leads can be changed
    Given the owner has a cycling activity called "Morning Ride"
    And "Morning Ride" has the reference "hub://activities/1"
    When the owner sets the why of "Morning Ride" to "the first ride of winter"
    Then the why of "Morning Ride" is "the first ride of winter"

  Scenario: The system can change what the leading service fills
    Given the owner has a cycling activity called "Morning Ride"
    And "Morning Ride" has the reference "hub://activities/1"
    When the system renames "Morning Ride" to "Balaton loop"
    Then "Morning Ride" is called "Balaton loop"

  Scenario: Without its leading service's reference, an activity changes freely
    Given the owner has a cycling activity called "Old ride"
    When the owner renames "Old ride" to "The old ride"
    Then "Old ride" is called "The old ride"

  Scenario: A reference of another service doesn't lock
    Given the owner has a cycling activity called "Old ride"
    And "Old ride" has the reference "hub://mail/1"
    When the owner renames "Old ride" to "The old ride"
    Then "Old ride" is called "The old ride"
