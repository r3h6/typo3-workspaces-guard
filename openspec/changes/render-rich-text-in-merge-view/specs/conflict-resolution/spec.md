# Spec Delta

## ADDED Requirements

### Requirement: Rendered mode for rich-text fields
The merge view SHALL show a rich-text field rendered by default: the
workspace value, the merge result and the live value each as formatted text.
A switch SHALL change between rendered and source mode. Text fields that are
not rich text SHALL show only the source mode, without a switch.

#### Scenario: Rich-text field rendered by default
- **GIVEN** the version of A in W has a conflict in the rich-text field Y and in the plain text field Z
- **WHEN** the user opens the resolve dialog for the version
- **THEN** Y is shown rendered with a switch to the source mode
- **AND** Z is shown as source without a switch

#### Scenario: Switch to source
- **GIVEN** the merge view of the rich-text field Y is in rendered mode
- **WHEN** the user switches Y to source mode
- **THEN** Y shows the source of its three columns and the conflict chunk decisions

### Requirement: Mark changes in rendered mode
Rendered mode SHALL mark the text each side changed compared to the original
value, like the source mode. Marking SHALL never change the HTML structure of
a value.

#### Scenario: Changed word marked inside formatting
- **GIVEN** the original Y is `<p>one <strong>two</strong></p>`, workspace Y is `<p>one <strong>2</strong></p>` and live Y equals the original
- **WHEN** the user opens the merge view of Y in rendered mode
- **THEN** the workspace column shows "one **2**" with "2" marked as changed and still bold

#### Scenario: Tag with ">" in an attribute not marked
- **GIVEN** workspace Y changed a link `<a href="/x" title="a > b">text</a>`
- **WHEN** the user opens the merge view of Y in rendered mode
- **THEN** only the changed text is marked and the tag, including the attribute value with ">", is unchanged

### Requirement: Rendered result follows the chunk decisions
The rendered result SHALL show the merge result with every decided conflict
chunk filled in and update when a decision changes. An undecided conflict
chunk SHALL show as a placeholder, and rendered mode SHALL name the number of
undecided chunks.

#### Scenario: Undecided chunk in the rendered result
- **GIVEN** Y has one conflict chunk with workspace "2" and live "zwei" in `<p>one _ three</p>`
- **WHEN** the user opens the merge view of Y in rendered mode
- **THEN** the result shows "one", a placeholder and "three", and the view names one undecided chunk

#### Scenario: Decision shown rendered
- **GIVEN** Y has one conflict chunk with workspace "2" and live "zwei" in `<p>one _ three</p>`
- **WHEN** the user takes live in source mode and switches back to rendered mode
- **THEN** the result shows "one zwei three" and no undecided chunk

### Requirement: Rendered field content runs no code
Rendered mode SHALL NOT run scripts or event handlers contained in a field
value, and SHALL NOT give field content access to the backend page. The
workspace and live values and the result with the decided conflict chunks
SHALL be sanitized before they are rendered.

#### Scenario: Script in a field value
- **GIVEN** live Y of the rich-text field Y contains `<img src="x" onerror="alert(1)">` and `<script>alert(2)</script>`
- **WHEN** the user opens the merge view of Y in rendered mode
- **THEN** no script runs and the rendered live column contains neither the `onerror` attribute nor the `script` element

#### Scenario: Script in a decided conflict chunk
- **GIVEN** live Y contains `<img src="x" onerror="alert(1)">` and `<style>` inside a conflict chunk
- **WHEN** the user takes live for that chunk
- **THEN** the rendered result contains neither the `onerror` attribute nor the `style` element
