# Deferred Work

Out-of-scope items noticed while working on a change. Keep entries to one line;
delete them when done or promoted into a planned change.

<!-- Format: - [ ] YYYY-MM-DD — What and why. (from: <change-or-area>) -->

- [ ] 2026-11-30 — Ask for confirmation before deleting a live record that has workspace versions, because core silently discards those versions. (from: add-publish-conflict-guard)
- [ ] 2026-12-01 — Route *.<project>.ddev.site to .worktrees/<name>/.Build/public (wildcard additional_hostnames + regex nginx server block, one ddev restart) to browse worktrees. (from: openspec-ship 2.x)
- [ ] 2026-12-02 — Resolving a field whose value is not valid UTF-8 throws: VersionStateRepository stores the values as JSON (Malformed UTF-8). (from: add-merge-view-to-resolve-dialog review)
- [ ] 2026-12-02 — Decide whether ConflictResolver's new required TextMerge constructor parameter (b056b04) counts as public API needing [!!!]; it is only built through DI. (from: add-merge-view-to-resolve-dialog review)
- [ ] 2026-12-02 — Chunk "Edit" textarea in Resolve.html drops a leading line feed and turns CRLF into LF; emit a newline after the opening tag or fill it from the JSON chunk. (from: add-merge-view-to-resolve-dialog review)
- [ ] 2026-12-02 — TextTokenizer's <[^>]*> turns plain text between a stray '<' and '>' into one token, causing oversized conflicts; only match tag-like strings. (from: add-merge-view-to-resolve-dialog review)
- [ ] 2026-12-02 — TokenDiff keeps a full diagonal copy per round (~56 MB at the 1000-edit limit), risking memory exhaustion; store only -d..d or use linear-space Myers. (from: add-merge-view-to-resolve-dialog review)
- [ ] 2026-12-02 — Read-only resolve dialog shows the "decide each conflict" hint and empty result cells although it has no controls; hide them with accessProblem. (from: add-merge-view-to-resolve-dialog review)
- [ ] 2026-12-02 — Load the RTE preset's contentsCss into the merge view preview frames when rte_ckeditor is installed. (from: render-rich-text-in-merge-view)
- [ ] 2026-12-02 — Site-relative images and links in the merge view preview resolve against the dialog URL, as the backend CSP (base-uri 'none') blocks <base href>; make them absolute on the server. (from: render-rich-text-in-merge-view)
- [ ] 2026-12-12 — Saving the Home page form in a workspace stores fe_group '' over live '0', so the guard records fe_group as changed although the editor did not touch it; treat empty and 0 as equal. (from: scenario setup on Home)
- [ ] 2026-12-13 — Check the workspaces module integration (conflicts button, conflicts view, back button, publish summary) in a browser on TYPO3 14.3; the tests do not run the module's JavaScript. (from: support-typo3-v14)
- [ ] 2026-12-14 — PublishGuard writes live values into versions before core checks publish access and stage; harmless (values equal what publish keeps) but a write without publish rights. (from: fix review bugs)
- [ ] 2026-12-14 — Core's version_swap passes raw rows to Connection::update(), so publishing a TCA type=json field on MySQL/MariaDB stores it JSON-encoded twice; report upstream. (from: fix review bugs, verified on MariaDB)
- [ ] 2026-12-14 — Conflicts overview lists the labels of conflicting exclude fields the user may not access; filter them with VersionReadAccess::mayReadField(). (from: fix review bugs)
- [ ] 2026-12-14 — composer check fails on main: Rector and PHPStan flag ButtonBar::getButtons() arguments and checkRecordEditAccess() (TYPO3 v14 compatibility code). (from: fix review bugs)
