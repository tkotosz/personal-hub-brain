Feature: Remove a reference
  In order to drop a reference that points to the wrong place
  As the owner or Claude
  I want to remove a reference

  Rules:
    - The reference is removed from its memory, as one action of whoever removed it.
    - The reference by which a memory's leading service finds it (an activity's hub://activities/ one) stays: without it, the service's next change would make the memory again. It is marked gone when the service deletes the record.

  Scenario: A reference is removed
    Given the owner has a note called "Afternoon Ride"
    And "Afternoon Ride" has the reference "https://example.com/wrong-ride"
    When the owner removes the reference "https://example.com/wrong-ride"
    Then "Afternoon Ride" has no references
    And it is recorded as one action by the owner: remove the reference https://example.com/wrong-ride from "Afternoon Ride"

  Scenario: The leading service's reference stays
    Given the owner has a cycling activity called "Evening Ride"
    And "Evening Ride" has the reference "hub://activities/123"
    When the owner removes the reference "hub://activities/123"
    Then it is refused: the activities service finds "Evening Ride" by "hub://activities/123"
    And the references of "Evening Ride" are "hub://activities/123"

  Scenario: Another reference of an activity can be removed
    Given the owner has a cycling activity called "Evening Ride"
    And "Evening Ride" has the reference "hub://activities/123"
    And "Evening Ride" has the reference "https://example.com/ride"
    When the owner removes the reference "https://example.com/ride"
    Then the references of "Evening Ride" are "hub://activities/123"

  Scenario: A reference that doesn't exist can't be removed
    When the owner removes a reference that doesn't exist
    Then it is refused: there is no such reference
