Feature: Propose records from a file
  In order to bring records of a service into the brain in one go
  As the system (the console command brain:propose)
  I want to propose every record of a file, for the worker to decide

  Rules:
    - The file has one JSON object a line, each a proposal as GraphQL takes it: enum values by their GraphQL names (OBSERVED, ACTIVITY), the source as service and recordId.
    - Each line is proposed as a proposal is; a line already proposed with the same contents is already there. The command never runs the intake itself: the worker decides each proposal, one intake at a time.
    - A line that is refused (with its line number and why) does not stop the others; the command then fails.
    - A dry run checks and classifies every line and writes nothing.

  Scenario: A file proposes its records, and the worker decides them
    Given a file of proposals with the lines:
      """
      {"proposalId": "p-1", "source": {"service": "activities", "recordId": "ride-1"}, "change": "OBSERVED", "kind": "ACTIVITY", "title": "Morning ride", "properties": {"sport": "cycling"}}
      {"proposalId": "p-2", "source": {"service": "mail", "recordId": "m-1"}, "change": "OBSERVED", "kind": "MAIL", "title": "Your invoice", "properties": {"from": {"address": "billing@example.com"}}}
      """
    When the command proposes the file
    Then the command succeeds, saying:
      """
      Proposed 2, already there 0, refused 0. The worker decides them: read each with brainProposal, or the review pile.
      """
    And the intake processes the waiting candidates
    And there is an activity "Morning ride" made by the system, proposed by activities, holding "hub://activities/ride-1"
    And the proposal "p-2" is held: no filter rule applies, with the choices keep, forget

  Scenario: The same file again proposes nothing new
    Given a file of proposals with the lines:
      """
      {"proposalId": "p-1", "source": {"service": "activities", "recordId": "ride-1"}, "change": "OBSERVED", "kind": "ACTIVITY", "title": "Morning ride", "properties": {"sport": "cycling"}}
      """
    And the command proposes the file
    When the command proposes the file
    Then the command succeeds, saying:
      """
      Proposed 0, already there 1, refused 0. The worker decides them: read each with brainProposal, or the review pile.
      """
    And the intake processes the waiting candidates
    And there is 1 memory

  Scenario: A line that is refused does not stop the others
    Given a file of proposals with the lines:
      """
      {"proposalId": "p-1", "source": {"service": "activities", "recordId": "ride-1"}, "change": "OBSERVED", "kind": "ACTIVITY", "title": "Morning ride", "properties": {"sport": "cycling"}}
      this is not JSON

      {"proposalId": "p-3", "source": {"service": "activities", "recordId": "ride-3"}, "change": "OBSERVED", "kind": "ACTIVITY", "title": "No sport"}
      {"proposalId": "p-4", "source": {"service": "activities", "recordId": "ride-4"}, "change": "OBSERVED", "kind": "ACTIVITY", "title": "Evening ride", "properties": {"sport": "cycling"}}
      """
    When the command proposes the file
    Then the command fails, saying:
      """
      Proposed 2, already there 0, refused 2. The worker decides them: read each with brainProposal, or the review pile.
      line 2 is no JSON: Syntax error
      line 4: properties of an activity need its sport
      """
    And the intake processes the waiting candidates
    And there are 2 memories

  Scenario: A proposal id used before with other contents is refused
    Given a file of proposals with the lines:
      """
      {"proposalId": "p-1", "source": {"service": "activities", "recordId": "ride-1"}, "change": "OBSERVED", "kind": "ACTIVITY", "title": "Morning ride", "properties": {"sport": "cycling"}}
      """
    And the command proposes the file
    And a file of proposals with the lines:
      """
      {"proposalId": "p-1", "source": {"service": "activities", "recordId": "ride-1"}, "change": "OBSERVED", "kind": "ACTIVITY", "title": "Evening ride", "properties": {"sport": "cycling"}}
      """
    When the command proposes the file
    Then the command fails, saying:
      """
      Proposed 0, already there 0, refused 1. The worker decides them: read each with brainProposal, or the review pile.
      line 1: the proposal id "p-1" was already used with other contents
      """

  Scenario: A dry run writes nothing
    Given a file of proposals with the lines:
      """
      {"proposalId": "p-1", "source": {"service": "activities", "recordId": "ride-1"}, "change": "OBSERVED", "kind": "ACTIVITY", "title": "Morning ride", "properties": {"sport": "cycling"}}
      {"proposalId": "p-2", "source": {"service": "mail", "recordId": "m-1"}, "change": "OBSERVED", "kind": "MAIL", "title": "Your invoice", "properties": {"from": {"address": "billing@example.com"}}}
      """
    When the command checks the file with a dry run
    Then the command succeeds, saying:
      """
      Dry run, nothing written: 2 lines checked; they would end: 1 kept, 1 held.
      """
    And nothing was proposed as "p-1"
    And nothing was proposed as "p-2"
    And there are 0 memories
