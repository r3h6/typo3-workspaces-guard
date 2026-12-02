# Design

## Context

See proposal.md for the motivation and specs/ for the required behavior.

Current state:

- `ConflictResolver::resolvableFields()` returns one `ResolvableField` per
  field to decide, with `original` (nullable, `originalKnown`), `live` and
  `workspace` values.
- `ResolveController` renders `Resolve.html` as a table and posts
  `decisions[<field>]` (`live`, `workspace`, `manual`) and `manual[<field>]`.
  `Resolution::Manual` saves the posted value through DataHandler.
- `resolve-dialog.js` opens the controller in an iframe modal of size large.
- Diff tooling at runtime: core's `DiffUtility` (a facade for
  `lolli42/finediff`) only renders a two-way diff as HTML. Its word
  granularity splits on spaces, dots and line breaks but not on HTML tags,
  and its opcodes are character offsets. `sebastian/diff` is only installed
  as a dependency of PHPUnit. The backend ships no JavaScript diff library
  and no CodeMirror merge package.

## Goals / Non-Goals

**Goals:**

- Keep the merge logic in the domain layer as pure functions of strings, so
  it is unit tested without a database.
- Keep the posted form and `ConflictResolver::resolve()` unchanged: the
  merge result is a manual value.
- Keep the JavaScript small: it only joins chunk decisions into a string.

**Non-Goals:**

- Character-level highlighting inside a changed word.
- Validating or repairing HTML structure of the merge result.
- A merge view for nullable fields whose live or workspace value is NULL.

## Decisions

### Merge on the server, assemble in the browser

```mermaid
flowchart LR
    RF[ConflictResolver::resolvableFields] -->|text field| TM[TextMerge]
    TM --> MR[MergeResult: list of MergeChunk]
    MR --> TPL[Resolve.html: one grid row per chunk]
    TPL --> JS[merge-view.js]
    JS -->|"decisions[f]=manual, manual[f]=joined chunks"| RC[ResolveController POST]
    RC --> CR[ConflictResolver::resolve]
```

The domain computes the chunks; Fluid renders them; the JavaScript only
reads the chunk decisions and writes the joined result into
`manual[<field>]`. Alternative considered: a client-side diff and merge
(needs a bundled diff library, logic untestable with the PHP suite).

### Chunks as the shared model

`TextMerge::merge(?string $original, string $workspace, string $live):
MergeResult` returns a list of `MergeChunk` value objects in text order. Each
chunk has a kind and the text of each side:

| Kind | Meaning | Result text |
|---|---|---|
| `unchanged` | no side changed it | original |
| `workspace` | only workspace changed it | workspace |
| `live` | only live changed it | live |
| `same` | both sides made the same change | either side |
| `conflict` | both sides changed it differently | decided by the user |

The three columns render the same chunk list, one grid row per chunk, so the
columns stay aligned without synchronized scrolling. The workspace column
marks `workspace`, `same` and `conflict` chunks, the live column marks
`live`, `same` and `conflict` chunks.

With `$original === null` (unverifiable version or unknown original) the
merge is two-way: equal runs are `unchanged`, every difference is a
`conflict`.

`ResolvableField` gets a nullable `merge` property, filled for text fields
only, so the controller and template need no merge knowledge beyond
rendering.

### Tokenizer: HTML tags are atomic

The text is split into tokens: an HTML tag (`<...>`) is one token, runs of
whitespace are one token, and every other run of characters is one token.
Joining the tokens gives the input back exactly. Diffing on tokens means no
chunk boundary can fall inside a tag, and changes are shown per word.
Alternatives considered: line-based (rich text is often one line), finediff
word granularity (splits inside tags, keeps `</p><p>Bye` as one word).

### Own token diff instead of a dependency

The diff of two token lists is a Myers O(ND) shortest edit script after
trimming the common prefix and suffix, about 50 lines in the domain. The
three-way merge is the classic diff3 walk: diff original→workspace and
original→live, align on original tokens that both sides keep, and classify
each region between those anchors.

Alternatives considered: `sebastian/diff` as a runtime requirement (its
version is pinned by the project's PHPUnit; requiring it from an extension
couples the two), finediff opcodes (character offsets over its own
tokenization).

When the edit distance exceeds a limit of 1000 token edits, the diff
stops and only the common prefix and suffix match, so the differing middle
becomes a single `conflict` chunk. The user then still gets a working
dialog, only without fine-grained chunks. The Myers trace needs memory
quadratic in the edit distance: at the limit a merge takes about 0.2 s
and 56 MB peak, which is why the limit is 1000 and not 2000.

`TokenDiff::matches()` returns the pairs of equal token indexes; both the
three-way and the two-way merge work on these pairs.

### Which fields get the merge view

Fields of TCA type `input` and `text` (rich text included) whose workspace
and live values are both not NULL. A known original value that is NULL
counts as empty text (three-way merge); only an unknown original makes the
merge two-way. A text field whose original, workspace or live value
is not valid UTF-8 (legacy Latin-1 bytes) is not merged, because the chunks
cannot be encoded as JSON for the script. Everything else keeps the current
radio buttons; inline and file fields keep their hint and link.

### Decisions in the form

Per field the radio group stays: undecided, keep workspace, take live, and
for merge-view fields "use merge result" (posts `manual`). Each conflict chunk
has its own radio group (workspace, live, both, edit) and a textarea that is
shown for "edit" and pre-filled with the workspace text. "Both" joins
workspace text, then live text. `merge-view.js`:

- enables "use merge result" only when every conflict chunk of the field is
  decided (it starts enabled when there is no conflict chunk),
- shows the joined result in the middle column as the user decides,
- writes the joined string into the hidden `manual[<field>]` whenever a
  decision changes (so it is current on submit), and empties it while a
  conflict chunk is undecided.

The chunks reach the script as JSON in a `data-chunks` attribute of the
field's section, so the exact text (line breaks included) is joined, not
the text the browser parsed from the rendered cells. The server renders
"use merge result" disabled when the merge has conflict chunks; without
conflict chunks it renders the merged text into `manual[<field>]`, so the
option never saves an empty value when the script does not run.

The controller passes the merge-view fields and the other fields as two
lists to the template; merge-view fields come first, the table of the other
fields follows.

The posted chunk radios are ignored by the controller; only
`decisions[...]` and `manual[...]` matter.

### Full-size modal

`openResolveDialog()` opens with `Modal.sizes.full` for every entry point
(overview, context menu, field wizard), so one dialog layout serves all.

### Tests

- Unit tests for the tokenizer, the diff and `TextMerge` with data providers:
  every spec scenario of the merge, tag integrity, round trip of tokens,
  two-way mode, the edit-distance limit.
- The existing scenario in `ResolveControllerTest` gets assertions for the
  merge view of a text field (chunks rendered, select field still side by
  side) and a posted merge result. No new functional test method.
- The JavaScript is checked in the browser with playwright-cli.

## Risks / Trade-offs

- [Merged HTML may be structurally odd when both sides restructure nearby
  markup] → the result is a suggestion the user saves explicitly; conflicts
  around tags show up as chunks.
- [Very large or completely rewritten texts make the diff slow] → the
  edit-distance limit falls back to one conflict chunk.
- [Token-level chunks are noisy for many small edits close together] →
  accepted for now; adjacent conflicts separated only by whitespace could be
  joined later without changing the specs.
- [Rich text is shown as HTML source, not rendered] → accepted; editing
  rich text inside the merge view is out of scope.
