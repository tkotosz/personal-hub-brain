Feature: Each agent its own mind
  In order to let several agents work for me without them mixing up what they learned
  As the owner
  I want each agent to have its own mind beside mine, closed to the others

  Rules:
    - An agent (Claude, ChatGPT, Gemini, Muse) reads and changes its own mind and the owner's.
    - Another agent's memory is to it as if there were none: it is not found by its id, in a search, by a link, by its address, in the core or in the list of actions, and nothing of it can be changed.
    - What an agent did to the owner's memories the others see and may take back, unless it says something of the agent's own mind.
    - When memories of the owner are merged, what another agent has linked to them moves along, and nothing is said of it.
    - The owner sees and changes every mind.

  Background:
    Given the time is "2026-12-20T10:00:00Z"
    And the owner has a topic called "The bike"
    And Claude has a note called "Tea is at four"
    And ChatGPT has a note called "Coffee is at three"
    And "Coffee is at three" has the note "With milk."
    And "Coffee is at three" is also known as "the break"
    And "Coffee is at three" has the reference "https://example.com/coffee"
    And "Coffee is at three" has been linked about to "The bike"
    And "The bike" has been linked related to "Coffee is at three"

  Scenario Outline: An agent makes memories in its own mind and in the owner's
    When <agent> makes a note called "Learned today" in <mind> mind
    Then there is a note called "Learned today" in <mind> mind, made by <agent>

    Examples:
      | agent   | mind        |
      | ChatGPT | ChatGPT's   |
      | ChatGPT | the owner's |
      | Gemini  | Gemini's    |
      | Gemini  | the owner's |
      | Muse    | Muse's      |
      | Muse    | the owner's |

  Scenario: An agent makes nothing in another agent's mind
    When Gemini makes a note called "Learned today" in Claude's mind
    Then it is refused because mind is another agent's own
    And nothing is recorded

  Scenario Outline: Nothing of another agent's memory can be read or changed
    When Claude tries to <do>
    Then it is refused: there is no such <what>
    And nothing is recorded

    Examples:
      | do                                                       | what      |
      | read "Coffee is at three"                                | memory    |
      | rename "Coffee is at three"                              | memory    |
      | delete "Coffee is at three"                              | memory    |
      | restore "Coffee is at three"                             | memory    |
      | add a note to "Coffee is at three"                       | memory    |
      | add an alias to "Coffee is at three"                     | memory    |
      | add a reference to "Coffee is at three"                  | memory    |
      | attach a file to "Coffee is at three"                    | memory    |
      | make a rule of "Coffee is at three"                      | memory    |
      | say it opened "Coffee is at three"                       | memory    |
      | link from "Coffee is at three"                           | memory    |
      | link to "Coffee is at three"                             | memory    |
      | merge "Coffee is at three"                               | memory    |
      | merge into "Coffee is at three"                          | memory    |
      | make a memory that happened in "Coffee is at three"      | memory    |
      | change the note "With milk."                             | note      |
      | remove the note "With milk."                             | note      |
      | remove the alias "the break"                             | alias     |
      | remove the reference "https://example.com/coffee"        | reference |
      | mark the reference "https://example.com/coffee"          | reference |
      | find the address "https://example.com/coffee"            | reference |
      | unlink "Coffee is at three about The bike"               | link      |
      | unlink "The bike related Coffee is at three"             | link      |

  Scenario: Another agent's memory gets no vote
    When Claude votes "Coffee is at three" up
    Then the vote on "Coffee is at three" is refused: there is no such memory

  Scenario: A search finds what the agent reaches
    When Claude searches everything for "is at"
    Then the search finds "Tea is at four"
    When ChatGPT searches everything for "is at"
    Then the search finds "Coffee is at three"
    When the owner searches everything for "is at"
    Then the search finds "Tea is at four", "Coffee is at three"

  Scenario: Another agent's mind can't be searched by its name
    When Claude searches ChatGPT's mind for "is at"
    Then it is refused because mind is another agent's own

  Scenario: Another agent's mind can't be listed
    When Claude lists ChatGPT's memories
    Then it is refused because mind is another agent's own
    When Claude lists Claude's memories
    Then the memories listed are "Tea is at four"

  Scenario: Links to another agent's memories are not counted
    Given "The bike" has been linked related to "Tea is at four"
    When Claude lists the owner's memories
    Then "The bike" is listed with 1 links
    When ChatGPT lists the owner's memories
    Then "The bike" is listed with 2 links
    When the owner lists the owner's memories
    Then "The bike" is listed with 3 links

  Scenario: What is linked to another agent's memory is read without it
    Given "The bike" has been linked related to "Tea is at four"
    When Claude reads the memory "The bike"
    Then they read the links:
      | way | type    | other          |
      | to  | related | Tea is at four |
    When ChatGPT reads the memory "The bike"
    Then they read the links:
      | way  | type    | other              |
      | from | about   | Coffee is at three |
      | to   | related | Coffee is at three |

  Scenario: What points at another agent's memory is read without it
    Given ChatGPT has a place called "The kitchen"
    And the owner has a topic called "Breakfast" that happened in "The kitchen"
    When Claude reads the memory "Breakfast"
    Then they read that it happened nowhere
    When ChatGPT reads the memory "Breakfast"
    Then they read that it happened in "The kitchen"

  Scenario: What another agent keeps of a place is not counted
    Given the owner has a place called "The garage"
    And ChatGPT keeps a note called "The tires are there" that happened in "The garage"
    When Claude reads the memory "The garage"
    Then they read that nothing happened there
    When the owner reads "The garage"
    Then they read that 1 happened there, the latest: "The tires are there"

  Scenario: An address another agent keeps can be kept by this one too
    When Claude adds the address "https://example.com/coffee" to "Tea is at four"
    Then Claude finds "Tea is at four" at the address "https://example.com/coffee"
    And ChatGPT finds "Coffee is at three" at the address "https://example.com/coffee"

  Scenario: Each agent's core has the best of what it reaches
    Given the owner has voted "Coffee is at three" up
    And the owner has voted "The bike" up
    And Claude has voted "Tea is at four" up
    Then the core of Claude is: The bike, Tea is at four
    And the core of ChatGPT is: Coffee is at three, The bike
    And the core of Gemini is: The bike
    And the core of Muse is: The bike
    And the core of the owner is: Coffee is at three, The bike, Tea is at four
    And the owner can ask for the core of ChatGPT
    And Claude can't ask for the core of ChatGPT

  Scenario: Every agent's vote and opening counts the same
    Given the owner has a topic called "The garden"
    When ChatGPT votes "The bike" up
    Then "The bike" has the score 1.00
    When Gemini votes "The bike" up
    Then "The bike" has the score 2.00
    When Gemini opens "The garden"
    Then "The garden" has 0.20 points

  Scenario: The list of actions leaves out what another agent did in its own mind
    Given ChatGPT renames "The bike" to "The red bike"
    When Claude lists the actions
    Then the actions listed are, newest first:
      | action                       |
      | change topic "The bike": title |
      | create note "Tea is at four" |
      | create topic "The bike"      |
    And 3 actions are recorded in all

  Scenario: What another agent did to the owner's memory can be taken back
    Given ChatGPT renames "The bike" to "The red bike"
    When Claude takes back the last action
    Then "The bike" is called "The bike"

  Scenario: What another agent did in its own mind can't be taken back
    Given ChatGPT renames "Coffee is at three" to "Coffee is at two"
    When Claude takes back the last action
    Then it is refused: there is no such action
    And "Coffee is at three" is called "Coffee is at two"

  Scenario: What can't be taken back because of another agent's memory says no more than that
    Given Claude makes a topic called "The shed" for the owner
    And ChatGPT links "Coffee is at three" to "The shed"
    When Claude takes back the making of "The shed"
    Then it is refused, blocked by what it can't see

  Scenario: Merging the owner's memories takes along what another agent linked, and says nothing of it
    Given the owner has a topic called "My bike"
    And "Tea is at four" has been linked about to "The bike"
    When Claude merges "The bike" into "My bike"
    Then it says it moves 0 notes, 0 references, 0 aliases and 1 links
    And "Coffee is at three" is linked about to "My bike"
    When Claude takes back the last action
    Then "Coffee is at three" is linked about to "The bike"

  Scenario: A merge that moved another agent's link can be unmerged by who merged
    Given the owner has a topic called "My bike"
    When Claude merges "The bike" into "My bike"
    And Claude unmerges what it merged
    Then "Coffee is at three" is linked about to "The bike"
