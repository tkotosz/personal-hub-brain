Feature: Answer a proposal
  In order to settle what the intake could not decide
  As the owner (or Claude, or an automation)
  I want to answer a held proposal with one of its choices

  Rules:
    - Only a held proposal is answered; the answer is the index of one of its choices.
    - The chosen decision is carried out at once, as one action by whoever answers: "answered:" and the choice's reasons. The proposal is decided with the choice's reasons and who answered.
    - An answer to a held mail may also be remembered as a filter rule, by its sender or its domain, maybe for subjects holding a text. Only a mail with a sender answered keep or forget is remembered, and the text must be in this mail's subject.
    - The subject is not empty and at most 200 characters, and needs the sender or the domain to go with.

  Background:
    Given "mail" has proposed the mail "m-1" as "p-1" titled "Your invoice" from "billing@example.com"
    And "activities" has proposed the activity "ride-1" as "p-2" titled "Morning ride"
    And the intake processes the waiting candidates

  Scenario: Keeping a held mail makes its memory, an action by the owner
    When the owner answers the proposal "p-1" with the choice 0
    Then the answer says the proposal "p-1" is decided keep
    And there is a mail "Your invoice" made by the system, proposed by mail, holding "hub://mail/m-1"
    And the proposal "p-1" is decided keep: kept by choice; answered by owner
    And it is recorded as one action by the owner: answered: kept by choice
    And the action was made in the context "proposal p-1"

  Scenario: Claude's answer is Claude's action
    When Claude answers the proposal "p-1" with the choice 0
    Then it is recorded as one action by Claude: answered: kept by choice

  Scenario: Forgetting a held mail stores nothing
    When the owner answers the proposal "p-1" with the choice 1
    Then the answer says the proposal "p-1" is decided forget
    And no memory holds "hub://mail/m-1"
    And the proposal "p-1" is decided forget: forgotten by choice; answered by owner
    And nothing is recorded

  Scenario: A proposal that is not held is refused
    When the owner answers the proposal "p-2" with the choice 0
    Then it is refused: the proposal "p-2" is not held, it is decided

  Scenario: A proposal answered twice is refused the second time
    Given the owner answers the proposal "p-1" with the choice 1
    When the owner answers the proposal "p-1" with the choice 0
    Then it is refused: the proposal "p-1" is not held, it is decided

  Scenario: A proposal nothing was proposed under is not found
    When the owner answers the proposal "p-9" with the choice 0
    Then it is refused: there is no such proposal

  Scenario Outline: A choice the proposal does not have is refused
    When the owner answers the proposal "p-1" with the choice <choice>
    Then it is refused: the proposal has no choice <choice>, it has 2
    And the proposal "p-1" is still held

    Examples:
      | choice |
      | 2      |
      | -1     |

  Scenario: Remembering a keep by sender adds the rule, and it settles the sender's other held mail
    Given "mail" has proposed the mail "m-3" as "p-3" titled "Second invoice" from "billing@example.com"
    And the intake processes the waiting candidates
    When the owner answers the proposal "p-1" with the choice 0, remembering the sender
    Then the answer says the proposal "p-1" is decided keep
    And the answer remembers a rule and settled 1
    And the filter rules are: keep mail from billing@example.com
    And the proposal "p-3" is decided keep: remembered from an answer: keep mail from billing@example.com

  Scenario: A text of the subject goes with the rule, by domain
    When the owner answers the proposal "p-1" with the choice 0, remembering the domain for subjects holding "invoice"
    Then the answer says the proposal "p-1" is decided keep
    And the filter rules are: keep mail from @example.com with "invoice" in the subject

  Scenario: A long subject still remembers its rule
    Given "mail" has proposed the mail "m-5" as "p-5" titled "Quarterly water meter reading report for the flat on the second floor of the old building near the market square, sent every three months to all the owners and tenants together" from "reports@example.com"
    And the intake processes the waiting candidates
    When the owner answers the proposal "p-5" with the choice 0, remembering the sender for subjects holding "Quarterly water meter reading report for the flat on the second floor of the old building near the market square, sent every three months to all the owners and tenants together"
    Then the answer says the proposal "p-5" is decided keep
    And the answer remembers a rule and settled 0

  Scenario: Remembering the answer to something that is not a mail is refused
    Given the memory holding "hub://activities/ride-1" is called "Morning ride" in this scenario
    And "Morning ride" has been deleted
    And "activities" has proposed the activity "ride-1" as "p-4" titled "Back again"
    And the intake processes the waiting candidates
    When the owner answers the proposal "p-4" with the choice 0, remembering the sender
    Then it is refused: the answer can't be remembered: only a mail's sender is remembered
    And the proposal "p-4" is still held
    And nothing is recorded

  Scenario: A text that is not in this mail's subject is refused, and nothing is carried out
    When the owner answers the proposal "p-1" with the choice 0, remembering the sender for subjects holding "newsletter"
    Then it is refused: the answer can't be remembered: this mail's subject doesn't hold "newsletter"
    And the proposal "p-1" is still held
    And no memory holds "hub://mail/m-1"

  Scenario: A subject without the sender or the domain is refused
    When the owner answers the proposal "p-1" with the choice 0, for subjects holding "invoice"
    Then it is refused because remember is needed with a subject: sender or domain
    And the proposal "p-1" is still held

  Scenario: An empty subject is refused
    When the owner answers the proposal "p-1" with the choice 0, remembering the sender for subjects holding " "
    Then it is refused because subject is empty or longer than 200 characters
    And the proposal "p-1" is still held
