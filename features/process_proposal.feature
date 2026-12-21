Feature: Process a received proposal
  In order to remember what a service proposes as soon as it arrives
  As the brain's worker
  I want the intake to run for the proposal an event announces

  Rules:
    - The proposal's candidate is decided and carried out when it is still waiting.
    - One decided already (the event came twice, or a pass over the waiting candidates took it) is left as it is: a proposal gives one memory.
    - A proposal the brain does not have changes nothing.

  Scenario: A received proposal is kept
    Given "activities" has proposed the activity "ride-1" as "p-1" titled "Morning ride"
    When the brain handles the received proposal "p-1"
    Then the intake says "1 in: 1 kept"
    And there is an activity "Morning ride" made by the system, proposed by activities, holding "hub://activities/ride-1"

  Scenario: The same proposal delivered twice gives one memory
    Given "activities" has proposed the activity "ride-1" as "p-1" titled "Morning ride"
    And "activities" has proposed the activity "ride-1" as "p-1" titled "Morning ride"
    And the brain handles the received proposal "p-1"
    When the brain handles the received proposal "p-1"
    Then the intake says "nothing waiting"
    And there is 1 memory

  Scenario: A proposal a pass has decided already is left alone
    Given "activities" has proposed the activity "ride-1" as "p-1" titled "Morning ride"
    And the intake processes the waiting candidates
    When the brain handles the received proposal "p-1"
    Then the intake says "nothing waiting"
    And nothing is recorded

  Scenario: A proposal nobody made changes nothing
    When the brain handles the received proposal "p-9"
    Then the intake says "nothing waiting"
    And there are 0 memories
