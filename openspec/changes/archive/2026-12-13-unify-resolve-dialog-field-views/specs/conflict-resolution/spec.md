# Spec Delta

## MODIFIED Requirements

### Requirement: Show conflicting fields side by side
The resolve dialog SHALL show every field to decide in the same frame: the
workspace value, the result and the live value side by side, followed by
the decisions for the field. The original value SHALL be named where it is
known. Text fields whose value is not valid UTF-8 SHALL show their raw
values and offer no merge.

#### Scenario: Dialog content
- **GIVEN** the version of A in W changed Y from "a" to "b" and live Y is "c"
- **WHEN** the user opens the resolve dialog for the version
- **THEN** field Y is shown with original "a", workspace "b", a result and live "c"

#### Scenario: Same frame for every field kind
- **GIVEN** the version of A in W has conflicts in the rich-text field X, the text field Y and the select field Z
- **WHEN** the user opens the resolve dialog for the version
- **THEN** X, Y and Z are each shown with a workspace, a result and a live column and their decisions below

#### Scenario: Text field in the merge view
- **GIVEN** the version of A in W has a conflict in the text field Y and in the single select field Z
- **WHEN** the user opens the resolve dialog for the version
- **THEN** Y offers its merge view and Z offers no merge view

#### Scenario: Text field not valid UTF-8
- **GIVEN** the version of A in W has a conflict in the text field Y and the value of Y holds Latin-1 bytes
- **WHEN** the user opens the resolve dialog for the version
- **THEN** Y is shown with its raw values and without merge view

### Requirement: Merge view for text fields
The merge view SHALL show a multi-line text field in three columns: the
workspace value, the result and the live value, one row per merge chunk.
It SHALL mark in the workspace and live columns what each side changed
compared to the original value.

#### Scenario: Changes marked per side
- **GIVEN** the original Y is "one two three", workspace Y is "one 2 three" and live Y is "one two 3"
- **WHEN** the user opens the merge view of the multi-line text field Y
- **THEN** the workspace column marks "2" as changed and the live column marks "3" as changed

## ADDED Requirements

### Requirement: Readable preview of every field
Every field SHALL be shown as a readable preview by default. Text SHALL be
shown as text with its line breaks, rich text rendered, and values that
stand for records or items SHALL be shown by their labels as in the record
form. Where a field has a merge view, a switch SHALL change between preview
and merge view.

#### Scenario: Categories shown by label
- **GIVEN** the version of A in W has category "Fruit" and live A has categories "Vegetables" and "Fruit"
- **WHEN** the user opens the resolve dialog for the version
- **THEN** the preview of the categories field shows "Fruit" for workspace and "Vegetables, Fruit" for live, not their uids

#### Scenario: Select item shown by label
- **GIVEN** the select field Z has the items "Left" (value 0) and "Right" (value 1), workspace Z is 0 and live Z is 1
- **WHEN** the user opens the resolve dialog for the version
- **THEN** the preview of Z shows "Left" for workspace and "Right" for live

#### Scenario: Multi-line text with a switch
- **GIVEN** the version of A in W has a conflict in the multi-line plain text field Y
- **WHEN** the user opens the resolve dialog for the version
- **THEN** Y is shown as preview with a switch to its merge view

#### Scenario: Inline field preview
- **GIVEN** the version of A in W has a conflict in an inline field with child records "Image 1" and "Image 2"
- **WHEN** the user opens the resolve dialog for the version
- **THEN** the preview shows the child records by their titles

### Requirement: Changes marked per side in two colours
The preview and the merge view SHALL mark what the workspace changed in one
colour and what live changed in another, in the workspace, live and result
columns alike. A change both sides made the same way SHALL be marked alike
in all columns. Parts that neither side changed SHALL NOT be marked.

#### Scenario: Result shows which side changed what
- **GIVEN** the original header is "An apple a day", workspace is "An pear a day" and live is "One apple a day"
- **WHEN** the user opens the resolve dialog for the version
- **THEN** the result "One pear a day" marks "One" in the live colour and "pear" in the workspace colour

### Requirement: Result column follows the decision
The result column of every field SHALL show the value the field gets with
the current decision: the workspace value for "keep workspace", the live
value for "take live", the merge result or the manual value. Without a
decision it SHALL show the pre-filled merge result where the field has
one, and otherwise that no decision is made.

#### Scenario: Taking live
- **GIVEN** the select field Z has workspace "Left" and live "Right"
- **WHEN** the user chooses "take live" for Z
- **THEN** the result column of Z shows "Right"

