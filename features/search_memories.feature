Feature: Search memories
  In order to find a memory without knowing where it is
  As the owner or Claude
  I want to search by words

  Rules:
    - A memory is found by every word of the search, in its title, an alias, a note or its evidence (a mail's text): in another form of the word, without accents, and inside a longer word too.
    - Each memory found says where the words matched (its title, which alias, a note, its evidence).
    - A match in the title comes before one in an alias, which comes before one in a note or the evidence.
    - The owner's mind is searched unless Claude's or both are asked for; deleted memories only when asked.
    - A search can be narrowed to a kind and to when the memory happened.
    - At most the number asked for is given, with how many matched in all.

  Background:
    Given the owner has a note called "Vízóra leolvasás"
    And the owner has a topic called "Kerékpárszerviz"

  Scenario: A word of the title finds the memory
    When the owner searches for "vízóra"
    Then the search finds "Vízóra leolvasás"
    And "Vízóra leolvasás" matched in the title

  Scenario: Accents and longer words don't hide a memory
    When the owner searches for "vizora"
    Then the search finds "Vízóra leolvasás"
    When the owner searches for "szerviz"
    Then the search finds "Kerékpárszerviz"

  Scenario: An alias and a note are searched too, after titles
    Given the owner has a note called "Afternoon ride"
    And "Afternoon ride" is also known as "the Balaton loop"
    And the owner has a note called "Weekend"
    And "Weekend" has the note "rode the Balaton loop again"
    And the owner has a note called "Balaton loop"
    When the owner searches for "balaton loop"
    Then the search finds "Balaton loop", "Afternoon ride", "Weekend"
    And "Afternoon ride" matched in the alias "the Balaton loop"
    And "Weekend" matched in a note

  Scenario: Every word must be there
    When the owner searches for "vízóra szerviz"
    Then the search finds nothing

  Scenario: Claude's mind is searched only when asked
    Given Claude has a note called "Vízóra in the bathroom"
    When the owner searches for "vízóra"
    Then the search finds "Vízóra leolvasás"
    When the owner searches for "vízóra" in Claude's mind
    Then the search finds "Vízóra in the bathroom"
    When the owner searches for "vízóra" in both minds
    Then the search finds "Vízóra leolvasás", "Vízóra in the bathroom"

  Scenario: Deleted memories only when asked
    Given "Vízóra leolvasás" has been deleted
    When the owner searches for "vízóra"
    Then the search finds nothing
    When the owner searches for "vízóra", deleted ones too
    Then the search finds "Vízóra leolvasás"

  Scenario: A kind and a time narrow the search
    Given the owner has a topic called "Vízóra csere" that happened on "2026-03-01T10:00:00Z"
    And the owner has a note called "Vízóra leolvasás tavasszal" that happened on "2026-04-01T10:00:00Z"
    When the owner searches for "vízóra" among topics
    Then the search finds "Vízóra csere"
    When the owner searches for "vízóra" that happened between "2026-03-15T00:00:00Z" and "2026-04-30T00:00:00Z"
    Then the search finds "Vízóra leolvasás tavasszal"

  Scenario: At most as many as asked, with how many in all
    Given the owner has a note called "Vízóra 2"
    And the owner has a note called "Vízóra 3"
    When the owner searches for "vízóra", at most 2
    Then the search finds 2 of 3

  Scenario: A search that can't be is refused
    When the owner searches for "  !! "
    Then it is refused because words are empty: say what to look for
    When the owner searches for "vízóra" among recipes
    Then it is refused because kind "recipe" is not a kind: note, place, context, topic, activity, mail, person, contract, organization

  Scenario: A memory is found by its evidence
    Given the owner has a mail called "Értesítés" with the evidence "A vízmérő cseréje jövő héten lesz."
    When the owner searches for "vízmérő cseréje"
    Then the search finds "Értesítés"
    And "Értesítés" matched in its evidence
