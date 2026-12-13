# conflict-resolution Specification

## Purpose

Lets backend users find workspace versions that cannot be published because
of conflicts or unknown changes, and resolve them field by field so they can
be published.

## Requirements

### Requirement: Overview of conflicting versions
The workspaces module SHALL offer a conflicts view that lists every
conflicting or unverifiable version in the user's current workspace that the
user may see, showing the record, the workspace and the affected fields, and
SHALL open the resolve dialog for a listed version. The view SHALL offer a
way back to the workspaces module that keeps the selected page.

#### Scenario: Listing respects workspace access
- **GIVEN** conflicting versions in workspaces W1 and W2
- **AND** the user has access to both and works in W1
- **WHEN** the user opens the conflicts view
- **THEN** only the version in W1 is listed

#### Scenario: Listing respects record access
- **GIVEN** the user works in W, where A and B have conflicting versions
- **AND** the user may not see the page of B
- **WHEN** the user opens the conflicts view
- **THEN** only the version of A is listed

#### Scenario: Back to the workspaces module
- **GIVEN** the user opened the conflicts view from the workspaces module on page P
- **WHEN** the user goes back
- **THEN** the workspaces module shows page P

### Requirement: Show conflicting fields side by side
The resolve dialog SHALL show every field to decide in the same frame: the
workspace value, the result and the live value side by side, followed by
the decisions for the field. No field SHALL name its original value; the
workspace and live columns mark what each side changed instead. Text
fields whose value is not valid UTF-8 SHALL show their raw values and
offer no merge. A dialog with merged fields SHALL explain the merge result
once, not in every field.

#### Scenario: Dialog content
- **GIVEN** the version of A in W changed the select field Y from "a" to "b" and live Y is "c"
- **WHEN** the user opens the resolve dialog for the version
- **THEN** field Y is shown with workspace "b", a result and live "c", and names no original

#### Scenario: Changes marked instead of an original
- **GIVEN** the version of A in W changed the text field Y from "a b" to "a 2" and live Y is "1 b"
- **WHEN** the user opens the resolve dialog for the version
- **THEN** field Y names no original and marks "2" as the workspace change and "1" as the live change

#### Scenario: Merge explained once
- **GIVEN** the version of A in W has merged text in the fields X and Y
- **WHEN** the user opens the resolve dialog for the version
- **THEN** the dialog explains the merge result once above the fields and not in X or Y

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

### Requirement: Resolve by taking the live value
Choosing "take live" for a field SHALL set the version's field to the current
live value and remove the conflict of that field. Inline and file fields SHALL
offer only "keep workspace", because their content lives in child records
that are resolved on their own versions or in the record form.

#### Scenario: Take live
- **GIVEN** field Y of the version of A in W is in conflict with live Y = "c"
- **WHEN** the user resolves Y with "take live"
- **THEN** the version has Y = "c" and Y is not in conflict

#### Scenario: Inline field
- **GIVEN** the version of A in W has a conflict in an inline field
- **WHEN** the user opens the resolve dialog for the version
- **THEN** the inline field offers only "keep workspace"

### Requirement: Resolve by keeping the workspace value
Choosing "keep workspace" for a field SHALL leave the version's field
unchanged and remove the conflict of that field until live changes the field
again.

#### Scenario: Keep workspace
- **GIVEN** field Y of the version of A in W is in conflict, workspace "b", live "c"
- **WHEN** the user resolves Y with "keep workspace"
- **THEN** the version keeps Y = "b" and Y is not in conflict

#### Scenario: Live changes again after resolving
- **GIVEN** field Y was resolved with "keep workspace" while live Y was "c"
- **WHEN** live Y is changed to "d"
- **THEN** Y is in conflict again

### Requirement: Edit values in the record form
The resolve dialog SHALL decide between the workspace value, the live value
and the merge result, and SHALL NOT offer to edit a field as a whole value.
A dialog the user may resolve SHALL link once to the record form of the
version, where any other value is set, unless it was opened from that
record form. Following the link SHALL close the dialog and open the record
form in the backend's content area; closing the record form SHALL return to
the view the dialog was opened from.

#### Scenario: No whole-value editing
- **GIVEN** the version of A in W has conflicts in the text field X, the list field Y and the select field Z
- **WHEN** the user opens the resolve dialog for the version
- **THEN** none of X, Y and Z offers to edit the field as a whole value
- **AND** the dialog links once to the record form of A in W

