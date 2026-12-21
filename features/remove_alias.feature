Feature: Remove an alias
  In order to stop finding a memory by a name that no longer fits
  As the owner or Claude
  I want to remove an alias

  Rules:
    - The alias is removed from its memory, as one action of whoever removed it.

  Scenario: An alias is removed
    Given the owner has a note called "Afternoon Ride, 84 km"
    And "Afternoon Ride, 84 km" is also known as "the Balaton loop"
    When the owner removes the alias "the Balaton loop"
    Then "Afternoon Ride, 84 km" is no longer called "the Balaton loop"
    And it is recorded as one action by the owner: remove the alias "the Balaton loop" from "Afternoon Ride, 84 km"

  Scenario: An alias that doesn't exist can't be removed
    When the owner removes an alias that doesn't exist
    Then it is refused: there is no such alias
