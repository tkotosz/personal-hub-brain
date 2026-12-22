Feature: Undo an action
  In order to take back a mistake, mine or Claude's
  As the owner or Claude
  I want to undo an action as a whole

  Rules:
    - An undo takes back everything the action changed, or nothing.
    - It is refused when a later action changed the same things; an action and the undo that took it back don't count. The refusal names the actions in the way.
    - It is refused when it would remove a memory that later things point at (a note, a link).
    - It is refused when what it would put back was added again since: a filter rule, a reference, an alias, a link.
    - An undo is an action of its own: undoing it brings the action back. An action is undone once.
    - An action brought back that way can be undone again: that undoes the newest undo in its chain.

  Background:
    Given the owner has a note called "Water meter"

  Scenario: A rename is undone
    Given the owner renamed "Water meter" to "Gas meter"
    When the owner undoes the last action
    Then "Water meter" is called "Water meter"
    And it is recorded as one action by the owner: undo: change note "Water meter": title

  Scenario: Undoing the undo brings the action back
    Given the owner renamed "Water meter" to "Gas meter"
    And the owner undid the last action
    When the owner undoes the last action
    Then "Water meter" is called "Gas meter"

  Scenario: An action is undone once
    Given the owner renamed "Water meter" to "Gas meter"
    And the owner undid the action: change note "Water meter": title
    When the owner undoes the action: change note "Water meter": title
    Then it is refused: that action was undone before
    And nothing is recorded

  Scenario: An action brought back can be undone again
    Given the owner renamed "Water meter" to "Gas meter"
    And the owner undid the action: change note "Water meter": title
    And the owner undid the last action
    When the owner undoes the action: change note "Water meter": title
    Then "Water meter" is called "Water meter"
    And it is recorded as one action by the owner: undo: change note "Water meter": title
    When the owner undoes the action: change note "Water meter": title
    Then it is refused: that action was undone before

  Scenario: A later change is in the way
    Given the owner renamed "Water meter" to "Gas meter"
    And the owner renamed "Water meter" to "Electricity meter"
    When the owner undoes the action: change note "Water meter": title
    Then it is refused, blocked by:
      | action                         |
      | change note "Gas meter": title |
    And "Water meter" is called "Electricity meter"

  Scenario: A later change that was undone is not in the way
    Given the owner renamed "Water meter" to "Gas meter"
    And the owner renamed "Water meter" to "Electricity meter"
    And the owner undid the action: change note "Gas meter": title
    When the owner undoes the action: change note "Water meter": title
    Then "Water meter" is called "Water meter"

  Scenario: Undoing a creation removes the memory
    When the owner undoes the action: create note "Water meter"
    Then there is no memory "Water meter"

  Scenario: A memory that later things point at stays
    Given "Water meter" has the note "123.45 m³"
    When the owner undoes the action: create note "Water meter"
    Then it is refused, blocked by:
      | action                      |
      | add a note to "Water meter" |

  Scenario: Undoing a deletion restores the memory
    Given "Water meter" has been deleted
    When the owner undoes the last action
    Then "Water meter" is not deleted

  Scenario: An action that doesn't exist can't be undone
    When the owner undoes an action that doesn't exist
    Then it is refused: there is no such action

  Scenario: A removed filter rule doesn't come back beside an equal one added since
    Given the owner has the rule "Bank letters" to keep mail from "@bank.example.com"
    And the owner removes the filter rule "keep mail from @bank.example.com"
    And the owner adds the rule "Only adverts" to forget mail from "@bank.example.com"
    When the owner undoes the action: remove the filter rule: keep mail from @bank.example.com
    Then it is refused, blocked by:
      | action                                                  |
      | add the filter rule: forget mail from @bank.example.com |
    And the filter rules are: forget mail from @bank.example.com

  Scenario: A removed filter rule comes back once the equal one added since is undone
    Given the owner has the rule "Bank letters" to keep mail from "@bank.example.com"
    And the owner removes the filter rule "keep mail from @bank.example.com"
    And the owner adds the rule "Only adverts" to forget mail from "@bank.example.com"
    And the owner undid the action: add the filter rule: forget mail from @bank.example.com
    When the owner undoes the action: remove the filter rule: keep mail from @bank.example.com
    Then the filter rules are: keep mail from @bank.example.com

  Scenario: A removed alias doesn't come back beside the same name added since
    Given "Water meter" is also known as "The meter"
    And the owner removes the alias "The meter"
    And "Water meter" is also known as "the METER"
    When the owner undoes the action: remove the alias "The meter" from "Water meter"
    Then it is refused, blocked by:
      | action                                     |
      | add the alias "the METER" to "Water meter" |

  Scenario: A removed reference doesn't come back while another memory holds it
    Given "Water meter" has the reference "hub://files/photo-1"
    And the owner removes the reference "hub://files/photo-1"
    And the owner has a note called "Gas meter"
    And "Gas meter" has the reference "hub://files/photo-1"
    When the owner undoes the action: remove the reference hub://files/photo-1 from "Water meter"
    Then it is refused, blocked by:
      | action                                               |
      | add the reference hub://files/photo-1 to "Gas meter" |

  Scenario: A removed link doesn't come back beside the same link made since
    Given the owner has a topic called "The house"
    And "Water meter" has been linked about to "The house"
    And the owner removes the about link from "Water meter" to "The house"
    And "Water meter" has been linked about to "The house"
    When the owner undoes the action: unlink "Water meter" about "The house"
    Then it is refused, blocked by:
      | action                               |
      | link "Water meter" about "The house" |

  Scenario: A removed mutual link doesn't come back beside the same link made since the other way round
    Given the owner has a note called "Gas meter"
    And "Water meter" has been linked related to "Gas meter"
    And the owner removes the related link from "Water meter" to "Gas meter"
    And "Gas meter" has been linked related to "Water meter"
    When the owner undoes the action: unlink "Water meter" related "Gas meter"
    Then it is refused, blocked by:
      | action                                 |
      | link "Gas meter" related "Water meter" |
