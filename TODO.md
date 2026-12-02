# Deferred Work

Out-of-scope items noticed while working on a change. Keep entries to one line;
delete them when done or promoted into a planned change.

<!-- Format: - [ ] YYYY-MM-DD — What and why. (from: <change-or-area>) -->

- [ ] 2026-11-30 — Ask for confirmation before deleting a live record that has workspace versions, because core silently discards those versions. (from: add-publish-conflict-guard)
- [ ] 2026-12-01 — Route *.<project>.ddev.site to .worktrees/<name>/.Build/public (wildcard additional_hostnames + regex nginx server block, one ddev restart) to browse worktrees. (from: openspec-ship 2.x)
- [ ] 2026-12-02 — Add `composer test:unit`/`test:functional` scripts and brianium/paratest; the openspec-ship workflow calls them but composer.json has neither. (from: add-merge-view-to-resolve-dialog)
- [ ] 2026-12-02 — Resolving a field whose value is not valid UTF-8 throws: VersionStateRepository stores the values as JSON (Malformed UTF-8). (from: add-merge-view-to-resolve-dialog review)
