Feature: Add a reference
  In order to know where a memory's data lives
  As the owner, Claude or the system
  I want to add references to a memory

  Rules:
    - A reference is an address that says where the data lives (hub://activities/123, hub://files/<id>, or a web address), with a small copy of what recall needs.
    - An address belongs to one memory at most, of those the caller reaches.
    - A deleted memory gets no references.

  Background:
    Given the owner has a note called "Afternoon Ride"

  Scenario: A reference is added
    When the system adds the reference "hub://activities/123" to "Afternoon Ride"
    Then the references of "Afternoon Ride" are "hub://activities/123"
    And it is recorded as one action by the system: add the reference hub://activities/123 to "Afternoon Ride"

  Scenario: An address belongs to one memory at most
    Given "Afternoon Ride" has the reference "hub://activities/123"
    And Claude has a note called "A ride Claude knows of"
    When the system adds the reference "hub://activities/123" to "A ride Claude knows of"
    Then it is refused: "hub://activities/123" is already a reference of "Afternoon Ride"

  Scenario: An address without a scheme is refused
    When the system adds the reference "activity 123" to "Afternoon Ride"
    Then it is refused because address is not an address

  Scenario: A deleted memory gets no reference
    Given "Afternoon Ride" has been deleted
    When the system adds the reference "hub://activities/123" to "Afternoon Ride"
    Then it is refused: "Afternoon Ride" is deleted
