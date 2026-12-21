Feature: Propose a memory
  In order to have a record of a hub service remembered
  As a hub service (through an automation)
  I want to propose the record as a memory and get a receipt

  Rules:
    - A proposal names the hub service that has the record and the record's id there; its reference is hub://<service>/<recordId>. Two services' records never meet, even with the same record id.
    - A service is named with lowercase letters, digits and -; the record id and the proposal id are not empty and at most 200 characters.
    - An observed record has a kind, a title (left out or empty: "(no title)", at most 500 characters), and when it happened, its shape and properties as a memory of that kind has them.
    - A deleted record needs only its identity: its kind and its source.
    - A kind a hub service leads (an activity, a mail) is proposed only by that service.
    - A proposal waits for the intake as a candidate, and the brain announces that it received it.
    - The same proposal id with the same contents is a retry: it gives the first receipt and records nothing. With other contents it is refused.

  Scenario: A new proposal waits
    When "activities" proposes the activity "ride-1" as "p-1" titled "Morning ride"
    Then the receipt of "p-1" is for "hub://activities/ride-1", observed, titled "Morning ride"
    And the proposal "p-1" is waiting
    And the brain announces that it received "p-1"

  Scenario: The same proposal twice is one candidate
    When "activities" proposes the activity "ride-1" as "p-1" titled "Morning ride"
    And "activities" proposes the activity "ride-1" as "p-1" titled "Morning ride"
    Then both proposals gave the same receipt
    And there is 1 candidate
    And the brain announces 1 proposal received

  Scenario: The same proposal id with other contents is refused
    When "activities" proposes the activity "ride-1" as "p-1" titled "Morning ride"
    And "activities" proposes the activity "ride-1" as "p-1" titled "Evening ride"
    Then it is refused: the proposal id "p-1" was already used with other contents
    And there is 1 candidate
    And the receipt of "p-1" is for "hub://activities/ride-1", observed, titled "Morning ride"

  Scenario: A deletion needs only its identity
    When "activities" proposes deleting the activity "ride-1" as "p-2"
    Then the receipt of "p-2" is for "hub://activities/ride-1", deleted, titled "(no title)"
    And the proposal "p-2" is waiting

  Scenario: An activity is proposed only by the activities service
    When "mail" proposes the activity "ride-1" as "p-3" titled "Morning ride"
    Then it is refused because kind activity memories are proposed only by the activities service
    And there are 0 candidates
    And the brain announces nothing about proposals

  Scenario: A mail is proposed only by the mail service
    When "activities" proposes the mail "m-1" as "p-4" titled "Receipt"
    Then it is refused because kind mail memories are proposed only by the mail service
    And there are 0 candidates

  Scenario: Two services with the same record id are two candidates
    When "notes" proposes the note "7" as "p-5" titled "Water meter"
    And "inventory" proposes the note "7" as "p-6" titled "Water meter"
    Then there are 2 candidates
    And the receipt of "p-5" is for "hub://notes/7", observed, titled "Water meter"
    And the receipt of "p-6" is for "hub://inventory/7", observed, titled "Water meter"

  Scenario: A missing title becomes "(no title)"
    When "notes" proposes the note "8" as "p-7" without a title
    Then the receipt of "p-7" is for "hub://notes/8", observed, titled "(no title)"

  Scenario: An observed activity needs its sport
    When "activities" proposes the activity "ride-2" as "p-8" titled "Evening ride" with the properties '{"distance_m": 1000}'
    Then it is refused because properties of an activity need its sport
    And there are 0 candidates

  Scenario: A service is named with lowercase letters, digits and -
    When "My Service" proposes the note "1" as "p-9" titled "Water meter"
    Then it is refused because service is not the name of a hub service
    And there are 0 candidates

  Scenario: A title is at most 500 characters
    When "notes" proposes the note "9" as "p-10" with a title of 501 characters
    Then it is refused because title is longer than 500 characters
