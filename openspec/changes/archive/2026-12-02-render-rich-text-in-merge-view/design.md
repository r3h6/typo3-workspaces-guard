# Design

## Context

The merge view (change `add-merge-view-to-resolve-dialog`) shows a text field
as a grid with one row per `MergeChunk` (workspace | result | live). A chunk
is a run of tokens from `TextTokenizer`, which never splits an HTML tag, but
an element often opens in one chunk and closes in a later one. So a single
cell cannot be rendered as HTML on its own. `merge-view.js` joins the chunk
results and the decided conflict chunks into the hidden manual value.

Whether a field is rich text depends on the record type. In core,
`tt_content.bodytext` gets `enableRichtext` only through the `columnsOverrides`
of CTypes such as `text`, `textpic` and `textmedia`; the main schema has no
RTE for it. The backend sends a Content
Security Policy, and `rte_ckeditor` is not a dependency of this extension.

## Goals / Non-Goals

**Goals:**
- Render each column as one whole HTML document, so the markup stays valid.
- Keep conflict chunk decisions where they are today (Source mode) and add no
  second set of controls.
- Run no field content as code, and give it no access to the backend page.

**Non-Goals:**
- RTE content CSS (`contentsCss` of the field's preset) or frontend CSS. A
  small preview stylesheet of this extension styles the preview instead.
- Resolving `t3://` links, FAL references or site-relative image paths in
  the preview. The backend CSP has `base-uri 'none'`, so the frame cannot set
  a `<base href>`; relative URLs resolve against the dialog URL.
- A separate rendered layout for the read-only dialog: it uses the same
  rendered block, and its result shows the placeholders.

## Decisions

### Rich text is decided per record type
`ConflictResolver::resolvableFields()` reads the field from the sub-schema of
the version's record type (`TcaSchema::getSubSchema()` with the type value
`BackendUtility::getTCAtypeValue()` returns for the version, so an empty or
unregistered type falls back to the default type as in FormEngine), and
checks `TextFieldType::isRichText()`. It falls back to the main schema when
the table has no types. `ResolvableField` gets a
`richText` flag. Reading the main schema only would miss `columnsOverrides`,
which is how core enables the RTE for `tt_content`.

### Marking happens on the server, per chunk, on text tokens only
A new domain service `RenderedMerge` builds HTML from a `MergeResult`
(`workspace()`, `live()`, `result()`, `chunks()`; `preview()` bundles the
sanitized documents, the chunks and the undecided count for the dialog):

- `workspace()` / `live()`: the side's chunk texts joined, where each chunk
  that this side changed has its text tokens wrapped in `<mark>`.
- Per chunk, the marked HTML of its result. A conflict chunk gets the marked
  HTML of its workspace and of its live text, so the browser can fill in a
  decision already marked.

A token is wrapped only if it is not only whitespace and contains neither
`<` nor `>`; it is re-tokenized with `TextTokenizer`, so a tag or an
attribute value is never touched and the structure stays the same. For
this, `TextTokenizer` lets a quoted attribute value contain `>` (for
example `title="a > b"`), so such a tag stays one token; a lone `<` or
`>` is never marked. Alternative: mark in the browser
with a JS tokenizer. Rejected, as it would duplicate the tokenizer in two
languages.

`mark` inside an element that does not allow it (e.g. directly in `<ul>`)
cannot happen: only text tokens are wrapped, and text there is whitespace.

### Sanitizing with the TYPO3 default sanitizer
The workspace and live HTML is sanitized after marking with the sanitizer that
`<f:sanitize.html>` uses (`SanitizerBuilderFactory` preset `default`, built
on `typo3/html-sanitizer`); it allows `mark`. Sanitizing after marking keeps
token positions aligned with the chunks. The pre-filled result is built the
same way, with a placeholder element for each conflict chunk.

The sanitizer needs the TYPO3 container, so the marking is unit-tested and
the sanitizing is asserted through the dialog in `ResolveControllerTest`.
The placeholder is `RenderedMerge::PLACEHOLDER`, sent as the `result` of a
conflict chunk, so the browser needs no copy of it.

The result the browser joins from decisions cannot be sanitized on the
server without a round trip per decision. The chunks it joins are the raw
workspace and live values, so `merge-view.js` sanitizes the joined result
before it sets the frame's `srcdoc`: it parses it with `DOMParser` (inert,
nothing loads or runs), unwraps every element outside an allowlist taken
from the core `default` preset, and removes attributes outside it and
`href`/`src` values with a scheme the preset does not allow. The frame
(next decision) stays the second line of defence. Alternative: an AJAX
endpoint that sanitizes the joined result with the core sanitizer.
Rejected for now: more code and a request per change.

### Each rendered column is a sandboxed `iframe srcdoc`
Each column renders into `<iframe sandbox srcdoc="…">` with an empty
`sandbox` attribute: no scripts, no forms, no top navigation, and an opaque
origin, so content cannot reach the backend DOM or cookies. A `srcdoc`
document also inherits the backend's CSP. The document links the preview
stylesheet `Resources/Public/Css/merge-preview.css` (not inline styles, which
the CSP may block) by its public path. Verified in the browser: the
stylesheet loads under the backend CSP, the frames have an opaque origin and
scripts are blocked. A `<base href>` is not set: the CSP's `base-uri 'none'`
blocks it. Alternative: Shadow DOM. Rejected: it isolates CSS but not
scripts, so client-side sanitizing would have to be complete.

The frames have a fixed height and scroll; a sandboxed frame without scripts
cannot report its content height to the parent.

### Switch and progressive enhancement
The template renders both the rendered block and the source grid for a
rich-text field, plus the switch buttons. `merge-view.js` hides the source
grid on load (rendered is the default), toggles both, rebuilds the result
frame's `srcdoc` on every decision change, and updates the "N undecided
chunks" hint, whose button switches to Source. Without JavaScript both blocks
show. The mode is not remembered across dialog loads. Plain text fields get
neither the rendered block nor the switch.

The marked HTML per chunk goes into its own `data-rendered-chunks`
attribute of the rendered block, encoded like `data-chunks`, so the source
grid's data stays as it is. Until a conflict chunk is decided, the result
frame keeps the server-sanitized document; an edited chunk is filled in
without marks, as the browser has no tokenizer.

## Risks / Trade-offs

- [The backend CSP or browser blocks the preview stylesheet in a sandboxed
  srcdoc frame] → Verified: it loads by its public path.
- [Text inside a removed element such as `<script>` stays as text] → The
  sanitizer drops the element but keeps its text, so the preview shows it;
  it never runs.
- [The sanitizer drops markup the editor uses, so the rendered preview differs
  from the saved value] → Only the preview is sanitized; the saved value is
  always the raw merge result. Source mode shows the exact text.
- [The client-joined result is not sanitized] → The sandbox blocks scripts and
  same-origin access; the CSP still applies.
- [Fixed frame height] → Frames scroll; the CSS sets a sensible height and
  `resize: vertical`.
- [A conflict placeholder between block elements is invalid HTML] → Browsers
  render it; it is only a preview.
