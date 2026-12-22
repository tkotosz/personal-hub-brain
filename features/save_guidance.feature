Feature: Save guidance
  In order to have Claude work my way in every conversation
  As the owner or Claude
  I want to save rules and skills

  Rules:
    - Guidance is a rule (read at the start of every conversation) or a skill (read when its work comes up). It is a memory like any other: its title is the name, its notes are the text.
    - What is saved waits for the owner's approval; what the owner approved before stays in force until then.
    - A new one is a note in the owner's mind, whoever saves it, made as one action: it holds for every agent. A change is one action too; what is not given stays as it is.
    - A skill says when it is used and how the work is done; a rule may be a name alone.
    - No two skills have the same name, any case.
    - A memory guides in one role at a time. A record another service leads (a mail, an activity) can't guide.
    - A text is replaced as a whole only when the memory has at most one note.

  Background:
    Given the time is "2026-12-20T10:00:00Z"

  Scenario: Claude saves a new skill
    When Claude saves the skill "tea" for "making tea" that says "Warm the pot first."
    Then the skill "tea" waits for the owner, with nothing in force
    And the guidance "tea" says "Warm the pot first." and applies when "making tea"
    And "tea" is a note in the owner mind made by claude
    And it is recorded as one action by Claude: save the skill guidance "tea"
    And it changed 2 rows

  Scenario: A rule may be a name alone
    When the owner saves the rule "The owner drinks tea"
    Then the rule "The owner drinks tea" waits for the owner, with nothing in force
    And it changed 1 row

  Scenario: A changed skill leaves what is in force as it was
    Given the skill "tea" for "making tea" that says "Warm the pot first." is in force
    When Claude changes the text of the skill "tea" to "Use cold water."
    Then the guidance "tea" says "Use cold water." and applies when "making tea"
    And the skill "tea" waits for the owner, with "Warm the pot first." in force
    And it is recorded as one action by Claude: save the skill guidance "tea"
    And it changed 1 row

  Scenario: Saving what it says already records nothing
    Given the skill "tea" for "making tea" that says "Warm the pot first." is in force
    When Claude changes the text of the skill "tea" to "Warm the pot first."
    Then the skill "tea" waits for nothing, with "Warm the pot first." in force
    And nothing is recorded

  Scenario: Changing the memory another way leaves what is in force as it was
    Given the skill "tea" for "making tea" that says "Warm the pot first." is in force
    And "tea" has the note "Then pour the money away."
    When the owner lists the guidance
    Then the skill "tea" waits for the owner, with "Warm the pot first." in force

  Scenario: A memory there is becomes a rule
    Given the owner has a "topic" called "The bike"
    When Claude saves "The bike" as a rule
    Then the rule "The bike" waits for the owner, with nothing in force
    And nothing is recorded

  Scenario Outline: A skill needs to say when it is used and how
    When Claude saves the skill "tea" for "<when>" that says "<text>"
    Then it is refused because <field> is <problem>
    And nothing is recorded

    Examples:
      | when       | text                | field        | problem                                      |
      |            | Warm the pot first. | applies_when | needed: a skill says when it is used         |
      | making tea |                     | text         | empty                                        |

  Scenario: Two skills of the same name
    Given the skill "tea" for "making tea" that says "Warm the pot first." is in force
    When Claude saves the skill "Tea" for "drinking tea" that says "Slowly."
    Then it is refused: another skill is called "tea"
    And nothing is recorded

  Scenario: A memory in the other role
    Given the skill "tea" for "making tea" that says "Warm the pot first." is in force
    When Claude saves "tea" as a rule
    Then it is refused: it is skill guidance already
    And nothing is recorded

  Scenario: A record another service leads
    Given the owner has a "ride" activity called "Morning ride"
    When Claude saves "Morning ride" as a rule
    Then it is refused because memory is an activity record: it can't guide an agent

  Scenario: What an agent keeps in its own mind guides nobody
    Given Claude has a note called "Tea is at four"
    When Claude saves "Tea is at four" as a rule
    Then it is refused because memory is in an agent's own mind
    And nothing is recorded

  Scenario: A text of several notes is not replaced as a whole
    Given the skill "tea" for "making tea" that says "Warm the pot first." is in force
    And "tea" has the note "Use cold water."
    When Claude changes the text of the skill "tea" to "Buy coffee."
    Then it is refused: its text is 2 notes
    And nothing is recorded

  Scenario: A deleted memory
    Given the owner has a "topic" called "The bike"
    And "The bike" has been deleted
    When Claude saves "The bike" as a rule
    Then it is refused: "The bike" is deleted
