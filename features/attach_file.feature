Feature: Attach a file
  In order to keep a memory's papers with it
  As the owner or Claude
  I want a file I have uploaded to the hub's files service attached to a memory

  Rules:
    - The brain does not move or read the file: whoever attaches it has uploaded it to the files service already, and tells the brain the file's id, path, name, media type and size.
    - The memory gets the reference hub://files/<the file's id>, with the file's path, name, media type and size as its small copy; it is one action of whoever attached it.
    - An address belongs to one memory at most, so a file is attached to one memory at most.
    - A deleted memory gets no file.
    - The file's id is a UUID, its path is names joined by /, and its name is not empty; its media type and size are optional.

  Background:
    Given the owner has a note called "Afternoon Ride"

  Scenario: A file is attached and referred to
    When Claude attaches the file "policy.pdf", "application/pdf", 48213 bytes, as "0194a000-0000-7000-8000-000000000031" at "brain/note/m1/policy.pdf" to "Afternoon Ride"
    Then the references of "Afternoon Ride" are "hub://files/0194a000-0000-7000-8000-000000000031"
    And the reference "hub://files/0194a000-0000-7000-8000-000000000031" has the small copy '{"path": "brain/note/m1/policy.pdf", "name": "policy.pdf", "mediaType": "application/pdf", "size": 48213}'
    And it is recorded as one action by Claude: add the reference hub://files/0194a000-0000-7000-8000-000000000031 to "Afternoon Ride"

  Scenario: A file attached to another memory already is refused
    Given "Afternoon Ride" has the reference "hub://files/0194a000-0000-7000-8000-000000000031"
    And the owner has a note called "Morning Ride"
    When Claude attaches the file "policy.pdf", "application/pdf", 48213 bytes, as "0194a000-0000-7000-8000-000000000031" at "brain/note/m2/policy.pdf" to "Morning Ride"
    Then it is refused: "hub://files/0194a000-0000-7000-8000-000000000031" is already a reference of "Afternoon Ride"

  Scenario: A deleted memory gets no file
    Given "Afternoon Ride" has been deleted
    When Claude attaches the file "policy.pdf", "application/pdf", 48213 bytes, as "0194a000-0000-7000-8000-000000000031" at "brain/note/m1/policy.pdf" to "Afternoon Ride"
    Then it is refused: "Afternoon Ride" is deleted

  Scenario: A file id that is no UUID is refused
    When Claude attaches the file "policy.pdf", "application/pdf", 48213 bytes, as "file 31" at "brain/note/m1/policy.pdf" to "Afternoon Ride"
    Then it is refused because file_id is not a UUID

  Scenario: A path that is no path is refused
    When Claude attaches the file "policy.pdf", "application/pdf", 48213 bytes, as "0194a000-0000-7000-8000-000000000031" at "brain/../policy.pdf" to "Afternoon Ride"
    Then it is refused because path is not a path: names joined by /