#### Scenario: Correcting a clean merge
- **GIVEN** the header merge result is "One pear a day" without conflict
- **WHEN** the user wants the header "One pear a day keeps"
- **THEN** the dialog offers no way to enter it and the user follows the link to the record form

#### Scenario: Read-only dialog
- **GIVEN** a user working in W2 opens the resolve dialog for a version in W1
- **WHEN** the dialog is shown read-only
- **THEN** it does not link to the record form

#### Scenario: Following the link to the record form
- **GIVEN** the user opened the resolve dialog for the version of A in W from the conflicts view
- **WHEN** the user follows the link to the record form
- **THEN** the dialog closes and the record form of A in W opens in the content area, with the backend's module menu and top bar still shown
- **AND** closing the record form shows the conflicts view again

#### Scenario: Content area keeps its page
- **GIVEN** the content area shows a record form with unsaved changes and the user saved a decision in the resolve dialog
- **WHEN** the user follows the link to the record form and chooses to keep editing the unsaved form
- **THEN** the dialog stays open
- **AND** closing the dialog reloads the content area

#### Scenario: Opened from the record form
- **GIVEN** the user edits A in W and Y of the version is in conflict
- **WHEN** the user opens the resolve dialog with the control of Y
- **THEN** the dialog does not link to the record form

### Requirement: Reject decisions on an outdated live value
The dialog SHALL post, for every field, which live value it showed. Saving
SHALL reject the decisions when the live value of a decided field changed
since, save nothing, and show the dialog again with the current values.

#### Scenario: Live changes while deciding
- **GIVEN** the dialog shows field Y with live Y = "c"
- **WHEN** live Y is changed to "d" and the user then saves a decision for Y
- **THEN** the version is unchanged, Y stays in conflict and the dialog shows live Y = "d"

### Requirement: Resolving content restarts the review
Resolving that changes the version's content SHALL be saved as a regular edit
in the workspace, which records history and resets the stage to editing.
Resolving with "keep workspace" only SHALL NOT change the stage.

#### Scenario: Stage after resolving
- **GIVEN** the version of A in W is in the publish stage with conflicts in Y and Z
- **WHEN** the user resolves Y with "take live" and Z with "keep workspace"
- **THEN** the version is in the editing stage

#### Scenario: Stage kept
- **GIVEN** the version of A in W is in the publish stage with a conflict in Y
- **WHEN** the user resolves Y with "keep workspace"
- **THEN** the version is still in the publish stage

### Requirement: Resolve unverifiable versions
For an unverifiable version the resolve dialog SHALL show every field where
the version differs from live and let the user decide for each whether the
workspace value is kept or the live value is taken. Afterwards the version
SHALL no longer be unverifiable.

#### Scenario: Deciding all differing fields
- **GIVEN** the version of A in W is unverifiable and differs from live in Y and Z
- **WHEN** the user keeps the workspace value of Y and takes the live value of Z
- **THEN** the version is not unverifiable, Y is a workspace change and Z equals live

### Requirement: Open the dialog from the record context menu
The context menu of a record SHALL offer to resolve conflicts when the
record's version in the user's current workspace is conflicting or
unverifiable, and SHALL NOT offer it otherwise.

#### Scenario: Context menu item
- **GIVEN** the user works in W, where A has a conflicting version and B a version without conflict
- **WHEN** the user opens the context menu of A and of B
- **THEN** only the menu of A offers to resolve conflicts

### Requirement: Open the dialog for a single field from the record form
When editing a version in its workspace, each conflicting field SHALL show a
control that opens the resolve dialog limited to that field. Fields without
conflict SHALL show no such control. When the form has unsaved changes, the
control SHALL ask to save them first and SHALL open the dialog for the field
only after the form was saved; cancelling SHALL keep the form unchanged.

#### Scenario: Field control
- **GIVEN** the version of A in W has a conflict in Y but not in Z
- **WHEN** the user edits A in W
- **THEN** Y shows the control, Z does not
- **AND** the control opens the resolve dialog showing only Y

#### Scenario: Unsaved changes are saved first
- **GIVEN** the user edits A in W, Y is in conflict and the user changed Z without saving
- **WHEN** the user uses the control of Y and confirms saving
- **THEN** the form is saved with the new Z
- **AND** the resolve dialog for Y opens once the form is shown again, if Y is still in conflict