#### Scenario: Undecided field without merge
- **GIVEN** the select field Z has workspace "Left" and live "Right" and no decision
- **WHEN** the user looks at the result column of Z
- **THEN** it shows that Z is not decided yet

#### Scenario: Manual rich text without merge is sanitized
- **GIVEN** the rich-text field B has no merge result and its manual value is `<img src=x onerror=alert(1)>`
- **WHEN** the user chooses "edit manually" for B
- **THEN** the result column of B shows the image without the `onerror` attribute

### Requirement: Inline merge view for single-line text
A single-line text field SHALL be shown in one view without switch: the
workspace value, the result and the live value each on one line, with the
changes of each side marked. Each conflict chunk SHALL be decided in place
in the result line.

#### Scenario: Merged line reads as one sentence
- **GIVEN** the original header is "An apple a day", workspace is "An pear a day" and live is "One apple a day"
- **WHEN** the user opens the resolve dialog for the version
- **THEN** the result line reads "One pear a day" without a switch to another view

#### Scenario: Conflict decided in the line
- **GIVEN** the original header is "An apple", workspace is "An pear" and live is "An plum"
- **WHEN** the user takes live for the conflict chunk in the result line
- **THEN** the result line reads "An plum" and "Use merge result" becomes possible

### Requirement: Merge multi-value list fields
A field that holds a list of records or items (categories, multiple select,
group) SHALL be merged item by item: an item one side added or removed SHALL
be taken over and items neither side changed SHALL be kept. The result SHALL
keep the order of live and append the items the workspace added. Without a
known original, each item in only one side SHALL be a conflict.
A relation that holds a single item (maxitems 1, a oneToOne or manyToOne
relationship) SHALL be decided as a whole value, not merged item by item.

#### Scenario: Single-value relation changed on both sides
- **GIVEN** the original shortcut of page A is "News", workspace is "Blog" and live is "Events"
- **WHEN** the user opens the resolve dialog for the version
- **THEN** the shortcut is offered as a whole value to choose and no merged list "Events, Blog" is pre-filled

#### Scenario: Live added a category
- **GIVEN** the original categories are "Fruit", workspace is "Fruit" and live is "Vegetables, Fruit"
- **WHEN** the user opens the resolve dialog for the version
- **THEN** the result is "Vegetables, Fruit" without conflict and "Use merge result" is possible

#### Scenario: Both sides added different items
- **GIVEN** the original categories are "Fruit", workspace is "Fruit, Nuts" and live is "Vegetables, Fruit"
- **WHEN** the user opens the resolve dialog for the version
- **THEN** the result is "Vegetables, Fruit, Nuts" without conflict

#### Scenario: Removed on one side, added on the other
- **GIVEN** the original categories are "Fruit", workspace is "" and live is "Fruit, Vegetables"
- **WHEN** the user opens the resolve dialog for the version
- **THEN** the result is "Vegetables" without conflict

#### Scenario: Unknown original
- **GIVEN** the version of A in W is unverifiable, workspace categories are "Fruit" and live are "Vegetables"
- **WHEN** the user opens the resolve dialog for the version
- **THEN** "Fruit" and "Vegetables" are each a conflict to decide and nothing is pre-filled

#### Scenario: Saved merge result
- **GIVEN** the categories merge result is "Vegetables, Fruit"
- **WHEN** the user saves with "Use merge result"
- **THEN** the version has the categories "Vegetables, Fruit" and the field is not in conflict

### Requirement: Manual edit of list fields
Besides its merge result, a list field SHALL be offered for manual editing
as a whole value, so the user can set an order or item list the merge does
not produce.

#### Scenario: Custom order by manual edit
- **GIVEN** the categories merge result is "Vegetables, Fruit" without conflict
- **WHEN** the user edits the list manually to "Fruit, Vegetables" and saves
- **THEN** the version has the categories "Fruit, Vegetables" in that order

### Requirement: Original of untouched relation fields
A relation field the workspace did not change, which conflicts because live
changed it, SHALL show the workspace value as its original value, and its
changes SHALL be attributed to live only.

#### Scenario: Category added on live only
- **GIVEN** the version of A in W did not change the categories "Fruit" and live added "Vegetables"
- **WHEN** the user opens the resolve dialog for the version
- **THEN** the categories field shows original "Fruit" and marks "Vegetables" as a live change

## REMOVED Requirements

### Requirement: Rendered mode for rich-text fields
**Reason**: Replaced by "Readable preview of every field": every field gets a preview, and the switch to the merge view is no longer limited to rich-text fields.
**Migration**: None; rich-text fields keep the rendered preview and the switch to the source merge view.
