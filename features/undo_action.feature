Feature: Undo an action
  In order to take back a mistake, mine or Claude's
  As the owner or Claude
  I want to undo an action as a whole

  Rules:
    - An undo takes back everything the action changed, or nothing.
    - It is refused when a later action changed the same things; an action and the undo that took it back don't count. The refusal names the actions in the way.
    - It is refused when it would remove a memory that later things point at (a note, a link).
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