#### Scenario: Saving first is cancelled
- **GIVEN** the user edits A in W, Y is in conflict and the user changed Z without saving
- **WHEN** the user uses the control of Y and cancels
- **THEN** no dialog opens and the form still shows the unsaved Z

### Requirement: Resolving requires edit access in the workspace
Only a user who is in the version's workspace and may edit the record SHALL
resolve its conflicts. Other users SHALL see the dialog read-only with a hint
why.

#### Scenario: User in another workspace
- **GIVEN** the version of A in W1 has a conflict
- **WHEN** a user working in W2 opens the resolve dialog of that version
- **THEN** the dialog is read-only and says resolving requires switching to W1

### Requirement: Merge view for text fields
The merge view SHALL show a text field in three columns: the workspace
value, the result and the live value, one row per merge chunk.
It SHALL mark in the workspace and live columns what each side changed
compared to the original value.

#### Scenario: Changes marked per side
- **GIVEN** the original Y is "one two three", workspace Y is "one 2 three" and live Y is "one two 3"
- **WHEN** the user opens the merge view of the multi-line text field Y
- **THEN** the workspace column marks "2" as changed and the live column marks "3" as changed

### Requirement: Pre-fill changes that do not overlap
The merge view SHALL pre-fill the result with the original value, the
workspace changes and the live changes that do not overlap. Changes of both
sides to the same part of the text SHALL become a conflict chunk. Merging
SHALL never split an HTML tag.

#### Scenario: Non-overlapping changes merged
- **GIVEN** the original Y is "one two three", workspace Y is "one 2 three" and live Y is "one two 3"
- **WHEN** the user opens the merge view of Y
- **THEN** the result is "one 2 3" and Y has no conflict chunk

#### Scenario: Overlapping changes
- **GIVEN** the original Y is "one two three", workspace Y is "one 2 three" and live Y is "one zwei three"
- **WHEN** the user opens the merge view of Y
- **THEN** Y has one conflict chunk with workspace "2" and live "zwei"

#### Scenario: Same change on both sides
- **GIVEN** the original Y is "one two", workspace Y and live Y are both "one 2"
- **WHEN** the user opens the merge view of Y
- **THEN** the result is "one 2" and Y has no conflict chunk

#### Scenario: HTML tags kept whole
- **GIVEN** the original Y is `<p>Hello</p>`, workspace Y is `<p class="lead">Hello</p>` and live Y is `<p>Hello world</p>`
- **WHEN** the user opens the merge view of Y
- **THEN** the result is `<p class="lead">Hello world</p>`

### Requirement: Decide conflict chunks
For each conflict chunk the user SHALL choose to take the workspace text, the
live text, both, or to edit the chunk. Saving the merge result SHALL set the
version's field to the merged text with every chunk decision applied and
remove the conflict of that field.

#### Scenario: Chunk decisions saved
- **GIVEN** Y has one conflict chunk with workspace "2" and live "zwei" in "one _ three"
- **WHEN** the user takes both and saves
- **THEN** the version has Y = "one 2zwei three" and Y is not in conflict

#### Scenario: Chunk edited
- **GIVEN** Y has one conflict chunk with workspace "2" and live "zwei" in "one _ three"
- **WHEN** the user edits the chunk to "two" and saves
- **THEN** the version has Y = "one two three" and Y is not in conflict

### Requirement: Undecided conflict chunks block the merge result
The merge result of a field SHALL be saved only when every conflict chunk of
that field is decided. The user SHALL still be able to keep the workspace
value or take the live value of the whole field.

#### Scenario: Undecided chunk
- **GIVEN** Y has two conflict chunks and the user decided only one
- **WHEN** the user looks at the decisions of Y
- **THEN** saving the merge result of Y is not possible
- **AND** "keep workspace" and "take live" for Y are still possible

### Requirement: Merge view without original value
For an unverifiable version, or when the original value of a field is
unknown, the merge view SHALL compare the workspace value with the live value
only. Every difference SHALL be a conflict chunk and nothing SHALL be
pre-filled from either side.

