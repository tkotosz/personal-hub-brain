Feature: Add an alias
  In order to find a memory by the name I use for it
  As the owner or Claude
  I want to give it other names of the brain's own

  Rules:
    - An alias lives only in the brain; the memory's title stays as it is.
    - A memory has each alias once, whatever the letters' case; other memories may have the same alias.

  Background:
    Given the owner has a note called "Afternoon Ride, 84 km"

  Scenario: A memory gets an alias
    When the owner also calls "Afternoon Ride, 84 km" "the Balaton loop"
    Then "Afternoon Ride, 84 km" is also called "the Balaton loop"
    And "Afternoon Ride, 84 km" is called "Afternoon Ride, 84 km"
    And it is recorded as one action by the owner: add the alias "the Balaton loop" to "Afternoon Ride, 84 km"

  Scenario: A memory has each alias once
    Given "Afternoon Ride, 84 km" is also known as "the Balaton loop"
    When the owner also calls "Afternoon Ride, 84 km" "The Balaton Loop"
    Then it is refused: "Afternoon Ride, 84 km" is already called "The Balaton Loop"

  Scenario: Other memories may have the same alias
    Given "Afternoon Ride, 84 km" is also known as "the Balaton loop"
    And the owner has a note called "Morning Ride, 83 km"
    When the owner also calls "Morning Ride, 83 km" "the Balaton loop"
    Then "Morning Ride, 83 km" is also called "the Balaton loop"
