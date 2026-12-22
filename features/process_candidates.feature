Feature: Process candidates
  In order to remember what my services propose without sorting it by hand
  As the system
  I want the intake to decide what happens to each waiting candidate

  Rules:
    - The intake takes the waiting candidates, oldest first. Its classifiers decide in order: the first that decides wins; classifying writes nothing.
    - A memory already holds the record's reference: the memory is updated, or the reference is marked gone when the service deleted the record (the memory is kept).
    - Only the kind's leading service (the activities service, for activities) changes the memory's fields; any service refreshes its reference's small copy and adds its aliases.
    - The title follows the leading service only when the service's own title changed since the reference's small copy, so a rename made in the brain stays until the service renames it again.
    - Only the owner's memories are followed: a reference held in Claude's mind is not the owner's.
    - A deletion of a record no memory holds is forgotten. A record whose memory was deleted waits for an answer, with forget as the only choice: the deleted memory still holds the record's reference, so keeping must wait until the memory is restored.
    - Otherwise the owner's filter rules decide, the narrowest that applies, then the oldest: by service and kind, for mail by sender (an address, or every address at a host and the hosts below it) and a part of the subject.
    - Then the code's own rule: every activity the activities service proposes is kept.
    - When nothing decides, the candidate is held, with keep and forget as the choices.
    - A newer proposal of a record settles its older held one, forgotten as superseded. A proposal that arrived before one of its record that is held or decided already is itself forgotten as superseded, whatever order they are processed in.
    - A name is held once in any case: aliases that differ only in case are kept once.
    - A proposal without a title leaves the reference's earlier title in its small copy, so the owner's rename stays until the service renames the record.
    - A rule added settles every held proposal of its service, however many are held, a page at a time.
    - A candidate carried out is one action by the system, with the decision's reasons, in the context of its proposal; an update that changes nothing records none.
    - A candidate that can't be carried out fails, with why, and the others go on.
    - A decided candidate keeps no text: the memory holds it. A mail forgotten more than 30 days ago is reduced to its reference, once.
    - The run says what it did ("2 in: 1 updated, 1 kept").

  Scenario: A new activity is kept
    Given "activities" has proposed the activity "ride-1" as "p-1" titled "Morning ride"
    When the intake processes the waiting candidates
    Then the intake says "1 in: 1 kept"
    And there is an activity "Morning ride" made by the system, proposed by activities, holding "hub://activities/ride-1"
    And the reference "hub://activities/ride-1" keeps the small copy {"sport": "cycling", "title": "Morning ride"}
    And the proposal "p-1" is decided keep: every activity is kept
    And it is recorded as one action by the system: every activity is kept
    And the action was made in the context "proposal p-1"

  Scenario: A proposal's aliases are kept with the memory
    Given "activities" has proposed the activity "ride-1" as "p-1" titled "Morning ride" with the alias "The usual loop"
    When the intake processes the waiting candidates
    Then the memory holding "hub://activities/ride-1" has the alias "The usual loop"

  Scenario: A changed activity updates its memory and its small copy
    Given "activities" has proposed the activity "ride-1" as "p-1" titled "Morning ride"
    And the intake processes the waiting candidates
    And "activities" has proposed the activity "ride-1" as "p-2" titled "Balaton loop", 42000 meters long
    When the intake processes the waiting candidates
    Then the intake says "1 in: 1 updated"
    And the memory holding "hub://activities/ride-1" is called "Balaton loop"
    And the memory holding "hub://activities/ride-1" is 42000 meters long
    And the reference "hub://activities/ride-1" keeps the small copy {"title": "Balaton loop"}
    And the proposal "p-2" is decided update: a memory already holds hub://activities/ride-1
    And it is recorded as one action by the system: a memory already holds hub://activities/ride-1

  Scenario: A rename made in the brain stays until the service renames the record
    Given "activities" has proposed the activity "ride-1" as "p-1" titled "Les 3 Vallees Ski"
    And the intake processes the waiting candidates
    And the memory holding "hub://activities/ride-1" is called "Les 3 Vallees Ski" in this scenario
    And the system renames "Les 3 Vallees Ski" to "Val Thorens day 3"
    And "activities" has proposed the activity "ride-1" as "p-2" titled "Les 3 Vallees Ski", 30000 meters long
    When the intake processes the waiting candidates
    Then the memory holding "hub://activities/ride-1" is called "Val Thorens day 3"
    And the memory holding "hub://activities/ride-1" is 30000 meters long
    Given "activities" has proposed the activity "ride-1" as "p-3" titled "Val Thorens, the last day"
    When the intake processes the waiting candidates
    Then the memory holding "hub://activities/ride-1" is called "Val Thorens, the last day"

  Scenario: An update without a title keeps the service's title, so the owner's rename still stays
    Given "activities" has proposed the activity "ride-1" as "p-1" titled "Les 3 Vallees Ski"
    And the intake processes the waiting candidates
    And the memory holding "hub://activities/ride-1" is called "Les 3 Vallees Ski" in this scenario
    And the system renames "Les 3 Vallees Ski" to "Val Thorens day 3"
    And "activities" has proposed the activity "ride-1" as "p-2" without a title
    And the intake processes the waiting candidates
    And the reference "hub://activities/ride-1" keeps the small copy {"sport": "cycling", "title": "Les 3 Vallees Ski"}
    And "activities" has proposed the activity "ride-1" as "p-3" titled "Les 3 Vallees Ski", 30000 meters long
    When the intake processes the waiting candidates
    Then the memory holding "hub://activities/ride-1" is called "Val Thorens day 3"

  Scenario: An update that changes nothing records nothing
    Given "activities" has proposed the activity "ride-1" as "p-1" titled "Morning ride"
    And the intake processes the waiting candidates
    And "activities" has proposed the activity "ride-1" as "p-2" titled "Morning ride"
    When the intake processes the waiting candidates
    Then the intake says "1 in: 1 updated"
    And nothing is recorded
    And there is 1 memory

  Scenario: A service that does not lead the kind only refreshes the small copy and the aliases
    Given the owner has the rule "recipes are kept" to keep topics from "recipes"
    And "recipes" has proposed the topic "soup" as "p-1" titled "Soup"
    And the intake processes the waiting candidates
    And "recipes" has proposed the topic "soup" as "p-2" titled "Goulash soup"
    When the intake processes the waiting candidates
    Then the intake says "1 in: 1 updated"
    And the memory holding "hub://recipes/soup" is called "Soup"
    And the reference "hub://recipes/soup" keeps the small copy {"title": "Goulash soup"}

  Scenario: A record deleted at its service marks its reference gone, and the memory is kept
    Given the time is "2026-12-20T10:00:00Z"
    And "activities" has proposed the activity "ride-1" as "p-1" titled "Morning ride"
    And the intake processes the waiting candidates
    And "activities" has proposed deleting the activity "ride-1" as "p-2"
    When the intake processes the waiting candidates
    Then the intake says "1 in: 1 marked gone"
    And the reference "hub://activities/ride-1" is marked gone since "2026-12-20T10:00:00Z", its memory kept
    And the proposal "p-2" is decided mark_gone: activities deleted it
    And it is recorded as one action by the system: activities deleted it

  Scenario: A record that comes back is no longer gone
    Given "activities" has proposed the activity "ride-1" as "p-1" titled "Morning ride"
    And the intake processes the waiting candidates
    And "activities" has proposed deleting the activity "ride-1" as "p-2"
    And the intake processes the waiting candidates
    And "activities" has proposed the activity "ride-1" as "p-3" titled "Morning ride"
    When the intake processes the waiting candidates
    Then the reference "hub://activities/ride-1" is not marked gone

  Scenario: A deletion of a record never kept is forgotten
    Given "activities" has proposed deleting the activity "ride-5" as "p-1"
    When the intake processes the waiting candidates
    Then the intake says "1 in: 1 forgotten"
    And no memory holds "hub://activities/ride-5"
    And the proposal "p-1" is decided forget: deleted at activities before the brain kept it
    And nothing is recorded

  Scenario: A record whose memory was deleted waits for an answer
    Given "activities" has proposed the activity "ride-1" as "p-1" titled "Morning ride"
    And the intake processes the waiting candidates
    And the memory holding "hub://activities/ride-1" is called "Morning ride" in this scenario
    And "Morning ride" has been deleted
    And "activities" has proposed the activity "ride-1" as "p-2" titled "Morning ride again"
    When the intake processes the waiting candidates
    Then the intake says "1 in: 1 held"
    And the proposal "p-2" is held: the memory holding hub://activities/ride-1 was deleted: restore it to follow the record again, with the choices forget

  Scenario: A reference held in Claude's mind is not followed
    Given Claude has a note called "Ride notes"
    And "Ride notes" has the reference "hub://activities/ride-1"
    And "activities" has proposed the activity "ride-1" as "p-1" titled "Morning ride"
    When the intake processes the waiting candidates
    Then the intake says "1 in: 1 kept"
    And the proposal "p-1" is decided keep: every activity is kept
    And the owner's mind has a memory called "Morning ride" holding "hub://activities/ride-1"

  Scenario: Aliases that differ only in case are kept once
    Given "activities" has proposed the activity "ride-1" as "p-1" titled "Morning ride" with the aliases "Ride" and "ride"
    When the intake processes the waiting candidates
    Then the intake says "1 in: 1 kept"
    And the memory holding "hub://activities/ride-1" has 1 alias

  Scenario: A kept proposal stored with aliases that differ only in case does not fail
    Given "activities" has the proposal "p-1" of the activity "ride-1" stored with the aliases "Ride" and "ride"
    When the intake processes the waiting candidates
    Then the intake says "1 in: 1 kept"
    And the memory holding "hub://activities/ride-1" has 1 alias

  Scenario: An updating proposal stored with aliases that differ only in case does not fail
    Given "activities" has proposed the activity "ride-1" as "p-1" titled "Morning ride"
    And the intake processes the waiting candidates
    And "activities" has the proposal "p-2" of the activity "ride-1" stored with the aliases "Ride" and "ride"
    When the intake processes the waiting candidates
    Then the intake says "1 in: 1 updated"
    And the memory holding "hub://activities/ride-1" has 1 alias

  Scenario: An older proposal processed after a newer held one is forgotten, not the newer one
    Given "mail" has proposed the mail "m-1" as "p-1" titled "Draft" from "ada@example.com"
    And "mail" has proposed the mail "m-1" as "p-2" titled "Final" from "ada@example.com"
    When the brain handles the received proposal "p-2"
    And the brain handles the received proposal "p-1"
    Then the proposal "p-1" is decided forget: superseded by the newer proposal p-2
    And the proposal "p-2" is held: no filter rule applies, with the choices keep, forget

  Scenario: An older proposal processed after a newer decided one is forgotten
    Given the owner has the rule "invoices are kept" to keep mail from "ada@example.com"
    And "mail" has proposed the mail "m-1" as "p-1" titled "Draft" from "ada@example.com"
    And "mail" has proposed the mail "m-1" as "p-2" titled "Final" from "ada@example.com"
    When the brain handles the received proposal "p-2"
    And the brain handles the received proposal "p-1"
    Then the proposal "p-2" is decided keep: invoices are kept
    And the proposal "p-1" is decided forget: superseded by the newer proposal p-2
    And there is a mail "Final" made by the system, proposed by mail, holding "hub://mail/m-1"

  Scenario: A rule added settles every held proposal of its service, page by page
    Given "mail" has proposed the mail "m-1" as "p-1" titled "One" from "a@example.com"
    And "mail" has proposed the mail "m-2" as "p-2" titled "Two" from "b@example.com"
    And "mail" has proposed the mail "m-3" as "p-3" titled "Three" from "c@example.com"
    And "mail" has proposed the mail "m-4" as "p-4" titled "Four" from "d@example.com"
    And "mail" has proposed the mail "m-5" as "p-5" titled "Five" from "e@example.com"
    And the intake processes the waiting candidates
    And the owner has the rule "five is kept" to keep mail from "e@example.com"
    When the intake settles the held candidates of "mail", 2 at a time
    Then the intake says "1 in: 1 kept"
    And the proposal "p-5" is decided keep: five is kept

  Scenario: A mail no rule covers is held with keep and forget
    Given "mail" has proposed the mail "m-1" as "p-1" titled "Your invoice" from "billing@example.com"
    When the intake processes the waiting candidates
    Then the intake says "1 in: 1 held"
    And the proposal "p-1" is held: no filter rule applies, with the choices keep, forget
    And no memory holds "hub://mail/m-1"
    And nothing is recorded

  Scenario: An unfamiliar service proposing a topic with no rule is held
    Given "recipes" has proposed the topic "soup" as "p-1" titled "Soup"
    When the intake processes the waiting candidates
    Then the proposal "p-1" is held: no filter rule applies, with the choices keep, forget

  Scenario: A rule keeps what a service proposes, with its reason
    Given the owner has the rule "recipes are kept" to keep topics from "recipes"
    And "recipes" has proposed the topic "soup" as "p-1" titled "Soup"
    When the intake processes the waiting candidates
    Then the proposal "p-1" is decided keep: recipes are kept
    And there is a topic "Soup" made by the system, proposed by recipes, holding "hub://recipes/soup"

  Scenario: A rule keeps a sender's mail, with its text
    Given the owner has the rule "the bank's mail is kept" to keep mail from "Ada@Example.com"
    And "mail" has proposed the mail "m-1" as "p-1" titled "Your statement" from "ada@example.com" with the text "Balance: 12 000"
    When the intake processes the waiting candidates
    Then the proposal "p-1" is decided keep: the bank's mail is kept
    And the memory holding "hub://mail/m-1" is a mail "Your statement" with the text "Balance: 12 000"
    And the proposal "p-1" keeps no text

  Scenario: A rule for a domain covers every address at that host and below it
    Given the owner has the rule "the example mail is forgotten" to forget mail from "@example.com"
    And "mail" has proposed the mail "m-1" as "p-1" titled "Weekly" from "digest@news.example.com"
    And "mail" has proposed the mail "m-2" as "p-2" titled "Hello" from "ada@example.com"
    And "mail" has proposed the mail "m-3" as "p-3" titled "Weekly" from "digest@example.org"
    When the intake processes the waiting candidates
    Then the intake says "3 in: 2 forgotten, 1 held"
    And the proposal "p-1" is decided forget: the example mail is forgotten
    And the proposal "p-2" is decided forget: the example mail is forgotten
    And the proposal "p-3" is held: no filter rule applies, with the choices keep, forget

  Scenario: A rule for an address decides before a rule for its domain, whichever is newer
    Given the owner has the rule "Ada's mail is kept" to keep mail from "ada@example.com"
    And the owner has the rule "the example mail is forgotten" to forget mail from "@example.com"
    And "mail" has proposed the mail "m-1" as "p-1" titled "Hello" from "ada@example.com"
    And "mail" has proposed the mail "m-2" as "p-2" titled "Hello" from "bob@example.com"
    When the intake processes the waiting candidates
    Then the proposal "p-1" is decided keep: Ada's mail is kept
    And the proposal "p-2" is decided forget: the example mail is forgotten

  Scenario: A rule naming a part of the subject decides before one without
    Given the owner has the rule "the shop is forgotten" to forget mail from "@shop.example.com"
    And the owner has the rule "orders are kept" to keep mail from "@shop.example.com" with "ORDER" in the subject
    And "mail" has proposed the mail "m-1" as "p-1" titled "Your order is on its way" from "no-reply@shop.example.com"
    And "mail" has proposed the mail "m-2" as "p-2" titled "Sale" from "no-reply@shop.example.com"
    When the intake processes the waiting candidates
    Then the proposal "p-1" is decided keep: orders are kept
    And the proposal "p-2" is decided forget: the shop is forgotten

  Scenario: A rule can name a part of the subject for every sender
    Given the owner has the rule "invoices are kept" to keep mail with "invoice" in the subject
    And "mail" has proposed the mail "m-1" as "p-1" titled "Your Invoice" from "someone@example.org"
    When the intake processes the waiting candidates
    Then the proposal "p-1" is decided keep: invoices are kept

  Scenario: A newer proposal of a record settles its older held one
    Given "mail" has proposed the mail "m-1" as "p-1" titled "Draft" from "ada@example.com"
    And the intake processes the waiting candidates
    And "mail" has proposed the mail "m-1" as "p-2" titled "Final" from "ada@example.com"
    When the intake processes the waiting candidates
    Then the proposal "p-1" is decided forget: superseded by the newer proposal p-2
    And the proposal "p-2" is held: no filter rule applies, with the choices keep, forget

  Scenario: A candidate that can't be carried out fails, and the others go on
    Given "activities" has the proposal "p-1" of an activity that cannot be kept
    And "activities" has proposed the activity "ride-2" as "p-2" titled "Morning ride"
    When the intake processes the waiting candidates
    Then the intake says "2 in: 1 kept, 1 failed"
    And the proposal "p-1" failed: The memory can't be made: properties of an activity need its sport
    And there is an activity "Morning ride" made by the system, proposed by activities, holding "hub://activities/ride-2"

  Scenario: A forgotten mail more than 30 days old is reduced to its reference
    Given the time is "2026-11-01T10:00:00Z"
    And the owner has the rule "newsletters are forgotten" to forget mail from "@news.example.com"
    And the owner has the rule "the bank's mail is kept" to keep mail from "@bank.example.com"
    And "mail" has proposed the mail "m-1" as "p-1" titled "Weekly news" from "digest@news.example.com"
    And "mail" has proposed the mail "m-2" as "p-2" titled "Statement" from "info@bank.example.com"
    And the intake processes the waiting candidates
    And the time is "2026-12-01T10:00:01Z"
    When the intake processes the waiting candidates
    Then the intake says "nothing waiting"
    And the proposal "p-1" keeps only its reference
    And the proposal "p-2" is still titled "Statement"

  Scenario: A mail forgotten 30 days ago or less keeps its subject
    Given the time is "2026-11-01T10:00:00Z"
    And the owner has the rule "newsletters are forgotten" to forget mail from "@news.example.com"
    And "mail" has proposed the mail "m-1" as "p-1" titled "Weekly news" from "digest@news.example.com"
    And the intake processes the waiting candidates
    And the time is "2026-12-01T10:00:00Z"
    When the intake processes the waiting candidates
    Then the proposal "p-1" is still titled "Weekly news"
