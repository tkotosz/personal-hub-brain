Feature: Create a memory
  In order to remember something
  As the owner or Claude
  I want to make a memory of it

  Rules:
    - A memory has a kind (note, place, context, topic, activity, mail, person, contract, organization or coupon), a title and an origin: where it came from.
    - An activity's properties say its sport; the others are numbers, 0 or more, of a fixed list (distance_m, elapsed_s, moving_s, elevation_gain_m, elevation_loss_m, avg_speed_mps, max_speed_mps, avg_hr, max_hr, calories).
    - A person's birthday, when given, is a day of the year as MM-DD (29 February too); the year they were born, when given, a whole number from 1900. Nothing else about a person is required or checked.
    - A contract's number, when given, is text as the provider writes it, not empty; nothing else about a contract or an organization is required or checked.
    - A coupon's barcode, when given, is the text it holds, not empty, with its format (code128, ean13 or qr); the least to spend a whole number, 0 or more; whether only the paper one is accepted true or false; the day it was used YYYY-MM-DD. Nothing else about a coupon is required or checked.
    - It belongs to one mind: the owner's, unless an agent keeps it in its own.
    - Where it happened or was recorded, and where it came from, are memories that exist and are not deleted.
    - When it happened is a moment, or a span that does not end before it starts.
    - A moment is given in ISO 8601: a day alone, or a day and a time with its offset. Words ("yesterday") and days that don't exist are refused.
    - Making it is one action of whoever made it.

  Scenario: The owner makes a note
    When the owner makes a note called "Water meter: 123.45"
    Then there is a note called "Water meter: 123.45" in the owner's mind, made by the owner
    And it is recorded as one action by the owner: create note "Water meter: 123.45"
    And it changed 1 row

  Scenario: Claude keeps a memory in its own mind
    When Claude makes a note called "Keep replies to non-developers short" in its own mind
    Then there is a note called "Keep replies to non-developers short" in Claude's mind, made by Claude

  Scenario: A memory happens in a place
    Given the owner has a place called "Balaton"
    When the owner makes a topic called "Summer 2025" that happened in "Balaton"
    Then "Summer 2025" happened in "Balaton"

  Scenario: A memory can't happen in a deleted place
    Given the owner has a place called "The old flat"
    And "The old flat" has been deleted
    When the owner makes a topic called "Moving out" that happened in "The old flat"
    Then it is refused: "The old flat" is deleted
    And nothing is recorded

  Scenario: A memory happens over a span
    When the owner makes a topic called "Trip" that happened from "2025-06-01T08:00:00Z" to "2025-06-10T18:00:00Z"
    Then "Trip" happened from "2025-06-01T08:00:00Z" to "2025-06-10T18:00:00Z"

  Scenario: A span that ends before it starts is refused
    When the owner makes a topic called "Trip" that happened from "2025-06-10T00:00:00Z" to "2025-06-01T00:00:00Z"
    Then it is refused because happened_to is before happened_from
    And nothing is recorded

  Scenario: A moment given in words is refused
    When the owner makes a topic called "Trip" that happened from "yesterday" to "2025-06-10T18:00:00Z"
    Then it is refused because happened_from "yesterday" is not a date and time in ISO 8601
    And nothing is recorded

  Scenario: A day that doesn't exist is refused
    When the owner makes a topic called "Trip" that happened from "2025-02-30" to "2025-03-02"
    Then it is refused because happened_from "2025-02-30" is not a date and time in ISO 8601

  Scenario: A kind the brain doesn't know is refused
    When the owner makes a recipe called "Lecsó"
    Then it is refused because kind "recipe" is not a kind: note, place, context, topic, activity, mail, person, contract, organization, coupon

  Scenario: An activity says its sport, and its other properties are numbers
    When the owner makes a activity called "Evening walk"
    Then it is refused because properties of an activity need its sport
    When the owner makes a walking activity called "Evening walk" with the property "pace" of 6
    Then it is refused because properties of an activity have no "pace"
    When the owner makes a walking activity called "Evening walk" with the property "distance_m" of -1
    Then it is refused because properties of an activity: "distance_m" is not a number, 0 or more
    When the owner makes a walking activity called "Evening walk" with the property "distance_m" of 4200
    Then there is a activity called "Evening walk" in the owner's mind, made by the owner

  Scenario: A person with their birthday, the year when it is known
    When the owner makes a person called "Kata Szabó" with the birthday "01-09"
    Then there is a person called "Kata Szabó" in the owner's mind, made by the owner
    And "Kata Szabó" has the properties '{"birthday": "01-09"}'
    When the owner makes a person called "Péter Nagy" with the birthday "06-23" and the birth year 1996
    Then "Péter Nagy" has the properties '{"birthday": "06-23", "birth_year": 1996}'

  Scenario: A person born on 29 February
    When the owner makes a person called "Leap Day Lili" with the birthday "02-29"
    Then there is a person called "Leap Day Lili" in the owner's mind, made by the owner

  Scenario: A person needs nothing but a name
    When the owner makes a person called "Bence"
    Then there is a person called "Bence" in the owner's mind, made by the owner

  Scenario Outline: A birthday that is no day of the year is refused
    When the owner makes a person called "Someone" with the birthday "<birthday>"
    Then it is refused because properties of a person: "birthday" is not a day of the year as MM-DD (01-09)
    And nothing is recorded

    Examples:
      | birthday   |
      | 02-30      |
      | 13-01      |
      | 04-31      |
      | 1-9        |
      | 1996-01-09 |

  Scenario: A birth year that is no year from 1900 is refused
    When the owner makes a person called "Someone" with the birthday "01-09" and the birth year 1850
    Then it is refused because properties of a person: "birth_year" is not a year, 1900 or later
    When the owner makes a person called "Someone" with the birth year "1996" written as text
    Then it is refused because properties of a person: "birth_year" is not a year, 1900 or later
    And nothing is recorded

  Scenario: A contract with its number, and an organization
    When the owner makes a contract called "Example life insurance, policy 55500123" with the number "55500123"
    Then "Example life insurance, policy 55500123" has the properties '{"number": "55500123"}'
    When the owner makes a organization called "Example Bank"
    Then there is a organization called "Example Bank" in the owner's mind, made by the owner

  Scenario: A contract needs no number, but a number is text
    When the owner makes a contract called "NAV duty in installments"
    Then there is a contract called "NAV duty in installments" in the owner's mind, made by the owner
    When the owner makes a contract called "Car insurance" with the number " "
    Then it is refused because properties of a contract: "number" is not text as the provider writes it
    When the owner makes a contract called "Car insurance" with the number 90000000001 written as a number
    Then it is refused because properties of a contract: "number" is not text as the provider writes it

  Scenario: A coupon with its barcode, used later
    When the owner makes a coupon called "Example store: 500 off" with the properties:
      """
      {"barcode": "0012345678905", "barcode_format": "ean13", "minimum_spend": 5000, "paper_only": true, "used_on": "2026-01-10"}
      """
    Then there is a coupon called "Example store: 500 off" in the owner's mind, made by the owner

  Scenario: A coupon needs no properties
    When the owner makes a coupon called "Example store: a free coffee"
    Then there is a coupon called "Example store: a free coffee" in the owner's mind, made by the owner

  Scenario Outline: A coupon's properties are checked
    When the owner makes a coupon called "Example store: 500 off" with the properties:
      """
      <properties>
      """
    Then it is refused because properties of a coupon: <problem>
    And nothing is recorded

    Examples:
      | properties                                    | problem                                                  |
      | {"barcode": " ", "barcode_format": "qr"}      | "barcode" is not the text the barcode holds              |
      | {"barcode": "12345", "barcode_format": "upc"} | "barcode_format" is not one of code128, ean13, qr        |
      | {"barcode": "12345"}                          | "barcode" and "barcode_format" go together               |
      | {"minimum_spend": 99.5}                       | "minimum_spend" is not a whole number, 0 or more         |
      | {"paper_only": "yes"}                         | "paper_only" is not true or false                        |
      | {"used_on": "2026-02-30"}                     | "used_on" is not a day as YYYY-MM-DD (2026-01-09)        |

  Scenario: A memory without a title or an origin is refused
    When the owner makes a note called " "
    Then it is refused because title is empty
    When the owner makes a note called "Heard somewhere" without saying where it came from
    Then it is refused because origin is empty
