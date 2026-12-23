Feature: Send the search documents again
  In order to rebuild the search index when it is empty or lost
  As the search service
  I want the brain to send the owner's memories again when I ask

  Rules:
    - When the request names the brain, or every service, the brain sends the search document of every memory of the owner that is not deleted, then says the reindex is completed with how many it sent.
    - The agents' memories and deleted memories are not sent.
    - A request for other services only is left alone: nothing is sent, not even a completion.

  Background:
    Given the owner has a note called "Water meter"
    And "Water meter" has the note "123.45 m³"
    And the owner has a topic called "The flat"
    And the owner has a topic called "Old flat"
    And "Old flat" has been deleted
    And Claude has a topic called "How the owner likes reports"

  Scenario: The brain is asked
    When the search service asks the brain to send its documents again
    Then the brain announces:
      | type                           | about                  |
      | brain.searchDocument.updated   | Water meter            |
      | brain.searchDocument.updated   | The flat               |
      | brain.searchReindex.completed  | reindex-1              |
    And the reindex is completed with 2 documents
    And the search document of "Water meter" is:
      | field     | value                         |
      | type      | memory                        |
      | id        | {Water meter}                 |
      | title     | Water meter                   |
      | text      | 123.45 m³                     |
      | link      | /brain/memories/{Water meter} |
      | keywords  | ["note"]                      |
      | described | true                          |

  Scenario: Every service is asked
    When the search service asks every service to send its documents again
    Then the reindex is completed with 2 documents

  Scenario: Other services are asked
    When the search service asks media and files to send their documents again
    Then the brain announces nothing
