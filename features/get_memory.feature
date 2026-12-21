Feature: Get a memory
  In order to recall everything about something
  As the owner or Claude
  I want to read a memory with what it has and what it is linked to

  Rules:
    - A memory is read with its notes, references and aliases, and its links one step out, both ways.
    - A deleted memory can still be read, marked deleted.
    - The memory it happened in is read with it, by its title, marked when deleted.
    - What happened in it (a place's visits) is read with it: how many, and the latest 20, newest first; deleted ones don't count.

  Scenario: A memory is read with everything it has
    Given the owner has a topic called "The bike"
    And "The bike" has the note "Cube Attain, bought 2023"
    And "The bike" has the reference "https://www.cube.eu/attain"
    And "The bike" is also known as "the Cube"
    And the owner has a note called "Chain replaced"
    And "Chain replaced" has been linked about to "The bike"
    And the owner has a place called "The garage"
    And "The bike" has been linked related to "The garage"
    When the owner reads "The bike"
    Then they read a topic called "The bike", not deleted
    And they read the notes "Cube Attain, bought 2023"
    And they read the references "https://www.cube.eu/attain"
    And they read the aliases "the Cube"
    And they read the links:
      | way  | type    | other          |
      | from | about   | Chain replaced |
      | to   | related | The garage     |

  Scenario: The place it happened in is read with it
    Given the owner has a place called "Balaton"
    And the owner has a topic called "Summer 2025" that happened in "Balaton"
    And "Balaton" has been deleted
    When the owner reads "Summer 2025"
    Then they read that it happened in the place "Balaton", deleted

  Scenario: What happened in a place is read with it
    Given the owner has a place called "Balaton"
    And the owner has a topic called "Summer 2025" that happened in "Balaton" from "2025-07-01" to "2025-07-14"
    And the owner has a topic called "Summer 2026" that happened in "Balaton" from "2026-07-20" to "2026-07-31"
    And the owner has a topic called "Spring 2026" that happened in "Balaton"
    And the owner has a topic called "Summer 2024" that happened in "Balaton" from "2024-07-01" to "2024-07-14"
    And "Summer 2024" has been deleted
    When the owner reads "Balaton"
    Then they read that 3 happened there, the latest: "Summer 2026", "Summer 2025", "Spring 2026"

  Scenario: A deleted memory can be read
    Given the owner has a topic called "The old bike"
    And "The old bike" has been deleted
    When the owner reads "The old bike"
    Then they read a topic called "The old bike", deleted

  Scenario: A memory that doesn't exist can't be read
    When the owner reads a memory that doesn't exist
    Then it is refused: there is no such memory