#### Scenario: Unverifiable version
- **GIVEN** the version of A in W is unverifiable, workspace Y is "one 2 three" and live Y is "one two 3"
- **WHEN** the user opens the merge view of Y
- **THEN** Y has two conflict chunks: workspace "2" against live "two", and workspace "three" against live "3"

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

#### Scenario: Single-line text with a switch
- **GIVEN** the original header is "An apple a day", workspace is "An pear a day" and live is "One apple a day"
- **WHEN** the user opens the resolve dialog for the version
- **THEN** the header preview shows the result "One pear a day" with a switch to its merge view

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

### Requirement: Result column shows the chosen value
The result column of every field SHALL show the value the field gets with
the current decision: the workspace value for "keep workspace", the live
value for "take live", or the merge result. Without a decision it SHALL
show the pre-filled merge result where the field has one, and otherwise
that no decision is made.

#### Scenario: Taking live
- **GIVEN** the select field Z has workspace "Left" and live "Right"
- **WHEN** the user chooses "take live" for Z
- **THEN** the result column of Z shows "Right"

#### Scenario: Undecided field without merge
- **GIVEN** the select field Z has workspace "Left" and live "Right" and no decision
- **WHEN** the user looks at the result column of Z
- **THEN** it shows that Z is not decided yet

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

### Requirement: Original of untouched relation fields
A relation field the workspace did not change, which conflicts because live
changed it, SHALL use the workspace value as its original value, and its
changes SHALL be attributed to live only.

#### Scenario: Category added on live only
- **GIVEN** the version of A in W did not change the categories "Fruit" and live added "Vegetables"
- **WHEN** the user opens the resolve dialog for the version
- **THEN** the categories merge "Vegetables" in without conflict and mark it as a live change

### Requirement: No separate conflicts module
The extension SHALL NOT add a backend module of its own to the module menu.

#### Scenario: Module menu
- **WHEN** a user opens the backend
- **THEN** the module menu contains no "Workspace conflicts" module

### Requirement: Refresh the opener only after a saved decision
Closing the resolve dialog SHALL refresh the view it was opened from only
when a decision was saved in the dialog, or was submitted and its response
is not shown yet. Closing a dialog in which nothing was saved, or in which
saving was rejected, SHALL leave the view as it is.

#### Scenario: Closing without a decision
- **GIVEN** the user edits A in W and Y is in conflict
- **WHEN** the user opens the resolve dialog with the control of Y and closes it without saving a decision
- **THEN** the record form is not reloaded

#### Scenario: Closing after a saved decision
- **GIVEN** the user opened the resolve dialog from the conflicts view
- **WHEN** the user saves a decision and closes the dialog
- **THEN** the conflicts view is refreshed

#### Scenario: Closing while a decision is being saved
- **GIVEN** the user edits A in W and Y is in conflict
- **WHEN** the user submits a decision for Y and closes the dialog before the response is shown
- **THEN** the record form is reloaded

#### Scenario: Closing after a rejected decision
- **GIVEN** the user opened the resolve dialog and the live value changed while deciding
- **WHEN** saving the decision is rejected and the user closes the dialog
- **THEN** the view the dialog was opened from is not refreshed

### Requirement: Conflicts control in every workspace
The workspaces module SHALL show a control in every workspace that opens
the conflicts view and shows how many versions the view lists, also when
that count is 0. A count above 0 SHALL be highlighted as a warning; a
count of 0 SHALL be shown neutral. The control SHALL NOT appear when the
user works in live or has access to no workspace at all.

#### Scenario: Workspace with conflicts
- **GIVEN** the user works in W, where the conflicts view would list 3 versions
- **WHEN** the user opens the workspaces module
- **THEN** it shows the control with the count 3, highlighted as a warning
- **AND** the control opens the conflicts view

#### Scenario: Workspace without conflicts
- **GIVEN** the user works in W, where no version is conflicting or unverifiable
- **WHEN** the user opens the workspaces module
- **THEN** it shows the control with the count 0, shown neutral
- **AND** the control opens the conflicts view, which reports that no version is blocked

#### Scenario: No control in live
- **GIVEN** the user works in live
- **WHEN** the user opens the workspaces module
- **THEN** it shows no conflicts control

#### Scenario: No control without workspace access
- **GIVEN** the user may use neither live nor any workspace
- **WHEN** the user opens the workspaces module
- **THEN** it shows no conflicts control
