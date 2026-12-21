Feature: Dry run a proposal
  In order to know what the intake would do before a record is proposed
  As the owner (or Claude)
  I want to try a proposal and see its decision, with nothing written

  Rules:
    - The proposal is checked exactly as a real one is, then classified by the intake as it would be now: the outcome, the reasons, the memory it acts on, and for a hold the choices.
    - Nothing is kept, announced or recorded.

  Scenario: An activity would be kept
    When the activity "ride-1" of "activities" is tried as "p-1" titled "Morning ride"
    Then the dry run says keep: every activity is kept
    And nothing was proposed as "p-1"
    And nothing is recorded

  Scenario: A record a memory holds already would update it
    Given "activities" has proposed the activity "ride-1" as "p-1" titled "Morning ride"
    And the intake processes the waiting candidates
    When the activity "ride-1" of "activities" is tried as "p-2" titled "Balaton loop"
    Then the dry run says update: a memory already holds hub://activities/ride-1
    And the dry run acts on the memory holding "hub://activities/ride-1"
    And nothing was proposed as "p-2"
    And the memory holding "hub://activities/ride-1" is called "Morning ride"

  Scenario: A mail no rule covers would be held
    When the mail "m-1" of "mail" is tried as "p-1" titled "Your invoice" from "billing@example.com"
    Then the dry run says hold: no filter rule applies
    And the dry run offers the choices "0 keep, 1 forget"
    And nothing was proposed as "p-1"

  Scenario: A mail a filter rule covers would be decided by it
    Given the owner has the rule "bills are kept" to keep mail from "billing@example.com"
    When the mail "m-1" of "mail" is tried as "p-1" titled "Your invoice" from "billing@example.com"
    Then the dry run says keep: bills are kept

  Scenario: A proposal that would be refused is refused
    When an activity without a sport of "activities" is tried as "p-1"
    Then it is refused because properties of an activity need its sport

  Scenario: A kind another service leads is refused
    When the activity "ride-1" of "notes" is tried as "p-1" titled "Morning ride"
    Then it is refused because kind activity memories are proposed only by the activities service
