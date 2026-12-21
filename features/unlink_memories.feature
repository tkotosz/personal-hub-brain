Feature: Unlink memories
  In order to drop a link that is wrong
  As the owner or Claude
  I want to remove it

  Rules:
    - The link is removed, as one action of whoever removed it, saying both memories; both memories stay.
    - A deleted memory's links stay until it is restored.

  Scenario: A link is removed
    Given the owner has a topic called "The bike"
    And the owner has a note called "Chain replaced"
    And "Chain replaced" has been linked about to "The bike"
    When the owner removes the about link from "Chain replaced" to "The bike"
    Then "Chain replaced" is no longer linked about to "The bike"
    And it is recorded as one action by the owner: unlink "Chain replaced" about "The bike"

  Scenario: A link that is not there
    When the owner removes the link "owner/00000000-0000-7000-8000-000000000001"
    Then it is refused: there is no such link

  Scenario: A deleted memory's links stay
    Given the owner has a topic called "The bike"
    And the owner has a note called "Chain replaced"
    And "Chain replaced" has been linked about to "The bike"
    And "Chain replaced" has been deleted
    When the owner removes the about link from "Chain replaced" to "The bike"
    Then it is refused: "Chain replaced" is deleted
