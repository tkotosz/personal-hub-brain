Feature: Find a memory by address
  In order not to keep the same web page twice
  As the owner or Claude
  I want to find the memory an address belongs to

  Rules:
    - The memory whose reference has exactly this address is found, whatever its kind, in any mind the reader reaches.
    - A deleted memory keeps its addresses, so it is found too, marked deleted.

  Background:
    Given the owner has a bookmark called "Tile maps for cyclists"
    And "Tile maps for cyclists" has the reference "https://example.com/tiles"

  Scenario: A web page kept already is found
    When the owner looks for the address "https://example.com/tiles"
    Then they read a bookmark called "Tile maps for cyclists", not deleted

  Scenario: A deleted memory is found by its address
    Given "Tile maps for cyclists" has been deleted
    When the owner looks for the address "https://example.com/tiles"
    Then they read a bookmark called "Tile maps for cyclists", deleted

  Scenario: Another page of the same site is another address
    When the owner looks for the address "https://example.com/tiles/2"
    Then it is refused: no memory has the address "https://example.com/tiles/2"
