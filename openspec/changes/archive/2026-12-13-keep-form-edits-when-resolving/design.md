## Context

`resolve-dialog.js` opens the resolve dialog in an iframe modal for three
openers: the conflicts view, the record context menu and the field control
of the record form (`ConflictFieldWizard`). On `typo3-modal-hidden` it
always runs the opener's callback: a page reload for the conflicts view and
the record form, a content frame refresh for the context menu.

Resolving writes to the version row at once through DataHandler and rebases
the version state onto the live value. The record form still holds the old
value of the resolved field. Without a reload, a later save of the form
would write that old value back. Because the state was rebased, the change
would not show as a conflict again. So the record form must not stay open
with stale values after a saved decision. It also must not lose unsaved
edits through the reload.

## Goals / Non-Goals

**Goals:**
- No unsaved form edit is lost and no stale form value overwrites a
  resolution.
- No refresh after a dialog in which nothing was saved.

**Non-Goals:**
- Writing resolved values into the open form without a reload.
- Handing decisions to the form to save them with it.
- Preserving unsaved edits across a reload.

## Decisions

### Save the form before opening the dialog

```mermaid
sequenceDiagram
    participant U as User
    participant C as Field control
    participant F as FormEngine
    participant D as Resolve dialog
    U->>C: click
    alt form has unsaved changes
        C->>U: confirm "Save and resolve" / "Cancel"
        U->>C: Save and resolve
        C->>C: remember dialog URL in sessionStorage
        C->>F: saveDocument()
        F-->>C: form shown again, module loads
        C->>C: take remembered URL, open if its control is still shown
    end
    C->>D: open
    D-->>C: closed
    C->>F: reload only if a decision was saved
```

The field control gets its own module (`field-control.js`) and its own
marker attribute (`data-workspacesguard-field-control`), and only that
module imports FormEngine. The confirmation labels come from
`locallang.xlf` and reach the module as data attributes of the control,
which avoids loading the whole label file into `TYPO3.lang`. If
`FormEngine.hasChange()` is true, it asks for confirmation with
`Modal.confirm`. On confirm, it stores the dialog URL under one
sessionStorage key and calls `FormEngine.saveDocument()`. When the module
loads again, it reads and removes the key. It opens the dialog only if a
control with that URL is rendered, which means the field is still in
conflict after the save.

Because the dialog compares saved values, saving first also makes it decide
on what the user typed.

Alternatives: write the resolved value into the form field from JS (needs
per-type code for text, select, group and CKEditor), or let the dialog hand
the decision to the form and apply it when the form is saved (the same
value injection, plus server plumbing). Both were rejected as much larger.
A plain warning before opening was rejected because the user would still
lose the changes.

### Detect a saved decision in the dialog document

After a successful `resolve()`, `ResolveController` assigns `resolved`.
`Resolve.html` then renders a `data-workspacesguard-resolved` marker.
`openResolveDialog` listens to the `load` event of the modal's iframe. If
the same-origin document contains the marker, it sets a flag that stays set
for the rest of the modal's life. On each load it also listens to `submit`
in the dialog document: the decision is written while the POST runs, so a
modal closed before the response loads counts as saving. The `onClose`
callback runs only when the flag is set or a submit has no response yet. A
rejected POST renders no marker, so the opener is not refreshed once its
response loaded.

Alternative: count iframe loads. A second load does not tell a saved
decision apart from a rejected one. `postMessage` would work too, but it is
not needed between same-origin frames.

### Single-field dialog means "opened from the record form"

The controller leaves out the record form link when the `field` query
parameter is set. Only the field control opens the dialog limited to one
field, so no extra parameter is needed.

### Open the record form link in the content area

`Resolve.html` loads the link with `target="_top"`, which replaces the
backend with a bare form. The link also carries no `returnUrl`, so
`EditDocumentController` falls back to the user's first module when the
form is closed. The server cannot fill in `returnUrl` itself, because it
only knows the dialog's own URL.

A click handler on the link (a `data-workspacesguard-edit-record` marker,
handled by its own small module `edit-record-link.js` that the dialog page
loads next to `merge-view.js`) therefore appends as `returnUrl` the path
and query of the content frame's current location
(`top.TYPO3.Backend.ContentContainer.get().location`) and loads the result
with `ContentContainer.setUrl()`. In TYPO3 13.4 `ContentContainer.getUrl()`
returns the module router's endpoint, which stays at the module's entry URL
after navigation inside the content frame (for example from the
workspaces module to its conflicts view), so it is not used. Once `setUrl()` resolves, it sets a flag on the modal
and hides it. `setUrl()` rejects when the content area refuses to leave its
page, for example a record form whose unsaved changes the user keeps
editing; the dialog then stays open and closing it later refreshes the
opener as usual. With that flag set, `openResolveDialog` skips `onClose`,
because the content area is already loading a fresh form, and a refresh
there would cancel that navigation. The `href` stays the plain edit URL,
so the link still works without JS.

Alternatives: pass the opener's URL to the resolve route from each opener.
That needs the same code in three places and an extra parameter. A
`target="list_frame"` link was also rejected: it would leave the modal open
and still have no `returnUrl`.

## Risks / Trade-offs

- [`ContentContainer.getUrl()` returns the router endpoint, which may
  differ from the URL shown in the content iframe, for example after
  in-module navigation] → Confirmed in TYPO3 13.4: the endpoint stays at
  the workspaces module after following its link to the conflicts view.
  The return URL is taken from the content iframe's location instead.

- [The save fails validation and the form is not submitted, so the
  remembered URL stays in sessionStorage] → Store a timestamp with the URL
  and ignore entries older than a minute. Always remove the key when the
  module loads.
- [The modal iframe is not yet in the DOM when `openResolveDialog`
  returns] → In TYPO3 13.4 the modal renders into its light DOM, so the
  iframe becomes a descendant of the `typo3-backend-modal` element. The
  `load` event is caught in the capture phase on that element.
- [The reload after a saved decision is still a full form reload] → It is
  safe: the form was saved before the dialog opened, and the dialog cannot
  change any other field.
