Feature: Embed text
  In order to compare a question with the memories by meaning
  As the embedder
  I want each text made its vector by the model, one at a time

  Rules:
    - A text is embedded as a question (what someone searches with) or as a passage (a memory's text); the model embeds the two differently.
    - The same text in the same role gives the same vector, named by the model version that made it.
    - An empty text, or a role that is neither, is refused.

  Scenario: The same text gives the same vector; as a question and as a passage, two
    When the embedder embeds "Esti kerékpározás" as a question
    Then the vector is made by "test-model"
    When the embedder embeds "Esti kerékpározás" as a question
    Then the vector is the same as the first
    When the embedder embeds "Esti kerékpározás" as a passage
    Then the vector differs from the first

  Scenario: A text that can't be embedded is refused
    When the embedder embeds "  " as a question
    Then it is refused because text is empty: there is nothing to embed
    When the embedder embeds "Esti kerékpározás" as a recipe
    Then it is refused because role "recipe" is not question or passage
